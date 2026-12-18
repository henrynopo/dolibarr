<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */

/**
 * \file        employee_portal.php
 * \ingroup sghr
 * \brief       Employee Self-Service Portal
 *              Provides employees with access to their own payroll data:
 *               - View & download payslips
 *               - View AIS (tax income) records
 *               - Request personal information changes
 *               - Check leave balances
 *               - View expense claims status
 *
 * Access: self-service is never implicit - the portal requires a self-service or payroll view
 *         right (sghr_has_selfservice_access); a logged-in user without any gets 403.
 * Security: Data is always filtered to $user->id (strict self-view) and to the current entity.
 */

$res = 0;
if (!$res && file_exists("../main.inc.php"))      { $res = @include '../main.inc.php'; }
if (!$res && file_exists("../../main.inc.php"))    { $res = @include '../../main.inc.php'; }
if (!$res && file_exists("../../../main.inc.php")) { $res = @include '../../../main.inc.php'; }
if (!$res) die('Cannot load Dolibarr main.inc.php');

require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
dol_include_once('sghr/class/payrollrecord.class.php');
dol_include_once('sghr/class/employee.class.php');
dol_include_once('sghr/lib/sghr.lib.php');

// ── Security ──────────────────────────────────────────────────────────────────
// Self-service is never implicit: the portal opens only to holders of a self-service or
// payroll view right (sghr_has_selfservice_access). Data stays filtered to $user->id.
if (!isModEnabled('sghr')) accessforbidden();
// Internal users only: an external user (linked to a third party) never gets a
// legitimate sghr scope, whatever right row was granted to its account.
if (empty($user->id) || $user->socid > 0) accessforbidden();
if (!sghr_has_selfservice_access($db, $user)) accessforbidden();

$langs->loadLangs(array('sghr@sghr', 'hrm', 'compta'));

$entity  = (int)($conf->entity ?? 1);
$fkUser  = (int)$user->id;   // ALWAYS current user — no spoofing

// ── Self-service entry points ─────────────────────────────────────────────────
// Module pages (leave_list.php / claims_list.php) only when the user's scope for that domain
// is not '' (never implicit); the core Dolibarr pages only with the matching core right.
$leaveScope    = sghr_get_scope($db, $user, 'leave', 'view');
$claimsScope   = sghr_get_scope($db, $user, 'claims', 'view');
// The core pages demand their core READ right: holiday->write alone gets a 403 on
// holiday/list.php, expensereport->creer alone on expensereport/list.php and card.php.
$canCoreLeave  = isModEnabled('holiday')
	&& ($user->hasRight('holiday', 'read') || $user->hasRight('holiday', 'lire'));
$canCoreClaims = isModEnabled('expensereport')
	&& ($user->hasRight('expensereport', 'lire') || $user->hasRight('expensereport', 'read'));
// Blocks and stat cards about leave / claims are hidden when no page behind them is reachable
$showLeave  = ($leaveScope !== '' || $canCoreLeave);
$showClaims = ($claimsScope !== '' || $canCoreClaims);
// Own payslips and AIS rows (salary figures) need a payroll view right: exactly when
// payslip_card.php / export/pdf_payslip.php (gated by sghr_can_view_payroll_line) let this user in.
$showPayroll = (sghr_get_scope($db, $user, 'payroll', 'view') !== '');

// ── Actions ───────────────────────────────────────────────────────────────────
$action = GETPOST('action', 'aZ09');

