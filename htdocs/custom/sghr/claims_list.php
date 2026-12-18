<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */
/** \file claims_list.php — Expense claims submit & approve */

$res = 0;
if (!$res && file_exists("../main.inc.php"))      { $res = @include '../main.inc.php'; }
if (!$res && file_exists("../../main.inc.php"))    { $res = @include '../../main.inc.php'; }
if (!$res && file_exists("../../../main.inc.php")) { $res = @include '../../../main.inc.php'; }
if (!$res) die('Cannot load main.inc.php');

dol_include_once('sghr/lib/sghr.lib.php');

if (!isModEnabled("sghr")) accessforbidden();
// Internal users only: an external user (linked to a third party) never gets a
// legitimate sghr scope, whatever right row was granted to its account.
if (empty($user->id) || $user->socid > 0) accessforbidden();

// ── ACCESS GATE (claims domain) ───────────────────────────────────────────────
// Self-service is never implicit: a logged-in user holding no sghr right gets ''
// and is refused. 'all' = claims->read (company-wide readers) or claims->approve,
// 'sub' = claims->approve_team (self + subordinates), 'own' = claims->submit
// (see sghr_scope_rights() in sghr.lib.php; employee->read opens nothing here).
$viewScope = sghr_get_scope($db, $user, 'claims', 'view');
if ($viewScope === '') accessforbidden();

// Edit (approve / reject / unapprove) scope: 'all' = claims->approve, 'sub' =
// claims->approve_team limited to subordinates and NEVER the caller's own claims,
// '' = nobody. Being a supervisor in the org chart alone grants nothing.
$editScope = sghr_get_scope($db, $user, 'claims', 'edit');
$canSubmit = $user->admin || sghr_user_has_right($user, 'claims->submit');

// List restriction: '' for company-wide viewers, " AND c.fk_user IN (...)" for
// 'sub' / 'own', " AND 1 = 0" when nothing may be seen (fails closed).
$restrictSql = sghr_restrict_sql($db, $user, 'claims', 'view', 'c.fk_user');

// 'errors' for the core ErrorRecordNotFound message (status precondition not met).
$langs->loadLangs(array('sghr@sghr', 'errors'));
// 'aZ09' (not 'aZ'): the 'aZ' filter strips nothing but refuses any value that is
// not purely alphabetic, which silently turned 'batch_approve' into ''.
$action = GETPOST('action', 'aZ09');

$fkUserFilter = GETPOST('fk_user', 'int');
// A filter on somebody else's claims must stay inside the viewer's scope.
if ($fkUserFilter > 0 && (int) $fkUserFilter !== (int) $user->id
	&& !sghr_can_view_user($db, $user, 'claims', $fkUserFilter)) {
	accessforbidden();
}

// CSRF: all state-changing claim actions must carry a valid session token.
if (in_array($action, array('submit', 'approve', 'reject', 'unapprove', 'delete', 'batch_approve'), true)
	&& !verifyToken(GETPOST('token', 'aZ09'))) {
	setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	$action = '';
}
$hookmanager->initHooks(array('sghrclaimslist'));

/**
 * Fetch one claim of the current entity (rowid, fk_user, status).
 * Returns the row object, or null when it does not exist, belongs to another
 * entity or has no valid owner (fails closed).
 *
 * @param  int        $rowid Claim id
 * @return object|null
 */
$fetchClaim = function ($rowid) use ($db, $conf) {
	$rowid = (int) $rowid;
	if ($rowid <= 0) return null;
	$sql = "SELECT c.rowid, c.fk_user, c.status FROM ".MAIN_DB_PREFIX."sgpayroll_claims c"
		. " WHERE c.rowid = ".$rowid." AND c.entity = ".(int) $conf->entity;
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog('sgpayroll claims_list: fetch claim rowid='.$rowid.' failed '.$db->lasterror(), LOG_ERR);
		return null;
	}
	$obj = $db->fetch_object($resql);
	$db->free($resql);
	return ($obj && (int) $obj->fk_user > 0) ? $obj : null;
};

