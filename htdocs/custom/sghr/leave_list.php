<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */
/**
 * \file        leave_list.php
 * \ingroup     sghr
 * \brief       Leave requests: apply for oneself, approve / refuse inside one's scope.
 *
 *              Three permission levels, never implicit (see sghr_get_scope()):
 *                view : all = leave->read or leave->approve | sub = leave->approve_team | own = leave->apply
 *                edit : all = leave->approve                     | sub = leave->approve_team (never own request)
 *              Requests are stored by the core Holiday class (llx_holiday), so the core Holiday
 *              pages, balances and triggers stay in sync. Requires the Dolibarr Holiday module.
 */

// ── Bootstrap ─────────────────────────────────────────────────────────────────
$res = 0;
if (!$res && file_exists("../main.inc.php"))      { $res = @include '../main.inc.php'; }
if (!$res && file_exists("../../main.inc.php"))    { $res = @include '../../main.inc.php'; }
if (!$res && file_exists("../../../main.inc.php")) { $res = @include '../../../main.inc.php'; }
if (!$res) die('Cannot load main.inc.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
dol_include_once('sghr/lib/sghr.lib.php');

// ── Security ──────────────────────────────────────────────────────────────────
if (!isModEnabled('sghr')) accessforbidden();
if (empty($user->id) || $user->socid > 0) accessforbidden();

// Access gate (leave domain): self-service is never implicit.
//   'all' = leave->read / leave->approve, 'sub' = leave->approve_team (own + subordinates),
//   'own' = leave->apply (own requests only), '' = no sghr right at all -> refused.
// The employee-directory rights (employee->read / write) never open leave requests.
$viewScope = sghr_get_scope($db, $user, 'leave', 'view');
if ($viewScope === '') accessforbidden();

$langs->loadLangs(array('sghr@sghr', 'hrm', 'Holiday@holiday'));

// Requests are stored by the core Holiday module: nothing works without it.
if (!isModEnabled('holiday')) {
	llxHeader('', $langs->trans('Leave'));
	print '<div class="error">'.$langs->trans('SghrHolidayModuleRequired').'</div>';
	llxFooter();
	exit;
}
require_once DOL_DOCUMENT_ROOT.'/holiday/class/holiday.class.php';

// Applying for leave is the self-service write: needs leave->apply (or admin), always for oneself.
// Approving / refusing is checked per request below with sghr_can_edit_user(): 'all' = leave->approve,
// 'sub' = leave->approve_team limited to subordinates and NEVER the caller's own request.
// Being a supervisor in the organisation chart grants nothing by itself.
$canApply = $user->admin || sghr_user_has_right($user, 'leave->apply');

// ── Hooks ─────────────────────────────────────────────────────────────────────
$hookmanager->initHooks(array('sghrleavelist'));

$action = GETPOST('action', 'aZ09');

$fk_user_param = GETPOSTINT('fk_user');
// A filter on somebody else's leave must stay inside the viewer's leave view scope.
if ($fk_user_param > 0 && $fk_user_param !== (int) $user->id && !sghr_can_view_user($db, $user, 'leave', $fk_user_param)) {
	accessforbidden();
}
$backUrl = 'leave_list.php'.($fk_user_param > 0 ? '?fk_user='.$fk_user_param : '');

// CSRF: every state-changing action must carry a valid session token.
if (in_array($action, array('apply', 'approve', 'reject'), true) && !verifyToken(GETPOST('token', 'aZ09'))) {
	setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	$action = '';
}

$form = new Form($db);

/** Active leave types of the dictionary (llx_c_holiday_types), shared + current entity, one query. */
$getLeaveTypes = function () use ($db) {
	$types = array();
	$sql = "SELECT rowid, code, label FROM ".MAIN_DB_PREFIX."c_holiday_types";
	$sql .= " WHERE active = 1 AND entity IN (0, ".getEntity('c_holiday_types').")";
	$sql .= " ORDER BY sortorder, rowid";
	$resql = $db->query($sql);
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$types[(int) $obj->rowid] = array('code' => $obj->code, 'label' => $obj->label);
	}
	if ($resql) {
		$db->free($resql);
	}
	return $types;
};