// Info change request (CSRF token always verified: an absent token is an invalid one)
if ($action === 'submit_change_request') {
	if (!verifyToken(GETPOST('token', 'aZ09'))) {
		setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	} else {
		// 'aZ' blanked every value holding an underscore (bank_info, tax_residency); only the
		// types offered by the form are accepted, anything else is filed as 'other'.
		$requestType = GETPOST('request_type', 'aZ09');
		if (!in_array($requestType, array('bank_info', 'address', 'emergency', 'tax_residency', 'other'), true)) {
			$requestType = 'other';
		}
		$requestNote = GETPOST('request_note', 'restricthtml');
		$db->begin();
		$sql  = "INSERT INTO ".MAIN_DB_PREFIX."sgpayroll_portal_requests";
		$sql .= " (fk_user, request_type, note, status, date_request, entity)";
		$sql .= " VALUES (".$fkUser.",'".$db->escape($requestType)."','".$db->escape($requestNote)."'";
		$sql .= ",'pending',NOW(),".$entity.")";
		if ($db->query($sql)) {
			$db->commit();
			setEventMessages($langs->trans('ChangeRequestSubmitted'), null, 'mesgs');
		} else {
			$db->rollback();
			// Nothing was stored: say so (the SQL detail stays in the log)
			dol_syslog('sgpayroll employee_portal: change request insert error '.$db->lasterror(), LOG_ERR);
			setEventMessages($langs->trans('Error'), null, 'errors');
		}
	}
	header('Location: employee_portal.php');
	exit;
}

// ── Load employee profile ─────────────────────────────────────────────────────
$emp = new SghrEmployee($db);
$empLoaded = $emp->fetchByUser($fkUser);

// ── Load recent payslips (last 12 months) ────────────────────────────────────
// Own payslips: finalised lines only (approved / paid). A draft or submitted salary never
// leaks, not even to its owner (same rule as sghr_can_view_payroll_line()).
$payslips = array();
if ($showPayroll) {
	$sqlPS  = "SELECT pl.rowid, pl.status, pl.net_pay, pl.gross_salary, pl.employee_cpf,";
	$sqlPS .= " pl.ordinary_wages, p.pay_year, p.pay_month, pl.fk_payroll";
	$sqlPS .= " FROM ".MAIN_DB_PREFIX."sgpayroll_payroll_line pl";
	$sqlPS .= " INNER JOIN ".MAIN_DB_PREFIX."sgpayroll_payroll p ON p.rowid = pl.fk_payroll";
	$sqlPS .= " WHERE pl.fk_user = ".$fkUser." AND pl.entity = ".$entity." AND p.entity = ".$entity;
	$sqlPS .= " AND pl.status IN ('approved', 'paid')";
	$sqlPS .= " ORDER BY p.pay_year DESC, p.pay_month DESC LIMIT 24";
	$resPS   = $db->query($sqlPS);
	if ($resPS) while ($obj = $db->fetch_object($resPS)) $payslips[] = $obj;
}

// ── Load AIS records for last 2 years (never the draft ones) ─────────────────
$aisRows = array();
if ($showPayroll) {
	$sqlAIS  = "SELECT ar.year_of_assessment, ar.gross_salary, ar.bonus, ar.employee_cpf,";
	$sqlAIS .= " ar.taxable_income, ar.status, ar.notes";
	$sqlAIS .= " FROM ".MAIN_DB_PREFIX."sgpayroll_ais_review ar";
	$sqlAIS .= " WHERE ar.fk_user = ".$fkUser." AND ar.entity = ".$entity;
	$sqlAIS .= " AND (ar.status IS NULL OR ar.status <> 'draft')";
	$sqlAIS .= " ORDER BY ar.year_of_assessment DESC LIMIT 5";
	$resAIS  = $db->query($sqlAIS);
	if ($resAIS) while ($obj = $db->fetch_object($resAIS)) $aisRows[] = $obj;
}

// ── Load current year leave balance ─────────────────────────────────────────
$leaveYear = (int)dol_print_date(dol_now(), '%Y');
$leaveData = null;
if ($showLeave) {
	$sqlLeave  = "SELECT SUM(CASE WHEN statut=3 AND halfday=0 THEN nb_open_day ELSE 0 END) AS approved_days,";
	$sqlLeave .= " SUM(CASE WHEN statut IN (1,2) THEN nb_open_day ELSE 0 END) AS pending_days";
	$sqlLeave .= " FROM ".MAIN_DB_PREFIX."holiday";
	$sqlLeave .= " WHERE fk_user = ".$fkUser." AND entity = ".$entity." AND YEAR(date_debut) = ".$leaveYear;
	$resLeave  = $db->query($sqlLeave);
	$leaveData = $resLeave ? $db->fetch_object($resLeave) : null;
}

