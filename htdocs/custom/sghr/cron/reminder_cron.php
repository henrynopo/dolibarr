<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */

/**
 * \file        cron/reminder_cron.php
 * \ingroup sghr
 * \brief       Expiry reminder cron job - pass, passport and document vault expiry alerts.
 *
 * Registered by the module in Home - Setup - Scheduled Tasks (class method SghrReminderCron::run(),
 * daily). The cron engine runs the job once per llx_cronjob row, in the entity of that row:
 *   - a row bound to an entity (entity >= 1) serves this entity only;
 *   - the row installed by the module is saved on entity 0: it serves every entity in which the module
 *     is enabled, one after the other, the context (constants, entity filters) being switched for each.
 * Each entity has its own HR recipients, document vault, reminder tracking and mail settings: nothing
 * of an entity is ever sent to the users of another one.
 *
 * Sends email to HR Manager(s) when employee documents expire in:
 *   - 60 days  (first reminder)
 *   - 30 days  (second reminder)
 *   - 7 days   (urgent reminder)
 *
 * What was already sent is tracked without any schema change:
 *   - llx_sgpayroll_documents.reminder_sent_XX flags for the rows of the document vault;
 *   - one JSON constant per entity (SGHR_REMINDER_LOG, map "fkuser|field|expiry-date" => thresholds
 *     already sent) for the profile direct fields (pass_expiry, passport_expiry), that have no vault row.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/CMailFile.class.php';
dol_include_once('sghr/lib/sghr.lib.php');

/**
 * Class SghrReminderCron
 */
class SghrReminderCron
{
	/** @var string Name of the constant holding, per entity, the reminders already sent for the profile direct fields */
	const REMINDER_LOG_CONST = 'SGHR_REMINDER_LOG';
	/** @var array Reminder thresholds in days, loosest first */
	const THRESHOLDS = array(60, 30, 7);
	/** @var array Flag of llx_sgpayroll_documents recording each threshold */
	const VAULT_FLAGS = array(60 => 'reminder_sent_60', 30 => 'reminder_sent_30', 7 => 'reminder_sent_7');
	/** @var int Upper bound kept for the JSON reminder log (llx_const.value is a TEXT column: 65535 bytes) */
	const REMINDER_LOG_MAX_BYTES = 60000;
	/** @var string Module (rights class) as isModEnabled() knows it; its activation constant is MAIN_MODULE_SGHR */
	const MODULE = 'sghr';

	/** @var int Entity of the cron job row, set by the cron engine */
	public $entity;
	/** @var string Error message, read by the cron engine when run() returns a non-zero value */
	public $error = '';
	/** @var array Error messages, read by the cron engine when run() returns a non-zero value */
	public $errors = array();
	/** @var string Summary of the run, stored by the cron engine in the job result */
	public $output = '';