/** Core Holiday errors as displayable, escaped messages (core errors are often language keys). */
$getLeaveErrors = function ($leave) use ($langs) {
	$messages = (array) $leave->errors;
	if (!empty($leave->error)) {
		$messages[] = $leave->error;
	}
	if (count($messages) === 0) {
		return array($langs->trans('Error'));
	}
	$out = array();
	foreach ($messages as $message) {
		$out[] = dol_escape_htmltag($langs->trans($message) !== $message ? $langs->trans($message) : $message);
	}
	return $out;
};

/**
 * User recorded as "expected approver" on a new request (the core Holiday object needs one):
 * the applicant's hierarchical superior, else an administrator of the entity. Who may approve
 * a request here is decided by the sghr rights only (see sghr_can_edit_user()).
 */
$getValidatorId = function () use ($db, $conf, $user) {
	$validatorId = 0;
	$sql = "SELECT u.fk_user AS core_supervisor, e.fk_supervisor";
	$sql .= " FROM ".MAIN_DB_PREFIX."user AS u";
	$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."sgpayroll_employee AS e ON e.fk_user = u.rowid AND e.entity = ".(int) $conf->entity;
	$sql .= " WHERE u.rowid = ".(int) $user->id;
	$resql = $db->query($sql);
	if ($resql) {
		$obj = $db->fetch_object($resql);
		if ($obj) {
			$validatorId = max((int) $obj->core_supervisor, (int) $obj->fk_supervisor);
		}
		$db->free($resql);
	}
	if ($validatorId <= 0) {
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."user";
		$sql .= " WHERE admin = 1 AND statut = 1 AND entity IN (".getEntity('user').")";
		$sql .= " ORDER BY entity DESC, rowid";
		$resql = $db->query($sql);
		if ($resql) {
			$obj = $db->fetch_object($resql);
			$validatorId = $obj ? (int) $obj->rowid : 0;
			$db->free($resql);
		}
	}
	return $validatorId;
};

$leaveTypes = $getLeaveTypes();

// ── ACTIONS ───────────────────────────────────────────────────────────────────
if ($action === 'apply') {
	// Applying for leave is a self-service write: only a leave->apply holder, always for themselves.
	if (!$canApply) accessforbidden();

	$fkType   = GETPOSTINT('leave_type_id');
	$fromD    = GETPOSTINT('date_fromday');
	$fromM    = GETPOSTINT('date_frommonth');
	$fromY    = GETPOSTINT('date_fromyear');
	$toD      = GETPOSTINT('date_today');
	$toM      = GETPOSTINT('date_tomonth');
	$toY      = GETPOSTINT('date_toyear');
	$reason   = trim(GETPOST('reason', 'restricthtml'));

	$errors = array();
	$dateFrom = $dateTo = $dateFromGmt = $dateToGmt = 0;
	if (!isset($leaveTypes[$fkType])) {
		$errors[] = $langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('LeaveType'));
	}
	$datesComplete = min($fromD, $fromM, $fromY) > 0 && min($toD, $toM, $toY) > 0;
	if ($datesComplete && ($fromY < 2000 || $fromY > 2100 || $toY < 2000 || $toY > 2100)) {
		$datesComplete = false;
	}
	if (!$datesComplete) {
		$errors[] = $langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('DateStart').' / '.$langs->transnoentitiesnoconv('DateEnd'));
	} else {
		// Local (server time zone) dates are stored by the core object, the GMT twins feed its day counters.
		$dateFrom    = dol_mktime(0, 0, 0, $fromM, $fromD, $fromY);
		$dateTo      = dol_mktime(0, 0, 0, $toM, $toD, $toY);
		$dateFromGmt = dol_mktime(0, 0, 0, $fromM, $fromD, $fromY, 'gm');
		$dateToGmt   = dol_mktime(0, 0, 0, $toM, $toD, $toY, 'gm');
		if (empty($dateFrom) || empty($dateTo)) {
			$errors[] = $langs->trans('ErrorBadDate');
		} elseif ($dateFrom > $dateTo) {
			$errors[] = $langs->trans('ErrorEndDateCP');
		}
	}

	$leave = new Holiday($db);
	if (count($errors) === 0) {
		// Same checks as the core Holiday card: no overlapping request, at least half a working day.
		if (!$leave->verifDateHolidayCP($user->id, $dateFrom, $dateTo, 0)) {
			$errors[] = $langs->trans('alreadyCPexist');
		}
		$nbOpenDay = num_open_day($dateFromGmt, $dateToGmt, 0, 1, 0, isset($user->country_id) ? $user->country_id : '', (int) $user->id);
		if ($nbOpenDay < 0.5) {
			$errors[] = $langs->trans('ErrorDureeCP');
		}
	}

	$validatorId = 0;
	if (count($errors) === 0) {
		$validatorId = $getValidatorId();
		if ($validatorId <= 0) {
			$errors[] = $langs->trans('InvalidValidatorCP');
		}
	}

	if (count($errors) === 0) {
		$leave->fk_user       = (int) $user->id;
		$leave->fk_type       = $fkType;
		$leave->description   = $reason;
		$leave->date_debut    = $dateFrom;
		$leave->date_fin      = $dateTo;
		$leave->halfday       = 0;
		$leave->fk_validator  = $validatorId;
		$leave->entity        = (int) $conf->entity;

		// Created as draft by the core, then submitted at once: "pending approval".
		$db->begin();
		$leaveId = $leave->create($user);
		$submitted = 0;
		if ($leaveId > 0) {
			$leave->status = Holiday::STATUS_VALIDATED;
			$submitted = $leave->validate($user);
		}
		if ($leaveId > 0 && $submitted > 0) {
			$db->commit();
			dol_syslog('sgpayroll leave_list.php: leave created and submitted id='.$leaveId.' user='.$user->id, LOG_INFO);
			setEventMessages($langs->trans('LeaveApplied'), null, 'mesgs');
		} else {
			$db->rollback();
			dol_syslog('sgpayroll leave_list.php: leave create/submit failed for user='.$user->id.' error='.strip_tags($leave->error), LOG_ERR);
			$errors = array_merge($errors, $getLeaveErrors($leave));
		}
	}
	if (count($errors) > 0) {
		setEventMessages('', $errors, 'errors');
	}
	header('Location: '.$backUrl);
	exit;
}

