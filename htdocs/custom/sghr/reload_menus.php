<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */

/**
 * \file        reload_menus.php
 * \ingroup     sghr
 * \brief       Admin tool: rebuild the SG Payroll menus and permissions of the current entity.
 *
 *              GET                 -> report + confirmation form. Nothing is modified.
 *              POST action=reload  -> CSRF token required.
 *                 1. delete every menu entry of this module held in the database. Menu rows are
 *                    written once, at activation, and are never updated afterwards: entries that
 *                    a new version removes or changes (e.g. the old separate "My Payroll" top
 *                    menu) only disappear this way;
 *                 2. run the standard module init: menus are re-created from the descriptor,
 *                    new permissions are registered and granted to administrator users
 *                    (same code path as the module activation, setup values are kept);
 *                 3. optional: remove the legacy READ permissions (employee documents / CV /
 *                    recruitment) from the non-administrator users of this entity. Earlier
 *                    versions handed these out by default to every new user;
 *                 4. drop the "current menu" flag kept in the session.
 *               No business data (employees, payslips, claims, leave, setup) is touched.
 *               Run it once on each entity after uploading a new version of the module.
 *
 * Access: internal users with the administrator profile.
 */

$res = 0;
if (!$res && file_exists("../main.inc.php"))       { $res = @include '../main.inc.php'; }
if (!$res && file_exists("../../main.inc.php"))     { $res = @include '../../main.inc.php'; }
if (!$res && file_exists("../../../main.inc.php")) { $res = @include '../../../main.inc.php'; }
if (!$res) die('Cannot load Dolibarr main.inc.php');

dol_include_once('sghr/lib/sghr.lib.php');
dol_include_once('sghr/core/modules/modSghr.class.php');

// ── Security: administrator profile only ─────────────────────────────────────
if (!isModEnabled('sghr')) accessforbidden();
if (empty($user->id) || $user->socid > 0 || empty($user->admin)) accessforbidden();

$langs->loadLangs(array('sghr@sghr', 'admin'));

$module = new modSghr($db);
$entity = (int) $conf->entity;

// Permissions whose default grant was removed in 2.3.0 (see the module descriptor).
$legacyReadIds = array(677720088, 190961110, 999119990);
$legacyIdList = implode(', ', $legacyReadIds);

/**
 * Menu rows of this module stored for the current entity (shared rows of entity 0 included).
 *
 * @param  string $mainmenu Restrict to one top-menu key ('' = all of this module)
 * @return int              Number of rows, -1 if the query failed
 */
$countMenuRows = function ($mainmenu) use ($db, $entity) {
	$sql = "SELECT COUNT(*) AS nb FROM ".MAIN_DB_PREFIX."menu";
	$sql .= " WHERE module = 'sghr' AND menu_handler = 'all' AND entity IN (0, ".$entity.")";
	if ($mainmenu !== '') {
		$sql .= " AND mainmenu = '".$db->escape($mainmenu)."'";
	}
	$resql = $db->query($sql);
	if (!$resql) {
		return -1;
	}
	$nb = (int) $db->fetch_object($resql)->nb;
	$db->free($resql);
	return $nb;
};

/**
 * Ids of the module permissions registered in llx_rights_def for the current entity.
 *
 * @return int[]  Empty if none (or if the query failed: all permissions are then reported missing)
 */
$getRegisteredRightIds = function () use ($db, $entity) {
	$ids = array();
	$sql = "SELECT id FROM ".MAIN_DB_PREFIX."rights_def";
	$sql .= " WHERE module = 'sghr' AND entity = ".$entity;
	$resql = $db->query($sql);
	if (!$resql) {
		return $ids;
	}
	while ($obj = $db->fetch_object($resql)) {
		$ids[] = (int) $obj->id;
	}
	$db->free($resql);
	return $ids;
};

/**
 * Non-administrator users of the current entity holding at least one legacy READ right.
 *
 * @return int[]  User ids (empty if none)
 */
$getLegacyReadHolders = function () use ($db, $entity, $legacyIdList) {
	$ids = array();
	$sql = "SELECT DISTINCT ur.fk_user FROM ".MAIN_DB_PREFIX."user_rights AS ur";
	$sql .= " INNER JOIN ".MAIN_DB_PREFIX."user AS u ON u.rowid = ur.fk_user";
	// Users visible in the current entity (in transverse mode every user sits in entity 1)
	$sql .= " WHERE ur.fk_id IN (".$legacyIdList.") AND u.admin = 0 AND u.entity IN (".getEntity('user').")";
	$resql = $db->query($sql);
	if (!$resql) {
		return $ids;
	}
	while ($obj = $db->fetch_object($resql)) {
		$ids[] = (int) $obj->fk_user;
	}
	$db->free($resql);
	return $ids;
};

/**
 * Labels of the module permissions whose id is in the given list (descriptor order).
 *
 * @param  int[]  $ids Right ids
 * @return string      Labels joined by ", " (unescaped)
 */
$getRightLabels = function ($ids) use ($module) {
	$labels = array();
	foreach ($module->rights as $right) {
		if (in_array((int) $right[0], $ids, true)) {
			$labels[] = $right[1];
		}
	}
	return $labels;
};

// ── Action ───────────────────────────────────────────────────────────────────
$action = GETPOST('action', 'aZ09');
$report = null;