// ── Load recent claims ────────────────────────────────────────────────────────
// Source of truth is the module claims table (claims_list.php) as soon as the user can open that page.
// The core expense reports are only the fallback for a user who reaches the core page and has no
// module claims scope: the two stores are unrelated, so they are never mixed.
$claims       = array();
$claimsSource = 'module';
if ($claimsScope !== '') {
	$sqlClaims  = "SELECT c.rowid, c.claim_date, c.category, c.amount, c.status";
	$sqlClaims .= " FROM ".MAIN_DB_PREFIX."sgpayroll_claims c";
	$sqlClaims .= " WHERE c.fk_user = ".$fkUser." AND c.entity = ".$entity;
	$sqlClaims .= " ORDER BY c.claim_date DESC, c.rowid DESC LIMIT 5";
	$resClaims  = $db->query($sqlClaims);
	if ($resClaims) while ($obj = $db->fetch_object($resClaims)) $claims[] = $obj;
} elseif ($canCoreClaims) {
	$claimsSource = 'core';
	$sqlClaims  = "SELECT er.rowid, er.ref, er.date_debut, er.total_ttc, er.fk_statut";
	$sqlClaims .= " FROM ".MAIN_DB_PREFIX."expensereport er";
	$sqlClaims .= " WHERE er.fk_user_author = ".$fkUser." AND er.entity = ".$entity;
	$sqlClaims .= " ORDER BY er.date_debut DESC LIMIT 5";
	$resClaims  = $db->query($sqlClaims);
	if ($resClaims) while ($obj = $db->fetch_object($resClaims)) $claims[] = $obj;
}

// ── HTML Output ───────────────────────────────────────────────────────────────
$form = new Form($db);
$empName = $user->getFullName($langs);

llxHeader('', $langs->trans('EmployeePortal').' — '.dol_escape_htmltag($empName), '');

print '<div class="fiche">';
print load_fiche_titre(
	'<i class="fas fa-user-circle" style="color:#1976d2"></i> '.$langs->trans('EmployeePortal').' — '.dol_escape_htmltag($empName),
	'', 'user'
);

// ── Welcome banner ────────────────────────────────────────────────────────────
print '<div style="background:linear-gradient(135deg,#1976d2,#42a5f5);color:#fff;padding:20px 25px;border-radius:8px;margin-bottom:20px">';
print '<h2 style="margin:0 0 5px">'. $langs->trans('Welcome').', '.dol_escape_htmltag($user->firstname ?: $empName).'</h2>';
print '<p style="margin:0;opacity:0.9">'.$langs->trans('PortalWelcomeNote').'</p>';
print '</div>';

// ── Stats row ─────────────────────────────────────────────────────────────────
$latestPayslip = $payslips[0] ?? null;
$currentMontNetPay = $latestPayslip ? price((float)$latestPayslip->net_pay) : '—';
$currentMonth = $latestPayslip ? sprintf('%04d/%02d', (int)$latestPayslip->pay_year, (int)$latestPayslip->pay_month) : '—';
$approvedLeave = $leaveData ? (float)$leaveData->approved_days : 0;

