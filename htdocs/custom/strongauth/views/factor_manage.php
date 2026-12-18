<?php
/* Copyright (C) 2026 HaoSG Group
 *
 * User-managed authentication settings.
 *
 * Shows:
 *   - TOTP enrollment status (with re-enroll / disable buttons)
 *   - Backup codes remaining (with regenerate button)
 *   - Passkey enrollment (if admin enabled + user is internal)
 *
 * Actions:
 *   - op=re_enroll_totp : clear current TOTP, redirect to factor_enroll.php
 *   - op=disable_totp   : require password re-entry, then disable
 *   - op=regen_backup   : require password re-entry, regenerate backup codes
 *
 * Permission: user can manage their own; admin with right 'strongauth->reset'
 * can manage anyone.
 */

$res = 0;
if (!$res && file_exists('../main.inc.php'))     $res = @include('../main.inc.php');
if (!$res && file_exists('../../main.inc.php'))  $res = @include('../../main.inc.php');
if (!$res && file_exists('../../../main.inc.php')) $res = @include('../../../main.inc.php');
if (!$res) die('Include of main fails');

require_once __DIR__.'/../lib/strongauth.lib.php';

$langs->load('strongauth@strongauth');
$langs->load('errors');

$id = (int) GETPOST('id', 'int');

// Operations change the authentication settings of a user, so they are POST only
// and must carry the session token. The frame-level check is not enough here:
// it never looks at GET requests carrying our "op" parameter (a GET link must not
// be able to delete a passkey), and on a bad token it only empties $_POST.
// Password is read with the same unfiltered check the Dolibarr login uses.
$op = ($_SERVER['REQUEST_METHOD'] === 'POST') ? GETPOST('op', 'aZ09', 2) : '';
if (!is_string($op)) {
    // "op[]=x": GETPOST() returns the raw array (its sanitizers skip arrays).
    $op = '';
}
$pw = GETPOST('confirm_password', 'password', 2);
if (!is_string($pw)) {
    $pw = '';
}
if ($op !== '' && (!isset($_SESSION['token']) || GETPOST('token', 'alpha') !== $_SESSION['token'])) {
    accessforbidden('CSRF check failed');
}

if (empty($user->id)) {
    header('Location: '.DOL_URL_ROOT.'/index.php');
    exit;
}

// Whose card is being managed?
$targetId = $id ?: (int) $user->id;
// A user can always manage their own 2FA settings; admin needs the strongauth->reset
// right to manage anyone else's. Dolibarr does not have a canonical self-rights
// check for this — fall back to requiring a logged-in user.
$canManage = ($user->id == $targetId)
          || ($user->id != $targetId && !empty($user->rights->strongauth->reset));
if (!$canManage) {
    accessforbidden();
}

// Load target user (only fields we need).
$target = new User($db);
if ($target->fetch($targetId) <= 0) {
    accessforbidden('Invalid target user');
}
// Cross-entity guard: the target must be VISIBLE from the current entity.
// Dolibarr semantics: entity=0 users (super-admins, shared accounts) are
// visible from every entity — only a user pinned to a DIFFERENT entity
// (>0, != current) is out of scope.
if ($targetId !== (int) $user->id
    && (int) $target->entity !== 0
    && (int) $target->entity !== (int) $conf->entity) {
    accessforbidden('Cross-entity access denied');
}
if ($targetId !== $user->id) {
    // Admin must enter their own password to act on another user.
    $requireAdminPassword = true;
} else {
    $requireAdminPassword = false;
}

$orchestrator = new StrongAuth_Orchestrator($db);
$isInternal = $orchestrator->isInternalDomain($target->email ?? '');
$hasTotp    = $orchestrator->hasTotp($targetId);
$hasPasskey = $orchestrator->hasPasskey($targetId);
$allowPass  = !empty($conf->global->STRONGAUTH_ALLOW_WEBAUTHN) && $isInternal;
$unused     = (new Factor_BackupCode())->countUnused($targetId);

