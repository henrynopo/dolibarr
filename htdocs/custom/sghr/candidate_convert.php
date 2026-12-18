<?php
/**
 * Copyright (C) 2026 HaoSG Group
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * Candidate -> SG HR employee conversion (sghr phase 4, inspired by
 * recrutement's Candidate/fiche_employe.php). recrutement exposes no
 * standard hook on its candidacy card, so this standalone page drives the
 * flow from the sghr side: pick a candidate, review the prefilled
 * employee form, create the Dolibarr user (or reuse one with the same
 * email) plus the SghrEmployee profile, then land on the employee card.
 */

if (!defined('NOLOGIN')) {
	$res = 0;
	if (!$res && file_exists(__DIR__.'/../../main.inc.php')) $res = @include __DIR__.'/../../main.inc.php';
	if (!$res && file_exists(__DIR__.'/../../../main.inc.php')) $res = @include __DIR__.'/../../../main.inc.php';
	if (!$res) die('Include of main fails');
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/user.class.php';
dol_include_once('/sghr/class/employee.class.php');
// verifyToken() is a module helper (sghr.lib.php); main.inc.php does not load the module library.
dol_include_once('/sghr/lib/sghr.lib.php');

// 'errors': core keys used below (InvalidToken, ErrorRecordNotFound, ErrorBadEMail, ErrorFieldRequired, NotEnoughPermissions)
$langs->loadLangs(array('sghr@sghr', 'users', 'errors'));

if (!isModEnabled('sghr')) accessforbidden();
// Internal users only: conversion works on internal staff records.
if (empty($user->id) || $user->socid > 0) accessforbidden();
// HR full-edit right required: conversion creates an employee record (and possibly a Dolibarr user).
// The page also lists recruitment candidates (names + e-mails), so the recruitment read right is
// needed as well. Neither right is granted to ordinary users by default.
if (!$user->admin && (!$user->hasRight('sghr', 'employee', 'write') || !$user->hasRight('sghr', 'rec', 'read'))) {
	accessforbidden();
}
// Creating a brand-new Dolibarr user additionally needs the core "write users" right (same rule as
// employee_card.php). Without it only an EXISTING user with the candidate's e-mail can be reused.
$canCreateUser = $user->admin || $user->hasRight('user', 'user', 'write');

$action  = GETPOST('action', 'aZ09');
$fromCand = GETPOSTINT('from_candidate');
// 'reuse': HR explicitly confirmed attaching the profile to the existing account matching the candidate
$confirm = GETPOST('confirm', 'aZ09');
// Account shown by the confirmation step: the confirmation only validates for this exact account
$reuseUser = GETPOSTINT('reuse_user');

// Error texts of an object, escaped for setEventMessages() (raw database errors included), never empty
$sghrErrorTexts = function ($object) use ($langs) {
	$texts = array();
	if (!empty($object->error) && is_scalar($object->error)) {
		$texts[] = dol_escape_htmltag((string) $object->error);
	}
	if (!empty($object->errors) && is_array($object->errors)) {
		foreach ($object->errors as $errLine) {
			if (is_scalar($errLine) && (string) $errLine !== '') {
				$texts[] = dol_escape_htmltag((string) $errLine);
			}
		}
	}
	if (empty($texts)) {
		$texts[] = $langs->trans('Error');
	}
	return $texts;
};

/**
 * Does the recruitment candidate table carry an entity column? (one probe per request, cached)
 * No CREATE TABLE of llx_Candidate is shipped with the module (sql/ and recruitment/sql/): the schema is
 * read at runtime and never changed here.
 *
 * @return bool
 */
function sghrCandidateTableHasEntity($db)
{
	static $cache = null;
	if ($cache === null) {
		$cache = false;
		$resql = $db->query("SHOW COLUMNS FROM ".MAIN_DB_PREFIX."Candidate LIKE 'entity'");
		if ($resql) {
			$cache = ($db->num_rows($resql) > 0);
			$db->free($resql);
		}
	}
	return $cache;
}

/**
 * SQL predicate restricting the candidate table to the current entity: applied only when the column
 * exists (the recruitment module itself always filters its candidates by entity).
 *
 * @return string  " AND entity = <current entity>" or ''
 */
function sghrCandidateEntityPredicate($db)
{
	global $conf;
	return sghrCandidateTableHasEntity($db) ? " AND entity = ".(int) $conf->entity : '';
}

/**
 * Fetch one candidate row (rowid/nom/prenom/email/tel) of the current entity. Returns object|null.
 */
function sghrFetchCandidate($db, $id)
{
	$sql = "SELECT rowid, nom, prenom, email, tel FROM ".MAIN_DB_PREFIX."Candidate";
	$sql .= " WHERE rowid = ".((int) $id).sghrCandidateEntityPredicate($db);
	$resql = $db->query($sql);
	if ($resql && $db->num_rows($resql) > 0) {
		$obj = $db->fetch_object($resql);
		$db->free($resql);
		return $obj;
	}
	if ($resql) $db->free($resql);
	return null;
}

/**
 * Existing user account matching the candidate's e-mail inside the entity space (getEntity('user')).
 * The current entity's own account wins over a shared one.
 *
 * @return object|null  {rowid, lastname, firstname, login, admin} or null
 */
function sghrFindExistingUser($db, $email)
{
	if ($email === '') return null;
	$sql = "SELECT rowid, lastname, firstname, login, admin, entity FROM ".MAIN_DB_PREFIX."user";
	$sql .= " WHERE email = '".$db->escape($email)."' AND entity IN (".getEntity('user').")";
	$sql .= " ORDER BY entity DESC, rowid ASC LIMIT 1";
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog('sgpayroll candidate_convert: existing user lookup failed '.$db->lasterror(), LOG_ERR);
		return null;
	}
	$obj = ($db->num_rows($resql) > 0) ? $db->fetch_object($resql) : null;
	$db->free($resql);
	return $obj;
}

