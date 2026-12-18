<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */

/**
 * \file        lib/sghr.lib.php
 * \ingroup sghr
 * \brief       Shared utility functions for sgpayroll module
 */

/**
 * Build the breadcrumb array for module pages.
 *
 * @param  Translate  $langs
 * @param  string     $pagename  Key for current page label
 * @return array
 */
function sghr_prepare_head($langs, $pagename = '')
{
	$h = 0;
	$head = array();
	// Add tabs if needed later
	return $head;
}

/**
 * Prepare head/tabs for SGPayroll admin pages.
 *
 * This is used by admin pages calling dol_fiche_head(). If this function is missing,
 * Dolibarr may show a blank page when display_errors is disabled (fatal error).
 *
 * @return array
 */
function sghrAdminPrepareHead()
{
	global $langs;

	$head = array();
	$h = 0;

	$head[$h][0] = 'setup.php';
	$head[$h][1] = '<span class="fas fa-cogs fa-fw"></span> '.$langs->trans('GeneralSettings');
	$head[$h][2] = 'setup';
	$h++;

	$head[$h][0] = 'cpfrates.php';
	$head[$h][1] = '<span class="fas fa-percent fa-fw"></span> '.$langs->trans('CpfRateTable');
	$head[$h][2] = 'cpfrates';
	$h++;

	$head[$h][0] = 'setup_statutory_rates.php';
	$head[$h][1] = '<span class="fas fa-coins fa-fw"></span> '.$langs->trans('StatutoryRates');
	$head[$h][2] = 'statutory_rates';
	$h++;

	$head[$h][0] = 'setup_costcentres.php';
	$head[$h][1] = '<span class="fas fa-sitemap fa-fw"></span> '.$langs->trans('CostCentres');
	$head[$h][2] = 'costcentres';
	$h++;

	$head[$h][0] = 'setup_schedule_presets.php';
	$head[$h][1] = '<span class="fas fa-calendar-week fa-fw"></span> '.$langs->trans('SchedulePresets');
	$head[$h][2] = 'schedule_presets';
	$h++;

	$head[$h][0] = 'upgrade_sql.php';
	$head[$h][1] = '<span class="fas fa-database fa-fw"></span> '.$langs->trans('SqlUpgradeRunner');
	$head[$h][2] = 'upgrade';
	$h++;

	return $head;
}

/**
 * Prepare head for employee profile tabs. Only the tabs the current user is
 * allowed to open are returned, so nobody lands on an "access denied" page.
 *
 * @param  int  $fkUser  Employee user ID
 * @param  User $user    Current user (defaults to the global $user)
 * @return array         Tabs array for dol_get_fiche_head()
 */
function sghr_employee_prepare_head($fkUser, $user = null)
{
	global $db, $langs;

	if (!is_object($user) && isset($GLOBALS['user']) && is_object($GLOBALS['user'])) $user = $GLOBALS['user'];
	$fkUser = (int) $fkUser;
	$self = (is_object($user) && (int) $user->id === $fkUser);
	$isAdmin = (is_object($user) && !empty($user->admin));
	$hasDb = (is_object($db) && is_object($user));
	$otherParam = $self ? '' : '?fk_user='.$fkUser;

	$head = array();
	// The card page has its own gate (admin, employee read/write, or own record with a
	// self-service right): the tab is only offered when that gate will let this viewer in.
	$canOpenCard = $isAdmin
		|| (is_object($user) && ($user->hasRight('sghr', 'employee', 'read') || $user->hasRight('sghr', 'employee', 'write')))
		|| ($self && $hasDb && sghr_has_selfservice_access($db, $user));
	if ($canOpenCard) {
		$head[0] = array('employee_card.php?fk_user='.$fkUser, $langs->trans('SGPayroll'), 'hr');
	}

	// Tabs 1-3 depend on the scope over THIS employee (own / subordinates / all), never on the global scope alone:
	// a team manager gets them for each subordinate only, a self-service user for own record only.
	if ($hasDb && sghr_can_view_user($db, $user, 'payroll', $fkUser)) {
		$head[1] = array($self ? 'payslip_list.php?mode=own' : 'payslip_list.php'.$otherParam, $langs->trans($self ? 'MyPayslips' : 'SghrPayslips'), 'payslips');
	}
	if ($hasDb && sghr_can_view_user($db, $user, 'leave', $fkUser)) {
		$head[2] = array('leave_list.php'.$otherParam, $langs->trans($self ? 'SghrMyLeave' : 'Leave'), 'leave');
	}
	if ($hasDb && sghr_can_view_user($db, $user, 'claims', $fkUser)) {
		$head[3] = array('claims_list.php'.$otherParam, $langs->trans($self ? 'SghrMyClaims' : 'ExpenseClaims'), 'claims');
	}
	if (is_object($user) && ($isAdmin || $self || $user->hasRight('user', 'user', 'read'))) {
		$head[4] = array(dol_buildpath('/user/card.php', 1).'?id='.$fkUser.'&action=view&mainmenu=hrm', $langs->trans('HRProfile'), 'profile');
	}
	if ((isModEnabled('hrm') || isModEnabled('skills')) && is_object($user) && ($isAdmin || $user->hasRight('hrm', 'all', 'read'))) {
		$head[5] = array(dol_buildpath('/hrm/skill_tab.php', 1).'?id='.$fkUser.'&objecttype=user', $langs->trans('Skills'), 'skills');
	}
	if ($hasDb && sghr_can_view_employee_documents($db, $user, $fkUser)) {
		$head[7] = array('documents_list.php?fk_user='.$fkUser, $langs->trans('Documents'), 'docs');
	}
	return $head;
}

/**
 * Return month selector HTML.
 *
 * @param  int     $selected   Currently selected month (1–12)
 * @param  string  $name       HTML element name
 * @return string  HTML select element
 */
function sghr_select_month($selected, $name = 'pay_month')
{
	global $langs;
	$months = array(1=>'January',2=>'February',3=>'March',4=>'April',
	                5=>'May',6=>'June',7=>'July',8=>'August',
	                9=>'September',10=>'October',11=>'November',12=>'December');
	$html = '<select name="'.$name.'" class="flat">';
	foreach ($months as $num => $label) {
		$html .= '<option value="'.$num.'"'.($num == $selected ? ' selected' : '').'>'.$langs->trans($label).'</option>';
	}
	$html .= '</select>';
	return $html;
}

/**
 * Return CSS badge class for a payroll status string.
 *
 * @param  string  $status  draft|submitted|approved|paid
 * @return string  Dolibarr badge class
 */
function sghr_status_class($status)
{
	$map = array(
		'draft'     => 'badge-status0',
		'submitted' => 'badge-status1', 
		'approved'  => 'badge-status4', // User explicitly stated badge-status4 is the standard green
		'paid'      => 'badge-status5', 
	);
	return $map[$status] ?? 'badge-status0';
}

/**
 * Get the holiday type rowid for Annual Leave (AL) from c_holiday_types.
 * Used to read/update AL balance in llx_holiday_users.
 *
 * @param  DoliDB  $db
 * @return int     0 if not found or holiday module disabled
 */
function sghr_get_al_type_id($db)
{
	if (!isModEnabled('holiday')) return 0;
	$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."c_holiday_types WHERE code IN ('AL','al') AND active = 1 LIMIT 1";
	$res = $db->query($sql);
	if ($res && $obj = $db->fetch_object($res)) return (int)$obj->rowid;
	return 0;
}

/**
 * Get the Annual Leave (AL) balance for a user from HRM holiday_users.
 * Returns the nb_holiday for the AL type (balance of leave).
 *
 * @param  DoliDB  $db
 * @param  int     $userId  Dolibarr user ID
 * @return float   AL balance in days (0 if no holiday module or no row)
 */
function sghr_get_al_balance_from_hrm($db, $userId)
{
	$userId = (int)$userId;
	if ($userId <= 0) return 0.0;
	$alTypeId = sghr_get_al_type_id($db);
	if ($alTypeId <= 0) return 0.0;
	$sql = "SELECT nb_holiday FROM ".MAIN_DB_PREFIX."holiday_users";
	$sql .= " WHERE fk_user = ".$userId." AND fk_type = ".$alTypeId;
	$res = $db->query($sql);
	if ($res && $obj = $db->fetch_object($res)) return (float)$obj->nb_holiday;
	return 0.0;
}

/**
 * Deduct Annual Leave balance in HRM after AL encashment in payroll.
 * Call after successfully saving a payslip that has al_days_encash > 0.
 * For edits: pass delta (new_days - old_days) so balance is adjusted by the difference.
 *
 * @param  DoliDB  $db
 * @param  int     $userId   Dolibarr user ID
 * @param  float   $daysDelta  Days to deduct (positive) or add back (negative)
 * @return int     1=OK, 0=no change, -1=error
 */