	/**
	 * Main cron entry point. Called by Dolibarr cron engine, once per llx_cronjob row, in the entity of that row.
	 *
	 * A row bound to an entity serves this entity only. A row saved on entity 0 (the one installed by the
	 * module) serves every entity in which the module is enabled: the context is switched to each of them
	 * and restored before returning.
	 *
	 * @param  array  $parameters  Cron job parameters (unused)
	 * @return int    0=OK, >0=error count
	 */
	public function run($parameters = array())
	{
		global $db, $conf;

		// The engine runs the job in the entity of its llx_cronjob row
		$savEntity = (int) $conf->entity;
		$shared = $savEntity < 1; // row bound to no entity: it serves every entity having the module enabled
		$errorCount = 0;
		$messages = array();   // error messages of the entities
		$errorLines = array(); // errors of each entity, for $this->error
		if ($shared) {
			$entities = self::moduleEntities($db);
			if ($entities === false) {
				$errorCount++;
				$messages[] = 'The query for the entities having the module enabled failed, entity 1 is used';
				$errorLines[] = 'the query for the entities having the module enabled failed, entity 1 is used';
				$entities = array(1);
			}
		} else {
			$entities = array($savEntity);
		}

		$done = 0; // entities served
		$totals = array('vault' => 0, 'direct' => 0, 'ais' => 0);
		$lines = array(); // per entity: counts only
		$report = array();
		$entity = $savEntity;
		foreach ($entities as $e) {
			// Loads the constants of the entity: isModEnabled(), getEntity('user') and the mail settings follow
			if ($conf->setEntityValues($db, $e) < 0) {
				// Constants not loaded: nothing is known about the entity, do not send anything for it
				dol_syslog('SghrReminderCron::run the constants of entity '.(int) $e.' could not be loaded, it is skipped', LOG_ERR);
				$errorCount++;
				$messages[] = 'The constants of entity '.(int) $e.' could not be loaded, it is skipped';
				$errorLines[] = 'the constants of entity '.(int) $e.' could not be loaded';
				$lines[] = 'entity '.(int) $e.': constants not loaded, skipped';
				continue;
			}
			$entity = (int) $conf->entity;
			if (empty(isModEnabled(self::MODULE))) {
				$lines[] = 'entity '.$entity.': module not enabled, skipped';
				continue;
			}
			$report = $this->sendEntityReminders($entity);
			$done++;
			$errorCount += $report['errors'];
			$totals['vault'] += $report['vault'];
			$totals['direct'] += $report['direct'];
			$totals['ais'] += $report['ais'];
			foreach ($report['messages'] as $message) {
				$messages[] = ($shared ? 'entity '.$entity.': ' : '').$message;
			}
			if (!$report['done']) {
				// Stopped before sending anything
				$lines[] = 'entity '.$entity.': '.($report['stopped'] !== '' ? $report['stopped'] : 'no HR recipient, skipped');
			} else {
				$lines[] = 'entity '.$entity.': document vault '.$report['vault'].', profile expiry '.$report['direct'].', AIS '.$report['ais'].', errors '.$report['errors'];
			}
			if ($report['errors'] > 0) {
				$errorLines[] = 'entity '.$entity.': '.($report['stopped'] !== '' ? $report['stopped'] : $report['errors'].' error(s)');
			}
		}

		// Restore the entity the engine had set (the engine restores its own one afterwards)
		$conf->setEntityValues($db, $savEntity);

		if (!$shared) {
			// Row of one entity: the result is the one of this entity
			if ($done > 0) {
				$this->errors = $messages;
				if ($report['done']) {
					$this->output = 'Reminders sent: document vault '.$report['vault'].', profile expiry '.$report['direct'].', AIS '.$report['ais'].'; errors '.$report['errors'];
				}
				if ($report['errors'] > 0) {
					$this->error = $report['stopped'] !== '' ? $report['stopped'] : $report['errors'].' error(s) while sending the expiry reminders of entity '.$entity;
				}
			}
		} else {
			$this->errors = $messages;
			$this->output = 'Reminders sent: document vault '.$totals['vault'].', profile expiry '.$totals['direct'].', AIS '.$totals['ais'].'; errors '.$errorCount
				.' ('.(empty($lines) ? 'no entity has the module enabled' : implode('; ', $lines)).')';
			if ($errorCount > 0) {
				$this->error = $errorCount.' error(s) while sending the expiry reminders ('.implode('; ', $errorLines).')';
			}
		}
		return $errorCount;
	}

	/**
	 * Entities in which the module is enabled.
	 *
	 * The activation of a module is recorded as one MAIN_MODULE_SGHR row of llx_const per entity
	 * (DolibarrModules::_active()), and isModEnabled() only knows the constants of the current entity.
	 * llx_entity is not read: that table belongs to an optional module.
	 *
	 * @param  DoliDB        $db  Database handler
	 * @return array|false        Sorted entity ids (>= 1), false when the query failed
	 */
	private static function moduleEntities($db)
	{
		$sql = "SELECT DISTINCT entity FROM ".MAIN_DB_PREFIX."const";
		$sql .= " WHERE ".$db->decrypt('name')." = 'MAIN_MODULE_".strtoupper(self::MODULE)."'";
		$res = $db->query($sql);
		if (!$res) {
			dol_syslog('SghrReminderCron::moduleEntities the query for the entities having the module enabled failed: '.$db->lasterror(), LOG_ERR);
			return false;
		}
		$entities = array();
		while ($obj = $db->fetch_object($res)) {
			if ((int) $obj->entity >= 1) {
				$entities[(int) $obj->entity] = (int) $obj->entity;
			}
		}
		$db->free($res);
		ksort($entities);
		return array_values($entities);
	}