// ── CONVERT ────────────────────────────────────────────────────────────────
$matchUser    = null;	// existing account matching the candidate
$needConfirm  = false;	// a match exists and HR has not confirmed its reuse yet: nothing is written
$confirmReuse = ($confirm === 'reuse');

if ($action === 'convert' && $fromCand > 0) {
	// Write action: POST + valid token, refused before anything else is read from the request
	$isPost = (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST');
	if (!$isPost || !verifyToken(GETPOST('token', 'aZ09'))) {
		setEventMessages($langs->trans('InvalidToken'), null, 'errors');
		header('Location: candidate_convert.php');
		exit;
	}

	$cand = sghrFetchCandidate($db, $fromCand);
	if (empty($cand)) {
		setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
		header('Location: candidate_convert.php');
		exit;
	}

	$firstname = GETPOST('firstname', 'alphanohtml');
	$lastname  = GETPOST('lastname', 'alphanohtml');
	$email     = GETPOST('email', 'alphanohtml');
	$login     = GETPOST('login', 'alphanohtml');
	// A field left empty in the form falls back to what the candidate record holds (same sanitising).
	if ($firstname === '') $firstname = trim(strip_tags((string) $cand->prenom));
	if ($lastname === '')  $lastname  = trim(strip_tags((string) $cand->nom));
	if ($email === '')     $email     = trim(strip_tags((string) $cand->email));
	if ($login === '' && $email !== '') $login = preg_replace('/[^a-z0-9._-]/i', '', strtok($email, '@'));

	// Validation: nothing is written before every check passes.
	// Every value below went through strip_tags(): Translate::trans() HTML-encodes its parameters but
	// then restores "<a ", "<span", "< ", ">" fragments, so untagged text is the only safe parameter.
	$convertError = '';
	if ($email !== '' && !isValidEmail($email)) {
		$convertError = $langs->trans('ErrorBadEMail', $email);
	}
	if ($convertError === '' && $login === '') {
		$convertError = $langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('Login'));
	}

	if ($convertError === '') {
		$matchUser = sghrFindExistingUser($db, $email);
		if ($matchUser) {
			if (!empty($matchUser->admin) && empty($user->admin)) {
				// A non-administrator never attaches a candidate to an administrator account
				$convertError = $langs->trans('NotEnoughPermissions');
			} elseif (!$confirmReuse || $reuseUser !== (int) $matchUser->rowid) {
				// Step 3 (view below): the match is shown, nothing is written before the explicit confirmation
				// of this exact account
				$needConfirm = true;
			}
		} elseif (!$canCreateUser) {
			// No account to reuse: creating one needs the core "write users" right
			$convertError = $langs->trans('NotEnoughPermissions');
		}
	}
	if ($convertError !== '') {
		setEventMessages($convertError, null, 'errors');
	}

	if ($convertError === '' && !$needConfirm) {
		// One transaction around "user + employee profile": SghrEmployee::save() nests its own
		// begin()/commit() inside this one, so only the outer commit() below really commits. The
		// reuse path used to leave this transaction open, and the new profile was rolled back at
		// the end of the request.
		$db->begin();
		$fkUser = $matchUser ? (int) $matchUser->rowid : 0;
		if ($fkUser <= 0) {
			$newUser = new User($db);
			$newUser->firstname = $firstname;
			$newUser->lastname  = $lastname;
			$newUser->email     = $email;
			$newUser->login     = $login;
			$newUser->pass      = ''; // no password: HR sets one before the first login
			$newUser->statut    = 1;
			$newUser->entity    = $conf->entity;
			$resUser = $newUser->create($user);
			if ($resUser <= 0) {
				$db->rollback();
				setEventMessages('', $sghrErrorTexts($newUser), 'errors');
			} else {
				$fkUser = (int) $resUser;
			}
		}

		if ($fkUser > 0) {
			$emp = new SghrEmployee($db);
			$emp->fetchByUser($fkUser);
			$alreadyExisted = !empty($emp->fk_user);
			if (!$alreadyExisted) {
				$emp->fk_user = $fkUser;
				$nowParts = dol_getdate(dol_now());
				$emp->pr_start_date = dol_mktime(0, 0, 0, $nowParts['mon'], $nowParts['mday'], $nowParts['year']);
				// Provenance note so payroll can trace hires back to recruitment
				$emp->note = trim(($emp->note ? $emp->note."\n" : '').'Converted from recrutement candidate #'.(int) $fromCand.' on '.dol_print_date(dol_now(), 'day'));
			}
			// Partial writer (default isCompleteProfile = false): save() never replaces a core value with an
			// empty one and writes neither statut nor supervisor of the reused account (nothing is proposed)
			$resSave = $emp->save($user);
			if ($resSave > 0 || $alreadyExisted) {
				$db->commit();
				if ($resSave <= 0) {
					// The profile already existed: nothing was created or changed, report the sync problem only
					setEventMessages('', $sghrErrorTexts($emp), 'warnings');
				} else {
					$who = dol_escape_htmltag($lastname.' '.$firstname);
					if ($matchUser) {
						// Warnings of save(): core concerns not written on the reused account
						foreach ((array) $emp->warnings as $warnKey) {
							setEventMessages($langs->trans($warnKey), null, 'warnings');
						}
						setEventMessages($langs->trans('SghrCandidateProfileAttached', $who), null, 'mesgs');
					} else {
						setEventMessages($langs->trans('SghrCandidateConverted', $who), null, 'mesgs');
					}
				}
				header('Location: '.dol_buildpath('/sghr/employee_card.php', 1).'?fk_user='.$fkUser);
				exit;
			}
			$db->rollback();
			setEventMessages('', $sghrErrorTexts($emp), 'errors');
		}
	}
}

