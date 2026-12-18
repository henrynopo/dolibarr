<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */
/**
 * \file employeedocs/lib/employeedocs.lib.php
 * \brief Retired entry point. This file used to be a second, older copy of the employee document
 *        list page; nothing includes it. The list page is employeedocs/index.php (single source for
 *        the entity scope, the payroll scope over payslips / IR8A filed in the vault, and the
 *        output escaping). A direct call is sent there.
 */

// No Dolibarr environment is loaded here: the target page runs its own entry gate (module enabled,
// internal user, sghr->docs->read) and refuses a visitor without the right.
header('Location: ../index.php', true, 302);