// ── SUBMIT ───────────────────────────────────────────────────────────────────
if ($action === 'submit') {
	// Only a claims->submit holder may create a claim, and only on their own behalf.
	if (!$canSubmit) accessforbidden();

	// Server-side validation (the HTML5 constraints of the form are no gate): a real date,
	// a strictly positive amount with at most 2 decimals, and one of the offered categories.
	$claimCategories = array('Transport', 'Meal', 'Medical', 'Entertainment', 'Other');
	$claimDateRaw    = GETPOST('claim_date', 'alpha');
	$claimAmountRaw  = price2num(GETPOST('amount', 'alpha'), 'MU');
	$claimAmount     = (float) $claimAmountRaw;
	$claimCategory   = GETPOST('category', 'aZ');
	$claimErrors     = array();
	if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $claimDateRaw, $claimDateParts)
		|| (int) $claimDateParts[1] < 1900 || (int) $claimDateParts[1] > 2100
		|| !checkdate((int) $claimDateParts[2], (int) $claimDateParts[3], (int) $claimDateParts[1])) {
		$claimErrors[] = $langs->trans('ErrorFieldFormat', $langs->transnoentitiesnoconv('ClaimDate'));
	}
	if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', (string) $claimAmountRaw) || $claimAmount <= 0) {
		$claimErrors[] = $langs->trans('ErrorFieldFormat', $langs->transnoentitiesnoconv('ClaimAmount'));
	}
	if (!in_array($claimCategory, $claimCategories, true)) $claimCategory = 'Other';
	if (count($claimErrors)) {
		setEventMessages('', $claimErrors, 'errors');
		header('Location: claims_list.php'); exit;
	}
	$db->begin();
	$sql = "INSERT INTO ".MAIN_DB_PREFIX."sgpayroll_claims"
	     . " (fk_user, claim_date, category, description, amount, is_cpf_liable, status, entity, date_creation, fk_user_creat)"
	     . " VALUES (".(int)$user->id.",'".$db->escape($claimDateRaw)."',"
	     . "'".$db->escape($claimCategory)."',"
	     . "'".$db->escape(GETPOST('description','restricthtml'))."',"
	     . $claimAmount.","
	     . (GETPOST('is_cpf_liable','int')?1:0).",'submitted',".(int)$conf->entity.",NOW(),".(int)$user->id.")";
	if ($db->query($sql)) {
		$db->commit();
		dol_syslog('sgpayroll claims_list: claim submitted user='.$user->id, LOG_INFO);
		setEventMessages($langs->trans('ClaimSubmitted'), null, 'mesgs');
	} else {
		$db->rollback();
		dol_syslog('sgpayroll claims_list: submit error '.$db->lasterror(), LOG_ERR);
		// Nothing was stored: say so (the SQL detail stays in the log)
		setEventMessages($langs->trans('Error'), null, 'errors');
	}
	header('Location: claims_list.php'); exit;
}

// ── SINGLE-ROW APPROVAL ACTIONS ───────────────────────────────────────────────
// approve / reject / unapprove share one gate: the row must exist in the current
// entity and its owner must lie inside the caller's edit scope. Company-wide
// approvers may act on every claim, team approvers only on their subordinates'
// claims and never on their own; company-wide readers (claims->read) have no edit scope.
if (in_array($action, array('approve', 'reject', 'unapprove'), true)) {
	$rid   = GETPOST('rowid', 'int');
	$claim = $fetchClaim($rid);
	if (!$claim || !sghr_can_edit_user($db, $user, 'claims', (int) $claim->fk_user)) {
		dol_syslog('sgpayroll claims_list: '.$action.' refused for claim rowid='.$rid.' user='.$user->id, LOG_WARNING);
		accessforbidden();
	}
	// A rejection is dated like an approval; unapproving sends the claim back to 'submitted'
	// and clears who acted on it and when, so the next decision starts from a clean row.
	$set = array(
		'approve'   => "status='approved', fk_user_approve=".(int)$user->id.", date_approve=NOW()",
		'reject'    => "status='rejected', fk_user_approve=".(int)$user->id.", date_approve=NOW()",
		'unapprove' => "status='submitted', fk_user_approve=NULL, date_approve=NULL",
	);
	// Status precondition, inside the UPDATE itself: approve / reject only apply to
	// a claim still 'submitted', unapprove only to an 'approved' one. A stale page
	// or a double submission then matches no row (affected_rows = 0) instead of
	// silently re-processing a claim that was already handled.
	$whereStatus = array(
		'approve'   => " AND status='submitted'",
		'reject'    => " AND status='submitted'",
		'unapprove' => " AND status='approved'",
	);
	$db->begin();
	$resUpd = $db->query("UPDATE ".MAIN_DB_PREFIX."sgpayroll_claims SET ".$set[$action]
		." WHERE rowid=".(int)$rid." AND entity=".(int)$conf->entity.$whereStatus[$action]);
	$nbUpd  = ($resUpd ? (int) $db->affected_rows($resUpd) : 0);
	if ($resUpd && $nbUpd > 0) {
		$db->commit();
		dol_syslog('sgpayroll claims_list: '.$action.' claim rowid='.$rid.' by user='.$user->id, LOG_INFO);
		if ($action === 'unapprove') setEventMessages($langs->trans('RecordUnapproved'), null, 'mesgs');
	} else {
		$db->rollback();
		if ($resUpd) {
			dol_syslog('sgpayroll claims_list: '.$action.' claim rowid='.$rid.' matched no row (status precondition not met) user='.$user->id, LOG_WARNING);
			setEventMessages($langs->trans($action === 'unapprove' ? 'ErrorRecordNotFound' : 'SghrLeaveNotPending'), null, 'errors');
		} else {
			dol_syslog('sgpayroll claims_list: '.$action.' failed for claim rowid='.$rid.' '.$db->lasterror(), LOG_ERR);
			setEventMessages($langs->trans('Error'), null, 'errors');
		}
	}
	header('Location: claims_list.php'); exit;
}