// ============== Operations ==============
if ($op) {
    // Sensitive ops require the actor's password (defense-in-depth: prevents
    // CSRF-driven disable/regenerate even if the session is hijacked).
    $needsPassword = in_array($op, array('disable_totp', 're_enroll_totp', 'regen_backup'), true)
                     && ($requireAdminPassword || $targetId === (int) $user->id);
    if ($needsPassword) {
        // Same check as the Dolibarr login itself (check_user_password_dolibarr):
        // the stored hash may be bcrypt or a legacy md5 / sha1md5, and
        // User::fetch() exposes it as pass_indatabase_crypted — the property
        // pass_crypted stays empty for a user loaded from the database.
        // An account without a local password hash (SSO-only) can never match.
        $actorHash = (string) ($user->pass_indatabase_crypted ?? '');
        if ($pw === '' || $actorHash === '' || !function_exists('dol_verifyHash') || !dol_verifyHash($pw, $actorHash, '0')) {
            // Every wrong confirmation of the same session waits longer: a
            // hijacked session must not turn this form into a password oracle.
            $misses = min(6, (int) ($_SESSION['strongauth_confirm_misses'] ?? 0) + 1);
            $_SESSION['strongauth_confirm_misses'] = $misses;
            sleep(min(5, $misses));
            dol_syslog('factor_manage: wrong password confirmation by user '.$user->id.' for op '.$op.' on user '.$targetId, LOG_NOTICE);
            setEventMessage($langs->trans('StrongAuthPasswordRequired'), 'errors');
            header('Location: ?id='.$targetId);
            exit;
        }
        unset($_SESSION['strongauth_confirm_misses']);
    }

    if ($op === 'disable_totp') {
        if (!(new Factor_TOTP())->disable($targetId, (int) $user->id)) {
            dol_syslog('factor_manage: TOTP of user '.$targetId.' was not disabled', LOG_ERR);
            setEventMessage($langs->trans('StrongAuthEnrollSaveFailed'), 'errors');
        } else {
            // The factor that trusted devices were trusted with is gone: the
            // next sign-in from such a device must not skip the enrollment.
            StrongAuth_DeviceTrust::revokeAllForUser((int) $targetId);
            setEventMessage($langs->trans('StrongAuthTotpDisabled'));
        }
        header('Location: ?id='.$targetId);
        exit;
    }

    if ($op === 're_enroll_totp') {
        // The current factor stays in place until the wizard has saved the new
        // one (Factor_TOTP::enroll() replaces it): a wizard abandoned half-way
        // must not leave the account without a second factor.
        unset($_SESSION['strongauth_enroll_secret'], $_SESSION['strongauth_enroll_backupcodes']);
        header('Location: '.STRONGAUTH_MODULE_URL_ROOT.'/views/factor_enroll.php?step=1'
             .'&for_user='.$targetId);
        exit;
    }

    if ($op === 'del_passkey') {
        $rowid = (int) GETPOST('rowid', 'int', 2);
        if ($rowid <= 0 || !(new StrongAuth_WebauthnRepo())->deleteCredential((int) $targetId, $rowid)) {
            dol_syslog('factor_manage: passkey '.$rowid.' of user '.$targetId.' was not deleted', LOG_ERR);
            setEventMessage($langs->trans('StrongAuthEnrollSaveFailed'), 'errors');
        } else {
            setEventMessage($langs->trans('StrongAuthPasskeyDeleted'));
        }
        header('Location: ?id='.$targetId);
        exit;
    }

    if ($op === 'regen_backup') {
        // generate() throws when the new set was not written completely. The
        // previous codes are then still the valid ones and must not be replaced
        // on screen by codes that were never stored.
        try {
            $codes = (new Factor_BackupCode())->generate($targetId);
        } catch (Throwable $e) {
            dol_syslog('factor_manage: backup codes of user '.$targetId.' were not regenerated: '.$e->getMessage(), LOG_ERR);
            setEventMessage($langs->trans('StrongAuthEnrollSaveFailed'), 'errors');
            header('Location: ?id='.$targetId);
            exit;
        }
        $_SESSION['strongauth_regen_backupcodes'] = $codes;
        $_SESSION['strongauth_regen_backupcodes_for'] = $targetId;
        header('Location: ?id='.$targetId.'&showregen=1');
        exit;
    }
}

$title = $langs->trans('StrongAuthManageTitle', dol_escape_htmltag($target->getFullName($langs)));
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-user page-strongauth');

$linkback = '<a href="'.DOL_URL_ROOT.'/user/card.php?id='.(int) $targetId.'">'.$langs->trans("StrongAuthBackToUserCard").'</a>';
print load_fiche_titre($title, $linkback, 'user');