print '<div style="display:flex;gap:15px;margin-bottom:25px;flex-wrap:wrap">';
$statBoxes = array();
if ($showPayroll) {
	$statBoxes[] = array('icon' => 'fas fa-money-bill-wave', 'color' => '#27ae60', 'value' => $currentMontNetPay,
		'label' => $langs->trans('LatestNetPay').' ('.$currentMonth.')');
	$statBoxes[] = array('icon' => 'fas fa-file-invoice', 'color' => '#2980b9', 'value' => count($payslips),
		'label' => $langs->trans('TotalPayslips'));
}
if ($showLeave) {
	$statBoxes[] = array('icon' => 'fas fa-umbrella-beach', 'color' => '#e67e22', 'value' => $approvedLeave.'d',
		'label' => $langs->trans('ApprovedLeave').' '.$leaveYear);
}
if ($showClaims) {
	$statBoxes[] = array('icon' => 'fas fa-receipt', 'color' => '#8e44ad', 'value' => count($claims),
		'label' => $langs->trans('RecentClaims'));
}
foreach ($statBoxes as $box) {
	print '<div style="flex:1;min-width:150px;background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:15px;text-align:center;box-shadow:0 2px 4px rgba(0,0,0,0.05)">';
	print '<div style="font-size:1.8em;font-weight:bold;color:'.$box['color'].'">'.dol_escape_htmltag($box['value']).'</div>';
	print '<div style="font-size:0.85em;color:#666;margin-top:5px"><i class="'.$box['icon'].'" style="color:'.$box['color'].'"></i> '.dol_escape_htmltag($box['label']).'</div>';
	print '</div>';
}
print '</div>';

print '<div class="fichecenter">';

// ── LEFT: Payslips ────────────────────────────────────────────────────────────
// Only with a payroll view right: without it payslip_card.php and export/pdf_payslip.php
// answer 403, so neither the salary figures nor the links to them are shown.
if ($showPayroll) {
	print '<div class="fichehalfleft">';
	print '<h3><i class="fas fa-file-invoice-dollar"></i> '.$langs->trans('MyPayslips').'</h3>';
	if (empty($payslips)) {
		print '<div class="info">'.$langs->trans('NoPayslipsYet').'</div>';
	} else {
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre"><td>'.$langs->trans('Period').'</td><td class="right">'.$langs->trans('GrossSalary').'</td><td class="right">'.$langs->trans('NetPay').'</td><td class="center">'.$langs->trans('Status').'</td><td></td></tr>';
		foreach (array_slice($payslips, 0, 12) as $ps) {
			$monthLabel = sprintf('%04d-%02d', (int)$ps->pay_year, (int)$ps->pay_month);
			$statusClass = ((string)$ps->status === 'paid') ? 'badge-status5' : 'badge-status4';
			print '<tr class="oddeven">';
			print '<td>'.$monthLabel.'</td>';
			print '<td class="right">'.price((float)$ps->gross_salary).'</td>';
			print '<td class="right"><b>'.price((float)$ps->net_pay).'</b></td>';
			print '<td class="center"><span class="badge '.$statusClass.'">'.dol_escape_htmltag($langs->trans(ucfirst((string)$ps->status))).'</span></td>';
			print '<td>';
			// Finalised payslips (approved / paid) only - the query already filtered the rows
			if (in_array((string)$ps->status, array('approved', 'paid'), true)) {
				print '<a href="export/pdf_payslip.php?id='.(int)$ps->rowid.'" target="_blank" title="'.$langs->trans('DownloadPDF').'" class="paddingleftnull">';
				print '<i class="fas fa-download" style="color:#e74c3c"></i></a>';
			}
			print '<a href="payslip_card.php?id='.(int)$ps->rowid.'" class="paddingleftnull" title="'.$langs->trans('View').'" style="margin-left:6px">';
			print '<i class="fas fa-eye" style="color:#2980b9"></i></a>';
			print '</td>';
			print '</tr>';
		}
		print '</table>';
	}
	print '</div>';
}

// ── RIGHT: AIS + Leave + Claims ───────────────────────────────────────────────
// Without the payslip column this block takes the left half (a lone right float would
// leave the left half of the page empty).
print '<div class="'.($showPayroll ? 'fichehalfright' : 'fichehalfleft').'">';

