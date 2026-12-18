<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */
/** \file export/bank_giro_export.php — Bank salary GIRO file (DBS / UOB / OCBC) */

$res = 0;
if (!$res && file_exists("../../main.inc.php"))     { $res = @include '../../main.inc.php'; }
if (!$res && file_exists("../../../main.inc.php"))   { $res = @include '../../../main.inc.php'; }
if (!$res && file_exists("../../../../main.inc.php")){ $res = @include '../../../../main.inc.php'; }
if (!$res) die('Cannot load main.inc.php');

dol_include_once('sghr/lib/sghr.lib.php');
if (!isModEnabled("sghr")) accessforbidden();
// The bank file pays the whole company: internal payroll approvers only, never external users.
if (empty($user->id) || $user->socid > 0) accessforbidden();
if (!$user->admin && !$user->hasRight('sghr', 'payroll', 'approve')) accessforbidden();

$langs->load('errors');
$payYear   = GETPOST('pay_year',  'int') ?: (int)date('Y');
$payMonth  = GETPOST('pay_month', 'int') ?: (int)date('m');
if ($payMonth < 1 || $payMonth > 12 || $payYear < 1900 || $payYear > 2100) {
	setEventMessages($langs->trans('ErrorBadParameters'), null, 'errors');
	header('Location: ../payslip_list.php'); exit;
}
$bankFmt   = GETPOST('bank_format', 'aZ') ?: 'dbs'; // dbs | uob | ocbc

// Fetch approved payroll lines with bank details
$sql  = "SELECT pl.net_pay, pl.fk_user,";
$sql .= " e.bank_name, e.bank_branch_code, e.bank_account, e.payment_mode,";
$sql .= " u.lastname, u.firstname";
$sql .= " FROM ".MAIN_DB_PREFIX."sgpayroll_payroll_line pl";
$sql .= " INNER JOIN ".MAIN_DB_PREFIX."sgpayroll_payroll p ON p.rowid = pl.fk_payroll";
$sql .= " INNER JOIN ".MAIN_DB_PREFIX."user u ON u.rowid = pl.fk_user AND u.entity IN (".getEntity('user').")";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."sgpayroll_employee e ON e.fk_user = pl.fk_user AND e.entity = ".(int)$conf->entity;
$sql .= " WHERE p.pay_year=".(int)$payYear." AND p.pay_month=".(int)$payMonth;
$sql .= " AND p.entity = ".(int)$conf->entity." AND pl.entity = ".(int)$conf->entity;
$sql .= " AND pl.status IN ('approved', 'paid') AND e.payment_mode='bank'";
$sql .= " AND e.bank_account != '' ORDER BY u.lastname";
$res  = $db->query($sql); $rows = array();
while ($res && $obj = $db->fetch_object($res)) $rows[] = $obj;
$db->free($res);

if (empty($rows)) {
	setEventMessages('No approved bank salary records found.', null, 'errors');
	header('Location: ../payslip_list.php'); exit;
}

// Bank identifiers are machine-parsed by the bank: anything but printable ASCII (accented letters,
// full-width digits, ...) cannot be transmitted reliably and the UOB format clips its fields by
// bytes. Stop here instead of writing a broken or mis-routed payment file — an identifier is never
// altered silently.
foreach ($rows as $r) {
	if (preg_match('/[^\x20-\x7E]/', (string) $r->bank_account.(string) $r->bank_branch_code)) {
		dol_syslog('sgpayroll bank_giro_export: non-ASCII bank identifier fk_user='.(int) $r->fk_user, LOG_WARNING);
		setEventMessages($langs->trans('BankIdentifierInvalidCharacters'), null, 'errors');
		header('Location: ../payslip_list.php'); exit;
	}
}

$payDate   = $payYear.str_pad($payMonth, 2, '0', STR_PAD_LEFT).'28'; // YYYYMMDD
$totalAmt  = array_sum(array_column((array)$rows, 'net_pay'));
$totalAmt  = (float)$totalAmt;
$numRec    = count($rows);

// ── Format generators ─────────────────────────────────────────────────────────

/**
 * Neutralise a bank identifier (account / branch code) for CSV and fixed-width output:
 * CSV structural characters (, ") are dropped because they would shift columns and let a
 * tampered profile rewrite the credit amount; CR/LF/TAB and a leading = + - @ are neutralised
 * against record and spreadsheet-formula injection. Legit values (digits) are returned unchanged.
 */
function giro_safe_id($value)
{
	return sgpayroll_csv_safe(trim(str_replace(array(',', '"'), '', (string)$value)));
}

/** Quoted CSV cell for an employee name (formula / CR-LF payloads neutralised, see giro_safe_id). */
function giro_csv_name($firstname, $lastname)
{
	return '"'.str_replace('"', '""', sgpayroll_csv_safe(trim(sgpayroll_format_employee_name($firstname, $lastname)))).'"';
}

