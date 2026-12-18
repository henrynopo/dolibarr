<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */

/**
 * \file        export/pdf_summary.php
 * \ingroup sghr
 * \brief       HTTP endpoint to stream Payroll Summary PDF.
 */

$res = 0;
if (!$res && file_exists("../../main.inc.php"))     { $res = @include '../../main.inc.php'; }
if (!$res && file_exists("../../../main.inc.php"))   { $res = @include '../../../main.inc.php'; }
if (!$res && file_exists("../../../../main.inc.php")){ $res = @include '../../../../main.inc.php'; }
if (!$res) die('Cannot load main.inc.php');

dol_include_once('sghr/core/modules/sgpayroll/pdf/pdf_summary_sgpayroll.class.php');

if (!isModEnabled("sghr")) accessforbidden();
if (empty($user->id) || $user->socid > 0) accessforbidden();

$langs->load('errors');
$year  = GETPOST('year',  'int') ?: (int)date('Y');
$month = GETPOST('month', 'int') ?: (int)date('m');
$mode  = GETPOST('mode', 'aZ') ?: 'download';
if ($month < 1 || $month > 12 || $year < 1900 || $year > 2100) {
	setEventMessages($langs->trans('ErrorBadParameters'), null, 'errors');
	header('Location: ../payslip_list.php'); exit;
}

// Permission: company-wide payroll functions only (HR Manager / HR Approver) —
// the summary PDF aggregates every employee, so it is never a self-service report.
$canView = $user->admin
        || $user->hasRight('sghr', 'payroll', 'read')
        || $user->hasRight('sghr', 'payroll', 'approve');

if (!$canView) accessforbidden();

// Forced download: never let the browser sniff a different content type for the PDF response.
if (!headers_sent()) header('X-Content-Type-Options: nosniff');

$gen = new pdf_summary_sgpayroll($db);
$gen->generate($year, $month, $mode);
$db->close();
exit;
