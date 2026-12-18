<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */
/** \file export/cpf_export.php — CPF Board submission flat-file export */

$res = 0;
if (!$res && file_exists("../../main.inc.php"))     { $res = @include '../../main.inc.php'; }
if (!$res && file_exists("../../../main.inc.php"))   { $res = @include '../../../main.inc.php'; }
if (!$res && file_exists("../../../../main.inc.php")){ $res = @include '../../../../main.inc.php'; }
if (!$res) die('Cannot load main.inc.php');

dol_include_once('sghr/lib/sghr.lib.php');
if (!isModEnabled("sghr")) accessforbidden();
// External (third-party) users never get company-wide statutory files, even if a right was granted by mistake.
if (empty($user->id) || $user->socid > 0) accessforbidden();
if (!$user->admin && !$user->hasRight('sghr', 'export', 'cpf')) accessforbidden();

$langs->load('errors');
$payYear   = GETPOST('pay_year',  'int') ?: (int)date('Y');
$payMonth  = GETPOST('pay_month', 'int') ?: (int)date('m');
if ($payMonth < 1 || $payMonth > 12 || $payYear < 1900 || $payYear > 2100) {
	setEventMessages($langs->trans('ErrorBadParameters'), null, 'errors');
	header('Location: ../payslip_list.php'); exit;
}
$cpfAcct   = getDolGlobalString('SGHR_CPF_ACCOUNT');
$companyUen= getDolGlobalString('SGHR_COMPANY_UEN');

// Fetch approved payroll lines
$sql  = "SELECT pl.*, e.nric_fin, e.citizenship, e.pass_type, u.lastname, u.firstname";
$sql .= " FROM ".MAIN_DB_PREFIX."sgpayroll_payroll_line pl";
$sql .= " INNER JOIN ".MAIN_DB_PREFIX."sgpayroll_payroll p ON p.rowid = pl.fk_payroll";
$sql .= " INNER JOIN ".MAIN_DB_PREFIX."user u ON u.rowid = pl.fk_user AND u.entity IN (".getEntity('user').")";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."sgpayroll_employee e ON e.fk_user = pl.fk_user AND e.entity = ".(int)$conf->entity;
$sql .= " WHERE p.pay_year = ".(int)$payYear." AND p.pay_month = ".(int)$payMonth;
$sql .= " AND p.entity = ".(int)$conf->entity." AND pl.entity = ".(int)$conf->entity;
$sql .= " AND pl.status IN ('approved','paid')";
// Only employees with CPF obligation (SC or PR)
$sql .= " AND e.citizenship IN ('SC','PR1Y','PR2Y','PR3Y')";
$sql .= " ORDER BY u.lastname, u.firstname";
$res  = $db->query($sql);
$rows = array();
while ($res && $obj = $db->fetch_object($res)) $rows[] = $obj;
$db->free($res);

if (empty($rows)) {
	setEventMessages('No approved CPF records for '.str_pad($payMonth,2,'0',STR_PAD_LEFT).'/'.$payYear, null, 'errors');
	header('Location: ../payslip_list.php'); exit;
}

// ── CPF Board CSV format ──────────────────────────────────────────────────────
// Reference: CPF Board e-Submission (simplified column set)

/**
 * Quote one CSV cell holding free text / user-controlled data and neutralise spreadsheet-formula
 * (= + - @, TAB) and CR/LF record payloads. Amount columns are never passed here: they stay numeric.
 */
function cpf_csv_cell($value)
{
	return '"'.str_replace('"', '""', sgpayroll_csv_safe(trim((string)$value))).'"';
}

$lines   = array();
$lines[] = implode(',', array(
	'RecordType', 'EmployerRefNo', 'SubmissionMonth', 'SubmissionYear', 'TotalRecords'
));
$lines[] = implode(',', array(
	'H',
	cpf_csv_cell($cpfAcct),
	str_pad($payMonth, 2, '0', STR_PAD_LEFT),
	$payYear,
	count($rows)
));
// Column header
$lines[] = implode(',', array(
	'RecordType','NRIC_FIN','EmployeeName','OrdinaryWage','AdditionalWage',
	'EmployeeCPF','EmployerCPF','SDL','Citizenship','PassType'
));

$totalOW = 0; $totalAW = 0; $totalEmpCPF = 0; $totalErCPF = 0; $totalSDL = 0;
foreach ($rows as $r) {
	$ow  = number_format((float)$r->ordinary_wages,  2, '.', '');
	$aw  = number_format((float)$r->additional_wages, 2, '.', '');
	$ec  = number_format((float)$r->employee_cpf,     2, '.', '');
	$erc = number_format((float)$r->employer_cpf,     2, '.', '');
	$sdl = number_format((float)$r->sdl_amount,       2, '.', '');
	$totalOW    += (float)$r->ordinary_wages;
	$totalAW    += (float)$r->additional_wages;
	$totalEmpCPF+= (float)$r->employee_cpf;
	$totalErCPF += (float)$r->employer_cpf;
	$totalSDL   += (float)$r->sdl_amount;
	$lines[] = implode(',', array(
		'D',
		cpf_csv_cell($r->nric_fin ?? ''),
		cpf_csv_cell(sgpayroll_format_employee_name($r->firstname, $r->lastname)),
		$ow, $aw, $ec, $erc, $sdl,
		cpf_csv_cell($r->citizenship ?? ''),
		cpf_csv_cell($r->pass_type   ?? ''),
	));
}

// Trailer
$lines[] = implode(',', array(
	'T',
	number_format($totalOW, 2, '.', ''),
	number_format($totalAW, 2, '.', ''),
	number_format($totalEmpCPF, 2, '.', ''),
	number_format($totalErCPF, 2, '.', ''),
	number_format($totalSDL, 2, '.', ''),
));

$output   = implode("\r\n", $lines)."\r\n";
$filename = 'CPF_'.str_pad($payMonth,2,'0',STR_PAD_LEFT).'_'.$payYear.'_'.date('Ymd').'.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('X-Content-Type-Options: nosniff');
header('Content-Length: '.strlen($output));
echo $output;
$db->close(); exit;
