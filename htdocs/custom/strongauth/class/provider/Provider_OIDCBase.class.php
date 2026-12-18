<?php
/* Copyright (C) 2026 HaoSG Group
 *
 * Provider_OIDCBase
 *
 * Common implementation for all OIDC providers (Entra, Google, Apple, generic).
 *
 * Subclasses customize:
 *   - issuer URL & discovery override (e.g. Entra tenant routing)
 *   - client_secret derivation (Apple signs a JWT instead)
 *   - subject claim name (Apple uses 'sub' too, but some IdPs use email)
 *
 * The base class handles:
 *   - State / nonce / PKCE generation and validation
 *   - Authorization URL building
 *   - Code exchange and ID token verification
 *   - UserInfo fallback
 *   - IdP binding persistence (lookup or create on first login)
 *   - Session token issuance (the orchestrator looks at this token on the next request)
 */

abstract class Provider_OIDCBase implements ProviderInterface
{
    /** @var array<string,mixed> Raw config row from llx_strongauth_idp_config */
    protected $config;

    /** @var string|null Decrypted client_secret (or null for public-client PKCE-only flows) */
    protected $clientSecret;

    /** @var StrongAuth_OIDCClient */
    protected $client;

    /** @var string State issued by the last beginAuthorization() of this instance. */
    protected $lastState = '';

    public function __construct(array $config, ?string $clientSecret)
    {
        $this->config       = $config;
        $this->clientSecret = $clientSecret;
        $this->client       = new StrongAuth_OIDCClient();
    }

    /**
     * State issued by the last beginAuthorization() ('' when none was issued).
     * The controller binds it to the starting browser before redirecting.
     *
     * @return string
     */
    public function lastState(): string
    {
        return $this->lastState;
    }

    /**
     * Delete the dead rows of the sign-in tables. A challenge row is useless
     * once its 10-minute TTL is over and a one-time SSO session row once its
     * token expired, yet every sign-in adds one of each: without this they
     * grow forever. Called now and then by beginAuthorization(); never throws
     * — housekeeping must not break a sign-in.
     *
     * @param	DoliDB	$db	Database handler
     * @return	void
     */
    public static function purgeExpired(DoliDB $db): void
    {
        $jobs = array(
            array('strongauth_idp_challenge', 'created_at', time() - 86400),        // TTL 600 s, keep 24 h
            array('strongauth_sso_session',   'expires_at', time() - 30 * 86400),   // sign-in trail, keep 30 days
        );
        foreach ($jobs as $job) {
            $sql = "DELETE FROM ".MAIN_DB_PREFIX.$job[0]
                 . " WHERE ".$job[1]." < '".StrongAuth_Time::sqlNow($job[2])."'";
            if (!$db->query($sql)) {
                dol_syslog('StrongAuth purgeExpired failed on '.$job[0].': '.$db->lasterror, LOG_WARNING);
            }
        }
    }

    /**
     * Entity this provider instance belongs to.
     *
     * Taken from the llx_strongauth_idp_config row, NOT from $conf->entity:
     * the callback runs anonymously, where $conf->entity is the default
     * entity and would write bindings / sessions into the wrong company.
     *
     * @return int
     */
    protected function entity(): int
    {
        global $conf;
        return (int) (!empty($this->config['entity']) ? $this->config['entity'] : $conf->entity);
    }

    /**
     * Subclasses return their provider id ('entra', 'google', ...).
     */
    abstract public function id(): string;

    /**
     * Subclasses return a human label.
     */
    abstract public function label(): string;

    /**
     * Application (client) ID of this provider configuration.
     *
     * Public by nature (it is in the authorization URL); shown on the SSO
     * error page so an administrator can tell WHICH company's app was used.
     *
     * @return string
     */
    public function clientId(): string
    {
        return (string) ($this->config['client_id'] ?? '');
    }

    /**
     * Subclasses may override the issuer URL (e.g. Entra uses a per-tenant URL).
     */
    protected function issuer(): string
    {
        return (string) ($this->config['issuer'] ?? '');
    }

    /** Font Awesome brand class for login-button icons ('' = none). */
    public function iconClass(): string
    {
        return '';
    }

