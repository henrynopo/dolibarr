<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */
/** \file admin/setup.php — Module admin configuration */

$res = 0;
if (!$res && file_exists("../../main.inc.php"))    { $res = @include '../../main.inc.php'; }
if (!$res && file_exists("../../../main.inc.php"))  { $res = @include '../../../main.inc.php'; }
if (!$res && file_exists("../../../../main.inc.php")){ $res = @include '../../../../main.inc.php'; }
if (!$res) die('Cannot load main.inc.php');

// Entry gate (first statement after the loader): administrators only (internal users), module enabled
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0 || empty($user->admin)) {
	accessforbidden();
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
$libPath = dol_buildpath('/sghr/lib/sghr.lib.php', 0);
if (file_exists($libPath)) require_once $libPath;

// Entry gate: top of this file.

// Accounting: use chart of accounts for GL fields when module is enabled
$useAccountingSelect = isModEnabled('accounting');
if ($useAccountingSelect) {
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.formaccounting.class.php';
	$formaccounting = new FormAccounting($db);
}
$glAccountConsts = array('SGHR_GL_SALARY', 'SGHR_GL_CPF_PAYABLE', 'SGHR_GL_SDL_PAYABLE', 'SGHR_GL_BANK');

// Correctly load languages even if in custom folder
$langs->loadLangs(array('sghr@sghr', 'admin'));

$action = GETPOST('action', 'alpha');

// Write actions require a POST request with a valid CSRF token (a plain GET link must never trigger them)
if (in_array($action, array('save'), true) && ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyToken(GETPOST('token', 'aZ09')))) {
	setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	$action = '';
}

// ── SAVE SETTINGS ─────────────────────────────────────────────────────────────
if ($action === 'save') {
	$consts = array(
		'SGHR_COMPANY_UEN',
		'SGHR_CPF_ACCOUNT',
		'SGHR_GLOBAL_WEEKLY_SCHEDULE',
		'SGHR_WORKING_HOURS_PER_DAY',
		'SGHR_FWL_SECTOR',
		'SGHR_GL_SALARY',
		'SGHR_GL_CPF_PAYABLE',
		'SGHR_GL_SDL_PAYABLE',
		'SGHR_GL_BANK',
		'SGHR_DEFAULT_PAYMENT_DAY',
		'SGHR_NAME_DISPLAY_ORDER',
		'SGHR_SEND_PAYSLIP_EMAIL',
		'SGHR_EMAIL_SUBJECT',
		'SGHR_EMAIL_BODY',
	);
	// Settings with a fixed list of values (the form only offers these) and settings that must stay numeric
	$allowedValues = array(
		'SGHR_FWL_SECTOR' => array('', 'services', 'construction', 'marine', 'process'),
		'SGHR_NAME_DISPLAY_ORDER' => array('lastname_firstname', 'firstname_lastname'),
	);
	$numericConsts = array('SGHR_WORKING_HOURS_PER_DAY', 'SGHR_DEFAULT_PAYMENT_DAY');
	$inputError = 0;
	$values = array();
	foreach ($consts as $c) {
		$val = GETPOST($c, 'alphanohtml');
		if (in_array($c, $numericConsts, true) && $val !== '' && !is_numeric($val)) $inputError++;
		if (isset($allowedValues[$c]) && !in_array($val, $allowedValues[$c], true)) $inputError++;
		$values[$c] = $val;
	}
	if ($inputError) {
		setEventMessages($langs->trans('ErrorBadParameters'), null, 'errors');
	} else {
		foreach ($values as $c => $val) {
			dolibarr_set_const($db, $c, $val, 'chaine', 0, '', $conf->entity);
		}
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	}
	header('Location: setup.php'); exit;
}

// ── PAGE ─────────────────────────────────────────────────────────────────────
llxHeader('', $langs->trans('SGPayrollSetup'), '');
$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('SGPayrollSetup'), $linkback, 'sghr@sghr');

// Tabs (use full admin head so Cost Centres + Schedule Presets are visible)
$head = sghrAdminPrepareHead();
print dol_get_fiche_head($head, 'setup', $langs->trans('SGPayrollSetup'), -1, 'sghr@sghr');