// AIS records (salary figures: same payroll view right as the payslips)
if ($showPayroll) {
	print '<h3><i class="fas fa-chart-bar"></i> '.$langs->trans('MyAISRecords').'</h3>';
	if (empty($aisRows)) {
		print '<div class="info">'.$langs->trans('NoAISDataYet').'</div>';
	} else {
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre"><td>YA</td><td class="right">'.$langs->trans('GrossSalary').'</td><td class="right">'.$langs->trans('TaxableIncome').'</td><td class="right">'.$langs->trans('EmployeeCPF').'</td><td class="center">'.$langs->trans('Status').'</td></tr>';
		foreach ($aisRows as $ais) {
			if ((string)$ais->status === 'approver_confirmed') {
				$sClass = 'badge-status4';
				$sLabel = $langs->trans('Confirmed');
			} elseif ((string)$ais->status === 'manager_reviewed') {
				$sClass = 'badge-status1';
				$sLabel = $langs->trans('ManagerReviewed');
			} else { // unexpected status: neutral badge carrying the raw value (draft rows are never selected)
				$sClass = 'badge-status0';
				$sLabel = ucfirst(str_replace('_', ' ', (string)$ais->status));
			}
			print '<tr class="oddeven">';
			print '<td><b>YA '.(int)$ais->year_of_assessment.'</b></td>';
			print '<td class="right">'.price((float)$ais->gross_salary).'</td>';
			print '<td class="right">'.price((float)$ais->taxable_income).'</td>';
			print '<td class="right">'.price((float)$ais->employee_cpf).'</td>';
			print '<td class="center"><span class="badge '.$sClass.'">'.dol_escape_htmltag($sLabel).'</span></td>';
			print '</tr>';
		}
		print '</table>';
	}
}

// Leave summary (only when a leave page is reachable for this user)
if ($showLeave) {
	print '<br><h3><i class="fas fa-umbrella-beach"></i> '.$langs->trans('MyLeave').' '.$leaveYear.'</h3>';
	print '<div style="display:flex;gap:10px;margin-bottom:15px">';
	print '<div style="flex:1;text-align:center;background:#e8f5e9;border-radius:6px;padding:10px">';
	print '<div style="font-size:1.5em;font-weight:bold;color:#27ae60">'.$approvedLeave.'d</div>';
	print '<div style="font-size:0.8em;color:#666">'.$langs->trans('Approved').'</div></div>';
	$pendingLeave = $leaveData ? (float)$leaveData->pending_days : 0;
	print '<div style="flex:1;text-align:center;background:#fff8e1;border-radius:6px;padding:10px">';
	print '<div style="font-size:1.5em;font-weight:bold;color:#f39c12">'.$pendingLeave.'d</div>';
	print '<div style="font-size:0.8em;color:#666">'.$langs->trans('Pending').'</div></div>';
	print '</div>';
	// Module page when the module leave scope allows it; the core page only with the core right
	if ($leaveScope !== '') {
		print '<a href="leave_list.php" class="butAction" style="font-size:0.85em">'.$langs->trans('ManageMyLeave').'</a>';
	} else {
		print '<a href="'.DOL_URL_ROOT.'/holiday/list.php?mode=mine" class="butAction" style="font-size:0.85em">'.$langs->trans('ManageMyLeave').'</a>';
	}
}

