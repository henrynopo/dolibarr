<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */

/**
 * \file        export/pdf_ir8a.php
 * \ingroup sghr
 * \brief       HTTP endpoint to stream IR8A Employee Copy PDF.
 */

$res = 0;
if (!$res && file_exists("../../main.inc.php"))     { $res = @include '../../main.inc.php'; }
if (!$res && file_exists("../../../main.inc.php"))   { $res = @include '../../../main.inc.php'; }
if (!$res && file_exists("../../../../main.inc.php")){ $res = @include '../../../../main.inc.php'; }
if (!$res) die('Cannot load main.inc.php');

dol_include_once('sghr/lib/sghr.lib.php');
dol_include_once('sghr/core/modules/sgpayroll/pdf/pdf_ir8a_sgpayroll.class.php');

if (!isModEnabled("sghr")) accessforbidden();
// Internal users only: an external third-party contact must never reach payroll data
if (empty($user->id) || $user->socid > 0) accessforbidden();

$userId = GETPOST('user_id', 'int') ?: (int)$user->id;
$ya     = GETPOST('ya',      'int') ?: (int)date('Y');
$mode   = GETPOST('mode',    'aZ')  ?: 'download';

// Self-service is never implicit: a logged-in user holding no payroll view right is
// denied. The target user must sit inside the viewer's payroll scope
// (own / subordinates / company-wide) — sghr_can_view_payroll_user().
// The company-wide "export IRAS" right covers every employee, like a company-wide payroll view.
$hasExportRight = sghr_user_has_right($user, 'export->iras');
if (empty($user->id) || (!$hasExportRight && !sghr_can_view_payroll_user($db, $user, (int)$userId))) accessforbidden();

// Single-person export, but the AIS row status decides: a 'draft' row is work in
// progress, visible only to company-wide payroll viewers and to whoever may edit
// that owner's payroll (sghr_can_view_payroll_line). Entity-filtered.
$canSeeLine = function ($status) use ($db, $user, $userId, $hasExportRight) {
	return $hasExportRight || sghr_can_view_payroll_line($db, $user, (int)$userId, (string)$status);
};
$sqlStatus  = "SELECT ar.status FROM ".MAIN_DB_PREFIX."sgpayroll_ais_review ar";
$sqlStatus .= " WHERE ar.fk_user = ".(int)$userId." AND ar.year_of_assessment = ".(int)$ya;
$sqlStatus .= " AND ar.entity = ".(int)$conf->entity;
$resStatus  = $db->query($sqlStatus);
if (!$resStatus) accessforbidden(); // fail closed on a DB error
while ($resStatus && ($objStatus = $db->fetch_object($resStatus))) {
	if (!$canSeeLine($objStatus->status)) accessforbidden();
}
if ($resStatus) $db->free($resStatus);

// Only the two streaming modes may be requested by URL (same whitelist as pdf_payslip.php).
if (!in_array($mode, array('download', 'inline'), true)) $mode = 'download';

$gen = new pdf_ir8a_sgpayroll($db);
try {
	$gen->generate($userId, $ya, $mode);
} catch (Exception $e) {
	// No AIS data for this employee / year of assessment: answer 404 instead of an uncaught exception (HTTP 500)
	dol_syslog('sghr/export/pdf_ir8a.php: '.$e->getMessage(), LOG_WARNING);
	http_response_code(404);
	$langs->loadLangs(array('sghr@sghr', 'errors'));
	print $langs->trans('ErrorRecordNotFound');
}
$db->close();
exit;