function sghr_deduct_al_balance_hrm($db, $userId, $daysDelta)
{
	$userId = (int)$userId;
	if ($userId == 0 || (float)$daysDelta == 0) return 0;
	$alTypeId = sghr_get_al_type_id($db);
	if ($alTypeId <= 0) return 0;
	if (!class_exists('Holiday')) require_once DOL_DOCUMENT_ROOT.'/holiday/class/holiday.class.php';
	$holiday = new Holiday($db);
	$current = $holiday->getCPforUser($userId, $alTypeId);
	if ($current === null) $current = 0;
	$newBalance = max(0.0, (float)$current - (float)$daysDelta);
	$res = $holiday->updateSoldeCP($userId, $newBalance, $alTypeId);
	return $res;
}

/**
 * Reverse of SghrCalc::calculateALEncashment(): the number of AL encashment days carried by a
 * stored payslip line. The line only stores the amount, so the days it has deducted from the
 * HRM balance (sghr_deduct_al_balance_hrm) are recovered from amount / daily rate. They must be
 * given back whenever the line is recomputed with other days or is deleted.
 * Always pass the STORED basic salary and work days of the line: they are the ones the amount
 * was computed with.
 *
 * @param  float|string  $alAmount     Stored al_encashment of the line
 * @param  float|string  $basicSalary  Stored basic_salary of the line
 * @param  float|string  $workDays     Stored work_days of the line
 * @return float                       Days, 0.0 when the line carries no encashment
 */
function sghr_al_days_from_amount($alAmount, $basicSalary, $workDays)
{
	$alAmount = (float) $alAmount;
	$basic = (float) $basicSalary;
	$wd = (float) $workDays;
	if ($alAmount <= 0 || $basic <= 0 || $wd <= 0) return 0.0;

	return round($alAmount / ($basic / $wd), 2);
}

/**
 * Round-down to nearest dollar for IRAS IR8A income fields (Salary, Bonus, Director's Fees, etc.).
 * @see https://www.iras.gov.sg/.../submit-employment-income-records
 *
 * @param  float|string  $amount  Raw amount
 * @return float  Amount rounded down to whole dollar
 */
function sghr_round_iras_income($amount)
{
	return floor((float) $amount);
}

/**
 * Round-up to nearest dollar for IRAS IR8A deduction fields (CPF, Donations, etc.).
 * @see https://www.iras.gov.sg/.../submit-employment-income-records
 *
 * @param  float|string  $amount  Raw amount
 * @return float  Amount rounded up to whole dollar
 */
function sghr_round_iras_deduction($amount)
{
	return ceil((float) $amount);
}

/**
 * Rebuild (upsert) AIS review rows from payroll records for a given income year.
 * All income and deduction amounts are rounded to nearest dollar per IRAS IR8A requirements.
 *
 * Called from iras_ais_review.php "Refresh from Payroll" action.
 * Bulk implementation: one aggregate query, one allowance query, one preload of the
 * existing rows, then one multi-row upsert per batch of employees (no query per employee).
 *
 * @param  DoliDB  $db         Database handler
 * @param  int     $incomeYear e.g. 2025 (income earned)
 * @param  int     $ya         e.g. 2026 (Year of Assessment)
 * @param  User    $user       Current user
 * @return int                 Number of employee rows written (inserted or refreshed), -1 on SQL error
 */
function sgpayroll_rebuild_ais_rows($db, $incomeYear, $ya, $user)
{
	global $conf;

	$entity     = (int) $conf->entity;
	$incomeYear = (int) $incomeYear;
	$ya         = (int) $ya;

	$fromWhere  = " FROM ".MAIN_DB_PREFIX."sgpayroll_payroll_line pl";
	$fromWhere .= " INNER JOIN ".MAIN_DB_PREFIX."sgpayroll_payroll p ON p.rowid = pl.fk_payroll";
	$fromWhere .= " WHERE p.pay_year = ".$incomeYear;
	$fromWhere .= " AND pl.status IN ('approved','paid')";
	$fromWhere .= " AND p.entity = ".$entity;

	$sumFields = array(
		'ir8a_gross'   => 'SUM(COALESCE(pl.prorated_salary,0) + COALESCE(pl.al_encashment,0) + COALESCE(pl.other_aw,0))',
		'bonus'        => 'SUM(COALESCE(pl.bonus,0))',
		'commission'   => 'SUM(COALESCE(pl.commission,0))',
		'overtime_pay' => 'SUM(COALESCE(pl.overtime_pay,0))',
		'employee_cpf' => 'SUM(COALESCE(pl.employee_cpf,0))',
		'shg_mbmf'     => 'SUM(COALESCE(pl.shg_mbmf,0))',
		'shg_sinda'    => 'SUM(COALESCE(pl.shg_sinda,0))',
		'shg_cdac'     => 'SUM(COALESCE(pl.shg_cdac,0))',
		'shg_ecf'      => 'SUM(COALESCE(pl.shg_ecf,0))',
		'bik_value'    => 'SUM(COALESCE(pl.bik_value,0))',
	);

	// 1) One aggregate query for all employees of the income year
	$sql = "SELECT pl.fk_user";
	foreach ($sumFields as $alias => $expr) {
		$sql .= ", ".$expr." AS ".$alias;
	}
	$sql .= $fromWhere." GROUP BY pl.fk_user";

	$res = $db->query($sql);
	if (!$res) {
		dol_syslog(__FUNCTION__.' aggregate query failed: '.$db->lasterror(), LOG_ERR);
		return -1;
	}
	$rows = array();
	while ($obj = $db->fetch_object($res)) {
		$row = array('transport' => 0.0, 'other' => 0.0);
		foreach ($sumFields as $alias => $expr) {
			$row[$alias] = (float) $obj->$alias;
		}
		$rows[(int) $obj->fk_user] = $row;
	}
	$db->free($res);
	if (empty($rows)) {
		return 0;
	}

	// 2) One bulk query for the allowance lines. Transport vs other is decided from the label,
	//    so the lines are aggregated here and not with GROUP_CONCAT: that function is limited by
	//    group_concat_max_len and a truncated 12-month list silently dropped allowances.
	$sql = "SELECT pl.fk_user, pl.allowances_json".$fromWhere." AND pl.allowances_json IS NOT NULL";
	$res = $db->query($sql);
	if (!$res) {
		dol_syslog(__FUNCTION__.' allowance query failed: '.$db->lasterror(), LOG_ERR);
		return -1;
	}
	while ($obj = $db->fetch_object($res)) {
		$fkUser = (int) $obj->fk_user;
		if (!isset($rows[$fkUser])) {
			continue;
		}
		$lines = json_decode($obj->allowances_json, true);
		if (!is_array($lines)) {
			continue;
		}
		foreach ($lines as $line) {
			if (!is_array($line)) {
				continue;
			}
			$amount = (float) (isset($line['amount']) ? $line['amount'] : 0);
			$label  = strtolower(isset($line['label']) ? (string) $line['label'] : '');
			if (strpos($label, 'transport') !== false) {
				$rows[$fkUser]['transport'] += $amount;
			} else {
				$rows[$fkUser]['other'] += $amount;
			}
		}
	}
	$db->free($res);

	// 3) One preload of the existing rows: a confirmed row is never overwritten
	$sql = "SELECT fk_user, status FROM ".MAIN_DB_PREFIX."sgpayroll_ais_review";
	$sql .= " WHERE year_of_assessment = ".$ya." AND entity = ".$entity;
	$sql .= " AND fk_user IN (".implode(',', array_map('intval', array_keys($rows))).")";
	$res = $db->query($sql);
	if (!$res) {
		dol_syslog(__FUNCTION__.' preload query failed: '.$db->lasterror(), LOG_ERR);
		return -1;
	}
	$confirmed = array();
	while ($obj = $db->fetch_object($res)) {
		if ($obj->status === 'approver_confirmed') {
			$confirmed[(int) $obj->fk_user] = true;
		}
	}
	$db->free($res);

	// 4) One multi-row upsert per batch of employees
	$written = 0;
	$failed  = false;
	$batch   = array();
	foreach ($rows as $fkUser => $row) {
		if (isset($confirmed[$fkUser])) {
			continue;
		}
		$transport = $row['transport'];
		$other     = $row['other'];
		// IRAS: income fields round-down, deduction fields round-up (submit-employment-income-records)
		$batch[] = "(".(int) $fkUser.",".$ya.","
			.sghr_round_iras_income($row['ir8a_gross']).",".sghr_round_iras_income($row['bonus']).","
			.sghr_round_iras_income($row['commission']).",".sghr_round_iras_income($row['overtime_pay']).","
			.sghr_round_iras_income($transport).",".sghr_round_iras_income($other).","
			.sghr_round_iras_deduction($row['employee_cpf']).",".sghr_round_iras_deduction($row['shg_mbmf']).","
			.sghr_round_iras_deduction($row['shg_sinda']).",".sghr_round_iras_deduction($row['shg_cdac']).","
			.sghr_round_iras_deduction($row['shg_ecf']).",".sghr_round_iras_income($row['bik_value']).","
			.sghr_round_iras_income($row['ir8a_gross'] + $row['bonus'] + $row['commission'] + $row['overtime_pay'] + $transport + $other + $row['bik_value'])
			.",'draft',".$entity.")";
		if (count($batch) >= 500) {
			$result = sghr_ais_upsert_batch($db, $batch);
			if ($result < 0) {
				$failed = true;
			} else {
				$written += $result;
			}
			$batch = array();
		}
	}
	if (!empty($batch)) {
		$result = sghr_ais_upsert_batch($db, $batch);
		if ($result < 0) {
			$failed = true;
		} else {
			$written += $result;
		}
	}

	return $failed ? -1 : $written;
}