// ── REQUIRED STEPS AFTER ACTIVATION (do these first when installing the module) ──
$activationTitle = $langs->trans('ActivationStepsTitle');
if ($activationTitle === 'ActivationStepsTitle') {
	$activationTitle = 'Required steps after activation';
}
print '<div class="fichecenter">';
print '<div class="info" style="margin-bottom:1em">';
print '<strong>'.$activationTitle.'</strong>';
print '<p class="opacitymedium small">'.($langs->trans('ActivationStepsIntro') !== 'ActivationStepsIntro' ? $langs->trans('ActivationStepsIntro') : 'Complete these in order when you first enable SG Payroll on a new system.').'</p>';
print '</div>';

// Step 1: Install/Upgrade tables — now points to the SQL Upgrade Runner.
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td style="width:2em">1</td><td><b>'.$langs->trans('DatabaseInstall').'</b></td></tr>';
print '<tr class="oddeven"><td></td><td>';
print '<p class="opacitymedium">'.($langs->trans('DatabaseInstallDesc') !== 'DatabaseInstallDesc' ? $langs->trans('DatabaseInstallDesc') : 'Creates all required SG Payroll tables in this database. Run this first.').'</p>';
print '<a href="upgrade_sql.php" class="butAction"><i class="fas fa-database"></i> '.($langs->trans('SqlUpgradeRunner') !== 'SqlUpgradeRunner' ? $langs->trans('SqlUpgradeRunner') : 'SQL Upgrade Runner').'</a>';
print '</td></tr>';
print '</table></div>';

// Step 2: CPF ExtraFields (expense report line checkbox).
// The extrafield registration is performed by llx_sgpayroll_upgrade_6a.sql,
// so we now direct admins to the SQL Upgrade Runner instead of the legacy
// upgrade_6a_extrafields.php entry point.
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td style="width:2em">2</td><td><b>'.($langs->trans('RegisterCpfExtraFields') !== 'RegisterCpfExtraFields' ? $langs->trans('RegisterCpfExtraFields') : 'Register CPF ExtraFields').'</b></td></tr>';
print '<tr class="oddeven"><td></td><td>';
print '<p class="opacitymedium">'.($langs->trans('RegisterCpfExtraFieldsDesc') !== 'RegisterCpfExtraFieldsDesc' ? $langs->trans('RegisterCpfExtraFieldsDesc') : 'Adds the <code>is_cpf_liable</code> checkbox on Expense Report lines so payroll can treat claims as CPF-liable income.').'</p>';
print '<a href="upgrade_sql.php" class="butAction"><i class="fas fa-tags"></i> '.($langs->trans('SqlUpgradeRunner') !== 'SqlUpgradeRunner' ? $langs->trans('SqlUpgradeRunner') : 'SQL Upgrade Runner').'</a>';
print '</td></tr>';
print '</table></div>';

// Step 3: Public holidays (optional — seeded by step 1, link for maintenance)
$dictUrl = DOL_URL_ROOT.'/admin/dict.php?mainmenu=home&leftmenu=setup&tabname=c_hrm_public_holiday';
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td style="width:2em">3</td><td><b>'.($langs->trans('PublicHolidays') !== 'PublicHolidays' ? $langs->trans('PublicHolidays') : 'Public holidays').' (Singapore)</b> <span class="opacitymedium">— '.($langs->trans('Optional') !== 'Optional' ? $langs->trans('Optional') : 'optional').'</span></td></tr>';
print '<tr class="oddeven"><td></td><td>';
print '<p class="opacitymedium">'.($langs->trans('PublicHolidaysDesc') !== 'PublicHolidaysDesc' ? $langs->trans('PublicHolidaysDesc') : 'Step 1 already seeds Singapore public holidays. Use the link below to review or update them by year (working-day and PH OT calculations use this dictionary).').'</p>';
print '<a href="'.$dictUrl.'" target="_blank" class="butAction"><i class="fas fa-calendar-alt"></i> Setup → Dictionary → Public holidays</a>';
print '</td></tr>';
print '</table></div>';

