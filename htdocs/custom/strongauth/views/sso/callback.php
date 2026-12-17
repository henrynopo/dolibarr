<?php
/* Copyright (C) 2026 HaoSG Group
 *
 * SSO callback controller — IdP redirect target.
 *
 * URL: /custom/strongauth/views/sso/callback.php?provider=entra&state=...&code=...
 *
 * Steps:
 *   1. Read the challenge row for the returned state → the entity the flow
 *      started in (the IdP hands back nothing but state + code)
 *   2. Build the provider of THAT entity, exchange code for tokens
 *   3. Verify ID token (signature, iss, aud, nonce)
 *   4. Resolve Dolibarr user by email, upsert binding
 *   5. Issue the one-time SSO session token (cookie + DB row)
 *   6. Redirect to index.php with actionlogin=login, username AND entity —
 *      Dolibarr's own authentication pipeline then validates the cookie via
 *      core/login/functions_strongauth_sso.php (module_parts['login']) and
 *      establishes the session natively, afterLogin included.
 *
 * The IdP redirects here with NO Dolibarr session, hence NOLOGIN. The
 * redirect_uri registered in the M365 applications is unchanged: the entity
 * travels in the challenge row, not in the URL.
 */

if (!defined('NOLOGIN')) {
    define('NOLOGIN', '1');
}
if (!defined('NOCSRFCHECK')) {
    define('NOCSRFCHECK', '1');
}

// Locate main.inc.php by probing upward (views/sso/ is 4 levels below htdocs root).
$res = 0;
if (!$res && file_exists(__DIR__.'/../../../main.inc.php'))    $res = @include(__DIR__.'/../../../main.inc.php');
if (!$res && file_exists(__DIR__.'/../../../../main.inc.php')) $res = @include(__DIR__.'/../../../../main.inc.php');
if (!$res) die('Include of main fails');
require_once __DIR__.'/../../lib/strongauth.lib.php';

global $langs;
$langs->load('strongauth@strongauth');

$providerId = GETPOST('provider', 'alphanohtml');
if ($providerId === '') {
    http_response_code(400);
    exit('Missing provider parameter');
}

$state = GETPOST('state', 'alphanohtml');
$code  = GETPOST('code',  'alphanohtml');

// Upgrade path: rows written before the multicompany fix have no entity
// column (the provider then falls back to $conf->entity for them).
StrongAuth_Entity::ensureChallengeEntityColumn();

// The entity is read from the challenge row — NOT from $conf->entity, which
// is the default entity on this anonymous request. Replay / TTL / provider
// checks stay in the provider's consumeChallenge().
$challenge = StrongAuth_ProviderRegistry::lookupChallenge($state);
if ($challenge === null) {
    http_response_code(401);
    exit('Invalid or expired state');
}
$entity = $challenge['entity'];
if (!StrongAuth_Entity::isActiveEntity($entity)) {
    http_response_code(401);
    exit('The company this sign-in was started for is no longer active');
}

// Run on the constants of that entity. This URL is the redirect_uri registered
// in the IdP application, so it cannot carry entity/loginfunction and
// master.inc.php always loaded the default entity's constants here.
StrongAuth_Entity::adoptConsts($entity);

$provider = StrongAuth_ProviderRegistry::get($providerId, $entity);
if ($provider === null) {
    http_response_code(404);
    exit('Provider not configured for this company');
}

try {
    $result = $provider->handleCallback(array(
        'state' => $state,
        'code'  => $code,
    ));

    // Fetch the login so the redirect can prefill index.php's login loop.
    $ssoUser = new User($db);
    if ($ssoUser->fetch((int) $result['fk_user']) <= 0) {
        throw new RuntimeException('SSO user no longer exists');
    }

    // One-time SSO cookie. functions_strongauth_sso() validates the DB row,
    // consumes it, and deletes this cookie during the login pass.
    $cookieName  = 'strongauth_sso';
    $cookieValue = $result['session_token'].':'.(int) $result['fk_user'];
    setcookie(
        $cookieName,
        $cookieValue,
        array(
            'expires'  => $result['expires_at'],
            'path'     => '/',
            'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        )
    );

    // actionlogin=login + username make main.inc.php enter its login loop
    // without a form POST; the authmode chain (must include strongauth_sso,
    // see admin/setup.php warning) picks up the cookie and logs the user in.
    // entity + loginfunction make master.inc.php load the constants of the
    // right company and main.inc.php test the SSO session against it — without
    // them the login would silently land in the default entity.
    // The token is required when CSRFCHECK_WITH_TOKEN is defined in conf.php —
    // the callback shares the session with the login page, so newToken() here
    // validates on arrival.
    $loginUrl = DOL_URL_ROOT.'/index.php?actionlogin=login'
        .'&username='.urlencode($ssoUser->login)
        .'&token='.newToken();
    header('Location: '.StrongAuth_Entity::url($loginUrl, $entity));
    exit;
} catch (Throwable $e) {
    dol_syslog('sso/callback.php: '.$e->getMessage(), LOG_ERR);
    dol_syslog('sso/callback.php trace: '.str_replace("\n", ' | ', $e->getTraceAsString()), LOG_ERR);
    $langs->load('errors');
    http_response_code(401);
    // The page is reachable without a session: show which company's app was
    // used and what the IdP answered, but never the stack trace (server paths
    // and internal structure stay in the Dolibarr log).
    $entityLabel = StrongAuth_Entity::label($entity);
    ?>
    <!doctype html>
    <html><head><title>SSO login failed</title></head><body>
    <h1><?php echo htmlspecialchars($langs->trans('StrongAuthSsoFailedTitle', $provider->label())); ?></h1>
    <p><?php echo htmlspecialchars($langs->trans('StrongAuthSsoFailedBody')); ?></p>
    <p style="color:#666;font-size:small"><?php echo htmlspecialchars($langs->trans('StrongAuthSsoErrorCompany', $entityLabel !== '' ? $entityLabel : '#'.(int) $entity, (int) $entity)); ?></p>
    <p style="color:#666;font-size:small"><?php echo htmlspecialchars($langs->trans('StrongAuthSsoErrorClientId', $provider->clientId())); ?></p>
    <p style="color:#666;font-size:small"><?php echo htmlspecialchars($e->getMessage()); ?></p>
    <p><a href="<?php echo htmlspecialchars(StrongAuth_Entity::url(DOL_URL_ROOT.'/index.php', $entity)); ?>"><?php echo htmlspecialchars($langs->trans('StrongAuthBackToLogin')); ?></a></p>
    </body></html>
    <?php
    exit;
}