    /**
     * Subclasses may provide a custom client_secret (Apple signs an ES256 JWT
     * each time). Default: the secret stored in the config row.
     */
    protected function getClientSecret(): ?string
    {
        return $this->clientSecret;
    }

    /**
     * Default scope is openid + profile + email. Subclasses may extend.
     */
    protected function defaultScopes(): string
    {
        return $this->config['scopes'] ?: 'openid email profile';
    }

    /**
     * Subclasses may override to allow auto-provisioning users. Default: never.
     */
    protected function autoProvisionEnabled(): bool
    {
        return !empty($this->config['auto_provision']);
    }

    public function isConfigured(): bool
    {
        return !empty($this->config['enabled'])
            && !empty($this->config['client_id'])
            && $this->issuer() !== '';
    }

    /**
     * Whether this provider applies to a given user. By default the SSO path
     * is opt-in: the user explicitly clicks "Sign in with X". We never force
     * SSO on a user — the login page lists every configured provider.
     */
    public function appliesTo(User $user): bool
    {
        // SSO is always opt-in from the user's side; the orchestrator handles
        // routing once the IdP callback returns. Returning true here means
        // "this provider is offered on the login page if the user picks it".
        return $this->isConfigured();
    }

    /**
     * Begin the SSO flow:
     *   1. Generate state, nonce, PKCE verifier
     *   2. Persist them in llx_strongauth_idp_challenge
     *   3. Return the authorization URL to redirect to
     * The state stays readable through lastState() so the caller can bind it
     * to the starting browser (StrongAuth_BrowserBinding) before redirecting.
     *
     * @param User   $user     Optional — for login_hint (e.g. Entra's email hint)
     * @param array  $context  Optional — may contain 'login_hint' or 'redirect_after'
     * @return string          Authorization URL (caller redirects the browser)
     * @throws RuntimeException when the challenge row cannot be saved
     */
    public function beginAuthorization(?User $user, array $context = array()): string
    {
        $state    = self::randomToken(32);
        $nonce    = self::randomToken(24);
        $verifier = self::randomToken(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        global $conf, $db;
        $redirectAfter = !empty($context['redirect_after'])
            ? substr($context['redirect_after'], 0, 512)
            : DOL_URL_ROOT.'/';

        // The entity is pinned on the challenge row: the IdP only hands back
        // `state` + `code`, so this is the only place the callback can learn
        // which company's tenant the flow was started against.
        $sql = "INSERT INTO ".MAIN_DB_PREFIX."strongauth_idp_challenge"
             . " (state, nonce, pkce_verifier, provider, redirect_after, created_at, entity)"
             . " VALUES ("
             ."'".$db->escape($state)."',"
             ."'".$db->escape($nonce)."',"
             ."'".$db->escape($verifier)."',"
             ."'".$db->escape($this->id())."',"
             ."'".$db->escape($redirectAfter)."',"
             ."'".StrongAuth_Time::sqlNow()."',"
             .(int) $this->entity().")";
        if (!$db->query($sql)) {
            // Fail here, with the cause in the log: a state that was never
            // saved would only be rejected after the whole IdP round trip.
            throw new RuntimeException($this->id().': the sign-in state could not be saved: '.$db->lasterror);
        }
        $this->lastState = $state;

        // Housekeeping of the sign-in tables (see purgeExpired()): every
        // 50th flow start is more than enough.
        if (random_int(1, 50) === 1) {
            self::purgeExpired($db);
        }

        $params = array(
            'client_id'             => (string) $this->config['client_id'],
            'redirect_uri'          => $this->redirectUri(),
            'scope'                 => $this->defaultScopes(),
            'state'                 => $state,
            'nonce'                 => $nonce,
            'code_challenge'        => $challenge,
            'code_challenge_method' => 'S256',
            'prompt'                => 'select_account',
        );
        if (!empty($context['login_hint'])) {
            $params['login_hint'] = (string) $context['login_hint'];
        } elseif ($user && !empty($user->email)) {
            $params['login_hint'] = (string) $user->email;
        }

        $discovery = $this->client->discovery($this->issuer());
        return $this->client->buildAuthorizationUrl($discovery, $params);
    }

    /**
     * Handle the IdP callback. Validates state/nonce/PKCE, exchanges the code,
     * verifies the ID token, and either:
     *   - returns a verified session token + claims array
     *   - throws on any failure (controller renders an error page)
     *
     * @return array{
     *   fk_user: int,                // resolved Dolibarr user id
     *   subject: string,             // IdP 'sub'
     *   issuer: string,
     *   amr: string,                 // space-separated authentication methods
     *   acr: string,
     *   email: string,
     *   display_name: string,
     *   session_token: string,       // to be stored in cookie + session
     *   expires_at: int,
     *   entity: int,                 // entity the flow was started in
     *   claims: array,               // raw claims (for audit log)
     * }
     */
    public function handleCallback(array $params): array
    {
        global $conf, $db, $langs;

        // Scalars only: a repeated query parameter would arrive as an array.
        $state = isset($params['state']) && is_string($params['state']) ? $params['state'] : '';
        $code  = isset($params['code']) && is_string($params['code']) ? $params['code'] : '';
        if ($state === '' || $code === '') {
            throw new RuntimeException($this->id().': missing state or code');
        }

        // A stored secret that cannot be decrypted (key rotated, or saved
        // under another entity's key) would be sent as "no secret" and the IdP
        // would answer with a misleading error. Checked BEFORE the challenge
        // is consumed so the flow can be retried after re-entering the secret.
        if (!empty($this->config['client_secret_enc']) && $this->getClientSecret() === null) {
            throw new RuntimeException($this->id().': the stored client secret cannot be decrypted with the current key - re-enter it in the SSO provider setup');
        }

        // 1. Validate state and consume the challenge row. Null means the
        //    state is unknown or belongs to another provider; replay and
        //    expiry throw inside consumeChallenge with a specific message.
        $row = $this->consumeChallenge($state);
        if ($row === null) {
            throw new RuntimeException($this->id().': '.$langs->trans('StrongAuthSsoStateInvalid'));
        }

        // 2. Exchange code for tokens.
        $discovery = $this->client->discovery($this->issuer());
        $token = $this->client->exchangeCode($discovery, array(
            'client_id'     => (string) $this->config['client_id'],
            'client_secret' => $this->getClientSecret(),
            'code'          => $code,
            'redirect_uri'  => $this->redirectUri(),
            'code_verifier' => $row['pkce_verifier'],
        ));

        if (empty($token['id_token'])) {
            throw new RuntimeException($this->id().': token endpoint returned no id_token');
        }

        // 3. Verify the ID token.
        $claims = $this->client->verifyIdToken(
            $token['id_token'],
            $this->issuer(),
            (string) $this->config['client_id'],
            $row['nonce']
        );

        // 4. Merge UserInfo claims if available (e.g. Apple).
        $email = (string) ($claims['email'] ?? '');
        $name  = (string) ($claims['name'] ?? ($claims['preferred_username'] ?? ''));
        if ($email === '' && !empty($token['access_token'])) {
            $info = $this->client->fetchUserInfo($discovery, $token['access_token']);
            if (!empty($info['email']))   { $email = (string) $info['email']; $claims = $claims + $info; }
            if (!empty($info['name']))    { $name  = (string) $info['name']; }
        }
        if ($email === '') {
            throw new RuntimeException($this->id().': no email claim in ID token or userinfo');
        }
        $email = dol_strtolower($email);

        // 4b. Refuse unverified emails. Identity linking is BY EMAIL — if the
        // IdP itself says it never verified the address, anyone could have
        // registered that address on the IdP and would inherit the Dolibarr
        // account. Entra tenant emails are admin-assigned (no claim emitted);
        // Google/others emit email_verified and are enforced here.
        if (isset($claims['email_verified']) && !$claims['email_verified']) {
            throw new RuntimeException($this->id().': IdP returned email_verified=false; refusing to link');
        }

        // 5. Resolve the Dolibarr user.
        $userId = $this->resolveDolibarrUser($email, $claims);
        if ($userId <= 0) {
            throw new RuntimeException($this->id().': no Dolibarr user matches email '.$email);
        }

        // 6. Persist the binding (first time) and audit.
        $subject = (string) $claims['sub'];
        $issuer  = $this->issuer();
        $amr     = is_array($claims['amr'] ?? null) ? implode(' ', $claims['amr']) : (string) ($claims['amr'] ?? '');
        $acr     = (string) ($claims['acr'] ?? '');
        $this->upsertBinding($userId, $subject, $issuer, $claims);

        // 7. Issue a session token + persist it. The next request will read this
        //    row to identify the SSO user without re-running the IdP flow.
        $sessionToken = self::randomToken(32);
        $expiresAt    = time() + 600;        // 10 minutes is enough to land on /index.php
        $sql = "INSERT INTO ".MAIN_DB_PREFIX."strongauth_sso_session"
             . " (session_token, fk_user, provider, subject, issuer, amr, acr, issued_at, expires_at, entity)"
             . " VALUES ("
             ."'".$db->escape($sessionToken)."',"
             .(int) $userId.","
             ."'".$db->escape($this->id())."',"
             ."'".$db->escape($subject)."',"
             ."'".$db->escape($issuer)."',"
             ."'".$db->escape($amr)."',"
             ."'".$db->escape($acr)."',"
             ."'".StrongAuth_Time::sqlNow()."',"
             ."'".StrongAuth_Time::sqlNow($expiresAt)."',"
             .(int) $this->entity().")";
        if (!$db->query($sql)) {
            // Without this row the pickup on index.php would fail silently.
            throw new RuntimeException($this->id().': the SSO session could not be saved: '.$db->lasterror);
        }

        StrongAuth_Audit::log(
            $db,
            $userId,
            $email,
            StrongAuth_Audit::EVENT_LOGIN_OK,
            $this->id(),
            'amr='.$amr.',acr='.$acr,
            $this->entity()
        );

        return array(
            'fk_user'       => $userId,
            'entity'        => $this->entity(),
            'subject'       => $subject,
            'issuer'        => $issuer,
            'amr'           => $amr,
            'acr'           => $acr,
            'email'         => $email,
            'display_name'  => $name,
            'session_token' => $sessionToken,
            'expires_at'    => $expiresAt,
            'claims'        => $claims,
        );
    }

    /**
     * authenticate() is not used by SSO providers (the IdP performs the actual
     * authentication). We return 'redirect' to signal that the controller
     * should redirect to the IdP. Returning 'redirect' is documented in
     * ProviderInterface.
     */
    public function authenticate(User $user, array $context): bool|string
    {
        return 'redirect';
    }

    // -----------------------------------------------------------------------
    // Hooks for subclasses
    // -----------------------------------------------------------------------

    /**
     * Subclasses may override to enforce provider-specific redirects
     * (Entra: include tenant ID in the issuer).
     *
     * OAuth requires an ABSOLUTE URI — STRONGAUTH_MODULE_URL_ROOT alone is a
     * relative path, so the site origin is prepended from the request.
     */
    protected function redirectUri(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $scheme.'://'.$host.STRONGAUTH_MODULE_URL_ROOT.'/views/sso/callback.php?provider='.$this->id();
    }

    /**
     * Look up a Dolibarr user by email. Override in Provider_GenericOIDC if
     * the IdP uses a different linking claim.
     */
    protected function resolveDolibarrUser(string $email, array $claims): int
    {
        global $db, $mc;

        $entity = $this->entity();

        // Mirror core check_user_password_dolibarr(): in transverse mode the
        // user rows live in entity 1 and the right to enter $entity is a group
        // membership checked by multicompany; otherwise the row must belong to
        // $entity (or be a shared entity-0 superadmin).
        $lookupEntity = $entity;
        if (isModEnabled('multicompany') && getDolGlobalString('MULTICOMPANY_TRANSVERSE_MODE')) {
            $lookupEntity = 1;
        }

        $sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."user"
             . " WHERE email = '".$db->escape($email)."'"
             . " AND entity IN (0, ".(int) $lookupEntity.")"
             . " AND statut = 1"
             // Oldest account first: when two active accounts share the email
             // the long-standing one always wins, never one created later.
             . " ORDER BY entity DESC, rowid ASC"
             . " LIMIT 1";
        $res = $db->query($sql);
        $userId = 0;
        if ($res) {
            $obj = $db->fetch_object($res);
            $db->free($res);
            $userId = $obj ? (int) $obj->rowid : 0;
        }

        if ($userId <= 0 && $this->autoProvisionEnabled()) {
            $userId = $this->autoProvisionUser($email, $claims);
        }
        if ($userId <= 0) {
            return 0;
        }

        // Same entity gate as a password login: the account must be allowed in
        // the entity whose IdP just asserted its identity.
        if (isModEnabled('multicompany') && isset($mc) && is_object($mc) && method_exists($mc, 'checkRight')) {
            if ($mc->checkRight($userId, (string) $entity) < 0) {
                dol_syslog($this->id().': user '.$userId.' is not allowed in entity '.$entity, LOG_NOTICE);
                return 0;
            }
        }
        return $userId;
    }

    /**
     * Auto-provision a Dolibarr user the first time they SSO in. Returns the
     * new user rowid. Off by default; admins must opt in per IdP config.
     */
    protected function autoProvisionUser(string $email, array $claims): int
    {
        global $db;

        $login = preg_replace('/[^a-z0-9._-]/i', '', explode('@', $email)[0]);
        $login = substr($login, 0, 32);
        if ($login === '') {
            $login = 'user';
        }
        // Avoid clashing with existing logins: every login built on the same
        // stem is read at once, the first free suffix is then picked in memory.
        $base  = $login;
        $taken = $this->loginsWithStem($base);
        $n = 0;
        while (isset($taken[$login])) {
            $n++;
            $login = substr($base, 0, 30).$n;
        }
        $placeholder = 'disabled-'.$this->id().'-'.bin2hex(random_bytes(8));
        $now = StrongAuth_Time::sqlNow();
        // Same placement as the lookup above: in transverse mode user rows
        // live in entity 1 — created elsewhere, the next sign-in would not
        // find the account and provision a duplicate.
        $userEntity = $this->entity();
        if (isModEnabled('multicompany') && getDolGlobalString('MULTICOMPANY_TRANSVERSE_MODE')) {
            $userEntity = 1;
        }
        $sql = "INSERT INTO ".MAIN_DB_PREFIX."user"
             . " (login, email, pass_crypted, admin, statut, entity, datec)"
             . " VALUES ("
             ."'".$db->escape($login)."',"
             ."'".$db->escape($email)."',"
             ."'".$db->escape($placeholder)."',"
             ."0,"
             ."1,"
             .(int) $userEntity.","
             ."'".$now."')";
        if (!$db->query($sql)) {
            return 0;
        }
        return (int) $db->last_insert_id(MAIN_DB_PREFIX."user");
    }

    /**
     * Logins equal to $stem, or made of $stem followed by digits (the suffixes
     * autoProvisionUser() adds). One query for the whole set.
     *
     * @param  string $stem  Stem to test
     * @return array<string,true>  Existing logins, keyed by login
     */
    private function loginsWithStem(string $stem): array
    {
        global $db;
        $taken = array();
        $pattern = '/^'.preg_quote($stem, '/').'[0-9]*$/';
        $res = $db->query(
            "SELECT login FROM ".MAIN_DB_PREFIX."user"
            . " WHERE LEFT(login, ".dol_strlen($stem).") = '".$db->escape($stem)."'"
        );
        if ($res) {
            while ($obj = $db->fetch_object($res)) {
                if (preg_match($pattern, (string) $obj->login)) {
                    $taken[(string) $obj->login] = true;
                }
            }
            $db->free($res);
        }
        // A failed query is not an "all clear": the INSERT then has to rely on
        // the unique index of llx_user.login and fails harmlessly.
        return $taken;
    }

    /**
     * Persist (or update) the IdP binding for this user.
     */
    protected function upsertBinding(int $userId, string $subject, string $issuer, array $claims): void
    {
        global $conf, $db;
        $now = StrongAuth_Time::sqlNow();
        $sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."strongauth_idp_binding"
             . " WHERE provider = '".$db->escape($this->id())."'"
             . " AND subject = '".$db->escape($subject)."'"
             . " AND entity = ".(int) $this->entity();
        $res = $db->query($sql);
        if ($res && $db->num_rows($res) > 0) {
            $obj = $db->fetch_object($res);
            $db->free($res);
            $upd = "UPDATE ".MAIN_DB_PREFIX."strongauth_idp_binding SET"
                 . " fk_user = ".(int) $userId.","
                 . " issuer = '".$db->escape($issuer)."',"
                 . " last_used_at = '".$now."',"
                 . " raw_claims = '".$db->escape(json_encode($claims))."'"
                 . " WHERE rowid = ".(int) $obj->rowid;
            $db->query($upd);
            return;
        }
        if ($res) {
            $db->free($res);
        }
        $ins = "INSERT INTO ".MAIN_DB_PREFIX."strongauth_idp_binding"
             . " (fk_user, provider, subject, issuer, bound_at, last_used_at, raw_claims, entity)"
             . " VALUES ("
             .(int) $userId.","
             ."'".$db->escape($this->id())."',"
             ."'".$db->escape($subject)."',"
             ."'".$db->escape($issuer)."',"
             ."'".$now."',"
             ."'".$now."',"
             ."'".$db->escape(json_encode($claims))."',"
             .(int) $this->entity().")";
        $db->query($ins);
    }

    /**
     * Look up + consume (mark used) the challenge row for a given state.
     * The failure modes are told apart so the SSO error page can say WHAT
     * failed, in the UI language:
     *   - unknown state / wrong provider → null (caller throws "invalid")
     *   - already consumed               → RuntimeException (replay: browser
     *                                      refresh or back button)
     *   - older than 10 minutes          → RuntimeException (expired)
     *
     * created_at goes through StrongAuth_Time (UTC): a bare strtotime() would
     * read it in the server's local timezone and skew the TTL by the UTC offset,
     * rejecting fresh sign-ins on non-UTC hosts.
     *
     * @return array{nonce:string, pkce_verifier:string, redirect_after:string, provider:string}|null
     * @throws RuntimeException on replay or expiry
     */
    private function consumeChallenge(string $state): ?array
    {
        global $db, $langs;
        $sql = "SELECT rowid, nonce, pkce_verifier, redirect_after, provider, created_at, consumed_at"
             . " FROM ".MAIN_DB_PREFIX."strongauth_idp_challenge"
             . " WHERE state = '".$db->escape($state)."' LIMIT 1";
        $res = $db->query($sql);
        if (!$res || $db->num_rows($res) === 0) {
            if ($res) {
                $db->free($res);
            }
            return null;
        }
        $row = $db->fetch_array($res);
        $db->free($res);
        if (!empty($row['consumed_at'])) {
            // already used → replay attack (browser refresh / back button)
            throw new RuntimeException($this->id().': '.$langs->trans('StrongAuthSsoStateReplayed'));
        }
        $createdTs = StrongAuth_Time::eventTs((string) $row['created_at']);
        if ($createdTs === false || (time() - $createdTs) > 600) {
            throw new RuntimeException($this->id().': '.$langs->trans('StrongAuthSsoStateExpired'));
        }
        if ($row['provider'] !== $this->id()) {
            return null;        // wrong provider for this state
        }
        // Single-use, atomically: "still unconsumed" is part of the UPDATE, so
        // of two requests racing with the same state exactly one gets a row.
        $upd = $db->query(
            "UPDATE ".MAIN_DB_PREFIX."strongauth_idp_challenge"
            ." SET consumed_at = '".StrongAuth_Time::sqlNow()."'"
            ." WHERE rowid = ".(int) $row['rowid']
            ." AND consumed_at IS NULL"
        );
        $affected = $upd ? (int) $db->affected_rows($upd) : 0;
        if ($upd) {
            $db->free($upd);
        }
        if (!$upd) {
            dol_syslog($this->id().': consumeChallenge failed: '.$db->lasterror, LOG_ERR);
            throw new RuntimeException($this->id().': '.$langs->trans('StrongAuthSsoStateInvalid'));
        }
        if ($affected !== 1) {
            throw new RuntimeException($this->id().': '.$langs->trans('StrongAuthSsoStateReplayed'));
        }
        return array(
            'nonce'          => $row['nonce'],
            'pkce_verifier'  => $row['pkce_verifier'],
            'redirect_after' => $row['redirect_after'],
            'provider'       => $row['provider'],
        );
    }

    /**
     * Cryptographically random token, URL-safe base64.
     */
    public static function randomToken(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }
}