// One-time display of regenerated backup codes.
if (!empty($_SESSION['strongauth_regen_backupcodes'])
    && ($_SESSION['strongauth_regen_backupcodes_for'] ?? null) == $targetId) {
    print '<div class="warning" style="margin:1em 0;padding:12px;background:#fffbe6;border:1px solid #f5c66b;">';
    print '<p><b>'.$langs->trans('StrongAuthNewBackupCodes').'</b> &mdash; '
        .$langs->trans('StrongAuthShownOnce').'</p>';
    print '<div style="display:grid;grid-template-columns:repeat(2,1fr);gap:8px;'
        .'padding:12px;background:#f8f8f8;border:1px dashed #999;font-family:monospace;">';
    foreach ($_SESSION['strongauth_regen_backupcodes'] as $c) {
        print '<div>'.dol_escape_htmltag((string) $c).'</div>';
    }
    print '</div></div>';
    unset($_SESSION['strongauth_regen_backupcodes']);
    unset($_SESSION['strongauth_regen_backupcodes_for']);
}

print '<table class="centpercent">';

// ----- TOTP -----
print '<tr class="liste_titre"><th colspan="2">'.$langs->trans('StrongAuthFactorTOTP').'</th></tr>';
print '<tr><td>'.$langs->trans('StrongAuthStatus').'</td><td>'
    .($hasTotp
        ? '<span class="fas fa-check-circle" style="color:green;"></span> '.$langs->trans('StrongAuthEnrolled')
        : '<span class="fas fa-times-circle" style="color:#999;"></span> '.$langs->trans('StrongAuthNotEnrolled'))
    .'</td></tr>';

print '<tr><td>'.$langs->trans('StrongAuthActions').'</td><td>';
if ($hasTotp) {
    // Re-enroll / disable buttons (token as hidden POST field, never in the URL).
    $t = newToken();
    $actionUrl = '?id='.$targetId;
    print '<form method="POST" style="display:inline" action="'.$actionUrl.'">'
        .'<input type="hidden" name="token" value="'.$t.'">'
        .'<input type="hidden" name="op" value="re_enroll_totp">'
        .'<input type="password" name="confirm_password" placeholder="'.$langs->trans('StrongAuthConfirmYourPassword').'" required>'
        .' <input type="submit" class="button" value="'.$langs->trans('StrongAuthReEnroll').'"></form> ';
    print '<form method="POST" style="display:inline" action="'.$actionUrl.'"'
        .' onsubmit="return confirm(\''.dol_escape_js($langs->trans('StrongAuthDisableConfirm')).'\');">'
        .'<input type="hidden" name="token" value="'.$t.'">'
        .'<input type="hidden" name="op" value="disable_totp">'
        .'<input type="password" name="confirm_password" placeholder="'.$langs->trans('StrongAuthConfirmYourPassword').'" required>'
        .' <input type="submit" class="button" value="'.$langs->trans('StrongAuthDisable').'"></form>';
} else {
    // External user: force enroll. Internal user: not applicable.
    // for_user keeps the wizard on the page's user when an administrator
    // opened it: without it the wizard would enroll the administrator.
    if (!$isInternal) {
        print '<a class="button" href="'.STRONGAUTH_MODULE_URL_ROOT.'/views/factor_enroll.php?step=1&for_user='.(int) $targetId.'">'
            .$langs->trans('StrongAuthEnroll').'</a>';
    } else {
        print '<span class="opacitymedium">'
            .$langs->trans('StrongAuthUseEntraIdInstead').'</span>';
    }
}
print '</td></tr>';

// ----- Backup codes -----
print '<tr class="liste_titre"><th colspan="2">'.$langs->trans('StrongAuthFactorBackupCode').'</th></tr>';
print '<tr><td>'.$langs->trans('StrongAuthUnused').'</td><td>'.$unused.'</td></tr>';
if ($hasTotp) {
    print '<tr><td>'.$langs->trans('StrongAuthActions').'</td><td>';
    $t = newToken();
    print '<form method="POST" style="display:inline" action="?id='.$targetId.'"'
        .' onsubmit="return confirm(\''.dol_escape_js($langs->trans('StrongAuthRegenConfirm')).'\');">'
        .'<input type="hidden" name="token" value="'.$t.'">'
        .'<input type="hidden" name="op" value="regen_backup">'
        .'<input type="password" name="confirm_password" placeholder="'.$langs->trans('StrongAuthConfirmYourPassword').'" required>'
        .' <input type="submit" class="button" value="'.$langs->trans('StrongAuthRegenerate').'"></form>';
    print '</td></tr>';
}