	/**
	 * Send the reminders of one entity: HR recipients, document vault, profile expiry fields, AIS review.
	 *
	 * The context (constants, $conf->entity) is already the one of the entity; the statements carry its id anyway.
	 *
	 * @param  int   $entity  Entity to serve
	 * @return array          array('done' => bool, 'vault' => int, 'direct' => int, 'ais' => int, 'errors' => int,
	 *                           'stopped' => string, 'messages' => array): counts of the reminders sent, error
	 *                           count, reason why nothing was sent ('' when run to the end), error messages
	 */
	private function sendEntityReminders($entity)
	{
		global $db, $langs;

		$messages = array();

		// Users are shared between entities: keep the core entity filter on every llx_user join
		$sqlUserEntity = getEntity('user');

		$langs->loadLangs(array('sghr@sghr', 'mails'));

		$errorCount = 0;
		$sentVault  = 0;
		$sentDirect = 0;
		$sentAIS    = 0;
		$today       = dol_now();
		$todayDate   = dol_print_date($today, '%Y-%m-%d');

		// ── Gather HR Manager email addresses ─────────────────────────────────
		// Enabled users of this entity holding the sghr leave approve permission (proxy for HR Manager), the
		// permission being granted in this entity (same entity filters as User::loadRights()). The HR of
		// another entity never receives the expiries of this one.
		$hrEmails = array();
		$sqlHR = "SELECT u.email FROM ".MAIN_DB_PREFIX."user u"
		       . " INNER JOIN ".MAIN_DB_PREFIX."user_rights ur ON ur.fk_user = u.rowid AND ur.entity = ".$entity
		       . " INNER JOIN ".MAIN_DB_PREFIX."rights_def rd ON rd.id = ur.fk_id AND rd.entity = ".$entity
		       . " WHERE rd.module = 'sghr' AND rd.perms = 'leave' AND rd.subperms = 'approve'"
		       . " AND u.statut = 1 AND u.email != '' AND u.entity IN (".$sqlUserEntity.")";
		$resHR = $db->query($sqlHR);
		if (!$resHR) {
			// A failed query is not "no HR user": the company email fallback must not hide it
			dol_syslog('SghrReminderCron::sendEntityReminders HR recipient query failed: '.$db->lasterror(), LOG_ERR);
			return array('done' => false, 'vault' => 0, 'direct' => 0, 'ais' => 0, 'errors' => 1, 'stopped' => 'HR recipient query failed', 'messages' => $messages);
		}
		while ($obj = $db->fetch_object($resHR)) {
			$hrEmails[] = $obj->email;
		}
		$db->free($resHR);
		// Fall back to company email
		if (empty($hrEmails) && getDolGlobalString('MAIN_INFO_SOCIETE_MAIL') !== '') {
			$hrEmails[] = getDolGlobalString('MAIN_INFO_SOCIETE_MAIL');
		}
		if (empty($hrEmails)) {
			dol_syslog('SghrReminderCron::sendEntityReminders no HR recipient for entity '.$entity.', skipping reminders', LOG_WARNING);
			return array('done' => false, 'vault' => 0, 'direct' => 0, 'ais' => 0, 'errors' => 0, 'stopped' => '', 'messages' => $messages);
		}

		// ── 1. Document vault expiry checks (llx_sgpayroll_documents) ─────────
		// The flags reminder_sent_XX of each vault row record what was already sent for it.
		$sqlDocs  = "SELECT d.rowid, d.fk_user, d.doc_type, d.doc_label, d.expiry_date, ".implode(', ', self::VAULT_FLAGS).", u.firstname, u.lastname";
		$sqlDocs .= " FROM ".MAIN_DB_PREFIX."sgpayroll_documents d";
		$sqlDocs .= " INNER JOIN ".MAIN_DB_PREFIX."user u ON u.rowid = d.fk_user AND u.entity IN (".$sqlUserEntity.")";
		$sqlDocs .= " WHERE d.entity = ".$entity;
		$sqlDocs .= " AND d.expiry_date IS NOT NULL AND d.expiry_date != '0000-00-00'";
		$sqlDocs .= " AND d.expiry_date >= '".$db->escape($todayDate)."'"; // not already expired
		$sqlDocs .= " ORDER BY d.rowid";
		$resDocs  = $db->query($sqlDocs);
		if (!$resDocs) {
			dol_syslog('SghrReminderCron::sendEntityReminders document vault query failed: '.$db->lasterror(), LOG_ERR);
			$messages[] = 'Document vault query failed';
			$errorCount++;
		}
		$flagUpdates = array(); // vault flag => rowids whose reminder was sent during this run
		while ($resDocs && $doc = $db->fetch_object($resDocs)) {
			$expTS  = strtotime($doc->expiry_date);
			$daysLeft = (int)(($expTS - $today) / 86400);

			foreach (self::THRESHOLDS as $days) {
				$flagField = self::VAULT_FLAGS[$days];
				if ($daysLeft <= $days && !$doc->$flagField) {
					// Send reminder
					$sent = self::sendExpiryMail(
						$hrEmails,
						sgpayroll_format_employee_name($doc->firstname, $doc->lastname),
						$doc->doc_type,
						$doc->doc_label,
						$doc->expiry_date,
						$daysLeft,
						'doc rowid='.(int)$doc->rowid
					);
					if ($sent >= 0) {
						$flagUpdates[$flagField][] = (int)$doc->rowid;
						$sentVault++;
					} else {
						$errorCount++;
					}
					break; // Only send the tightest applicable reminder
				}
			}
		}
		if ($resDocs) $db->free($resDocs);
		// The flags are written once per threshold, after the loop
		foreach ($flagUpdates as $flagField => $rowids) {
			$sqlFlag = "UPDATE ".MAIN_DB_PREFIX."sgpayroll_documents SET ".$flagField." = 1"
			         . " WHERE rowid IN (".implode(',', $rowids).") AND entity = ".$entity;
			if (!$db->query($sqlFlag)) {
				dol_syslog('SghrReminderCron::sendEntityReminders could not record the vault reminders sent for '.$flagField.': '.$db->lasterror(), LOG_ERR);
				$messages[] = 'Could not record the vault reminders sent ('.$flagField.')';
				$errorCount++;
			}
		}

		// ── 2. Employee profile direct fields (pass_expiry, passport_expiry) ──
		// These fields have no vault row: what was already sent for them is kept in the per-entity reminder log.
		$logChanged  = false;
		$reminderLog = self::loadReminderLog($db, $entity, $todayDate, $logChanged);
		$sqlEmp  = "SELECT e.fk_user, e.pass_type, e.pass_expiry, e.passport_expiry, u.firstname, u.lastname";
		$sqlEmp .= " FROM ".MAIN_DB_PREFIX."sgpayroll_employee e";
		$sqlEmp .= " INNER JOIN ".MAIN_DB_PREFIX."user u ON u.rowid = e.fk_user AND u.entity IN (".$sqlUserEntity.")";
		$sqlEmp .= " WHERE e.entity = ".$entity." AND e.status = 1";
		$resEmp  = $db->query($sqlEmp);
		if (!$resEmp) {
			dol_syslog('SghrReminderCron::sendEntityReminders employee query failed: '.$db->lasterror(), LOG_ERR);
			$messages[] = 'Employee query failed';
			$errorCount++;
		}
		while ($resEmp && $emp = $db->fetch_object($resEmp)) {
			$empName = sgpayroll_format_employee_name($emp->firstname, $emp->lastname);
			// Check pass_expiry
			if (!empty($emp->pass_expiry) && $emp->pass_expiry > $todayDate) {
				$daysLeft = (int)((strtotime($emp->pass_expiry) - $today) / 86400);
				$result = self::checkAndAlertDirectField($reminderLog, $hrEmails, $empName, $emp->pass_type.' Pass', $emp->pass_expiry, $daysLeft, 'pass_expiry', (int)$emp->fk_user, $logChanged);
				if ($result > 0) $sentDirect++;
				elseif ($result < 0) $errorCount++;
			}
			// Check passport_expiry
			if (!empty($emp->passport_expiry) && $emp->passport_expiry > $todayDate) {
				$daysLeft = (int)((strtotime($emp->passport_expiry) - $today) / 86400);
				$result = self::checkAndAlertDirectField($reminderLog, $hrEmails, $empName, 'Passport', $emp->passport_expiry, $daysLeft, 'passport_expiry', (int)$emp->fk_user, $logChanged);
				if ($result > 0) $sentDirect++;
				elseif ($result < 0) $errorCount++;
			}
		}
		if ($resEmp) $db->free($resEmp);
		// The reminder log is written once, after the loop
		if ($logChanged && self::saveReminderLog($db, $entity, $reminderLog) < 0) {
			dol_syslog('SghrReminderCron::sendEntityReminders could not save the reminder log of entity '.$entity, LOG_ERR);
			$messages[] = 'Could not save the reminder log';
			$errorCount++;
		}

		// ── 3. AIS annual reminder (15 Jan and 1 Feb each year) ────────────────
		$mmdd = date('m-d');
		if (in_array($mmdd, array('01-15', '02-01'))) {
			$ya = (int)date('Y'); // AIS for current year (income = previous year)
			// Check whether AIS review is still pending (any draft rows remain in this entity)
			$chkSql = "SELECT COUNT(*) AS cnt FROM ".MAIN_DB_PREFIX."sgpayroll_ais_review"
			        . " WHERE year_of_assessment=".(int)$ya." AND status='draft' AND entity = ".$entity;
			$chkRes = $db->query($chkSql);
			$pending = ($chkRes && $obj = $db->fetch_object($chkRes)) ? (int)$obj->cnt : 0;
			if ($chkRes) $db->free($chkRes);
			if ($pending > 0) {
				$failedAIS = self::sendAISReminderMail($hrEmails, $ya, $pending);
				if ($failedAIS < count($hrEmails)) $sentAIS = 1;
				$errorCount += $failedAIS;
			}
		}

		return array('done' => true, 'vault' => $sentVault, 'direct' => $sentDirect, 'ais' => $sentAIS, 'errors' => $errorCount, 'stopped' => '', 'messages' => $messages);
	}