if ($action === 'delete') {
	$rid   = GETPOST('rowid', 'int');
	$claim = $fetchClaim($rid);
	// Who may delete (semantics kept): the owner of a claim still in 'submitted'
	// (self-service), or a company-wide claims approver (admin / claims->approve).
	// Team approvers and company-wide readers may not delete; the owner must stay in scope.
	// A paid claim (settled through a payroll line) is history and is never deleted.
	$isOwner     = ($claim && (int) $claim->fk_user === (int) $user->id);
	$notPaid     = ($claim && (string) $claim->status !== 'paid');
	$canDelete   = $notPaid && (($isOwner && (string) $claim->status === 'submitted'
		&& sghr_can_view_user($db, $user, 'claims', (int) $claim->fk_user))
		|| $editScope === 'all');

	// A company-wide approver passes the scope test even when the row does not
	// exist (or the id is bogus): keep the id check, fail closed.
	if (!$claim || $rid <= 0) $canDelete = false;
	if (!$canDelete) {
		dol_syslog('sgpayroll claims_list: delete refused for claim rowid='.$rid.' user='.$user->id, LOG_WARNING);
		accessforbidden('NotEnoughPermissions');
	}

	$db->begin();
	// The owner path is only valid for a claim still 'submitted': keep that
	// precondition in the DELETE itself, so a claim approved in between is never
	// deleted by its owner. Company-wide approvers may delete any status but 'paid'.
	$sqlDel = "DELETE FROM ".MAIN_DB_PREFIX."sgpayroll_claims WHERE rowid = ".(int)$rid." AND entity = ".(int)$conf->entity;
	if ($editScope !== 'all') $sqlDel .= " AND status = 'submitted'";
	$sqlDel .= " AND (status IS NULL OR status <> 'paid')";
	$resDel = $db->query($sqlDel);
	$nbDel  = ($resDel ? (int) $db->affected_rows($resDel) : 0);
	if ($resDel && $nbDel > 0) {
		$db->commit();
		setEventMessages($langs->trans('RecordDeleted'), null, 'mesgs');
	} else {
		$db->rollback();
		if ($resDel) {
			dol_syslog('sgpayroll claims_list: delete matched no row (claim rowid='.$rid.' not in an allowed status) user='.$user->id, LOG_WARNING);
			setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
		} else {
			dol_syslog('sgpayroll claims_list: delete failed for claim rowid='.$rid.' '.$db->lasterror(), LOG_ERR);
			setEventMessages($langs->trans('Error'), null, 'errors');
		}
	}

	$backUrl = 'claims_list.php';
	if ($fkUserFilter > 0) $backUrl .= '?fk_user='.(int) $fkUserFilter;
	header('Location: '.$backUrl);
	exit;
}

