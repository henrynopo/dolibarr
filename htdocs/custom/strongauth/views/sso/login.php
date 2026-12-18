<?php
/* Copyright (C) 2026 HaoSG Group
 *
 * SSO login controller — entry point.
 *
 * URL: /custom/strongauth/views/sso/login.php?provider=entra&entity=2
 *
 * Steps:
 *   1. Resolve + validate the target entity (multicompany combobox value)
 *   2. Look up the requested provider IN THAT ENTITY (must be configured)
 *   3. Generate state + nonce + PKCE, persist challenge row (entity pinned)
 *   4. Redirect browser to the IdP's authorization endpoint
 *
 * This endpoint is reached from the login page's SSO buttons, i.e. by
 * anonymous visitors — NOLOGIN keeps main.inc.php from bouncing them back
 * to the login form before the IdP redirect can happen. Because the request
 * is anonymous, $conf->entity is the default entity and MUST NOT be used to
 * pick the IdP: the entity comes from the URL and is validated here.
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

// GETPOST() returns the raw value, and its sanitizers skip arrays: a request
// like "?provider[]=entra" would hand back an array to the typed string
// parameter of the registry and raise a TypeError on an anonymous page.
$providerId = GETPOST('provider', 'alphanohtml');
if (!is_string($providerId) || $providerId === '') {
    http_response_code(400);
    exit('Missing provider parameter');
}

// Upgrade path: the challenge row carries the entity across the IdP round
// trip; make sure the column exists before anything is written to it.
StrongAuth_Entity::ensureChallengeEntityColumn();

// Entity chosen in the multicompany combobox (or forced by the login page
// hook). Invalid / inactive entities fall back to the current one, so a
// forged parameter can never select a non-existing company.
$entity = StrongAuth_Entity::resolve((int) GETPOSTINT('entity'));

// Run on the constants of that entity (per-company policy, issuer, ...).
// master.inc.php only switches $conf->entity from the URL when 'loginfunction'
// is present, and never when a stale $_SESSION['dol_entity'] exists.
StrongAuth_Entity::adoptConsts($entity);

$provider = StrongAuth_ProviderRegistry::get($providerId, $entity);
if ($provider === null) {
    http_response_code(404);
    exit('Provider not configured for this company');
}

// Optional login_hint (e.g. the email the user typed on the login page).
$loginHint = GETPOST('login_hint', 'email');
if (!is_string($loginHint)) {
    $loginHint = '';
}

try {
    $url = $provider->beginAuthorization(null, array(
        'login_hint'    => $loginHint,
        'redirect_after'=> DOL_URL_ROOT.'/',
    ));
    // The callback accepts this state from THIS browser only (login CSRF).
    StrongAuth_BrowserBinding::remember($provider->lastState());
    header('Location: '.$url);
    exit;
} catch (Throwable $e) {
    dol_syslog('sso/login.php: '.$e->getMessage(), LOG_ERR);
    http_response_code(500);
    exit('SSO initiation failed. Please contact your administrator.');
}