// ── APPROVE / REJECT ─────────────────────────────────────────────────────────
// Holiday::fetch() is not entity-filtered and Holiday::approve() / update() perform no
// permission check: the request is verified here before anything is written — it must exist,
// belong to the current entity, be pending and its owner must lie inside the caller's edit scope.
if (in_array($action, array('approve', 'reject'), true)) {
	$rid = GETPOSTINT('rowid');
	$leave = new Holiday($db);
	if ($rid <= 0 || $leave->fetch($rid) <= 0) {
		dol_syslog('sgpayroll leave_list.php: '.$action.' on unknown leave id='.$rid.' by user='.$user->id, LOG_WARNING);
		accessforbidden();
	}
	if ((int) $leave->entity !== (int) $conf->entity) {
		dol_syslog('sgpayroll leave_list.php: '.$action.' refused, leave id='.$rid.' is in entity '.$leave->entity.' not '.(int) $conf->entity.', user='.$user->id, LOG_WARNING);
		accessforbidden();
	}
	if (!sghr_can_edit_user($db, $user, 'leave', (int) $leave->fk_user)) {
		dol_syslog('sgpayroll leave_list.php: '.$action.' refused, leave id='.$rid.' owner='.$leave->fk_user.' outside edit scope of user='.$user->id, LOG_WARNING);
		accessforbidden();
	}

	$detailRefuse = trim(GETPOST('detail_refuse', 'alphanohtml'));
	if ((int) $leave->status !== Holiday::STATUS_VALIDATED) {
		setEventMessages($langs->trans('SghrLeaveNotPending'), null, 'errors');
		header('Location: '.$backUrl);
		exit;
	}
	if ($action === 'reject' && $detailRefuse === '') {
		setEventMessages($langs->trans('SghrLeaveRefuseReasonRequired'), null, 'errors');
		header('Location: '.$backUrl);
		exit;
	}

	// Same writes as the core Holiday card.
	$leave->oldcopy = dol_clone($leave, 2);
	$db->begin();

	// Claim the request. The status check above ran outside the transaction, so two people acting
	// on the same request (or a double click) could both pass it and the Annual Leave balance would
	// be deducted twice: core Holiday::approve() / update() carry no status predicate. This
	// conditional update succeeds for ONE request only, the other one has changed nothing.
	$claimedStatus = ($action === 'approve') ? Holiday::STATUS_APPROVED : Holiday::STATUS_REFUSED;
	$sqlClaim = "UPDATE ".MAIN_DB_PREFIX."holiday SET statut = ".((int) $claimedStatus);
	$sqlClaim .= " WHERE rowid = ".((int) $leave->id)." AND entity = ".(int) $conf->entity;
	$sqlClaim .= " AND statut = ".((int) Holiday::STATUS_VALIDATED);
	$resClaim = $db->query($sqlClaim);
	if (!$resClaim || (int) $db->affected_rows($resClaim) !== 1) {
		$db->rollback();
		dol_syslog('sgpayroll leave_list.php: '.$action.' skipped, leave id='.$rid.' is no longer pending, user='.$user->id, LOG_NOTICE);
		setEventMessages($langs->trans('SghrLeaveNotPending'), null, 'warnings');
		header('Location: '.$backUrl);
		exit;
	}

	if ($action === 'approve') {
		$leave->date_approval    = dol_now();
		$leave->fk_user_approve  = (int) $user->id;
		$leave->status           = Holiday::STATUS_APPROVED;
		$verif = $leave->approve($user);

		// The balance is decreased at approval, unless the Holiday setup defers it to month end.
		if ($verif > 0 && !getDolGlobalInt('HOLIDAY_DECREASE_AT_END_OF_MONTH')) {
			// The balance is read-modify-write: lock its row until commit (InnoDB row lock) so that
			// two requests of the same employee approved at the same moment cannot lose a deduction.
			$db->query("SELECT nb_holiday FROM ".MAIN_DB_PREFIX."holiday_users WHERE fk_user = ".((int) $leave->fk_user)." AND fk_type = ".((int) $leave->fk_type)." FOR UPDATE");
			$employee = new User($db);
			$employee->fetch((int) $leave->fk_user);
			$nbOpenDay = num_open_day($leave->date_debut_gmt, $leave->date_fin_gmt, 0, 1, (int) $leave->halfday, $employee->country_id, (int) $leave->fk_user);
			$newBalance = (float) $leave->getCPforUser($leave->fk_user, $leave->fk_type) - $nbOpenDay;
			if ($leave->addLogCP($user->id, $leave->fk_user, $leave->ref.' - '.$langs->transnoentitiesnoconv('HolidayConsumption'), $newBalance, $leave->fk_type) < 0) {
				$verif = -1;
			}
			if ($verif > 0 && $leave->updateSoldeCP($leave->fk_user, $newBalance, $leave->fk_type) < 0) {
				$verif = -1;
			}
		}
	} else {
		$leave->date_refuse     = dol_now();
		$leave->fk_user_refuse  = (int) $user->id;
		$leave->status          = Holiday::STATUS_REFUSED;
		$leave->detail_refuse   = $detailRefuse;
		$verif = $leave->update($user);
	}

	if ($verif > 0) {
		$db->commit();
		dol_syslog('sgpayroll leave_list.php: leave '.$action.' id='.$rid.' by user='.$user->id, LOG_INFO);
		setEventMessages($langs->trans($action === 'approve' ? 'LeaveApproved' : 'SghrLeaveRefused'), null, 'mesgs');
	} else {
		$db->rollback();
		dol_syslog('sgpayroll leave_list.php: leave '.$action.' failed id='.$rid.' user='.$user->id.' error='.strip_tags($leave->error), LOG_ERR);
		setEventMessages('', $getLeaveErrors($leave), 'errors');
	}
	header('Location: '.$backUrl);
	exit;
}