// ── BATCH ACTIONS ─────────────────────────────────────────────────────────────
if ($action === 'batch_approve') {
	// Needs an edit scope at all; rows outside it (the caller's own claims for a
	// team approver, unknown ids, other entities, already processed claims) are
	// silently skipped.
	if ($editScope === '') accessforbidden();
	$tids = GETPOST('tms', 'array:int');
	$tids = array_values(array_unique(array_filter(array_map('intval', (array) $tids))));
	if (!empty($tids)) {
		// One batched ownership lookup up-front (no SQL inside the loop); the
		// subordinate id list is resolved once by the helper and cached per request.
		$sqlSec = "SELECT c.rowid, c.fk_user FROM ".MAIN_DB_PREFIX."sgpayroll_claims c"
			. " WHERE c.rowid IN (".implode(',', array_map('intval', $tids)).") AND c.entity = ".(int) $conf->entity;
		$resSec = $db->query($sqlSec);
		$ownerMap = array();
		while ($resSec && ($objSec = $db->fetch_object($resSec))) {
			$ownerMap[(int) $objSec->rowid] = (int) $objSec->fk_user;
		}
		if ($resSec) {
			$db->free($resSec);
		} else {
			dol_syslog('sgpayroll claims_list: batch_approve ownership lookup failed '.$db->lasterror(), LOG_ERR);
		}

		// Resolve the subordinate list BEFORE the loop (the helper caches it per
		// request): sghr_can_edit_user() then runs no query at all per row.
		if ($editScope === 'sub') sghr_get_subordinate_ids($db, $user->id);
		$allowedIds = array();
		foreach ($ownerMap as $rowid => $ownerId) {
			if (sghr_can_edit_user($db, $user, 'claims', $ownerId)) $allowedIds[] = $rowid;
		}

		$count = 0;
		if (!empty($allowedIds)) {
			$db->begin();
			$resB = $db->query("UPDATE ".MAIN_DB_PREFIX."sgpayroll_claims SET status='approved', fk_user_approve=".(int)$user->id.", date_approve=NOW()"
				. " WHERE rowid IN (".implode(',', array_map('intval', $allowedIds)).") AND entity = ".(int) $conf->entity." AND status='submitted'");
			if ($resB) {
				$count = (int) $db->affected_rows($resB);
			}
			if ($count > 0) {
				$db->commit();
			} else {
				$db->rollback();
			}
		}
		dol_syslog('sgpayroll claims_list: batch_approve approved '.$count.' claim(s) by user='.$user->id, LOG_INFO);
		setEventMessages($langs->trans('BatchApprovedSuccess', $count), null, $count > 0 ? 'mesgs' : 'warnings');
	}
	header('Location: claims_list.php'); exit;
}

// ── FETCH ─────────────────────────────────────────────────────────────────────
$sql  = "SELECT c.*, u.lastname, u.firstname FROM ".MAIN_DB_PREFIX."sgpayroll_claims c";
$sql .= " INNER JOIN ".MAIN_DB_PREFIX."user u ON u.rowid = c.fk_user";
$sql .= " WHERE c.entity = ".(int)$conf->entity;
$sql .= " AND u.entity IN (".getEntity('user').")";
$sql .= $restrictSql;
// Optional employee filter: a filter outside the view scope was already refused above.
if ($fkUserFilter > 0) $sql .= " AND c.fk_user = ".(int)$fkUserFilter;
$sql .= " ORDER BY c.claim_date DESC LIMIT 200";
$res  = $db->query($sql); $rows = array();
while ($res && $obj = $db->fetch_object($res)) $rows[] = $obj;
if ($res) $db->free($res);

// ── PAGE ─────────────────────────────────────────────────────────────────────
llxHeader('', $langs->trans('ExpenseClaims'), '');

