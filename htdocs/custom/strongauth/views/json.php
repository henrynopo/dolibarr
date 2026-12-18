<?php
/* Copyright (C) 2026 HaoSG Group
 *
 * WebAuthn JSON endpoint — used by the browser via fetch() to drive the
 * registration and authentication ceremonies.
 *
 * POST /custom/strongauth/views/json.php
 *   body: { "action": "register_begin",   "factor": "webauthn" }
 *       | { "action": "register_finish",  "factor": "webauthn", "attestation": { ... } }
 *       | { "action": "assert_begin",     "factor": "webauthn" }
 *       | { "action": "assert_finish",    "factor": "webauthn", "assertion": { ... } }
 *
 * This page must be reachable BOTH pre-login (assert_* runs while the user is
 * in the 2FA-pending state) and post-login (register_* runs from the user
 * card). Dolibarr's main.inc.php would bounce anonymous requests to the login
 * form, so we define NOLOGIN and manually resume the user from the session
 * when one exists (mirroring main.inc.php's own session-resume logic).
 */

if (!defined('NOLOGIN')) {
    define('NOLOGIN', '1');
}
if (!defined('NOCSRFCHECK')) {
    define('NOCSRFCHECK', '1');   // JSON fetch() posts cannot carry Dolibarr's form token
}

require_once __DIR__.'/../../../main.inc.php';
require_once __DIR__.'/../lib/strongauth.lib.php';

// Self-diagnosing fatals: some hosts swallow PHP errors, leaving the browser
// with an empty body ("Unexpected end of JSON input"). Tell the page that the
// server died; the detail goes to the PHP error log only — this endpoint is
// reachable pre-login.
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
        error_log('strongauth json.php fatal: '.$e['message'].' @ '.$e['file'].':'.$e['line']);
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json');
        }
        echo json_encode(array(
            'ok' => false,
            'error' => 'Internal server error (see the PHP error log)',
        ));
    }
});

// Manual session resume: with NOLOGIN, main.inc.php skips authentication
// entirely, so $user is a bare object. If a Dolibarr session exists, load it.
$sessionUser = null;
if (!empty($_SESSION['dol_login'])) {
    $sessionUser = new User($db);
    if ($sessionUser->fetch(0, $_SESSION['dol_login'], '', 1, -1) <= 0
        || $sessionUser->status != $sessionUser::STATUS_ENABLED) {
        $sessionUser = null;
    }
}

$langs->load('strongauth@strongauth');

header('Content-Type: application/json');

// The session cookie is SameSite=Lax, so a cross-site form post arrives
// without a session and is refused below. This header check closes the door
// on browsers/configs where that does not hold: a same-origin fetch() is
// never reported as "cross-site".
if (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE'] === 'cross-site') {
    http_response_code(403);
    echo json_encode(array('error' => 'cross-site request refused'));
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = is_string($rawBody) ? json_decode($rawBody, true) : null;
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(array('error' => 'malformed JSON body'));
    exit;
}

// Plain strings only: anything else (an array, a number) is not a known
// action/factor and must not end up in the output as a PHP warning either.
$action = isset($payload['action']) && is_string($payload['action']) ? $payload['action'] : '';
$factor = isset($payload['factor']) && is_string($payload['factor']) ? $payload['factor'] : '';

if ($factor !== 'webauthn') {
    http_response_code(400);
    echo json_encode(array('error' => 'unsupported factor'));
    exit;
}

