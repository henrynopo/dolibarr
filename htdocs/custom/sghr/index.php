<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */

/**
 * \file        index.php
 * \ingroup     sghr
 * \brief       Landing page of the "SG Payroll" top menu and of its section headers.
 *
 *              This page holds no data. It reads the module descriptor and opens the
 *              FIRST left-menu entry the current user is allowed to see — the very test
 *              the menu renderer applies on each entry (enabled + perms conditions) —
 *              so nobody lands on an "Access denied" page after clicking "SG Payroll".
 *              A user whose rights open no section at all gets a plain explanation.
 *
 *              A section header (Employees, Recruitment, Payroll) is shown as soon as ONE
 *              of its entries is allowed, so it cannot point at one fixed page: a user
 *              allowed to see "Employee Documents" only would be refused by the employee
 *              list. Such headers link to index.php?mainmenu=sghr&sggroup=<section code>
 *              and land on the first entry of the section this user may open.
 *
 * Access: the top-menu entry is shown only to users holding at least one SG Payroll
 * permission that opens a page of the module. The same rule is applied here (such
 * users never see the module and are refused when they open this page directly).
 */

$res = 0;
if (!$res && file_exists("../main.inc.php"))       { $res = @include '../main.inc.php'; }
if (!$res && file_exists("../../main.inc.php"))     { $res = @include '../../main.inc.php'; }
if (!$res && file_exists("../../../main.inc.php")) { $res = @include '../../../main.inc.php'; }
if (!$res) die('Cannot load Dolibarr main.inc.php');

dol_include_once('sghr/lib/sghr.lib.php');
dol_include_once('sghr/core/modules/modSghr.class.php');

// ── Security ──────────────────────────────────────────────────────────────────
if (!isModEnabled('sghr')) accessforbidden();
if (empty($user->id) || $user->socid > 0) accessforbidden(); // never anonymous, never external users

$langs->loadLangs(array('sghr@sghr', 'recruitment@sghr', 'cv@sghr'));

$module = new modSghr($db);

/**
 * Same evaluation the menu renderer does for one entry.
 *
 * @param  array $entry One line of the descriptor $this->menu array
 * @return boolean      True if the current user sees this entry
 */
$sghrEntryVisible = function ($entry) {
	if (!empty($entry['enabled']) && !verifCond($entry['enabled'])) {
		return false;
	}
	if (!empty($entry['perms']) && !verifCond($entry['perms'])) {
		return false;
	}
	return true;
};

// ── Rule of the top-menu entry: at least one permission that opens a page of this module ──
// Same reading as the top-menu entry of the descriptor: a user holding only rights that open
// no page (a delete or write right without its read right) does not see the module, and is
// refused here as well, instead of landing on a page that has nothing to show.
$hasRight = !empty($user->admin);
if (!$hasRight) {
	foreach ($module->menu as $entry) {
		if (isset($entry['type']) && $entry['type'] === 'left' && $sghrEntryVisible($entry)) {
			$hasRight = true;
			break;
		}
	}
}
if (!$hasRight) accessforbidden();

// ── Collect the left-menu entries the user really sees, in menu order ──────────
// An entry hangs from a section header or from another entry:
// fk_menu = 'fk_mainmenu=sghr[,fk_leftmenu=<code of the parent>]'.
$parentOf = array();
$visibleByCode = array();
foreach ($module->menu as $entry) {
	if (!isset($entry['type']) || $entry['type'] !== 'left' || empty($entry['leftmenu'])) {
		continue;
	}
	$parent = '';
	if (!empty($entry['fk_menu']) && preg_match('/,fk_leftmenu=([A-Za-z0-9_]+)$/', (string) $entry['fk_menu'], $reg)) {
		$parent = $reg[1];
	}
	$parentOf[$entry['leftmenu']] = $parent;
	$visibleByCode[$entry['leftmenu']] = $sghrEntryVisible($entry);
}

/**
 * Is an entry really shown? Its own test and those of all its parents must pass.
 *
 * @param  string $code  leftmenu code of the entry
 * @param  int    $depth Guard against a broken tree
 * @return boolean
 */