if ($action === 'reload') {
	if (!GETPOSTISSET('token') || !verifyToken(GETPOST('token', 'aZ09'))) {
		setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	} else {
		$rightsBefore = $getRegisteredRightIds();
		$rowsBefore = $countMenuRows('');
		$oldRowsBefore = $countMenuRows('sghrself');

		// 1. Drop the menu rows of this module, then 2. run the standard init.
		$errors = array();
		if ($module->delete_menus()) {
			$errors[] = $langs->trans('SghrReloadStepDeleteMenus');
		}
		if (!$module->init()) {
			$errors[] = $langs->trans('SghrReloadStepInit');
		}

		// 3. Optional: revoke the legacy READ rights on the users of this entity (one set-based DELETE).
		$revokedUsers = null;
		if (GETPOSTINT('revokelegacyread') === 1) {
			$holders = $getLegacyReadHolders();
			$revokedUsers = 0;
			if (count($holders) > 0) {
				$sql = "DELETE FROM ".MAIN_DB_PREFIX."user_rights";
				$sql .= " WHERE fk_id IN (".$legacyIdList.") AND fk_user IN (".implode(', ', $holders).")";
				if ($db->query($sql)) {
					$revokedUsers = count($holders);
				} else {
					$errors[] = $langs->trans('SghrReloadStepRevoke');
				}
			}
		}

		// 4. The highlighted menu entry is kept in the session: forget it.
		unset($_SESSION['idmenu']);

		$report = array(
			'errors' => $errors,
			'rows_before' => $rowsBefore,
			'old_rows_before' => $oldRowsBefore,
			'rows_after' => $countMenuRows(''),
			'old_rows_after' => $countMenuRows('sghrself'),
			'new_rights' => array_values(array_diff($getRegisteredRightIds(), $rightsBefore)),
			'revoked_users' => $revokedUsers,
		);
		if (count($errors) > 0) {
			setEventMessages($langs->trans('SghrReloadFailed'), $errors, 'errors');
		} else {
			setEventMessages($langs->trans('SghrReloadDone'), null, 'mesgs');
		}
	}
}

// ── Page ─────────────────────────────────────────────────────────────────────
$none = $langs->trans('SghrReloadNone');
$missingRightLabels = $getRightLabels(array_values(array_diff(
	array_map(function ($right) { return (int) $right[0]; }, $module->rights),
	$getRegisteredRightIds()
)));
$legacyHolders = count($getLegacyReadHolders());
$menuRows = $countMenuRows('');
$oldRows = $countMenuRows('sghrself');

$title = $langs->trans('SghrReloadMenusTitle');
llxHeader('', $title);
print load_fiche_titre($title, '', 'fa-sync-alt');

print '<div class="opacitymedium">'.$langs->trans('SghrReloadMenusIntro', $entity).'</div>';
print '<br>'."\n";

if (is_array($report)) {
	if (count($report['errors']) > 0) {
		print '<div class="error">'.$langs->trans('SghrReloadFailedRetry').'</div><br>'."\n";
	} else {
		$newRightLabels = $getRightLabels($report['new_rights']);
		print '<div class="info">';
		print '<strong>'.$langs->trans('SghrReloadDone').'</strong><br><br>';
		print $langs->trans('SghrReloadMenuRowsDeleted', max(0, (int) $report['rows_before'])).'<br>';
		print $langs->trans('SghrReloadMenuRowsCreated', max(0, (int) $report['rows_after'])).'<br>';
		print $langs->trans('SghrReloadOldMenuRemoved', max(0, (int) $report['old_rows_before']), max(0, (int) $report['old_rows_after'])).'<br>';
		print $langs->trans('SghrReloadNewRights', count($newRightLabels) > 0 ? dol_escape_htmltag(implode(', ', $newRightLabels)) : $none).'<br>';
		if ($report['revoked_users'] !== null) {
			print $langs->trans('SghrReloadLegacyRevoked', (int) $report['revoked_users']).'<br>';
		}
		print '</div><br>'."\n";

		print '<div class="tabBar">';
		print '<strong>'.$langs->trans('SghrReloadNextTitle').'</strong><br><br>';
		print $langs->trans('SghrReloadNext1').'<br>';
		print $langs->trans('SghrReloadNext2').'<br>';
		print $langs->trans('SghrReloadNext3').'<br>';
		print $langs->trans('SghrReloadNext4').'<br><br>';
		print '<a class="button" href="'.dol_buildpath('/user/list.php', 1).'">'.$langs->trans('SghrReloadLinkPerms').'</a>';
		print ' <a class="button" href="'.dol_buildpath('/sghr/index.php', 1).'?mainmenu=sghr">'.$langs->trans('ModuleSGPayrollName').'</a>';
		print '</div><br>'."\n";
	}
}

print '<div class="tabBar">';
print '<strong>'.$langs->trans('SghrReloadBefore').'</strong><br><br>';
print $langs->trans('SghrReloadMenuRows', max(0, (int) $menuRows)).'<br>';
print $langs->trans('SghrReloadOrphanRows', max(0, (int) $oldRows)).'<br>';
print $langs->trans('SghrReloadMissingRights', count($missingRightLabels) > 0 ? dol_escape_htmltag(implode(', ', $missingRightLabels)) : $none).'<br>';
print '</div><br>'."\n";

print '<form method="POST" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="reload">';
print '<div class="tabBar">';
print '<label for="revokelegacyread"><input type="checkbox" id="revokelegacyread" name="revokelegacyread" value="1"> ';
print $langs->trans('SghrReloadRevokeLegacyRead', (int) $legacyHolders).'</label>';
print '<br><br><div class="center"><input type="submit" class="button" value="'.$langs->trans('SghrReloadRun').'"></div>';
print '</div>';
print '</form>'."\n";

llxFooter();