// ── VIEW ───────────────────────────────────────────────────────────────────
llxHeader('', $langs->trans('SghrCandidateConvertTitle'));

print load_fiche_titre($langs->trans('SghrCandidateConvertTitle'), '', 'user');

// Step 1: candidate picker
if ($fromCand <= 0) {
	$cands = array();
	// Candidates of the current entity only (predicate applied when the table carries the entity column)
	$sql = "SELECT c.rowid, c.nom, c.prenom, c.email FROM ".MAIN_DB_PREFIX."Candidate c WHERE 1 = 1".sghrCandidateEntityPredicate($db);
	$sql .= " ORDER BY c.rowid DESC LIMIT 500";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$cands[] = $obj;
		}
		$db->free($resql);
	}

	print '<form method="POST" action="candidate_convert.php">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans('Candidate').'</td><td>'.$langs->trans('Email').'</td><td class="right">'.$langs->trans('Action').'</td></tr>';
	if (empty($cands)) {
		print '<tr><td colspan="3" class="opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
	}
	foreach ($cands as $c) {
		print '<tr class="oddeven">';
		print '<td>'.dol_escape_htmltag(trim($c->prenom.' '.$c->nom)).'</td>';
		print '<td>'.dol_escape_htmltag($c->email).'</td>';
		print '<td class="right"><a class="button butAction" href="candidate_convert.php?from_candidate='.((int) $c->rowid).'">'.$langs->trans('SghrConvertToEmployee').'</a></td>';
		print '</tr>';
	}
	print '</table></form>';
} elseif ($needConfirm) {
	// Step 3: an existing account matches the candidate. Nothing has been written: the profile is attached
	// to this account only on an explicit confirmation (POST + token + confirm=reuse for this exact account).
	$matchLabel = dol_escape_htmltag(trim((string) $matchUser->firstname.' '.$matchUser->lastname)).' <span class="opacitymedium">('.dol_escape_htmltag((string) $matchUser->login).')</span>';
	print '<div class="warning">'.$langs->trans('SghrCandidateExistingUser').' <strong>'.$matchLabel.'</strong></div>';
	print '<form method="POST" action="candidate_convert.php?from_candidate='.((int) $fromCand).'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="convert">';
	print '<input type="hidden" name="from_candidate" value="'.((int) $fromCand).'">';
	print '<input type="hidden" name="confirm" value="reuse">';
	print '<input type="hidden" name="reuse_user" value="'.(int) $matchUser->rowid.'">';
	foreach (array('firstname', 'lastname', 'email', 'login') as $confirmField) {
		print '<input type="hidden" name="'.$confirmField.'" value="'.dol_escape_htmltag($$confirmField).'">';
	}
	print '<br><div class="center">';
	print '<input type="submit" class="button" value="'.$langs->trans('SghrCandidateConfirmReuse').'">';
	print '&nbsp;<a class="button butActionRefused" href="candidate_convert.php?from_candidate='.((int) $fromCand).'">'.$langs->trans('Cancel').'</a>';
	print '</div></form>';
} else {
	// Step 2: prefilled confirmation form
	$cand = sghrFetchCandidate($db, $fromCand);
	if (empty($cand)) {
		print '<div class="error">'.$langs->trans('ErrorRecordNotFound').'</div>';
	} else {
		$defLogin = preg_replace('/[^a-z0-9._-]/i', '', strtok((string) $cand->email, '@'));
		print '<form method="POST" action="candidate_convert.php?from_candidate='.((int) $fromCand).'">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="convert">';
		print '<input type="hidden" name="from_candidate" value="'.((int) $fromCand).'">';
		print '<table class="border centpercent">';
		print '<tr class="liste_titre"><td colspan="2">'.$langs->trans('SghrCandidateConvertFor', dol_escape_htmltag(trim($cand->prenom.' '.$cand->nom))).' (#'.(int) $cand->rowid.')</td></tr>';
		print '<tr><td>'.$langs->trans('Firstname').'</td><td><input name="firstname" value="'.dol_escape_htmltag($cand->prenom).'"></td></tr>';
		print '<tr><td>'.$langs->trans('Lastname').'</td><td><input name="lastname" value="'.dol_escape_htmltag($cand->nom).'"></td></tr>';
		print '<tr><td>'.$langs->trans('Email').'</td><td><input name="email" value="'.dol_escape_htmltag($cand->email).'"></td></tr>';
		print '<tr><td>'.$langs->trans('Login').'</td><td><input name="login" value="'.dol_escape_htmltag($defLogin).'"></td></tr>';
		print '</table>';
		print '<br><div class="center">';
		print '<input type="submit" class="button" value="'.$langs->trans('SghrConvertConfirm').'">';
		print '&nbsp;<a class="button butActionRefused" href="candidate_convert.php">'.$langs->trans('Cancel').'</a>';
		print '</div></form>';
	}
}

llxFooter();
$db->close();