// ----- Passkey -----
print '<tr class="liste_titre"><th colspan="2">'.$langs->trans('StrongAuthFactorPasskey').'</th></tr>';
print '<tr><td>'.$langs->trans('StrongAuthStatus').'</td><td>';
if (!$allowPass) {
    print '<span class="opacitymedium">'.$langs->trans('StrongAuthPasskeyNotAvailable').'</span>';
} elseif ($hasPasskey) {
    print '<span class="fas fa-check-circle" style="color:green;"></span> '.$langs->trans('StrongAuthEnrolled');
} else {
    print '<span class="opacitymedium">'.$langs->trans('StrongAuthNotEnrolled').'</span>';
}
print '</td></tr>';
// webauthn_enroll.php registers a passkey for the SESSION user (the browser
// holding it must be theirs), so the button is only offered on one's own page.
if ($allowPass && $targetId === (int) $user->id) {
    $passkeyUrl = STRONGAUTH_MODULE_URL_ROOT.'/views/webauthn_enroll.php';
    print '<tr><td>'.$langs->trans('StrongAuthActions').'</td><td>'
        .'<a class="button" href="'.dol_escape_htmltag($passkeyUrl).'">'
        .$langs->trans('StrongAuthEnrollPasskeyButton').'</a></td></tr>';
}

// Registered credentials with per-item delete — listed whenever rows exist,
// even with enrollment disabled (STRONGAUTH_ALLOW_WEBAUTHN off), so turning
// the feature off never hides already-enrolled credentials from cleanup.
// A browser that already holds a passkey is excluded from re-registration
// until its row is removed here.
$creds = (new StrongAuth_WebauthnRepo())->rowsForUser((int) $targetId);
if (!empty($creds)) {
    print '<tr><td>'.$langs->trans('StrongAuthPasskeyDevices').'</td><td>';
    print '<table class="noborder">';
    print '<tr class="liste_titre"><td>'.$langs->trans('Name').'</td><td>'.$langs->trans('DateCreation').'</td><td>'.$langs->trans('StrongAuthLastUsed').'</td><td></td></tr>';
    // The columns are stored in UTC: show them in the user's timezone.
    $formatDate = static function ($value): string {
        $text = ($value === null || $value === '') ? '' : trim((string) $value);
        $ts = ($text === '') ? false : StrongAuth_Time::eventTs($text);
        return $ts === false ? '&mdash;' : dol_escape_htmltag(dol_print_date($ts, 'dayhour', 'tzuser'));
    };
    foreach ($creds as $c) {
        print '<tr class="oddeven">';
        print '<td>'.dol_escape_htmltag($c->name ?: substr($c->credential_id, 0, 12).'…').'</td>';
        print '<td>'.$formatDate($c->created_at).'</td>';
        print '<td>'.$formatDate($c->last_used_at).'</td>';
        print '<td><form method="POST" action="?id='.(int) $targetId.'" style="display:inline">'
            .'<input type="hidden" name="token" value="'.newToken().'">'
            .'<input type="hidden" name="op" value="del_passkey">'
            .'<input type="hidden" name="rowid" value="'.(int) $c->rowid.'">'
            .'<button type="submit" class="button" onclick="return confirm(\''.dol_escape_js($langs->trans('StrongAuthPasskeyDeleteConfirm')).'\');">'
            .$langs->trans('Delete').'</button></form></td>';
        print '</tr>';
    }
    print '</table>';
    print '</td></tr>';
}

// ----- SSO bindings -----
print '<tr class="liste_titre"><th colspan="2">'.$langs->trans('StrongAuthIdpLinkTitle').'</th></tr>';
$idpUrl = STRONGAUTH_MODULE_URL_ROOT.'/views/idp_link.php';
print '<tr><td>'.$langs->trans('StrongAuthActions').'</td><td>'
    .'<a class="button" href="'.dol_escape_htmltag($idpUrl).'">'
    .$langs->trans('StrongAuthIdpLinkTitle').'</a></td></tr>';

print '</table>';

llxFooter();
$db->close();
