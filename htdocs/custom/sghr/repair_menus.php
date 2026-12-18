<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */

/**
 * \file        repair_menus.php
 * \ingroup     sghr
 * \brief       Retired entry point: the menu repair tool now lives in reload_menus.php.
 *
 *              The former script rebuilt the menu rows on a plain GET request, without
 *              confirmation and without CSRF token. This stub changes nothing at all: it only
 *              forwards administrator users to the new tool, so that old bookmarks keep working.
 *
 * Access: internal users with the administrator profile.
 */

$res = 0;
if (!$res && file_exists("../main.inc.php"))       { $res = @include '../main.inc.php'; }
if (!$res && file_exists("../../main.inc.php"))     { $res = @include '../../main.inc.php'; }
if (!$res && file_exists("../../../main.inc.php")) { $res = @include '../../../main.inc.php'; }
if (!$res) die('Cannot load Dolibarr main.inc.php');

// ── Security: administrator profile only ─────────────────────────────────────
if (!isModEnabled('sghr')) accessforbidden();
if (empty($user->id) || $user->socid > 0 || empty($user->admin)) accessforbidden();

header("Location: ".dol_buildpath('/sghr/reload_menus.php', 1));
exit;