/** Effective actor id: logged-in user for registration, pending-2FA user for assertion. */
$actorId = 0;
if (in_array($action, array('register_begin', 'register_finish'), true)) {
    $actorId = ($sessionUser !== null) ? (int) $sessionUser->id : 0;
    if ($actorId <= 0) {
        http_response_code(401);
        echo json_encode(array('error' => 'authentication required'));
        exit;
    }
    // Passkey registration is for internal-domain users only and only when the
    // admin master switch is on. webauthn_enroll.php enforces this for the UI;
    // repeat it here so a direct fetch() cannot bypass the policy.
    if (empty($conf->global->STRONGAUTH_ALLOW_WEBAUTHN)) {
        http_response_code(403);
        echo json_encode(array('error' => 'passkey disabled'));
        exit;
    }
    $orch = new StrongAuth_Orchestrator($db);
    if (!$orch->isInternalDomain((string) ($sessionUser->email ?? ''))) {
        StrongAuth_Audit::log($db, $actorId, $sessionUser->login,
            StrongAuth_Audit::EVENT_LOGIN_FAIL_2FA, 'webauthn',
            'external user attempted passkey registration');
        http_response_code(403);
        echo json_encode(array('error' => 'passkey not available for this account'));
        exit;
    }
} else {
    $actorId = isset($_SESSION['strongauth_pending_2fa_userid'])
        ? (int) $_SESSION['strongauth_pending_2fa_userid']
        : 0;
    if ($actorId <= 0) {
        http_response_code(400);
        echo json_encode(array('error' => 'no pending 2FA session'));
        exit;
    }
    // This fetch carries no entity parameter, so it runs on the default
    // company's constants. Switch to the company the login was started in:
    // passkey rows and settings are per entity.
    StrongAuth_Entity::adoptConsts(StrongAuth_Entity::loginPageEntity());
    // Only users whose resolved auth path offers webauthn may start an
    // assertion (external users must never authenticate with a Passkey).
    $pendingFactors = $_SESSION['strongauth_pending_path']['available_factors'] ?? array();
    if (!in_array('webauthn', $pendingFactors, true)) {
        http_response_code(403);
        echo json_encode(array('error' => 'passkey not available for this account'));
        exit;
    }
}

$factorObj = new Factor_WebAuthn();

try {
    switch ($action) {
        case 'register_begin':
            $resp = $factorObj->beginRegistration(
                $actorId,
                $sessionUser->login ?? 'user',
                $sessionUser->getFullName($langs) ?: ($sessionUser->login ?? 'User')
            );
            echo json_encode(array('ok' => true, 'options' => $resp));
            exit;

        case 'register_finish':
            $attestation = isset($payload['attestation']) ? json_encode($payload['attestation'], JSON_UNESCAPED_SLASHES) : '';
            if ($attestation === '') {
                http_response_code(400);
                echo json_encode(array('error' => 'missing attestation'));
                exit;
            }
            $resp = $factorObj->finishRegistration($actorId, $attestation);
            echo json_encode(array('ok' => true, 'credential' => $resp));
            exit;

        case 'assert_begin':
            // Lockout applies to the WebAuthn assertion path as well — refuse
            // to even hand out a challenge for a locked account.
            if (StrongAuth_Lockout::isLocked($db, $actorId)) {
                StrongAuth_Audit::log($db, $actorId, null,
                    StrongAuth_Audit::EVENT_LOGIN_LOCKED, 'webauthn');
                http_response_code(429);
                echo json_encode(array('error' => 'account locked'));
                exit;
            }
            $resp = $factorObj->beginAssertion($actorId);
            echo json_encode(array('ok' => true, 'options' => $resp));
            exit;
            // NOTE: there is deliberately NO assert_finish here. The browser
            // puts the assertion JSON into the login form's hidden
            // strongauth_webauthn input; afterLogin -> Factor_WebAuthn::verify()
            // consumes the challenge and verifies the signature in one place.
            // Verifying here instead would burn the challenge and make the
            // subsequent form submit always fail.

        default:
            http_response_code(400);
            echo json_encode(array('error' => 'unknown action'));
            exit;
    }
} catch (Throwable $e) {
    dol_syslog('json.php: '.get_class($e).': '.$e->getMessage(), LOG_WARNING);
    http_response_code(400);
    // This endpoint is reachable pre-login: the exception detail (SQL, paths)
    // goes to an authenticated user only, anonymous callers get the class name.
    echo json_encode(array(
        'error' => $sessionUser !== null ? get_class($e).': '.$e->getMessage() : 'request failed ('.get_class($e).')',
    ));
    exit;
}