print '</div>'; // fichecenter

// ── CONFIGURATION (company-specific, can be done after activation) ──
$configTitle = $langs->trans('ConfigurationSection');
if ($configTitle === 'ConfigurationSection') {
	$configTitle = 'Configuration';
}
print '<hr style="margin:1.5em 0">';
print '<div class="fichecenter">';
print '<p class="opacitymedium"><strong>'.$configTitle.'</strong> — '.($langs->trans('ConfigurationSectionDesc') !== 'ConfigurationSectionDesc' ? $langs->trans('ConfigurationSectionDesc') : 'Company UEN, CPF account, schedules, GL accounts, etc. Fill in when ready.').'</p>';
print '<form method="POST" action="setup.php">';
print '<input type="hidden" name="action" value="save"><input type="hidden" name="token" value="'.newToken().'">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td class="fieldrequired">'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';

$settings = array(
	'SGHR_COMPANY_UEN'           => array($langs->trans('CompanyUen'),          'text'),
	'SGHR_CPF_ACCOUNT'           => array($langs->trans('CpfAccount'),          'text'),
	'SGHR_GLOBAL_WEEKLY_SCHEDULE'=> array($langs->trans('GlobalWeeklySchedule').' <i class="fas fa-info-circle opacitymedium" title="'.dol_escape_htmltag($langs->trans('GlobalWeeklyScheduleHelp')).'"></i>', 'text'),
	'SGHR_WORKING_HOURS_PER_DAY' => array($langs->trans('WorkingHoursPerDay'),  'int'),
	'SGHR_FWL_SECTOR'            => array($langs->trans('FwlSector'),           array(''=>'(Select sector)','services'=>'Services','construction'=>'Construction','marine'=>'Marine / Offshore','process'=>'Process')),
	'SGHR_GL_SALARY'             => array($langs->trans('GlSalary').' <i class="fas fa-info-circle opacitymedium" title="'.dol_escape_htmltag($langs->trans('GlSalaryHelp')).'"></i>', 'text'),
	'SGHR_GL_CPF_PAYABLE'        => array($langs->trans('GlCpfPayable'),        'text'),
	'SGHR_GL_SDL_PAYABLE'        => array($langs->trans('GlSdlPayable'),        'text'),
	'SGHR_GL_BANK'               => array($langs->trans('GlBank'),              'text'),
	'SGHR_DEFAULT_PAYMENT_DAY'   => array($langs->trans('DefaultPaymentDay'),   'int'),
	'SGHR_NAME_DISPLAY_ORDER'    => array($langs->trans('NameDisplayOrder').' <i class="fas fa-info-circle opacitymedium" title="'.dol_escape_htmltag($langs->trans('NameDisplayOrderHelp')).'"></i>', array('lastname_firstname'=>$langs->trans('NameDisplayLastFirst'), 'firstname_lastname'=>$langs->trans('NameDisplayFirstLast'))),
	// Email notification settings
	'SGHR_SEND_PAYSLIP_EMAIL'    => array($langs->trans('AutoSendPayslipEmail').': <small class="opacitymedium">'.$langs->trans('AutoSendPayslipEmailHelp').'</small>', 'boolean'),
	'SGHR_EMAIL_SUBJECT'         => array($langs->trans('EmailSubjectTemplate').': <small class="opacitymedium">'.$langs->trans('EmailSubjectTemplateHelp').'</small>', 'text'),
	'SGHR_EMAIL_BODY'            => array($langs->trans('EmailBodyTemplate').': <small class="opacitymedium">'.$langs->trans('EmailBodyTemplateHelp').'</small>', 'textarea'),
);

