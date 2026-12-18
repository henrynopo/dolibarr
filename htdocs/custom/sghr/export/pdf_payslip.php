<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */

/**
 * \file        export/pdf_payslip.php
 * \ingroup sghr
 * \brief       HTTP endpoint to stream payslip PDF. Checks permissions, then delegates to class.
 */

$res = 0;
if (!$res && file_exists("../../main.inc.php"))     { $res = @include '../../main.inc.php'; }
if (!$res && file_exists("../../../main.inc.php"))   { $res = @include '../../../main.inc.php'; }
if (!$res && file_exists("../../../../main.inc.php")){ $res = @include '../../../../main.inc.php'; }
if (!$res) die('Cannot load main.inc.php');

dol_include_once('sghr/core/modules/sgpayroll/pdf/pdf_payslip_sgpayroll.class.php');
dol_include_once('sghr/lib/sghr.lib.php');

if (!isModEnabled("sghr")) accessforbidden();
// Internal users only: an external third-party contact must never reach payroll data
if (empty($user->id) || $user->socid > 0) accessforbidden();

$id   = GETPOST('id', 'int');
// This endpoint only streams to the browser: 'save' (writing a file) is reserved for
// internal generate(..., 'save', $path) calls and must never be reachable by URL.
$mode = GETPOST('mode', 'aZ');
if (!in_array($mode, array('download', 'inline'), true)) $mode = 'download';

// A missing / malformed id must never reach the generator.
if ($id <= 0) accessforbidden();

// Load line to check owner AND status in a single query (entity-filtered).
$checkSql = "SELECT fk_user, status FROM ".MAIN_DB_PREFIX."sgpayroll_payroll_line";
$checkSql .= " WHERE rowid = ".(int) $id." AND entity = ".(int) $conf->entity;
$checkRes = $db->query($checkSql);
$checkObj = ($checkRes && $db->num_rows($checkRes) > 0) ? $db->fetch_object($checkRes) : null;
if ($checkRes) $db->free($checkRes);

$owner     = $checkObj ? (int) $checkObj->fk_user : 0;
$lineStatus = $checkObj ? (string) $checkObj->status : '';

// 3-level scope (本人 / 下属 / 全部) + status rule. Self-service is NEVER implicit: a user
// holding no sghr payroll right gets nothing. A line still in 'draft' is HR work in
// progress: only company-wide payroll viewers and whoever may edit/approve this owner's
// payroll may open it. A plain employee only ever gets finalised (approved / paid)
// payslips — including their own.
if ($owner <= 0 || !sghr_can_view_payroll_line($db, $user, $owner, $lineStatus)) accessforbidden();

$gen = new pdf_payslip_sgpayroll($db);

// Clear any existing output buffers to prevent corruption
while (ob_get_level()) {
    ob_end_clean();
}

$gen->generate($id, $mode);
exit;