$ownOnly = ($viewScope === 'own');
$fk_user_for_tabs = $fkUserFilter ?: ($ownOnly ? (int) $user->id : 0);
// The tab header may only show a person inside the caller's claims view scope.
if ($fk_user_for_tabs > 0 && (int)$fk_user_for_tabs !== (int)$user->id
	&& !sghr_can_view_user($db, $user, 'claims', (int)$fk_user_for_tabs)) {
	$fk_user_for_tabs = 0;
}
if ($fk_user_for_tabs > 0) {
	$user_for_title = new User($db);
	$user_for_title->fetch($fk_user_for_tabs);
	// User::fetch(id) has no entity filter (unlike the list query): a company-wide
	// viewer must not get the name and tab bar of a user of another entity.
	$tabUserEntities = array_map('intval', explode(',', (string) $user_for_title->entity));
	if (empty($user_for_title->id)
		|| (!in_array(0, $tabUserEntities, true) && !in_array((int) $conf->entity, $tabUserEntities, true))) {
		$fk_user_for_tabs = 0;
	}
}
if ($fk_user_for_tabs > 0) {
	print load_fiche_titre($langs->trans('EmployeeProfile').' — '.dol_escape_htmltag($user_for_title->getFullName($langs)), '', 'title_hrm');

	$head = sghr_employee_prepare_head($fk_user_for_tabs);
	print dol_get_fiche_head($head, 'claims', '', 0, '');
}

print load_fiche_titre($langs->trans('ExpenseClaims'), '', 'sghr@sghr');

// Per-row action rights, resolved once before printing. sghr_can_edit_user() costs
// no per-row query: the scope is a right check and the subordinate list is resolved
// here, before the loop, and cached per request by the helper.
if ($editScope === 'sub') sghr_get_subordinate_ids($db, $user->id);
$rowCanEdit = array();
$anyApprovable = false;
foreach ($rows as $r) {
	$rowCanEdit[(int) $r->rowid] = sghr_can_edit_user($db, $user, 'claims', (int) $r->fk_user);
	if ($rowCanEdit[(int) $r->rowid] && $r->status === 'submitted') $anyApprovable = true;
}
// The batch (checkbox) column, its header toggle and the batch button appear only
// when at least one listed claim can actually be approved by this user, so the
// header and every row always have the same number of cells.
$showCheckColumn = $anyApprovable;
$colspan = $showCheckColumn ? 9 : 8;

if ($canSubmit) {
$categories = array('Transport','Meal','Medical','Entertainment','Other');
print '<form method="POST" action="claims_list.php">';
print '<input type="hidden" name="action" value="submit"><input type="hidden" name="token" value="'.newToken().'">';
print '<table class="noborder" style="width:auto"><tr class="liste_titre"><td colspan="7">'.$langs->trans('NewClaim').'</td></tr><tr>';
print '<td><input type="date" name="claim_date" value="'.dol_print_date(dol_now(),'%Y-%m-%d').'" class="flat"></td>';
print '<td><select name="category" class="flat">';
foreach ($categories as $c) print '<option value="'.$c.'">'.$c.'</option>';
print '</select></td>';
print '<td><input type="text" name="description" placeholder="'.$langs->trans('Description').'" class="flat" style="width:200px"></td>';
print '<td>S$<input type="number" name="amount" value="0.00" step="0.01" class="flat width100 right"></td>';
print '<td><input type="checkbox" name="is_cpf_liable" value="1"> CPF-liable</td>';
print '<td><input type="submit" value="'.$langs->trans('Submit').'" class="button"></td>';
print '</tr></table></form><br>';
}

$badgeMap = array('draft'=>'badge-status0','submitted'=>'badge-status4','approved'=>'badge-status1','rejected'=>'badge-status8','paid'=>'badge-status9');
// The batch form is NOT wrapped around the table: a <form> may not be nested, and
// the per-row action forms would otherwise close it. Checkboxes and the batch
// button are attached to it with the HTML5 "form" attribute instead.
if ($showCheckColumn) {
	print '<form method="POST" action="claims_list.php" id="claims-batch-form">';
	print '<input type="hidden" name="action" value="batch_approve">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '</form>';
}

print '<div class="div-table-responsive"><table class="tagtable liste">';
print '<tr class="liste_titre">';
if ($showCheckColumn) print '<td class="center"><input type="checkbox" id="checkall_claims" onclick="toggleAllClaims(this)"></td>';
print '<td>'.$langs->trans('Employee').'</td>';
print '<td>'.$langs->trans('ClaimDate').'</td>';
print '<td>'.$langs->trans('Category').'</td>';
print '<td>'.$langs->trans('Description').'</td>';
print '<td class="right">'.$langs->trans('ClaimAmount').'</td>';
print '<td class="center">'.$langs->trans('IsCpfLiable').'</td>';
print '<td class="center">'.$langs->trans('Status').'</td>';
print '<td class="center">'.$langs->trans('Action').'</td>';
print '</tr>';

