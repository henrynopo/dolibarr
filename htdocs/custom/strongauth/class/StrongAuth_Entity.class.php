<?php
/* Copyright (C) 2026 HaoSG Group
 *
 * StrongAuth_Entity — multicompany-aware entity resolution.
 *
 * The login pipeline of StrongAuth runs partly BEFORE any Dolibarr session
 * exists (login page hook, /views/sso/login.php, /views/sso/callback.php,
 * forced TOTP enrollment, pre-login WebAuthn assertion). On those requests
 * $conf->entity is whatever master.inc.php could guess — for an anonymous
 * visitor that is entity 1 (or a stale $_SESSION['dol_entity']), never the
 * entity the visitor actually selected in the multicompany combobox.
 *
 * Every one of those surfaces therefore has to be told the target entity
 * explicitly. This class centralizes:
 *   - validating a requested entity (must be a real, ACTIVE llx_entity row),
 *   - remembering the entity across the module's own pre-login redirects,
 *   - appending the entity to redirect URLs so that master.inc.php loads the
 *     constants of that entity (it only honors the entity GET/POST parameter
 *     when the 'loginfunction' parameter is present),
 *   - the idempotent schema migration that adds `entity` to the OIDC challenge
 *     table (the entity must survive the round trip through the IdP).
 */
class StrongAuth_Entity
{
    /** Session key holding the entity of a login that is in progress. */
    const SESSION_KEY = 'strongauth_pending_entity';

    /**
     * Entity a pre-login endpoint must work in.
     *
     * @param  int $requested  Entity asked for by the caller (0 = none)
     * @return int             Validated entity; falls back to $conf->entity
     */
    public static function resolve(int $requested = 0): int
    {
        global $conf;
        if ($requested > 0 && self::isActiveEntity($requested)) {
            return $requested;
        }
        return (int) $conf->entity;
    }

    /**
     * Whether $entity is an existing, active multicompany entity.
     *
     * Without the multicompany module there is a single entity: only the
     * current one is accepted (a forged ?entity=2 must never be honored).
     *
     * @param  int $entity
     * @return bool
     */
    public static function isActiveEntity(int $entity): bool
    {
        global $db, $conf;

        if ($entity <= 0 || !is_object($db)) {
            return false;
        }
        if (!isModEnabled('multicompany')) {
            return $entity === (int) $conf->entity;
        }
        $res = $db->query(
            "SELECT rowid FROM ".MAIN_DB_PREFIX."entity"
            ." WHERE rowid = ".(int) $entity
            ." AND active = 1"
        );
        if (!$res) {
            return false;
        }
        $active = $db->num_rows($res) > 0;
        $db->free($res);
        return $active;
    }

    /**
     * Human label of an entity ('' when unknown).
     *
     * @param  int $entity
     * @return string
     */
    public static function label(int $entity): string
    {
        global $db;

        if ($entity <= 0 || !is_object($db) || !isModEnabled('multicompany')) {
            return '';
        }
        $res = $db->query("SELECT label FROM ".MAIN_DB_PREFIX."entity WHERE rowid = ".(int) $entity);
        if (!$res || !($obj = $db->fetch_object($res))) {
            return '';
        }
        return (string) $obj->label;
    }

    /**
     * Entity the LOGIN PAGE must render for.
     *
     * Priority: explicit entity in the URL (multicompany combobox / our own
     * redirects) > entity of a login currently in progress (2FA pending) >
     * $conf->entity.
     *
     * @return int
     */
    public static function loginPageEntity(): int
    {
        global $conf;

        $requested = (int) GETPOSTINT('entity');
        if ($requested > 0 && self::isActiveEntity($requested)) {
            return $requested;
        }
        if (!empty($_SESSION['strongauth_pending_2fa_userid'])) {
            $pending = (int) ($_SESSION[self::SESSION_KEY] ?? 0);
            if ($pending > 0 && self::isActiveEntity($pending)) {
                return $pending;
            }
        }
        return (int) $conf->entity;
    }

    /**
     * Append the entity to a pre-login URL.
     *
     * 'loginfunction' is what makes master.inc.php switch $conf->entity BEFORE
     * it loads llx_const — without it the page would run on the constants of
     * the default entity even though ?entity=N is present.
     *
     * @param  string $url     Absolute-from-root or relative URL
     * @param  int    $entity
     * @return string
     */
    public static function url(string $url, int $entity): string
    {
        if ($entity <= 0) {
            return $url;
        }
        return $url.(strpos($url, '?') === false ? '?' : '&')
            .'entity='.(int) $entity.'&loginfunction=loginfunction';
    }

    /**
     * Make $entity the entity whose constants are loaded.
     *
     * Pre-login endpoints normally get the right entity from master.inc.php
     * (entity + loginfunction in the URL). The OIDC callback cannot: its URL is
     * the redirect_uri registered in the IdP application and must stay fixed,
     * so it runs on the constants of the default entity (or of a stale
     * $_SESSION['dol_entity']) until the challenge row has been read. Reloading
     * through the core API is what multicompany's switchEntity() does.
     *
     * @param  int $entity
     * @return void
     */
    public static function adoptConsts(int $entity): void
    {
        global $conf, $db;

        if ($entity <= 0 || !is_object($conf) || !is_object($db)) {
            return;
        }
        if ((int) $conf->entity === $entity) {
            return;
        }
        if (method_exists($conf, 'setEntityValues')) {
            $conf->setEntityValues($db, $entity);
        } else {
            $conf->entity = $entity;
            $conf->setValues($db);
        }
    }

    /**
     * Idempotent migration: the `entity` column of the two challenge tables.
     *
     * llx_strongauth_idp_challenge.entity is functional: the OIDC callback
     * receives nothing from the IdP but `state` and `code`, so the entity the
     * flow started in is carried in the challenge row (the redirect_uri
     * registered in each M365 application stays unchanged). The column on
     * llx_strongauth_webauthn_challenge only keeps the schema uniform (every
     * table of the module is entity-scoped).
     *
     * Called on module activation and by the two SSO endpoints, so an upgrade
     * never needs a manual ALTER TABLE.
     *
     * @return void
     */
    public static function ensureChallengeEntityColumn(): void
    {
        global $db;

        if (!is_object($db)) {
            return;
        }
        foreach (array('strongauth_idp_challenge', 'strongauth_webauthn_challenge') as $short) {
            $table = MAIN_DB_PREFIX.$short;
            $res = $db->query("SHOW COLUMNS FROM ".$table." LIKE 'entity'");
            if (!$res) {
                continue;   // table not created yet — nothing to migrate
            }
            if ($db->num_rows($res) > 0) {
                continue;
            }
            $db->query("ALTER TABLE ".$table." ADD COLUMN entity INTEGER DEFAULT 1");
            if ($short === 'strongauth_idp_challenge') {
                $db->query("ALTER TABLE ".$table." ADD INDEX idx_entity (entity)");
            }
            dol_syslog('StrongAuth_Entity: added '.$table.'.entity column', LOG_NOTICE);
        }
    }
}