	/**
	 * Send the reminder of a profile direct expiry field (pass_expiry, passport_expiry) when a threshold is
	 * crossed, at most once per threshold and per expiry date.
	 *
	 * The profile direct fields have no row in the document vault, so what was already sent is read from and
	 * written into the per-entity reminder log given as $reminderLog. When several thresholds are crossed at
	 * once (late or new expiry date), only the tightest one is sent and the looser ones are recorded as sent.
	 *
	 * @param  array  $reminderLog  Map "fkuser|field|expiry-date" => thresholds already sent (updated)
	 * @param  array  $hrEmails     Recipients
	 * @param  string $empName      Employee name, for the mail only
	 * @param  string $docType      Document type, for the mail only
	 * @param  string $expiryDate   Expiry date (YYYY-MM-DD)
	 * @param  int    $daysLeft     Days before expiry
	 * @param  string $fieldKey     Profile field name (pass_expiry | passport_expiry)
	 * @param  int    $fkUser       User id of the employee, for the log key only
	 * @param  bool   $logChanged   Set to true when the log must be saved (passed by reference)
	 * @return int                  1=reminder sent, 0=nothing to send, -1=send failed
	 */
	private static function checkAndAlertDirectField(&$reminderLog, $hrEmails, $empName, $docType, $expiryDate, $daysLeft, $fieldKey, $fkUser, &$logChanged)
	{
		$expiryDate = substr((string) $expiryDate, 0, 10);
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiryDate)) {
			dol_syslog('SghrReminderCron::checkAndAlertDirectField unexpected expiry date format for fk_user='.(int)$fkUser.' field='.$fieldKey, LOG_WARNING);
			return 0;
		}
		$key  = (int)$fkUser.'|'.$fieldKey.'|'.$expiryDate;
		$sent = (isset($reminderLog[$key]) && is_array($reminderLog[$key])) ? $reminderLog[$key] : array();

		// THRESHOLDS is sorted loosest first: keep the tightest crossed threshold not sent yet
		$toSend = 0;
		foreach (self::THRESHOLDS as $days) {
			if ($daysLeft > $days) break;
			if (!in_array($days, $sent, true)) $toSend = $days;
		}
		if ($toSend === 0) return 0; // nothing left to send before the expiry

		if (self::sendExpiryMail($hrEmails, $empName, $docType, $fieldKey, $expiryDate, $daysLeft, 'fk_user='.(int)$fkUser.' field='.$fieldKey) < 0) {
			return -1; // not recorded: it will be retried on the next run
		}
		$done = $sent;
		foreach (self::THRESHOLDS as $days) {
			if ($days >= $toSend) $done[] = $days;
		}
		$reminderLog[$key] = array_values(array_unique($done));
		$logChanged = true;
		return 1;
	}

	/**
	 * Load the per-entity reminder log and drop its dead entries.
	 *
	 * An entry is dropped when its expiry date is passed (nothing left to remind) or when it is malformed.
	 * An entry whose thresholds are all sent is kept until its expiry date: dropping it earlier would send
	 * the 7 day reminder again.
	 *
	 * @param  DoliDB $db         Database handler
	 * @param  int    $entity     Entity owning the log
	 * @param  string $todayDate  Today (YYYY-MM-DD)
	 * @param  bool   $changed    Set to true when the stored log differs from the returned one (passed by reference)
	 * @return array              Map "fkuser|field|expiry-date" => thresholds already sent
	 */
	private static function loadReminderLog($db, $entity, $todayDate, &$changed)
	{
		// core/lib/admin.lib.php is not loaded by the cron runner
		if (!function_exists('dolibarr_get_const')) {
			require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
		}
		$log = array();
		$raw = dolibarr_get_const($db, self::REMINDER_LOG_CONST, $entity);
		if ($raw === '' || $raw === null || $raw === false) {
			return $log;
		}
		$decoded = json_decode($raw, true);
		if (!is_array($decoded)) {
			dol_syslog('SghrReminderCron::loadReminderLog the reminder log of entity '.$entity.' is not a valid JSON map, it is ignored', LOG_WARNING);
			$changed = true;
			return $log;
		}
		foreach ($decoded as $key => $sent) {
			$sent = self::validReminderLogEntry($key, $sent);
			if ($sent === false) {
				$changed = true; // malformed entry
				continue;
			}
			if (substr($key, -10) <= $todayDate) {
				$changed = true; // expiry date passed
				continue;
			}
			$log[$key] = $sent;
		}
		return $log;
	}

	/**
	 * Validate one entry of the reminder log.
	 *
	 * @param  mixed $key   Expected "fkuser|field|expiry-date"
	 * @param  mixed $sent  Expected list of thresholds already sent
	 * @return mixed        List of known thresholds (ints), or false when the entry is malformed
	 */
	private static function validReminderLogEntry($key, $sent)
	{
		if (!is_string($key) || !preg_match('/^[1-9]\d*\|[a-z_]+\|\d{4}-\d{2}-\d{2}$/', $key) || !is_array($sent)) {
			return false;
		}
		$thresholds = array();
		foreach (self::THRESHOLDS as $days) {
			// Strict comparisons: a nested array or a scalar in $sent never raises a warning
			if (in_array((string) $days, $sent, true) || in_array($days, $sent, true)) $thresholds[] = $days;
		}
		if (empty($thresholds)) {
			return false;
		}
		return $thresholds;
	}

	/**
	 * Save the per-entity reminder log (deleted when empty).
	 *
	 * @param  DoliDB $db      Database handler
	 * @param  int    $entity  Entity owning the log
	 * @param  array  $log     Map "fkuser|field|expiry-date" => thresholds already sent
	 * @return int             0=OK, -1=KO
	 */
	private static function saveReminderLog($db, $entity, $log)
	{
		// core/lib/admin.lib.php is not loaded by the cron runner
		if (!function_exists('dolibarr_set_const')) {
			require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
		}
		$json = empty($log) ? '' : json_encode($log);
		if ($json === false || strlen($json) > self::REMINDER_LOG_MAX_BYTES) {
			return -1;
		}
		return dolibarr_set_const($db, self::REMINDER_LOG_CONST, $json, 'chaine', 0, '', $entity) < 0 ? -1 : 0;
	}

	/**
	 * Make a value taken from the database safe inside a mail header: a line break allows header injection
	 * and the other control characters are rejected or rewritten by mail software.
	 *
	 * @param  string $value  Raw value
	 * @return string         Value without control character, trimmed
	 */
	private static function headerSafe($value)
	{
		// NEL, LINE SEPARATOR and PARAGRAPH SEPARATOR (UTF-8 sequences), then the ASCII control characters
		$value = str_replace(array("\xC2\x85", "\xE2\x80\xA8", "\xE2\x80\xA9"), ' ', (string) $value);
		$value = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);
		$value = preg_replace('/\s{2,}/', ' ', (string) $value);
		return trim($value);
	}

	/**
	 * Send expiry alert email to HR managers.
	 *
	 * @param  array  $hrEmails   Recipients
	 * @param  string $empName    Employee name (database value)
	 * @param  string $docType    Document type (database value)
	 * @param  string $docLabel   Document label (database value)
	 * @param  string $expiryDate Expiry date
	 * @param  int    $daysLeft   Days before expiry
	 * @param  string $logRef     Identifiers of the reminder for the log (ids only, no personal data)
	 * @return int                >=0 success, -1 failure
	 */
	private static function sendExpiryMail($hrEmails, $empName, $docType, $docLabel, $expiryDate, $daysLeft, $logRef = '')
	{
		$daysLeft = (int) $daysLeft;
		// The name and the document type come from the database: no line break or control character may
		// reach the subject header.
		$empName = self::headerSafe($empName);
		$docType = self::headerSafe($docType);

		$urgency = $daysLeft <= 7 ? 'URGENT' : ($daysLeft <= 30 ? 'ACTION REQUIRED' : 'REMINDER');
		$subject = "[$urgency] Pass/Document Expiry: $empName - $docType expires in $daysLeft day(s)";
		// Company of the entity being served (the value $mysoc->name is given by Societe::setMysoc()), read in
		// the constants loaded for the entity
		$company = self::headerSafe(getDolGlobalString('MAIN_INFO_SOCIETE_NOM'));
		$body    = "Dear HR Manager,\n\n"
		         . "This is an automated reminder from SG Payroll.\n\n"
		         . "Employee:      $empName\n"
		         . "Document:      $docType ($docLabel)\n"
		         . "Expiry Date:   $expiryDate\n"
		         . "Days Remaining: $daysLeft day(s)\n\n";

		if ($daysLeft <= 7) {
			$body .= "URGENT - ACTION REQUIRED: Renew this document immediately or initiate pass cancellation / cessation process.\n\n";
		} elseif ($daysLeft <= 30) {
			$body .= "Please initiate renewal proceedings as soon as possible.\n\n";
		} else {
			$body .= "Please note this upcoming expiry and plan accordingly.\n\n";
		}

		$body .= "-- \n".$company." SG Payroll System\n";

		$fromEmail  = getDolGlobalString('MAIN_MAIL_EMAIL_FROM') ?: (getDolGlobalString('MAIN_INFO_SOCIETE_MAIL') ?: 'noreply@localhost');
		$from       = $company.' <'.$fromEmail.'>';

		$errors = 0;
		foreach ($hrEmails as $toEmail) {
			$mail = new CMailFile($subject, $toEmail, $from, $body, array(), array(), array(), '', '', 0, -1);
			if (!$mail->sendfile()) {
				// No e-mail address and no name in the log
				dol_syslog('SghrReminderCron::sendExpiryMail failed for at least one HR recipient ('.$logRef.')', LOG_ERR);
				$errors++;
			}
		}
		return $errors > 0 ? -1 : 0;
	}

	/**
	 * Send AIS annual review reminder to HR managers.
	 *
	 * @param  array  $hrEmails  Recipients
	 * @param  int    $ya        Year of Assessment
	 * @param  int    $pending   Count of draft (unreviewed) rows
	 * @return int               Number of failed sends
	 */
	private static function sendAISReminderMail($hrEmails, $ya, $pending)
	{
		// Company of the entity being served, read in the constants loaded for the entity
		$company = self::headerSafe(getDolGlobalString('MAIN_INFO_SOCIETE_NOM'));

		$deadline = '1 March '.$ya;
		$subject  = "[SG Payroll] Action Required: IRAS AIS Review for YA ".(int)$ya." - ".(int)$pending." record(s) pending";
		$body     = "Dear HR Manager,\n\n"
		          . "This is your scheduled IRAS AIS review reminder.\n\n"
		          . "Year of Assessment : $ya (Income Year: ".($ya-1).")\n"
		          . "Records Pending    : $pending employee(s) not yet reviewed\n"
		          . "Submission Deadline: $deadline\n\n"
		          . "Please log in to Dolibarr -> SG Payroll -> IRAS AIS Review and:\n"
		          . "  1. Click 'Refresh from Payroll' to update income figures\n"
		          . "  2. Review each employee row and mark as Reviewed\n"
		          . "  3. HR Approver must Confirm before the XML export is enabled\n"
		          . "  4. Export IR8A XML and submit via IRAS myTax Portal\n\n"
		          . "-- \n".$company." SG Payroll System\n";

		$fromEmail = getDolGlobalString('MAIN_MAIL_EMAIL_FROM') ?: (getDolGlobalString('MAIN_INFO_SOCIETE_MAIL') ?: 'noreply@localhost');
		$errors = 0;
		foreach ($hrEmails as $toEmail) {
			$mail = new CMailFile($subject, $toEmail, $fromEmail, $body);
			if (!$mail->sendfile()) {
				// No e-mail address in the log
				dol_syslog('SghrReminderCron::sendAISReminderMail failed for at least one HR recipient (YA '.(int)$ya.')', LOG_ERR);
				$errors++;
			}
		}
		return $errors;
	}
}