foreach ($rows as $r) {
	$rid     = (int) $r->rowid;
	$canAct  = !empty($rowCanEdit[$rid]);
	$isOwner = ((int) $r->fk_user === (int) $user->id);
	// Same rule as the server-side delete gate: own claim still in 'submitted', or company-wide approver; never a paid claim.
	$canDeleteThis = ((string) $r->status !== 'paid') && (($isOwner && $r->status === 'submitted') || $editScope === 'all');
	$rowidAttr = ' value="'.$rid.'"';
	print '<tr class="oddeven">';
	if ($showCheckColumn) {
		print '<td class="center">';
		if ($canAct && $r->status === 'submitted') {
			print '<input type="checkbox" name="tms[]" value="'.$rid.'" form="claims-batch-form" class="claim_checkbox">';
		}
		print '</td>';
	}
	print '<td>'.dol_escape_htmltag(sgpayroll_format_employee_name($r->firstname, $r->lastname)).'</td>';
	print '<td>'.dol_escape_htmltag($r->claim_date).'</td>';
	print '<td>'.dol_escape_htmltag($r->category).'</td>';
	print '<td>'.dol_escape_htmltag($r->description).'</td>';
	print '<td class="right">'.price($r->amount).'</td>';
	print '<td class="center">'.($r->is_cpf_liable?'✓':'').'</td>';
	$statusLangKey = array('draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'rejected' => 'Refused', 'paid' => 'Paid');
	$statusLabel = isset($statusLangKey[(string) $r->status]) ? $langs->trans($statusLangKey[(string) $r->status]) : ucfirst((string) $r->status);
	print '<td class="center"><span class="badge '.($badgeMap[$r->status]??'badge-status0').'">'.dol_escape_htmltag($statusLabel).'</span></td>';
	print '<td class="center">';
	// Approve / reject / unapprove only when the server-side gate (edit scope of
	// this row's owner) will accept the action; reject is offered to team approvers
	// too, since it is gated exactly like approve.
	if ($canAct && $r->status === 'submitted') {
		print '<form method="POST" action="claims_list.php" style="display:inline">';
		print '<input type="hidden" name="rowid"'.$rowidAttr.'><input type="hidden" name="token" value="'.newToken().'">';
		print '<button name="action" value="approve" class="button buttongen smallpaddingimp">'.$langs->trans('Approve').'</button> ';
		print '<button name="action" value="reject"  class="button buttongen smallpaddingimp">'.$langs->trans('Refuse').'</button>';
		print '</form>';
	} elseif ($canAct && $r->status === 'approved') {
		print '<form method="POST" action="claims_list.php" style="display:inline">';
		print '<input type="hidden" name="rowid"'.$rowidAttr.'><input type="hidden" name="token" value="'.newToken().'">';
		print '<button name="action" value="unapprove" class="button buttongen smallpaddingimp">'.$langs->trans('BackToDraft').'</button>';
		print '</form>';
	}

	if ($canDeleteThis) {
		print ' <form method="POST" action="claims_list.php" style="display:inline">';
		print '<input type="hidden" name="action" value="delete"><input type="hidden" name="rowid"'.$rowidAttr.'>';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<button type="submit" class="button buttongen smallpaddingimp" onclick="return confirm(\''.dol_escape_js($langs->transnoentities('ConfirmDelete')).'?\')">'.img_picto('', 'delete').'</button>';
		print '</form>';
	}
	print '</td></tr>';
}
if (empty($rows)) print '<tr><td colspan="'.$colspan.'" class="opacitymedium center">'.$langs->trans('NoRecordFound').'</td></tr>';
print '</table></div>';

if ($showCheckColumn) {
	print '<div class="tabsAction">';
	print '<button type="submit" form="claims-batch-form" class="butAction">'.$langs->trans('ApproveSelected').'</button>';
	print '</div>';
}

// Close the tab card opened by dol_get_fiche_head() above (it was never closed).
if ($fk_user_for_tabs > 0) {
	print dol_get_fiche_end();
}

print '<script>
function toggleAllClaims(master) {
	var cb = document.querySelectorAll(".claim_checkbox");
	cb.forEach(function(c) { c.checked = master.checked; });
}
</script>';
llxFooter();
$db->close();