// ── FETCH LEAVE LIST ──────────────────────────────────────────────────────────
$sql  = "SELECT h.rowid, h.ref, h.fk_user, h.statut, h.date_debut, h.date_fin, h.halfday, h.description, h.detail_refuse, h.fk_type,";
$sql .= " u.lastname, u.firstname";
$sql .= " FROM ".MAIN_DB_PREFIX."holiday h";
$sql .= " INNER JOIN ".MAIN_DB_PREFIX."user u ON u.rowid = h.fk_user";
$sql .= " WHERE h.entity = ".(int) $conf->entity;
$sql .= " AND u.entity IN (".getEntity('user').")";
// Scope restriction: '' for company-wide viewers, " AND h.fk_user IN (...)" for 'sub' / 'own'.
$sql .= sghr_restrict_sql($db, $user, 'leave', 'view', 'h.fk_user');
// Optional employee filter: a filter outside the view scope was already refused above.
if ($fk_user_param > 0) {
	$sql .= " AND h.fk_user = ".$fk_user_param;
}
$sql .= " ORDER BY h.date_debut DESC, h.rowid DESC LIMIT 300";
$resql = $db->query($sql);
$rows = array();
while ($resql && ($obj = $db->fetch_object($resql))) {
	$rows[] = $obj;
}
if ($resql) {
	$db->free($resql);
}