/**
 * One multi-row upsert of AIS review rows (called by sgpayroll_rebuild_ais_rows).
 * Only computed columns are written: manual columns of an existing row (director_fees,
 * gratuity, notes, reviewers, dates) are left untouched.
 *
 * @param  DoliDB $db      Database handler
 * @param  array  $values  Value tuples "(…)" built from cast values only
 * @return int             Number of tuples sent, -1 on SQL error
 */
function sghr_ais_upsert_batch($db, $values)
{
	$updated = array();
	$computed = array('gross_salary', 'bonus', 'commission', 'overtime_pay', 'transport_allowance', 'other_allowances',
		'employee_cpf', 'mbmf', 'sinda', 'cdac', 'ecf', 'bik_value', 'taxable_income');
	foreach ($computed as $column) {
		$updated[] = $column."=VALUES(".$column.")";
	}
	// A row confirmed after the preload keeps its confirmed status
	$updated[] = "status = IF(status = 'approver_confirmed', status, 'draft')";

	$sql = "INSERT INTO ".MAIN_DB_PREFIX."sgpayroll_ais_review"
		." (fk_user, year_of_assessment, gross_salary, bonus, commission, overtime_pay,"
		." transport_allowance, other_allowances, employee_cpf, mbmf, sinda, cdac, ecf, bik_value, taxable_income, status, entity)"
		." VALUES ".implode(',', $values)
		." ON DUPLICATE KEY UPDATE ".implode(', ', $updated);

	if ($db->query($sql)) {
		return count($values);
	}
	dol_syslog(__FUNCTION__.' upsert failed: '.$db->lasterror(), LOG_ERR);
	return -1;
}

/**
 * Calculate number of working days in a given month/year (Mon–Fri, excludes SG PH).
 *
 * @param  int  $year
 * @param  int  $month  1–12
 * @param  float $customWorkDays  If > 0, return this instead
 * @return float  Working days
 */
/**
 * Return working days for a month. Always by schedule (align with common payroll software).
 * Priority:
 * 1. Employee-specific monthly override (workdays_per_month), when explicitly set > 0
 * 2. By weekly schedule: employee schedule if set, otherwise default Mon–Fri (excluding SG PH)
 * Global SGHR_WORK_DAYS_PER_WEEK / SGHR_WORK_DAYS_PER_MONTH are not used here.
 */
function sgpayroll_working_days($year, $month, $customWorkDays = 0, $schedule = '')
{
	dol_include_once('sghr/class/payrollcalc.class.php');

	// 1. Employee-level monthly override (explicit days per month)
	if ($customWorkDays > 0) {
		return (float)$customWorkDays;
	}

	// 2. By schedule; 公假加回去: denominator includes PH on working days (excludePublicHolidays = false)
	$scheduleToUse = $schedule !== '' && $schedule !== null ? $schedule : '';
	$days = SghrCalc::countWorkingDays($year, $month, $scheduleToUse, false);

	// Fallback if countWorkingDays returned 0 (e.g. invalid schedule)
	if ($days <= 0) {
		$days = SghrCalc::countWorkingDays($year, $month, 'Mon,Tue,Wed,Thu,Fri', false);
	}
	if ($days <= 0) {
		$days = 22;
	}

	return (float)$days;
}

/**
 * Format a number of days for display (e.g., 20, 21.5).
 * Safely removes trailing zeros ONLY if there's a decimal point.
 *
 * @param  float|string  $days
 * @return string
 */
function sgpayroll_format_days($days)
{
	$val = (float)$days;
	if (floor($val) == $val) {
		return (string)(int)$val;
	}
	return rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');
}

/**
 * Format employee full name according to module setting (Singapore default: Last + First).
 *
 * @param  string  $firstname
 * @param  string  $lastname
 * @return string  Trimmed display name (e.g. "Tan John" or "John Tan")
 */
function sgpayroll_format_employee_name($firstname, $lastname)
{
	$order = getDolGlobalString('SGHR_NAME_DISPLAY_ORDER', 'lastname_firstname');
	$f = trim((string)$firstname);
	$l = trim((string)$lastname);
	if ($order === 'firstname_lastname') {
		return trim($f.' '.$l);
	}
	return trim($l.' '.$f);
}

/**
 * Turn a person's name into a safe part of a file name.
 * The name is user-entered data that ends in a vault path or in the Content-Disposition header of a
 * download: control characters (a CR / LF would break the header) are replaced by a space, the core
 * sanitiser removes accents, path separators, quotes and "..", space runs become underscores and the
 * part is capped in bytes on a character boundary so the whole file name stays below the 255-byte
 * limit of common file systems. For a name under the cap the result keeps the historical
 * "Lastname_Firstname" spelling, so already archived files keep their name.
 *
 * @param  string  $name      Raw name
 * @param  int     $maxBytes  Maximum length of the returned part in bytes (capped at 200)
 * @return string             Safe file-name part ('' when the name is empty)
 */
function sghr_name_for_file($name, $maxBytes = 150)
{
	$v = preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $name);
	$v = (string) preg_replace('/\s+/', '_', dol_sanitizeFileName($v, '_', 1, 1));
	$len = max(1, min((int) $maxBytes, 200));
	if (strlen($v) > $len) {
		// Byte clip, then step back over a multi-byte character the clip may have cut
		$v = substr($v, 0, $len);
		for ($i = 0; $i < 3 && $v !== '' && preg_match('//u', $v) !== 1; $i++) {
			$v = substr($v, 0, -1);
		}
	}
	return $v;
}

/**
 * Normalize weekly schedule string to canonical form for consistent comparison.
 * Output: Mon:V;Tue:V;Wed:V;Thu:V;Fri:V;Sat:V;Sun:V (all 7 days, fixed order, V = 0|0.5|1).
 *
 * @param  string  $schedule  e.g. "Mon:1;Tue:1;Fri:1" or "Mon:1;Tue:1;Wed:1;Thu:1;Fri:1;Sat:0;Sun:0"
 * @return string  Canonical form so employee list can match preset labels
 */
function sgpayroll_normalize_weekly_schedule($schedule)
{
	$days = array('Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun');
	$map = array();
	foreach ($days as $d) $map[$d] = 0;
	if (!empty($schedule)) {
		$pairs = explode(';', $schedule);
		foreach ($pairs as $p) {
			$part = explode(':', trim($p), 2);
			if (count($part) === 2 && isset($map[$part[0]])) {
				$v = (float)$part[1];
				if ($v != 0 && $v != 0.5 && $v != 1) $v = ($v > 0.5) ? 1 : 0.5;
				$map[$part[0]] = $v;
			}
		}
	}
	$out = array();
	foreach ($days as $d) $out[] = $d.':'.$map[$d];
	return implode(';', $out);
}

/**
 * Calculate actual working days inside a given month, truncated by employment dates.
 *
 * @param  int               $year
 * @param  int               $month
 * @param  SghrEmployee $emp
 * @return float
 */
