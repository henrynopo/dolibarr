<?php
/* Copyright (C) 2026 HaoSG Group
 *
 * StrongAuth_ProviderRegistry
 *
 * Discovers every ProviderInterface implementation registered with the module,
 * keyed by id() (e.g. 'local', 'entra', 'google', 'apple', 'oidc').
 *
 * Registry composition:
 *   - 'local'        : Provider_LocalPassword  (always available)
 *   - 'entra'        : Provider_EntraID        (if configured in llx_strongauth_idp_config)
 *   - 'google'       : Provider_Google         (if configured)
 *   - 'apple'        : Provider_Apple          (if configured)
 *   - 'oidc'         : Provider_GenericOIDC    (if configured — can host multiple generic IdPs
 *                                                 by overriding the issuer URL per config row)
 *
 * The orchestrator asks the registry for the provider matching a given
 * path.primary; the controller scripts ask for a provider by id() to begin
 * the SSO flow.
 *
 * MULTICOMPANY: every IdP config row belongs to ONE entity (each company has
 * its own M365 tenant). The login page, the SSO start endpoint and the OIDC
 * callback all run before a Dolibarr session exists, so they must pass the
 * target entity explicitly — $conf->entity is NOT a reliable source there
 * (it is entity 1 for an anonymous visitor). Every lookup therefore takes an
 * explicit $entity argument; instances are cached per entity.
 *
 * Note: providers are constructed lazily and held for the lifetime of the
 * request. They are stateless beyond a per-request JWKS cache in OIDCClient.
 */

class StrongAuth_ProviderRegistry
{
    /** @var array<int,array<string,ProviderInterface>>|null Per-entity instance cache */
    private static $instances = null;

    /**
     * Return every registered provider for an entity (constructed lazily).
     *
     * @param  int|null $entity  Target entity; null = $conf->entity
     * @return ProviderInterface[]
     */
    public static function all(?int $entity = null): array
    {
        global $conf;

        $entity = ($entity !== null && $entity > 0) ? (int) $entity : (int) $conf->entity;
        if (self::$instances === null) {
            self::$instances = array();
        }
        if (isset(self::$instances[$entity])) {
            return self::$instances[$entity];
        }

        $registry = array();
        $registry['local']  = new Provider_LocalPassword();

        // IdP providers are loaded only if their config row is enabled. This
        // avoids loading OAuth secrets for providers that the admin has not set up.
        $configs = self::loadEnabledConfigs($entity);
        foreach ($configs as $cfg) {
            $provider = self::buildFromConfig($cfg);
            if ($provider !== null) {
                $registry[$cfg['provider']] = $provider;
            }
        }
        self::$instances[$entity] = $registry;
        return $registry;
    }

    /**
     * Look up a provider by its id() inside one entity.
     *
     * @param  string   $id      Provider id ('entra', 'google', 'oidc')
     * @param  int|null $entity  Target entity; null = $conf->entity
     * @return ProviderInterface|null
     */
    public static function get(string $id, ?int $entity = null): ?ProviderInterface
    {
        $all = self::all($entity);
        return $all[$id] ?? null;
    }

    /**
     * Return only the providers that should be advertised on the login page
     * (i.e. configured + applicable to at least one user — typically all of them).
     *
     * @param  int|null $entity  Target entity; null = $conf->entity
     * @return ProviderInterface[]
     */
    public static function loginPageChoices(?int $entity = null): array
    {
        $out = array();
        foreach (self::all($entity) as $id => $provider) {
            if (!$provider->isConfigured()) {
                continue;
            }
            $out[$id] = $provider;
        }
        return $out;
    }

    /**
     * Read (without consuming) the OIDC challenge row for a state.
     *
     * The callback endpoint needs the entity the flow started in BEFORE it can
     * build the right provider; the row is consumed later by the provider
     * itself (state / TTL / replay checks stay in one place).
     *
     * @param  string $state
     * @return array{rowid:int,provider:string,entity:int,created_at:string,consumed_at:?string}|null
     */
    public static function lookupChallenge(string $state): ?array
    {
        global $db;

        if ($state === '') {
            return null;
        }
        $sql = "SELECT rowid, provider, entity, created_at, consumed_at"
             . " FROM ".MAIN_DB_PREFIX."strongauth_idp_challenge"
             . " WHERE state = '".$db->escape($state)."' LIMIT 1";
        $res = $db->query($sql);
        if (!$res || $db->num_rows($res) === 0) {
            return null;
        }
        $row = $db->fetch_array($res);
        $db->free($res);
        return array(
            'rowid'       => (int) $row['rowid'],
            'provider'    => (string) $row['provider'],
            'entity'      => (int) ($row['entity'] > 0 ? $row['entity'] : 1),
            'created_at'  => (string) $row['created_at'],
            'consumed_at' => $row['consumed_at'],
        );
    }

    // -----------------------------------------------------------------------
    // Config loading
    // -----------------------------------------------------------------------

    /**
     * Load every enabled llx_strongauth_idp_config row of one entity.
     *
     * Configs are NOT inherited from another entity: each company has its own
     * directory (tenant), and silently reusing entity 1's tenant for entity 2
     * is exactly the "always lands on the default company" bug.
     *
     * @param  int $entity
     * @return array<int,array<string,mixed>>
     */
    private static function loadEnabledConfigs(int $entity): array
    {
        global $db;
        $rows = array();
        $sql = "SELECT rowid, provider, label, client_id, client_secret_enc, issuer, tenant_id,"
             . " team_id, key_id, private_key_enc, discovery_url, authorization_url, token_url,"
             . " jwks_url, scopes, enabled, auto_provision, entity"
             . " FROM ".MAIN_DB_PREFIX."strongauth_idp_config"
             . " WHERE entity = ".(int) $entity
             . " AND enabled = 1";
        $res = $db->query($sql);
        if (!$res) {
            return array();
        }
        while ($obj = $db->fetch_object($res)) {
            $rows[] = (array) $obj;
        }
        $db->free($res);
        return $rows;
    }

    /**
     * Build a ProviderInterface for a given config row.
     */
    private static function buildFromConfig(array $cfg): ?ProviderInterface
    {
        $providerId = (string) $cfg['provider'];
        $secret = null;
        if (!empty($cfg['client_secret_enc'])) {
            try {
                $secret = StrongAuth_Crypto::decrypt($cfg['client_secret_enc']);
            } catch (Throwable $e) {
                // A secret that cannot be decrypted (master key lost or rotated
                // away) must not take the whole login page down with an uncaught
                // exception: the provider is left out, the other sign-in ways
                // keep working.
                dol_syslog('StrongAuth_ProviderRegistry::buildFromConfig: cannot decrypt the client secret of provider "'.$providerId.'" (row '.(int) $cfg['rowid'].'): '.$e->getMessage(), LOG_ERR);
                return null;
            }
        }

        switch ($providerId) {
            case 'entra':
                return new Provider_EntraID($cfg, $secret);
            case 'google':
                return new Provider_Google($cfg, $secret);
            case 'oidc':
                return new Provider_GenericOIDC($cfg, $secret);
            // 'apple' rows are ignored: Apple sign-in was removed by policy —
            // SSO only accepts corporate directories (Entra ID, Workspace).
        }
        return null;
    }
}
