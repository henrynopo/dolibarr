<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */

/**
 * Class ActionsSghr
 * 
 * Hook actions to inject Singapore Payroll tabs into core User cards.
 */
class ActionsSghr
{
	/**
	 * Overwrite or add tabs to the group of tabs.
	 *
	 * @param   array() $parameters     Hook metadatas (context, etc...)
	 * @param   CommonObject $object    The object the tabs are for
	 * @param   string &$action         The current action
	 * @param   HookManager $hookmanager The hookmanager
	 * @return  int                     0 if OK, < 0 if KO
	 */
	public function addTabs($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $conf, $user, $db;

		$context = explode(':', $parameters['context']);

		// dol_syslog("SGPayroll addTabs hook called with context: ".$parameters['context'], LOG_DEBUG);

		if (in_array('usercard', $context) || in_array('employeecard', $context)) {
			// Scope helpers live in the module library (never rely on another page having loaded it)
			dol_include_once('sghr/lib/sghr.lib.php');

			if (is_object($object)) {
				$fk_user = (int) $object->id;
				// The tab opens employee_card.php: add it only for whoever may open that page
				// (same rule as its gate). Self-service is never implicit.
				if ($fk_user > 0 && $this->canOpenEmployeeCard($user, $fk_user)) {
					$langs->load("sghr@sghr");

					$link = dol_buildpath('/sghr/employee_card.php', 1).'?fk_user='.$fk_user;

					$parameters['tabs'][] = array(
						'title' => $langs->trans("SingaporePayroll"),
						'url'   => $link,
						'lang'  => 'sghr@sghr',
						'position' => 200, // Move to the end of the first block
						'id'    => 'sghr'
					);
				}
			}
		}

		return 0;
	}

	/**
	 * May the current user open the Singapore Payroll tab of the given user card?
	 * Mirrors the view gate of employee_card.php: admin, HR rights on employee profiles
	 * (employee->read / employee->write), or own card with a self-service right.
	 * Fails closed (no tab) when the user or the scope helpers are unavailable.
	 *
	 * @param	User|null	$user		Current user
	 * @param	int			$fkUser		User id of the card
	 * @return	bool					True to add the tab
	 */
	private function canOpenEmployeeCard($user, $fkUser)
	{
		if (!is_object($user) || empty($user->id)) {
			return false;
		}
		// User::hasRight() has no admin bypass: admin is always tested explicitly
		if (!empty($user->admin)) {
			return true;
		}
		if (!function_exists('sghr_user_has_any_right') || !function_exists('sghr_has_selfservice_access')) {
			return false;
		}

		global $db;
		if (sghr_user_has_any_right($user, array('employee->read', 'employee->write'))) {
			return true;
		}

		return ((int) $fkUser === (int) $user->id) && sghr_has_selfservice_access($db, $user);
	}
}