function sgpayroll_worked_days_in_month($year, $month, $emp)
{
	$totalMonthWorkingDays = sgpayroll_working_days($year, $month, $emp->workdays_per_month, $emp->weekly_schedule);

	$startOfMonth = sprintf('%04d-%02d-01', $year, $month);
	$endOfMonth = date('Y-m-t', strtotime($startOfMonth));

	$empStartTS = is_numeric($emp->work_contract_date) ? (int)$emp->work_contract_date : strtotime((string)$emp->work_contract_date);
	$empStart = (!empty($emp->work_contract_date) && $empStartTS > 0) ? date('Y-m-d', $empStartTS) : $startOfMonth;

	$empEndTS = is_numeric($emp->cessation_date) ? (int)$emp->cessation_date : strtotime((string)$emp->cessation_date);
	$empEnd = (!empty($emp->cessation_date) && $empEndTS > 0) ? date('Y-m-d', $empEndTS) : $endOfMonth;

	if ($empStart > $endOfMonth || $empEnd < $startOfMonth) {
		return 0.0;
	}

	$workStart = max($startOfMonth, $empStart);
	$workEnd = min($endOfMonth, $empEnd);

	if ($workStart === $startOfMonth && $workEnd === $endOfMonth) {
		return $totalMonthWorkingDays;
	}

	dol_include_once('sghr/class/payrollcalc.class.php');
	$phList = SghrCalc::getSingaporePublicHolidays($year);

	// When employee has a weekly schedule, count only schedule days in the truncated range (not all weekdays)
	if (!empty($emp->weekly_schedule)) {
		$workedDays = SghrCalc::countWorkingDaysInRange($workStart, $workEnd, $emp->weekly_schedule, $phList);
		return min(round((float)$workedDays, 2), $totalMonthWorkingDays);
	}

	$workedDays = 0;
	$current = strtotime($workStart);
	$endTS = strtotime($workEnd);
	while ($current <= $endTS) {
		$date = date('Y-m-d', $current);
		$dow = (int)date('w', $current);
		if ($dow !== 0 && $dow !== 6 && !in_array($date, $phList, true)) {
			$workedDays++;
		}
		$current = strtotime('+1 day', $current);
	}

	if ($emp->workdays_per_month > 0) {
		$standardMonthWorkingDays = sgpayroll_working_days($year, $month, 0, '');
		if ($standardMonthWorkingDays > 0) {
			$workedDays = round(($workedDays / $standardMonthWorkingDays) * $emp->workdays_per_month, 2);
		}
	}

	return min((float)$workedDays, $totalMonthWorkingDays);
}

/**
 * Return OT multiplier dropdown HTML.
 *
 * @param  float   $selected  Currently selected multiplier
 * @param  string  $name      Form field name
 * @return string  HTML select element
 */
function sgpayroll_ot_multiplier_select($selected = 1.5, $name = 'ot_multiplier')
{
	$options = array(
		'1.0'  => '1.0× (Normal rate)',
		'1.5'  => '1.5× (Weekday OT — Employment Act)',
		'2.0'  => '2.0× (Rest day / PH)',
		'3.0'  => '3.0× (PH + OT)',
	);
	$html = '<select name="'.dol_escape_htmltag($name).'" class="flat">';
	foreach ($options as $val => $label) {
		$html .= '<option value="'.$val.'"'.((float)$val == (float)$selected ? ' selected' : '').'>'.dol_escape_htmltag($label).'</option>';
	}
	$html .= '</select>';
	return $html;
}

/**
 * Return statutory portal direct-link buttons for display on relevant pages.
 *
 * @param  string  $context  'ais'|'cpf'|'payslip'|'leave'|'all'
 * @return string  HTML with action links
 */
function sgpayroll_portal_links($context = 'all')
{
	$links = array(
		'iras_mytax' => array(
			'url'     => 'https://mytax.iras.gov.sg/ESVWeb/default.aspx',
			'label'   => 'IRAS myTax Portal',
			'icon'    => 'globe',
			'context' => array('ais', 'all'),
		),
		'cpf_esubmit' => array(
			'url'     => 'https://www.cpf.gov.sg/employer/submission',
			'label'   => 'CPF e-Submit',
			'icon'    => 'globe',
			'context' => array('cpf', 'payslip', 'all'),
		),
		'cpf_calculator' => array(
			'url'     => 'https://www.cpf.gov.sg/employer/tools-and-services/calculators/cpf-contribution-calculator',
			'label'   => 'CPF Calculator',
			'icon'    => 'globe',
			'context' => array('cpf', 'all'),
		),
		'mom_payslip' => array(
			'url'     => 'https://www.mom.gov.sg/employment-practices/salary/itemised-payslips',
			'label'   => 'MOM Payslip Requirements',
			'icon'    => 'globe',
			'context' => array('payslip', 'all'),
		),
		'mom_employment_act' => array(
			'url'     => 'https://www.mom.gov.sg/employment-practices/employment-act',
			'label'   => 'MOM Employment Act',
			'icon'    => 'globe',
			'context' => array('leave', 'all'),
		),
		'mom_overtime' => array(
			'url'     => 'https://www.mom.gov.sg/employment-practices/hours-of-work-overtime-and-rest-days',
			'label'   => 'MOM Overtime Guide',
			'icon'    => 'globe',
			'context' => array('payslip', 'all'),
		),
	);

	$html = '<div class="sgpayroll-portal-links inline-block">';
	foreach ($links as $key => $link) {
		if (in_array($context, $link['context'])) {
			$html .= ' <a href="'.dol_escape_htmltag($link['url']).'" target="_blank" rel="noopener" class="butAction button-outline small" title="'.dol_escape_htmltag($link['label']).'">';
			$html .= img_picto($link['label'], $link['icon'], 'class="pictofixedwidth"');
			$html .= dol_escape_htmltag($link['label']);
			$html .= '</a>';
		}
	}
	$html .= '</div>';
	return $html;
}

/**
 * Return a small currency badge for multi-currency display.
 *
 * @param  string  $currency   ISO 4217 code
 * @param  float   $rate       Dolibarr: SGD per 1 FCY; manual profile: FCY per 1 SGD
 * @param  string  $source     'dolibarr_multicurrency'|'manual'
 * @return string  HTML snippet
 */
function sgpayroll_currency_badge($currency, $rate = 1.0, $source = '')
{
	if ($currency === 'SGD' || empty($currency)) {
		return '';
	}
	if ($source === 'dolibarr_multicurrency') {
		$tooltip = 'SGD/'.$currency.' @ '.number_format($rate, 4).' (auto from Dolibarr)';
	} elseif ($source === 'manual') {
		$tooltip = '1 SGD = '.number_format($rate, 4).' '.$currency.' (manual)';
	} else {
		$tooltip = $currency.' @ '.number_format($rate, 4);
	}
	return '<span class="sgpayroll-currency-tag" title="'.dol_escape_htmltag($tooltip).'">'.dol_escape_htmltag($currency).'</span>';
}

/**
 * Return a list of major Singapore banks.
 * 
 * @return array  Bank Code => Bank Name
 */
function sgpayroll_get_banks()
{
	return array(
		'DBS Bank / POSB' => 'DBS Bank / POSB',
		'OCBC Bank' => 'OCBC Bank',
		'UOB (United Overseas Bank)' => 'UOB (United Overseas Bank)',
		'Standard Chartered Bank' => 'Standard Chartered Bank',
		'HSBC (Hongkong and Shanghai Banking Corporation)' => 'HSBC (Hongkong and Shanghai Banking Corporation)',
		'Citibank Singapore' => 'Citibank Singapore',
		'Bank of America' => 'Bank of America',
		'Bank of China' => 'Bank of China',
		'Maybank Singapore' => 'Maybank Singapore',
		'CIMB Bank' => 'CIMB Bank',
		'RHB Bank' => 'RHB Bank',
		'ICBC (Industrial and Commercial Bank of China)' => 'ICBC (Industrial and Commercial Bank of China)',
		'BNP Paribas' => 'BNP Paribas',
		'Goldman Sachs' => 'Goldman Sachs',
		'Morgan Stanley' => 'Morgan Stanley',
		'J.P. Morgan' => 'J.P. Morgan',
		'OTH' => '-- Other --',
	);
}

/**
 * Return the default Social Help Group (SHG) based on race.
 * 
 * @param  string  $race  Chinese|Malay|Indian|Eurasian|Others
 * @return string  cdac|mbmf|sinda|ecf|none
 */
function sgpayroll_get_shg_for_race($race)
{
	$race = strtolower($race);
	if ($race === 'chinese')  return 'cdac';
	if ($race === 'malay')    return 'mbmf';
	if ($race === 'indian')   return 'sinda';
	if ($race === 'eurasian') return 'ecf';
	return 'none';
}

/**
 * Send payslip email notification to employee.
 * Uses Dolibarr CMailFile API. Attaches PDF if found.
 *
 * @param  DoliDB          $db      Database handle
 * @param  object          $payLine Payroll line object (must have pay_year, pay_month, net_pay, fk_user)
 * @param  User            $empUser Employee User object (must have email, firstname, lastname)
 * @param  Translate       $langs   Translation object
 * @param  Conf            $conf    Global configuration
 * @return int             1=sent OK, 0=skipped (no email), -1=error
 */