$entryShown = function ($code, $depth = 0) use (&$entryShown, $parentOf, $visibleByCode) {
	if ($depth > 10 || empty($visibleByCode[$code])) {
		return false;
	}
	$parent = isset($parentOf[$code]) ? $parentOf[$code] : '';
	return ($parent === '' || $entryShown($parent, $depth + 1));
};

/**
 * Section (level-0 header) a shown entry belongs to, false when the entry is not shown.
 *
 * @param  array    $entry  One line of the descriptor $this->menu array
 * @return string|boolean
 */
$sectionOf = function ($entry) use ($parentOf, $entryShown) {
	$code = (string) (isset($entry['leftmenu']) ? $entry['leftmenu'] : '');
	if (!$entryShown($code)) {
		return false;
	}
	for ($i = 0; $i < 10 && !empty($parentOf[$code]); $i++) {
		$code = $parentOf[$code];
	}
	return $code;
};

$entries = array();

foreach ($module->menu as $entry) {
	if (!isset($entry['type']) || $entry['type'] !== 'left' || empty($entry['url'])) {
		continue;
	}
	// A section header hangs directly under the top menu (no "fk_leftmenu=" parent key) and
	// is never a landing target by itself: it only opens the first entry it gathers.
	$isGroupHeader = !isset($entry['fk_menu']) || !preg_match('/,fk_leftmenu=/', (string) $entry['fk_menu']);
	if ($isGroupHeader || !$entryShown($entry['leftmenu'])) {
		continue;
	}
	$entries[] = $entry;
}
usort($entries, function ($a, $b) {
	return (int) $a['position'] - (int) $b['position'];
});

/**
 * Where a set of entries leads: payroll staff (company-wide or team scope) land on the
 * payroll run when it is part of the set, everybody else on the first entry of the set.
 *
 * @param  array $pool  Descriptor entries (shown, sorted by position)
 * @return array|null  The entry to open, null when the set is empty
 */
$pickEntry = function ($pool) use ($db, $user) {
	$payrollScope = sghr_get_payroll_scope($db, $user, 'view');
	if (in_array($payrollScope, array('all', 'sub'), true)) {
		foreach ($pool as $entry) {
			if (isset($entry['leftmenu']) && $entry['leftmenu'] === 'sgpayroll_run') {
				return $entry;
			}
		}
	}
	return count($pool) > 0 ? $pool[0] : null;
};

// ── Open the first section the user may see ───────────────────────────────────
// A section header (sggroup=<its leftmenu code>) opens the first entry of THAT section.
$target = null;
$sgGroup = GETPOST('sggroup', 'aZ09');
if ($sgGroup !== '' && !empty($visibleByCode[$sgGroup]) && empty($parentOf[$sgGroup])) {
	$sectionEntries = array();
	foreach ($entries as $entry) {
		if ($sectionOf($entry) === $sgGroup) {
			$sectionEntries[] = $entry;
		}
	}
	$target = $pickEntry($sectionEntries);
}
if (!isset($target)) {
	$target = $pickEntry($entries);
}
if (isset($target)) {
	$parts = explode('?', (string) $target['url'], 2);
	$url = dol_buildpath($parts[0], 1);
	$url .= empty($parts[1]) ? '?mainmenu=sghr' : '?'.$parts[1].'&mainmenu=sghr';
	if (!empty($target['leftmenu'])) {
		$url .= '&leftmenu='.$target['leftmenu'];
	}
	header("Location: ".$url);
	exit;
}

// ── No section opened by the rights of this profile ───────────────────────────
$title = $langs->trans('ModuleSGPayrollName');
llxHeader('', $title);
print load_fiche_titre($title, '', 'fa-briefcase');
print '<div class="center">';
print '<div class="opacitymedium paddingtopbottom">'.$langs->trans('SghrNoSectionForYourRights').'</div>';
print '<br><a class="button" href="'.DOL_URL_ROOT.'/">'.img_picto('', 'home', 'class="pictofixedwidth"').dol_escape_htmltag($langs->trans('Home')).'</a>';
print '</div>';
llxFooter();