foreach ($settings as $constName => $def) {
	list($label, $type) = $def;
	$curVal = getDolGlobalString($constName);
	if ($constName === 'SGHR_NAME_DISPLAY_ORDER' && $curVal === '') {
		$curVal = 'lastname_firstname';
	}
	print '<tr class="oddeven"><td>'.$label.'</td><td>';
	if ($type === 'boolean') {
		$checked = (getDolGlobalInt($constName) == 1) ? ' checked' : '';
		print '<input type="hidden" name="'.$constName.'" value="0">';
		print '<input type="checkbox" name="'.$constName.'" value="1" class="flat"'.$checked.'>';
	} elseif (is_array($type)) {
		print '<select name="'.$constName.'" class="flat">';
		foreach ($type as $v=>$l) print '<option value="'.$v.'"'.($v==$curVal?' selected':'').'>'.dol_escape_htmltag($l).'</option>';
		print '</select>';
	} elseif (in_array($constName, $glAccountConsts, true) && $useAccountingSelect && !empty($formaccounting)) {
		// GL account: dropdown from chart of accounts (select_in=1, select_out=1 => use account_number)
		$sel = $formaccounting->select_account($curVal, $constName, 1, array(), 1, 1);
		if ($sel === -1) {
			print '<input type="text" name="'.$constName.'" value="'.dol_escape_htmltag($curVal).'" class="flat" style="width:300px">';
			$langs->load("errors");
			print ' <span class="opacitymedium">'.$langs->trans("ErrorYouMustFirstSetupYourChartOfAccount").'</span>';
		} else {
			print $sel;
		}
	} else {
		$inputVal = $curVal;
		if ($constName === 'SGHR_EMAIL_SUBJECT' && $inputVal === '') {
			$inputVal = '[Payslip] {COMPANY} - {employee} - {PERIOD}';
		}
		if ($type === 'textarea') {
			print '<textarea name="'.$constName.'" rows="4" class="flat" style="width:400px">'.dol_escape_htmltag($inputVal).'</textarea>';
		} else {
			print '<input type="'.($type==='int'?'number':'text').'" name="'.$constName.'" value="'.dol_escape_htmltag($inputVal).'" class="flat" style="width:300px">';
		}
		if ($constName === 'SGHR_GLOBAL_WEEKLY_SCHEDULE') {
			print '<div class="opacitymedium small paddingtop" style="max-width:500px">'.nl2br(dol_escape_htmltag($langs->trans('GlobalWeeklyScheduleHelp'))).'</div>';
		}
		if (in_array($constName, $glAccountConsts, true) && !$useAccountingSelect) {
			print ' <span class="opacitymedium small">('.$langs->trans('EnableAccountingModuleToSelectFromChart').')</span>';
		}
	}
	print '</td></tr>';
}
print '</table>';
print '<div class="tabsAction"><input type="submit" value="'.$langs->trans('Save').'" class="butAction"></div>';
print '</form>';
print '</div>'; // fichecenter

// ── ABOUT ────────────────────────────────────────────────────────────────────
$aboutTitle = $langs->trans('SGPayrollAboutTitle');
if ($aboutTitle === 'SGPayrollAboutTitle') $aboutTitle = 'About SG Payroll';
$aboutDesc = $langs->trans('SGPayrollAboutDesc');
if ($aboutDesc === 'SGPayrollAboutDesc') {
	$aboutDesc = 'Singapore payroll localization for Dolibarr: CPF (OW/AW), SDL/SHG/FWL, IRAS AIS (IR8A/IR21), payroll runs & payslips, and employee self-service.';
}
$aboutNote = $langs->trans('SGPayrollAboutNote');
if ($aboutNote === 'SGPayrollAboutNote') {
	$aboutNote = 'Regulatory rules change over time. Always validate exports and rates against the latest MOM/IRAS/CPF Board publications.';
}
print '<hr style="margin:1.5em 0">';
print '<div class="fichecenter">';
print '<div class="titre">'.$aboutTitle.'</div>';
print '<p class="opacitymedium" style="max-width:1100px">'.$aboutDesc.'</p>';
print '<p class="opacitymedium small" style="max-width:1100px"><strong>Note:</strong> '.$aboutNote.'</p>';
print '</div>';

print '<hr>';
print '<div>'.sgpayroll_portal_links('setup').'</div>';

print dol_get_fiche_end();
llxFooter(); $db->close();