function sgpayroll_send_payslip_email($db, $payLine, $empUser, $langs, $conf)
{
	global $mysoc;

	// Guard: employee must have an email address
	if (empty($empUser->email)) {
		dol_syslog('sgpayroll_send_payslip_email: employee '.$empUser->id.' has no email — skipped', LOG_INFO);
		return 0;
	}

	require_once DOL_DOCUMENT_ROOT.'/core/class/CMailFile.class.php';

	$payYear   = (int)$payLine->pay_year;
	$payMonth  = (int)$payLine->pay_month;
	$periodLbl = date('F Y', mktime(0, 0, 0, $payMonth, 1, $payYear));
	$netPay    = price($payLine->net_pay ?? 0);
	$empName   = sgpayroll_format_employee_name($empUser->firstname, $empUser->lastname);
	$compName  = getDolGlobalString('MAIN_INFO_SOCIETE_NOM') ?: ($mysoc->name ?? 'Your Employer');

	// ── Build email body ─────────────────────────────────────────────────────
	$subjectKey = getDolGlobalString('SGHR_EMAIL_SUBJECT') ?:
		'[Payslip] {COMPANY} - {employee} - {PERIOD}';
	$subject = str_replace(array('{PERIOD}', '{COMPANY}', '{employee}'), array($periodLbl, $compName, $empName), $subjectKey);

	$bodyTxt = "Dear ".$empName.",\n\n".
		"Your payslip for ".$periodLbl." is now available.\n\n".
		"  Net Pay: SGD ".$netPay."\n".
		"  Period : ".$periodLbl."\n\n".
		"Please log in to the Employee Portal to view the full breakdown.\n\n".
		"If you have any questions, please contact HR.\n\n".
		"Regards,\n".$compName." Payroll Team";

	$bodyHtml = "<p>Dear ".dol_escape_htmltag($empName).",</p>".
		"<p>Your payslip for <b>".dol_escape_htmltag($periodLbl)."</b> is now available.</p>".
		"<table style='border-collapse:collapse;font-family:Arial,sans-serif'>".
		"<tr><td style='padding:6px 20px 6px 0;color:#666'>Net Pay</td>".
		"<td style='padding:6px 0;font-weight:bold;font-size:1.2em'>SGD ".dol_escape_htmltag($netPay)."</td></tr>".
		"<tr><td style='padding:6px 20px 6px 0;color:#666'>Period</td>".
		"<td style='padding:6px 0'>".dol_escape_htmltag($periodLbl)."</td></tr>".
		"</table>".
		"<p>Please log in to the <b>Employee Portal</b> to view the full payslip and download the PDF.</p>".
		"<p style='color:#999;font-size:0.85em'>This is an automated notification from ".dol_escape_htmltag($compName)." Payroll System. Do not reply to this email.</p>";

	// Override with custom template if configured
	$customBody = getDolGlobalString('SGHR_EMAIL_BODY');
	if ($customBody) {
		$bodyHtml = str_replace(
			array('{NAME}', '{PERIOD}', '{NET_PAY}', '{COMPANY}'),
			array(dol_escape_htmltag($empName), dol_escape_htmltag($periodLbl), dol_escape_htmltag($netPay), dol_escape_htmltag($compName)),
			$customBody
		);
	}

	// ── Find PDF attachment ───────────────────────────────────────────────────
	$attachment = array();
	$entity = (int)($conf->entity ?? 1);
	$pdfDir  = DOL_DATA_ROOT.'/sghr/'.$entity.'/'.(int)$empUser->id.'/';
	$pdfFile = $pdfDir.'Payslip_'.str_pad($payMonth, 2, '0', STR_PAD_LEFT).'_'.$payYear.'.pdf';
	if (file_exists($pdfFile)) {
		$attachment[] = $pdfFile;
	}

	// ── From address ──────────────────────────────────────────────────────────
	$fromEmail = getDolGlobalString('MAIN_MAIL_EMAIL_FROM') ?: getDolGlobalString('MAIN_INFO_SOCIETE_MAIL');
	$fromName  = getDolGlobalString('MAIN_MAIL_EMAIL_FROM_NAME') ?: $compName;

	// ── Send ──────────────────────────────────────────────────────────────────
	$from = ($fromName !== '' && $fromEmail ? $fromName.' <'.$fromEmail.'>' : $fromEmail);
	try {
		$mail = new CMailFile(
			$subject,
			$empUser->email,
			$from,
			$bodyHtml,
			$attachment,    // attachments
			array(),        // mime types
			array(),        // attachment names
			'',             // cc
			'',             // bcc
			0,              // delivery receipt
			1,              // is HTML
			''              // errors to
		);
		$sendOk = $mail->sendfile();
		if ($sendOk) {
			// Log the employee id only: the recipient address is personal data and never belongs in the syslog
			dol_syslog('sgpayroll_send_payslip_email: sent to employee '.(int) $empUser->id.' for '.$periodLbl, LOG_INFO);
			// Log in email history
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."sgpayroll_email_log";
			$sql .= " (fk_user, pay_year, pay_month, email_to, date_sent, pdf_attached, entity)";
			$sql .= " VALUES (".(int)$payLine->fk_user.",".$payYear.",".$payMonth;
			$sql .= ",'".$db->escape($empUser->email)."',NOW(),".(!empty($attachment)?1:0).",".(int)$entity.")";
			$db->query($sql); // best-effort, ignore failure (table may not exist yet)
			return 1;
		} else {
			dol_syslog('sgpayroll_send_payslip_email: CMailFile error '.$mail->error, LOG_ERR);
			return -1;
		}
	} catch (Throwable $e) {
		dol_syslog('sgpayroll_send_payslip_email: exception '.$e->getMessage(), LOG_ERR);
		return -1;
	}
}

/**
 * Verify CSRF token.
 * 
 * @param  string  $token  Token to verify
 * @return bool            True if token is valid
 */
function verifyToken($token)
{
	if (empty($token)) return false;
	if (!function_exists('currentToken')) return false; // Fail closed: no verification possible, no pass
	return ($token === (string) currentToken());
}

/**
 * Neutralise CSV/spreadsheet formula injection in exported cell values.
 * Prefixes values starting with = + - @ or a control char with a single quote,
 * drops every other control character (NUL, ESC, DEL, ...) wherever it stands and
 * flattens embedded tabs/newlines. Apply to free-text fields (names, labels)
 * only — never to numeric amount columns.
 *
 * @param  string $value  Raw cell value
 * @return string          Value safe to write in a CSV cell
 */
function sgpayroll_csv_safe($value)
{
	$v = (string)$value;
	if ($v === '') return $v;
	// Control characters kept inside a quoted cell can truncate or alter the record in the
	// receiving tool. TAB / CR / LF are kept here: a leading one is a formula trigger below
	// and all of them are flattened to a space at the end.
	$v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $v);
	if ($v === '') return $v;
	$first = $v[0];
	if ($first === '=' || $first === '+' || $first === '-' || $first === '@' || $first === "\t" || $first === "\r" || $first === "\n") {
		$v = "'".$v;
	}
	return str_replace(array("\t", "\r", "\n"), ' ', $v);
}

/*
 * ─────────────────────────────────────────────────────────────────────────────
 * Access scope — 3 levels on two axes (查看 / 编辑·审批), per business domain.
 *
 *   action axis : 'view' 查看 | 'edit' 编辑·审批
 *   scope  axis : 'own' 本人       — needs a self-service right
 *                                      (payroll->read_own, claims->submit, leave->apply)
 *                 'sub' 本人+下属   — payroll: …->read_team (view) / …->approve_team (edit)
 *                                    claims / leave: …->approve_team (view + edit)
 *                 'all' 全部        — needs …->read (view) / …->approve (edit)
 *
 * The employee-directory rights (employee->read / write) never open payroll, claims
 * or leave data: each of the three domains is opened only by its own rights.
 *
 * Self-service is NEVER implicit: a user holding no sghr right gets '' (no access),
 * so the module and every one of its pages stay closed to them.
 *
 * Rules enforced by the helpers below:
 *   - an anonymous user (id = 0) gets nothing;
 *   - 'own' NEVER grants edit/approve (no self-approval);
 *   - 'sub' edit never covers the user's own records;
 *   - every list/card/export page must call a *_restrict_sql() / sghr_can_view_*()
 *     helper server-side — never rely on menu/UI masking.
 * ─────────────────────────────────────────────────────────────────────────────
 */

/**
 * Rights that open each scope level, per business domain.
 *
 * @param  string $domain 'payroll' | 'claims' | 'leave'
 * @return array          [action][scope] => list of rights written 'level->perm'
 *                        (empty list = nobody), empty array for an unknown domain
 */
function sghr_scope_rights($domain)
{
	$maps = array(
		'payroll' => array(
			'view' => array(
				'all' => array('payroll->read', 'payroll->approve'),
				'sub' => array('payroll->read_team', 'payroll->approve_team'),
				'own' => array('payroll->read_own'),
			),
			'edit' => array(
				'all' => array('payroll->approve'),
				'sub' => array('payroll->approve_team'),
				'own' => array(),
			),
		),
		'claims' => array(
			'view' => array(
				'all' => array('claims->read', 'claims->approve'),
				'sub' => array('claims->approve_team'),
				'own' => array('claims->submit'),
			),
			'edit' => array(
				'all' => array('claims->approve'),
				'sub' => array('claims->approve_team'),
				'own' => array(),
			),
		),
		'leave' => array(
			'view' => array(
				'all' => array('leave->read', 'leave->approve'),
				'sub' => array('leave->approve_team'),
				'own' => array('leave->apply'),
			),
			'edit' => array(
				'all' => array('leave->approve'),
				'sub' => array('leave->approve_team'),
				'own' => array(),
			),
		),
	);
	return isset($maps[$domain]) ? $maps[$domain] : array();
}