/**
 * Fixed-width ASCII field (UOB format): unaccent, keep printable ASCII only, then clip.
 * A byte clip on the raw UTF-8 name could cut a multi-byte character in half and put an
 * invalid byte sequence into the bank file, so the value is reduced to ASCII first.
 *
 * @param  string $firstname  Employee first name
 * @param  string $lastname   Employee last name
 * @param  int    $width      Field width in bytes
 * @return string             Exactly $width printable ASCII characters
 */
function giro_ascii_name($firstname, $lastname, $width)
{
	$v = trim(sgpayroll_csv_safe(sgpayroll_format_employee_name($firstname, $lastname)));
	// Unaccent before the upper-casing: strtoupper() only knows ASCII letters
	$v = strtoupper((string) dol_string_unaccent($v));
	// Whatever is left that is not printable ASCII (untranslatable letters) is dropped
	$v = preg_replace('/[^\x20-\x7E]/', '', $v);
	return str_pad(substr($v, 0, (int)$width), (int)$width);
}

function giro_dbs($rows, $payDate, $totalAmt, $companyUen)
{
	// DBS IDEAL PayNow/GIRO batch CSV (simplified format)
	$lines = array();
	$lines[] = 'DEBIT_REF,PAY_DATE,CREDIT_TYPE,NRIC_PASSPORT,CREDIT_ACCOUNT,BANK_CODE,CREDIT_AMOUNT,RECIPIENT_NAME,REFERENCE';
	foreach ($rows as $r) {
		$lines[] = implode(',', array(
			'SAL-'.$payDate,
			$payDate,
			'GIRO',
			'',
			giro_safe_id($r->bank_account),
			giro_safe_id($r->bank_branch_code),
			number_format((float)$r->net_pay, 2, '.', ''),
			giro_csv_name($r->firstname, $r->lastname),
			'Salary '.$payDate,
		));
	}
	return implode("\r\n", $lines)."\r\n";
}

function giro_uob($rows, $payDate, $totalAmt)
{
	// UOB BIBPlus format (fixed-width inspired)
	$lines = array();
	// Amount field 12 wide, same as the detail and the trailer record: an 8-wide field would overflow
	// and shift the whole header as soon as the monthly total reaches 1,000,000.00
	$lines[] = sprintf('H%-10s%-8s%012.2f%06d', 'PAYROLL', $payDate, $totalAmt, count($rows));
	foreach ($rows as $r) {
		$name = giro_ascii_name($r->firstname, $r->lastname, 35);
		// Fixed-width fields: clip to the declared width (as the name above), so an over-long value
		// cannot overflow into the amount column of this record.
		$acct = str_pad(substr(giro_safe_id($r->bank_account), 0, 16), 16);
		$brnc = str_pad(substr(giro_safe_id($r->bank_branch_code), 0, 3), 3);
		$amt  = sprintf('%012.2f', (float)$r->net_pay);
		$lines[] = 'D'.$name.$brnc.$acct.$amt.'Salary';
	}
	$lines[] = sprintf('T%012.2f%06d', $totalAmt, count($rows));
	return implode("\r\n", $lines)."\r\n";
}

function giro_ocbc($rows, $payDate, $totalAmt, $companyUen)
{
	// OCBC Velocity CSV
	$lines = array();
	$lines[] = 'Transaction_Date,Debit_Account,Payment_Type,Beneficiary_Name,Beneficiary_Bank_Code,Beneficiary_Account,Amount,Reference';
	foreach ($rows as $r) {
		$lines[] = implode(',', array(
			$payDate,
			'',
			'FAST',
			giro_csv_name($r->firstname, $r->lastname),
			giro_safe_id($r->bank_branch_code),
			giro_safe_id($r->bank_account),
			number_format((float)$r->net_pay, 2, '.', ''),
			'Salary'.substr($payDate, 0, 6),
		));
	}
	return implode("\r\n", $lines)."\r\n";
}

$companyUen = getDolGlobalString('SGHR_COMPANY_UEN');
switch ($bankFmt) {
	case 'uob':
		$output   = giro_uob($rows, $payDate, $totalAmt);
		$ext      = 'txt';
		break;
	case 'ocbc':
		$output   = giro_ocbc($rows, $payDate, $totalAmt, $companyUen);
		$ext      = 'csv';
		break;
	default: // dbs
		$output   = giro_dbs($rows, $payDate, $totalAmt, $companyUen);
		$ext      = 'csv';
}

$filename = 'GIRO_'.strtoupper($bankFmt).'_'.str_pad($payMonth,2,'0',STR_PAD_LEFT).'_'.$payYear.'.'.($ext);
header('Content-Type: text/plain; charset=UTF-8');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('X-Content-Type-Options: nosniff');
echo $output;
$db->close(); exit;