// Recent claims (only when a claims page is reachable for this user)
if ($showClaims) {
	print '<br><h3><i class="fas fa-receipt"></i> '.$langs->trans('MyRecentClaims').'</h3>';
	if (empty($claims)) {
		print '<div class="info">'.$langs->trans('NoClaimsYet').'</div>';
	} elseif ($claimsSource === 'module') {
		// Module claims (llx_sgpayroll_claims): string statuses, same labels and badges as claims_list.php
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre"><td>'.$langs->trans('ClaimDate').'</td><td>'.$langs->trans('Category').'</td><td class="right">'.$langs->trans('ClaimAmount').'</td><td class="center">'.$langs->trans('Status').'</td></tr>';
		$claimStatusLang  = array('draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'rejected' => 'Refused', 'paid' => 'Paid');
		$claimStatusBadge = array('draft' => 'badge-status0', 'submitted' => 'badge-status4', 'approved' => 'badge-status1', 'rejected' => 'badge-status8', 'paid' => 'badge-status9');
		foreach ($claims as $c) {
			$stKey  = (string) $c->status;
			$stLang = isset($claimStatusLang[$stKey]) ? $claimStatusLang[$stKey] : ucfirst($stKey);
			$stCls  = isset($claimStatusBadge[$stKey]) ? $claimStatusBadge[$stKey] : 'badge-status1';
			print '<tr class="oddeven">';
			print '<td>'.dol_escape_htmltag(dol_print_date($db->jdate($c->claim_date), 'day')).'</td>';
			print '<td>'.dol_escape_htmltag($c->category).'</td>';
			print '<td class="right">'.price((float) $c->amount).'</td>';
			print '<td class="center"><span class="badge '.$stCls.'">'.dol_escape_htmltag($langs->trans($stLang)).'</span></td>';
			print '</tr>';
		}
		print '</table>';
	} else {
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre"><td>'.$langs->trans('Ref').'</td><td class="right">'.$langs->trans('Amount').'</td><td class="center">'.$langs->trans('Status').'</td></tr>';
		$claimStatusMap = array(0=>'Draft',2=>'Validated',4=>'Cancelled',5=>'Approved',6=>'Paid',99=>'Refused');
		foreach ($claims as $c) {
			$stTxt = $claimStatusMap[(int)$c->fk_statut] ?? 'Unknown';
			$stCls = in_array((int)$c->fk_statut, array(5, 6)) ? 'badge-status4' : 'badge-status1';
			// The core expense report card opens only with the matching core right
			$refHtml = dol_escape_htmltag($c->ref);
			if ($canCoreClaims) {
				$refHtml = '<a href="'.DOL_URL_ROOT.'/expensereport/card.php?id='.(int)$c->rowid.'">'.$refHtml.'</a>';
			}
			print '<tr class="oddeven">';
			print '<td>'.$refHtml.'</td>';
			print '<td class="right">'.price((float)$c->total_ttc).'</td>';
			print '<td class="center"><span class="badge '.$stCls.'">'.dol_escape_htmltag($langs->trans($stTxt)).'</span></td>';
			print '</tr>';
		}
		print '</table>';
	}
	// Module page when the module claims scope allows it; the core page only with the core right
	if ($claimsScope !== '') {
		print '<br><a href="claims_list.php?fk_user='.$fkUser.'" class="butAction" style="font-size:0.85em">'.$langs->trans('ManageMyClaims').'</a>';
	} else {
		print '<br><a href="'.DOL_URL_ROOT.'/expensereport/list.php?mode=mine" class="butAction" style="font-size:0.85em">'.$langs->trans('ManageMyClaims').'</a>';
	}
}

print '</div>'; // fichehalfright
print '</div>'; // fichecenter

// ── Information change request ────────────────────────────────────────────────
print '<br><hr>';
print '<h3><i class="fas fa-edit"></i> '.$langs->trans('RequestInfoChange').'</h3>';
print '<div class="info" style="margin-bottom:10px">'.$langs->trans('RequestInfoChangeNote').'</div>';
print '<form method="POST" action="employee_portal.php">';
print '<input type="hidden" name="action" value="submit_change_request">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<table class="border tableforfield" style="width:60%">';
print '<tr><td class="titlefield">'.$langs->trans('RequestType').'</td><td>';
print '<select name="request_type" class="flat">';
$requestTypes = array(
	'bank_info'    => $langs->trans('BankInfoChange'),
	'address'      => $langs->trans('AddressChange'),
	'emergency'    => $langs->trans('EmergencyContactChange'),
	'tax_residency'=> $langs->trans('TaxResidencyChange'),
	'other'        => $langs->trans('OtherChange'),
);
foreach ($requestTypes as $v => $l) {
	print '<option value="'.$v.'">'.dol_escape_htmltag($l).'</option>';
}
print '</select></td></tr>';
print '<tr><td>'.$langs->trans('Details').'</td><td>';
print '<textarea name="request_note" rows="4" class="flat" style="width:100%" placeholder="'.$langs->trans('DescribeYourRequest').'..."></textarea>';
print '</td></tr>';
print '</table>';
print '<div class="tabsAction"><button type="submit" class="butAction"><i class="fas fa-paper-plane"></i> '.$langs->trans('SubmitRequest').'</button></div>';
print '</form>';

print '</div>'; // fiche

llxFooter();
$db->close();