/**
 * Does the user hold an sghr right, written 'level->perm' (e.g. 'payroll->read')?
 *
 * @param  User   $user Current user
 * @param  string $perm 'level->perm' inside the sghr rights family
 * @return bool         false for an anonymous user or a malformed $perm
 */
function sghr_user_has_right($user, $perm)
{
	if (empty($user) || empty($user->id)) return false;
	$parts = explode('->', (string) $perm);
	if (count($parts) !== 2) return false;
	return (bool) $user->hasRight('sghr', $parts[0], $parts[1]);
}

/**
 * Does the user hold at least one of the given sghr rights?
 *
 * @param  User     $user  Current user
 * @param  string[] $perms List of rights written 'level->perm'
 * @return bool
 */
function sghr_user_has_any_right($user, $perms)
{
	foreach ((array) $perms as $perm) {
		if (sghr_user_has_right($user, $perm)) return true;
	}
	return false;
}

/**
 * Return the ids of every user reporting to $userId, directly or through the
 * hierarchy. Both supervisor sources are merged: core llx_user.fk_user and the
 * module's llx_sgpayroll_employee.fk_supervisor.
 *
 * One batched query per hierarchy level (no per-row query), entity-filtered,
 * cycle-safe and bounded.
 *
 * @param  DoliDB $db     Database handler
 * @param  int    $userId Manager user id
 * @return int[]          Subordinate user ids (never contains $userId)
 */
function sghr_get_subordinate_ids($db, $userId)
{
	global $conf;

	$userId = (int) $userId;
	if ($userId <= 0 || empty($conf)) return array();

	$entity = (int) $conf->entity;

	static $cache = array();
	$cacheKey = $userId.'|'.$entity;
	if (isset($cache[$cacheKey])) return $cache[$cacheKey];

	$found    = array();
	$seen     = array($userId => 1);
	$frontier = array($userId);

	// Bounded breadth-first walk: 10 levels is far beyond any real org chart.
	for ($level = 0; $level < 10 && !empty($frontier); $level++) {
		$inList = array();
		foreach ($frontier as $id) $inList[] = (int) $id;
		$inList = implode(',', $inList);

		$next = array();

		// Users visible in the current entity (same rule as every user read of the module:
		// in transverse mode all users sit in entity 1, a plain "current entity" would find nobody)
		$sql = "SELECT u.rowid AS fk_user FROM ".MAIN_DB_PREFIX."user u";
		$sql .= " WHERE u.fk_user IN (".$inList.") AND u.entity IN (".getEntity('user').")";
		$res = $db->query($sql);
		while ($res && ($o = $db->fetch_object($res))) {
			$id = (int) $o->fk_user;
			if ($id > 0 && !isset($seen[$id])) {
				$seen[$id] = 1;
				$found[$id] = $id;
				$next[] = $id;
			}
		}
		if ($res) $db->free($res);

		$sql = "SELECT e.fk_user FROM ".MAIN_DB_PREFIX."sgpayroll_employee e";
		$sql .= " WHERE e.fk_supervisor IN (".$inList.") AND e.entity = ".$entity;
		$res = $db->query($sql);
		while ($res && ($o = $db->fetch_object($res))) {
			$id = (int) $o->fk_user;
			if ($id > 0 && !isset($seen[$id])) {
				$seen[$id] = 1;
				$found[$id] = $id;
				$next[] = $id;
			}
		}
		if ($res) $db->free($res);

		$frontier = $next;
	}

	$cache[$cacheKey] = array_values($found);
	return $cache[$cacheKey];
}

/**
 * Does a user id belong to a user visible in the current entity?
 *
 * Needed on top of every scope test: company-wide rights ("all") say nothing
 * about the entity, while core User::fetch() has no entity filter, so a
 * request-supplied id could otherwise point to a user of another company.
 * The complete id set of the entity is loaded with ONE query per request and
 * then only looked up in memory, so it is safe to call inside list loops.
 * Fails closed: unknown id, no database or a failed query all return false.
 *
 * @param  DoliDB $db      Database handler
 * @param  int    $userId  User id to test
 * @return bool             True when the user exists and is in the entity scope
 */
function sghr_user_is_in_entity_scope($db, $userId)
{
	global $conf;

	$userId = (int) $userId;
	if ($userId <= 0 || !is_object($db) || !is_object($conf)) return false;

	$cacheKey = (string) $conf->entity;
	static $cache = array();
	if (!array_key_exists($cacheKey, $cache)) {
		$cache[$cacheKey] = array();
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."user";
		$sql .= " WHERE entity IN (".getEntity('user').")";
		$res = $db->query($sql);
		if ($res) {
			while (($obj = $db->fetch_object($res)) != null) {
				$cache[$cacheKey][(int) $obj->rowid] = true;
			}
			$db->free($res);
		}
	}

	return !empty($cache[$cacheKey][$userId]);
}

/**
 * Resolve the data scope of a user for one domain and one action.
 *
 * @param  DoliDB  $db      Database handler
 * @param  User    $user    Current user
 * @param  string  $domain  'payroll' | 'claims' | 'leave'
 * @param  string  $action  'view' or 'edit'
 * @return string           'all' | 'sub' | 'own' | '' (no access at all).
 *                          For 'edit', 'own' is never returned: nobody may
 *                          edit/approve their own record through a team or
 *                          self-service right. 'sub' on 'view' also covers the
 *                          user's own records; on 'edit' it never does.
 */
function sghr_get_scope($db, $user, $domain, $action = 'view')
{
	if (empty($user) || !is_object($user) || empty($user->id)) return '';

	$map = sghr_scope_rights($domain);
	if (!isset($map[$action])) return '';

	if (!empty($user->admin)) return 'all';
	if (sghr_user_has_any_right($user, $map[$action]['all'])) return 'all';
	if (!empty($map[$action]['sub']) && sghr_user_has_any_right($user, $map[$action]['sub'])) return 'sub';
	if (sghr_user_has_any_right($user, $map[$action]['own'])) return 'own';

	return '';
}

/**
 * Resolve the payroll scope of a user (payslips, IR8A / AIS rows).
 * Wrapper of sghr_get_scope() kept for backward compatibility.
 *
 * @param  DoliDB  $db     Database handler
 * @param  User    $user   Current user
 * @param  string  $action 'view' or 'edit'
 * @return string          'all' | 'sub' | 'own' | ''
 */
function sghr_get_payroll_scope($db, $user, $action = 'view')
{
	return sghr_get_scope($db, $user, 'payroll', $action);
}

/**
 * May a self-service user open the portal / their own records at all?
 * True as soon as one self-service or payroll view right is held. Without
 * such a right a logged-in user has no access to the module.
 *
 * @param  DoliDB $db   Database handler
 * @param  User   $user Current user
 * @return bool
 */
function sghr_has_selfservice_access($db, $user)
{
	if (empty($user) || !is_object($user) || empty($user->id)) return false;
	if (!empty($user->admin)) return true;
	if (sghr_get_payroll_scope($db, $user, 'view') !== '') return true;

	return sghr_user_has_any_right($user, array(
		'employee->self_write',
		'claims->submit', 'claims->approve_team',
		'leave->apply', 'leave->approve_team',
	));
}

/**
 * May the user read the records owned by $targetUserId in a domain?
 *
 * @param  DoliDB  $db            Database handler
 * @param  User    $user          Current user
 * @param  string  $domain        'payroll' | 'claims' | 'leave'
 * @param  int     $targetUserId  Owner of the record (fails closed when <= 0)
 * @return bool                   False when the target is not a user of the entity
 */
function sghr_can_view_user($db, $user, $domain, $targetUserId)
{
	$targetUserId = (int) $targetUserId;
	if ($targetUserId <= 0) return false;

	$scope = sghr_get_scope($db, $user, $domain, 'view');
	if ($scope === '') return false;
	if ($scope === 'all') return sghr_user_is_in_entity_scope($db, $targetUserId);
	if ($targetUserId === (int) $user->id) return true;
	if ($scope !== 'sub') return false;

	return in_array($targetUserId, sghr_get_subordinate_ids($db, $user->id), true);
}

/**
 * May the user edit/approve the records owned by $targetUserId in a domain?
 * Team scope never covers the user's own records (no self-approval).
 *
 * @param  DoliDB  $db            Database handler
 * @param  User    $user          Current user
 * @param  string  $domain        'payroll' | 'claims' | 'leave'
 * @param  int     $targetUserId  Owner of the record (fails closed when <= 0)
 * @return bool                   False when the target is not a user of the entity
 */