// ── PAGE OUTPUT ───────────────────────────────────────────────────────────────
llxHeader('', $langs->trans('Leave'), '', '', 0, 0, '', '', '', 'bodyforlist mod-sgpayroll page-leave-list');

$fk_user_for_tabs = $fk_user_param > 0 ? $fk_user_param : (int) $user->id;
$user_for_title = new User($db);
$user_for_title->fetch($fk_user_for_tabs);
print load_fiche_titre($langs->trans('EmployeeProfile').' — '.dol_escape_htmltag($user_for_title->getFullName($langs)), '', 'title_hrm');

$head = sghr_employee_prepare_head($fk_user_for_tabs, $user);
print dol_get_fiche_head($head, 'leave', '', 0, '');

print load_fiche_titre($langs->trans('Leave'), '', 'title_hrm');

// ── Apply Leave Form ──────────────────────────────────────────────────────────
print '<div class="fichecenter">'."\n";

// The apply form is a self-service write: only shown to a leave->apply holder viewing their own list.
if ($canApply && $fk_user_param !== (int) $user->id) {
	$typeOptions = array();
	foreach ($leaveTypes as $typeId => $type) {
		$typeOptions[$typeId] = $type['label'];
	}
	print '<form method="POST" action="leave_list.php">'."\n";
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="apply">';
	print '<table class="border centpercent tableforfield">'."\n";
	print '<tr class="liste_titre"><td colspan="6"><b>'.$langs->trans('ApplyLeave').'</b></td></tr>';
	print '<tr>';

	print '<td>'.$form->selectarray('leave_type_id', $typeOptions, GETPOSTINT('leave_type_id'), 1, 0, 0, '', 0, 0, 0, '', 'maxwidth200', 0).'</td>';
	if (count($typeOptions) === 0) {
		// No type in the dictionary: the core Holiday setup is the place to define them.
		$setupUrl = dol_buildpath('/holiday/admin/holiday.php', 1);
		print '</tr><tr><td colspan="6" class="opacitymedium">'.$langs->trans('SghrNoLeaveTypes');
		if ($user->admin) {
			print ' <a href="'.$setupUrl.'">'.$langs->trans('Setup').'</a>';
		}
		print '</td></tr>'."\n";
		print '</table>';
		print '</form>'."\n";
	} else {
		print '<td>'.$langs->trans('DateStart').': '.$form->selectDate(-1, 'date_from', 0, 0, 0, '', 1, 1).'</td>';
		print '<td>'.$langs->trans('DateEnd').':&nbsp; '.$form->selectDate(-1, 'date_to', 0, 0, 0, '', 1, 1).'</td>';
		print '<td><input type="text" name="reason" placeholder="'.dol_escape_htmltag($langs->trans('Reason')).'" class="flat maxwidth200"></td>';
		print '<td><input type="submit" value="'.$langs->trans('Apply').'" class="butAction"></td>';
		print '</tr>';
		print '</table>';
		print '</form>'."\n";
	}
}
print '</div>'."\n";

// MOM leave guidance link
print '<div class="info" style="margin-bottom:8px">'.img_picto('', 'info', 'class="paddingright"');
printf(
	$langs->trans('MomLeaveGuidanceNote', '<a href="https://www.mom.gov.sg/employment-practices/leave-and-holidays" target="_blank" rel="noopener">MOM Leave Guide</a>'),
	''
);
print '<br>'.sgpayroll_portal_links('leave');
print '</div>';