function sghr_can_edit_user($db, $user, $domain, $targetUserId)
{
	$targetUserId = (int) $targetUserId;
	if ($targetUserId <= 0) return false;

	$scope = sghr_get_scope($db, $user, $domain, 'edit');
	if ($scope === '') return false;
	if ($scope === 'all') return sghr_user_is_in_entity_scope($db, $targetUserId);
	if ($targetUserId === (int) $user->id) return false;

	return in_array($targetUserId, sghr_get_subordinate_ids($db, $user->id), true);
}

/**
 * May $user read the payroll data of $targetUserId? (wrapper of sghr_can_view_user)
 *
 * @param  DoliDB $db            Database handler
 * @param  User   $user          Current user
 * @param  int    $targetUserId  Owner of the record
 * @return bool
 */
function sghr_can_view_payroll_user($db, $user, $targetUserId)
{
	return sghr_can_view_user($db, $user, 'payroll', $targetUserId);
}

/**
 * May $user edit/approve the payroll data of $targetUserId? (wrapper of sghr_can_edit_user)
 *
 * @param  DoliDB $db            Database handler
 * @param  User   $user          Current user
 * @param  int    $targetUserId  Owner of the record
 * @return bool
 */
function sghr_can_edit_payroll_user($db, $user, $targetUserId)
{
	return sghr_can_edit_user($db, $user, 'payroll', $targetUserId);
}

/**
 * May the user read / change a payroll-named record of the legacy document vault (llx_docsemployes,
 * pages employeedocs/)? Same rule as sghr_can_view_payroll_user() / sghr_can_edit_payroll_user() for a
 * record filed for an employee. A record without employee (fk_user empty) is company payroll data:
 * sghr_can_*_user() fail closed on an empty target, so only a company-wide payroll scope reaches it.
 *
 * @param  DoliDB $db           Database handler
 * @param  User   $user         Current user
 * @param  int    $targetUserId Employee of the record (0 when the record has none)
 * @param  string $action       'view' or 'edit'
 * @return bool
 */
function sghr_can_access_legacy_payroll_document($db, $user, $targetUserId, $action = 'view')
{
	$targetUserId = (int) $targetUserId;
	if ($targetUserId > 0) {
		return ($action === 'edit')
			? sghr_can_edit_payroll_user($db, $user, $targetUserId)
			: sghr_can_view_payroll_user($db, $user, $targetUserId);
	}

	return sghr_get_payroll_scope($db, $user, ($action === 'edit') ? 'edit' : 'view') === 'all';
}

/**
 * May $user see ONE payroll line (payslip / AIS row), taking its status into account?
 * A line still in 'draft' is work in progress: only company-wide payroll viewers
 * and whoever may edit/approve that owner's payroll may see it. A plain employee
 * only ever sees finalised (approved / paid) lines — including their own.
 *
 * @param  DoliDB  $db            Database handler
 * @param  User    $user          Current user
 * @param  int     $targetUserId  Owner of the line
 * @param  string  $status        Line status ('draft', 'approved', 'paid', …)
 * @return bool
 */
function sghr_can_view_payroll_line($db, $user, $targetUserId, $status)
{
	if (!sghr_can_view_payroll_user($db, $user, $targetUserId)) return false;
	if ((string) $status !== 'draft') return true;

	return sghr_get_payroll_scope($db, $user, 'view') === 'all'
		|| sghr_can_edit_payroll_user($db, $user, $targetUserId);
}

/**
 * Allowed owner ids for a list query.
 *
 * @param  DoliDB   $db      Database handler
 * @param  User     $user    Current user
 * @param  string   $domain  'payroll' | 'claims' | 'leave'
 * @param  string   $action  'view' or 'edit'
 * @return array|null        int[] of allowed user ids, or null meaning "no
 *                          restriction" (scope 'all'). An empty array means
 *                          "nothing visible".
 */
function sghr_allowed_userids($db, $user, $domain, $action = 'view')
{
	$scope = sghr_get_scope($db, $user, $domain, $action);
	if ($scope === 'all') return null;
	if ($scope === 'sub') {
		$ids = sghr_get_subordinate_ids($db, $user->id);
		if ($action !== 'edit') $ids[] = (int) $user->id;
		return $ids;
	}
	if ($scope === 'own') return array((int) $user->id);
	return array();
}

/**
 * Allowed owner ids for a payroll list query (wrapper of sghr_allowed_userids).
 *
 * @param  DoliDB  $db      Database handler
 * @param  User    $user    Current user
 * @param  string  $action  'view' or 'edit'
 * @return array|null       int[] of allowed user ids, or null = no restriction
 */
function sghr_payroll_allowed_userids($db, $user, $action = 'view')
{
	return sghr_allowed_userids($db, $user, 'payroll', $action);
}

/**
 * Build the SQL restriction to append to a list query. Fails closed: an unknown
 * field name or an empty scope yields " AND 1 = 0".
 *
 * @param  DoliDB  $db      Database handler
 * @param  User    $user    Current user
 * @param  string  $domain  'payroll' | 'claims' | 'leave'
 * @param  string  $action  'view' or 'edit'
 * @param  string  $field   Fully qualified owner column, e.g. 'pl.fk_user'
 * @return string           SQL fragment starting with " AND ", or '' when the
 *                         user has company-wide access
 */
function sghr_restrict_sql($db, $user, $domain, $action, $field)
{
	if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(\.[a-zA-Z_][a-zA-Z0-9_]*)?$/', (string) $field)) return ' AND 1 = 0';

	$ids = sghr_allowed_userids($db, $user, $domain, $action);
	if ($ids === null) return '';
	if (empty($ids)) return ' AND 1 = 0';

	return " AND ".$field." IN (".implode(',', array_map('intval', $ids)).")";
}

/**
 * Build the SQL restriction for a payroll list (wrapper of sghr_restrict_sql).
 *
 * @param  DoliDB  $db     Database handler
 * @param  User    $user   Current user
 * @param  string  $action 'view' or 'edit'
 * @param  string  $field  Fully qualified owner column, e.g. 'pl.fk_user'
 * @return string          SQL fragment starting with " AND ", or '' when the
 *                        user has company-wide access
 */
function sghr_payroll_restrict_sql($db, $user, $action, $field)
{
	return sghr_restrict_sql($db, $user, 'payroll', $action, $field);
}

/**
 * SQL fragment hiding payroll lines still in 'draft' from whoever may only see
 * finalised lines. Company-wide payroll viewers see everything. A team approver
 * keeps seeing the drafts of the subordinates whose payroll they may process.
 *
 * @param  DoliDB  $db          Database handler
 * @param  User    $user        Current user
 * @param  string  $ownerField  Fully qualified owner column, e.g. 'pl.fk_user'
 * @param  string  $statusField Fully qualified status column, e.g. 'pl.status'
 * @return string               SQL fragment starting with " AND ", or '' when
 *                             nothing has to be hidden (fails closed)
 */
function sghr_payroll_hide_draft_sql($db, $user, $ownerField, $statusField)
{
	$fieldRx = '/^[a-zA-Z_][a-zA-Z0-9_]*(\.[a-zA-Z_][a-zA-Z0-9_]*)?$/';
	if (!preg_match($fieldRx, (string) $ownerField) || !preg_match($fieldRx, (string) $statusField)) return ' AND 1 = 0';

	$scope = sghr_get_payroll_scope($db, $user, 'view');
	if ($scope === '') return ' AND 1 = 0';
	if ($scope === 'all') return '';

	$notDraft = '('.$statusField.' IS NULL OR '.$statusField." <> 'draft')";
	$editable = sghr_payroll_allowed_userids($db, $user, 'edit');
	if ($editable === null) return '';
	if (empty($editable)) return ' AND '.$notDraft;

	return ' AND ('.$notDraft.' OR '.$ownerField.' IN ('.implode(',', array_map('intval', $editable)).'))';
}

/**
 * May the user open the documents of an employee? HR / document rights cover
 * everybody; a self-service user only reaches their own documents.
 *
 * This is the gate of the vault page only. The archived payslips / IR8A it may
 * contain are payroll data: they additionally follow the payroll scope
 * (sghr_can_view_payroll_user / sghr_can_edit_payroll_user, see
 * sghr_is_payroll_document()).
 *
 * @param  DoliDB $db     Database handler
 * @param  User   $user   Current user
 * @param  int    $fkUser Employee user id
 * @return bool
 */
function sghr_can_view_employee_documents($db, $user, $fkUser)
{
	if (empty($user) || !is_object($user) || empty($user->id)) return false;
	if (!empty($user->admin)) return true;
	if (sghr_user_has_any_right($user, array('employee->read', 'employee->write', 'docs->read', 'docs->write'))) return true;

	return ((int) $fkUser === (int) $user->id) && sghr_has_selfservice_access($db, $user);
}