// ── Leave List ────────────────────────────────────────────────────────────────
// Status of the core Holiday object.
$statusMap = array(
	Holiday::STATUS_DRAFT     => array('SghrLeaveStatusDraft', 'badge-status0'),
	Holiday::STATUS_VALIDATED => array('SghrLeaveStatusPending', 'badge-status4'),
	Holiday::STATUS_APPROVED  => array('SghrLeaveStatusApproved', 'badge-status1'),
	Holiday::STATUS_CANCELED  => array('SghrLeaveStatusCanceled', 'badge-status9'),
	Holiday::STATUS_REFUSED   => array('SghrLeaveStatusRefused', 'badge-status8'),
);

print '<div class="div-table-responsive">'."\n";
print '<table class="tagtable nobottomiftotal liste">'."\n";
print '<tr class="liste_titre">';
foreach (array('Employee', 'LeaveType', 'DateStart', 'DateEnd', 'Days', 'Reason', 'Status', '') as $h) {
	print '<td>'.($h ? $langs->trans($h) : '&nbsp;').'</td>';
}
print '</tr>'."\n";

foreach ($rows as $r) {
	$st    = (int) $r->statut;
	$badge = $statusMap[$st][1];
	$label = $langs->trans($statusMap[$st][0]);
	$days  = num_open_day($db->jdate($r->date_debut, 1), $db->jdate($r->date_fin, 1), 0, 1, (int) $r->halfday, '', (int) $r->fk_user);
	print '<tr class="oddeven">';
	print '<td>'.dol_escape_htmltag(sgpayroll_format_employee_name($r->firstname, $r->lastname)).'</td>';
	print '<td>'.dol_escape_htmltag(isset($leaveTypes[(int) $r->fk_type]) ? $leaveTypes[(int) $r->fk_type]['label'] : '#'.(int) $r->fk_type).'</td>';
	print '<td>'.dol_print_date($db->jdate($r->date_debut), 'day').'</td>';
	print '<td>'.dol_print_date($db->jdate($r->date_fin), 'day').'</td>';
	print '<td class="center">'.price2num($days, 2).'</td>';
	print '<td class="tdoverflowmax150">'.dol_escape_htmltag($r->description ?? '').'</td>';
	print '<td class="center"><span class="badge '.$badge.'">'.dol_escape_htmltag($label).'</span>';
	if ($st === Holiday::STATUS_REFUSED && $r->detail_refuse !== null && $r->detail_refuse !== '') {
		print '<br><span class="opacitymedium small">'.dol_escape_htmltag($r->detail_refuse).'</span>';
	}
	print '</td>';
	print '<td class="center nowraponall">';
	// Approve / refuse only for a pending request whose owner is inside the caller's edit scope
	// (same test as the server side; never the caller's own request for a team approver).
	// The scope helper caches the subordinate list: no per-row query.
	if ($st === Holiday::STATUS_VALIDATED && sghr_can_edit_user($db, $user, 'leave', (int) $r->fk_user)) {
		print '<form method="POST" action="leave_list.php" autocomplete="off">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="rowid" value="'.(int) $r->rowid.'">';
		if ($fk_user_param > 0) {
			print '<input type="hidden" name="fk_user" value="'.$fk_user_param.'">';
		}
		print '<input type="text" class="flat maxwidth100" name="detail_refuse" placeholder="'.dol_escape_htmltag($langs->trans('DetailRefusCP')).'">';
		print ' <button type="submit" name="action" value="approve" class="button buttongen smallpaddingimp">'.$langs->trans('Approve').'</button>';
		print ' <button type="submit" name="action" value="reject" class="button smallpaddingimp buttonRefused">'.$langs->trans('Refuse').'</button>';
		print '</form>';
	}
	print '</td></tr>'."\n";
}
if (empty($rows)) {
	print '<tr><td colspan="8" class="opacitymedium center">'.$langs->trans('NoRecordFound').'</td></tr>';
}
print '</table></div>';

// Close the tab card opened by dol_get_fiche_head() above.
print dol_get_fiche_end();

llxFooter();
$db->close();