/**
 * Is a vault record a payroll document, i.e. an archived payslip or IR8A?
 *
 * Those files are payroll data: reading them follows the payroll scope over the
 * employee (sghr_can_view_payroll_user), never the HR / document rights alone.
 * The type is not trusted by itself, because older versions filed IR8A files
 * under OTHER: the archive also names its files "Payslip_…" / "IR8A_…" and its
 * labels "Payslip …" / "IR8A …", so a record matching one of them is treated as
 * payroll data too. No database access: safe inside list loops.
 *
 * @param  string $docType  llx_sgpayroll_documents.doc_type
 * @param  string $filePath llx_sgpayroll_documents.file_path
 * @param  string $docLabel llx_sgpayroll_documents.doc_label
 * @return bool             True for a payroll document
 */
function sghr_is_payroll_document($docType, $filePath, $docLabel)
{
	$docType = strtoupper(trim((string) $docType));
	if ($docType === 'PAYSLIP' || $docType === 'IR8A') return true;

	$fileBase = basename(str_replace('\\', '/', trim((string) $filePath)));
	$label = trim((string) $docLabel);

	return (bool) preg_match('/^(Payslip|IR8A)_/', $fileBase) || (bool) preg_match('/^(Payslip|IR8A)(\s|$)/', $label);
}

/**
 * SQL fragment hiding the payroll documents (archived payslips / IR8A) of a
 * vault query, with the same criteria as sghr_is_payroll_document(). The caller
 * must still apply sghr_is_payroll_document() on each fetched row (second line
 * of defence). LOCATE() is used instead of LIKE so the underscore of the
 * archive file names is never a wildcard.
 *
 * @param  string $prefix Table alias followed by a dot ('d.'), or '' for unqualified columns
 * @return string         SQL fragment starting with " AND " (fails closed)
 */
function sghr_payroll_document_sql_exclude($prefix = '')
{
	if ($prefix !== '' && !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*\.$/', $prefix)) return ' AND 1 = 0';

	$file = 'COALESCE('.$prefix.'file_path, \'\')';
	$label = 'COALESCE('.$prefix.'doc_label, \'\')';

	return ' AND '.$prefix."doc_type NOT IN ('PAYSLIP','IR8A')"
		.' AND LOCATE(\'/Payslip_\', '.$file.') = 0'
		.' AND LOCATE(\'/IR8A_\', '.$file.') = 0'
		.' AND '.$label." NOT LIKE 'Payslip %'"
		.' AND '.$label." NOT LIKE 'IR8A %'";
}

/**
 * Is a record of the legacy document vault (llx_docsemployes, pages employeedocs/) a payroll
 * document, i.e. a payslip or an IR8A filed there by hand?
 *
 * The payroll archive itself only writes into llx_sgpayroll_documents (sghr_is_payroll_document()).
 * The legacy vault files documents under a free type name, so the recognition is by name: the
 * document number, the name of its type, or the stored file names (given as one string) naming a
 * payslip / an IR8A. Such a record is payroll data too: reading it follows the payroll view scope
 * over the employee (sghr_can_view_payroll_user), changing or deleting it the payroll edit scope
 * (sghr_can_edit_payroll_user). A record named otherwise (another wording, another language) is
 * not recognised. No database access: safe inside list loops.
 *
 * @param  string $number    llx_docsemployes.number
 * @param  string $typeName  Name of the document type (llx_type_document.name), '' when unknown
 * @param  string $fileNames Stored file names of the record as one string ('' when not looked up)
 * @return bool
 */
function sghr_is_legacy_payroll_document($number, $typeName, $fileNames = '')
{
	foreach (array($number, $typeName, $fileNames) as $value) {
		$value = strtolower(trim((string) $value));
		if ($value !== '' && (strpos($value, 'payslip') !== false || strpos($value, 'ir8a') !== false)) return true;
	}

	return false;
}

/**
 * SQL twin of sghr_is_legacy_payroll_document() for a list query on llx_docsemployes (queried
 * without table alias): the document number or the name of its type names a payslip / an IR8A.
 * The stored file names are not recorded in the base: the card of a record checks them itself.
 *
 * @return string SQL boolean expression (never empty)
 */
function sghr_legacy_payroll_document_sql()
{
	$doc = MAIN_DB_PREFIX.'docsemployes';
	$number = 'LOWER(COALESCE('.$doc.".number, ''))";
	$typeName = "LOWER(COALESCE(sghr_type.name, ''))";

	return '('.$number." LIKE '%payslip%'"
		.' OR '.$number." LIKE '%ir8a%'"
		.' OR EXISTS (SELECT 1 FROM '.MAIN_DB_PREFIX.'type_document sghr_type WHERE sghr_type.rowid = '.$doc.'.fk_type_document'
		.' AND ('.$typeName." LIKE '%payslip%' OR ".$typeName." LIKE '%ir8a%')))";
}

/**
 * SQL fragment hiding, in a query on llx_docsemployes (no table alias), the payroll documents of
 * the employees outside the payroll view scope of the user: document rights alone never open
 * payslips / IR8A (same rule as the document vault of documents_list.php). Append it to the
 * filter given to EmployeeDocs::fetchAll(); fails closed when the scope cannot be resolved.
 *
 * @param  DoliDB $db   Database handler
 * @param  User   $user Current user
 * @return string       SQL fragment starting with " AND ", or '' when the user may read the
 *                     payroll documents of every employee (company-wide payroll right, administrator)
 */
function sghr_legacy_payroll_document_hide_sql($db, $user)
{
	$ids = sghr_payroll_allowed_userids($db, $user, 'view');
	if ($ids === null) return '';
	// No payroll view scope at all: every payroll-named record is hidden, whatever its owner (a record
	// without employee would otherwise pass "NOT IN (0)"; the card refuses such a record anyway)
	if (empty($ids)) return ' AND NOT '.sghr_legacy_payroll_document_sql();

	return ' AND NOT ('.sghr_legacy_payroll_document_sql()
		.' AND COALESCE(fk_user, 0) NOT IN ('.implode(',', array_map('intval', $ids)).'))';
}

/**
 * Data directory of a legacy module merged into sghr ('docsemployes' or 'recrutement').
 * Files stay in their historical physical directory even when the old standalone module
 * is not the one enabling the feature any more (modSghr does not create $conf->docsemployes
 * or $conf->recrutement: reading "->enabled" on them yields a warning and a forbidden page,
 * and the upload path collapses to a relative path).
 *
 * @param  string $legacyModule Legacy module directory name (lowercase)
 * @param  int    $entity       Entity for the per-entity layout (multidir_output[$entity]); 0 = shared dir_output layout
 * @return string               Absolute path without trailing slash
 */
function sghr_legacy_data_dir($legacyModule, $entity = 0)
{
	global $conf;

	$legacyModule = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $legacyModule));
	$entity = (int) $entity;

	// The old standalone module is still enabled: use exactly what the core computed for it
	if (isset($conf->$legacyModule) && is_object($conf->$legacyModule)) {
		$legacyConf = $conf->$legacyModule;
		if ($entity > 0 && isset($legacyConf->multidir_output[$entity])) {
			return rtrim($legacyConf->multidir_output[$entity], '/');
		}
		if (!empty($legacyConf->dir_output)) {
			return rtrim($legacyConf->dir_output, '/');
		}
	}

	// Same layout as Conf::setValues(): DOL_DATA_ROOT[/entity]/module
	$root = DOL_DATA_ROOT;
	if (isModEnabled('multicompany') && !empty($conf->entity) && (int) $conf->entity > 1) {
		$root .= '/'.(int) $conf->entity;
	}

	return $root.'/'.$legacyModule;
}

/**
 * Keep a redirect target on this site (defeats open redirects through backtopage-like request parameters).
 * Accepted: a path relative to the current directory ("card.php?id=3") or rooted on the site ("/sghr/x.php").
 * Refused: any scheme (http:, javascript:, mailto: …), a host ("//evil.example", "user@evil.example"), a port,
 * a ":" inside the path, control characters, and HTML entities a browser could decode into a scheme.
 * A value like "evil.example/x" has no host part: it is treated as a relative path and stays on this site.
 *
 * @param  string $url     Candidate URL taken from a request parameter
 * @param  string $default Fallback URL used when the candidate is refused (e.g. 'card.php')
 * @return string          URL safe for header('Location: …')
 */
function sghr_local_url($url, $default)
{
	$url = trim((string) $url);
	if ($url === '' || preg_match('/[\x00-\x1f\x7f]/', $url) || preg_match('~^[^/?#]*@~', $url) || stripos($url, '&#') !== false || stripos($url, '&colon') !== false) {
		return $default;
	}
	$parts = parse_url($url);
	if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
		return $default;
	}
	// A ":" inside the path is never needed for a local script ("javascript:…" after entity decoding)
	if (isset($parts['path']) && strpos($parts['path'], ':') !== false) {
		return $default;
	}

	return $url;
}
