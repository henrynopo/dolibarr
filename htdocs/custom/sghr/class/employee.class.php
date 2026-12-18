<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */

/**
 * \file        class/employee.class.php
 * \ingroup sghr
 * \brief       Extended Singapore employee profile ORM
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';

/**
 * Class SghrEmployee
 */
#[AllowDynamicProperties]
class SghrEmployee extends CommonObject
{
	/** @var string Module name */
	public $module = 'sghr';
	/** @var string Table element */
	public $element = 'sgpayroll_employee';
	/** @var string Table name without prefix */
	public $table_element = 'sgpayroll_employee';
	/** @var string Picto */
	public $picto = 'user';

	// ── Fields matching llx_sgpayroll_employee ─────────────────────────────
	public $fk_user;
	public $nric_fin;
	public $id_type          = 'NRIC';
	public $citizenship      = 'SC';
	public $pr_start_date;
	public $race             = '';
	public $is_muslim        = 0;
	public $gender           = '';
	public $dob;
	public $employment_type  = 'fulltime';
	public $pass_type        = '';
	public $pass_number      = '';
	public $pass_expiry;
	public $passport_number  = '';
	public $passport_expiry;
	public $work_contract_date;
	public $probation_end_date;
	public $cessation_date;
	public $tax_residency    = 'resident';
	public $basic_salary     = 0;
	public $hourly_rate      = 0;
	public $payment_mode     = 'bank';
	public $bank_name        = '';
	public $bank_branch_code = '';
	public $bank_account     = '';
	public $shg_opt_out_cdac  = 0;
	public $shg_opt_out_ecf   = 0;
	public $shg_opt_out_mbmf  = 0;
	public $shg_opt_out_sinda = 0;
	public $fk_supervisor;
	// Cost Centre
	public $fk_cost_centre   = 0;
	// Multi-company
	public $entity           = 1;  // scoped to current Dolibarr entity

	public $status           = 1;
	/** @var string ISO 4217 Currency (e.g. SGD, USD) */
	public $contract_currency = 'SGD';
	/** @var float Salary in contract currency */
	public $contract_salary  = 0;
	/** @var float Manual rate: units of contract currency per 1 SGD (e.g. 5 → 1 SGD = 5 CNY) */
	public $exchange_rate    = 1.0;
	/** @var int Custom working days per month (0 = use company default) */
	public $workdays_per_month = 0;
	/** @var string JSON string of pending changes awaiting HR approval */
	public $pending_json     = null;
	/** @var string Structured list of working days (Day:Value;Day:Value) */
	public $weekly_schedule  = 'Mon:1;Tue:1;Wed:1;Thu:1;Fri:1';
	/** @var string JSON string of persistent allowances */
	public $allowances_json   = '';
	/** @var ?string Current job position (sync to llx_user.job, not stored in llx_sgpayroll_employee) */
	public $job_position_current = null;
	/** @var string Last SQL query executed (for debug) */
	public $lastSql;

	/**
	 * True when the object carries the complete profile the user has reviewed (the employee form of an
	 * existing profile, the approval of a change request): an empty date, an empty supervisor, a zero amount
	 * and the login status are then deliberate values written to the core user.
	 * False (default) = partial writer (candidate conversion, API, first save of a profile): an empty value
	 * means "not given", the core column is left untouched and statut is never written.
	 * @var bool
	 */
	public $isCompleteProfile = false;

	/**
	 * Lang keys of the core-user concerns save() did not write (rights rule or never-blank rule).
	 * Reset at the start of save(); the pages show them with setEventMessages($langs->trans($key), null, 'warnings').
	 * @var string[]
	 */
	public $warnings = array();

	/**
	 * Profile fields a self-service change request may carry: submitChangeRequest() keeps only those and
	 * approveChangeRequest() applies only those, whatever the stored payload contains.
	 * Keep in sync with the sensitive fields of employee_card.php.
	 */
	const CHANGE_REQUEST_FIELDS = array(
		// identity / residency
		'nric_fin', 'id_type', 'citizenship', 'pr_start_date', 'dob', 'race', 'is_muslim', 'gender', 'tax_residency', 'fk_cost_centre',
		// travel / identity documents (a self-service edit of a document number or expiry is HR-reviewed too)
		'pass_number', 'pass_expiry', 'passport_number', 'passport_expiry',
		// employment
		'employment_type', 'pass_type', 'work_contract_date', 'probation_end_date', 'cessation_date', 'fk_supervisor', 'status',
		// pay
		'basic_salary', 'hourly_rate', 'contract_salary', 'contract_currency', 'exchange_rate', 'allowances_json', 'workdays_per_month',
		'weekly_schedule', 'payment_mode',
		// bank
		'bank_name', 'bank_branch_code', 'bank_account',
		// SHG contributions
		'shg_opt_out_cdac', 'shg_opt_out_ecf', 'shg_opt_out_mbmf', 'shg_opt_out_sinda',
	);

	/**
	 * Profile fields a save() may write IMMEDIATELY, without a change request (self-service only).
	 * Everything else the form carries must go through CHANGE_REQUEST_FIELDS when the writer is a
	 * self-service employee: this list is the whitelist applied on the save path itself (fail closed).
	 * Keep in sync with CHANGE_REQUEST_FIELDS: the two lists must not overlap and must together
	 * cover every profile property (employee_card.php re-checks both).
	 *
	 * @var string[]
	 */
	const SELF_EDIT_FIELDS = array(
		// identity: contact-adjacent demographics only (no document numbers, no residency status,
		// no gender: gender travels with the NRIC/FIN identity data and stays HR-reviewed)
		'race', 'is_muslim',
	);

	/** @var array<string,bool> */
	private $tableExistsCache = array();

	/**
	 * Constructor
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $conf;
		$this->db     = $db;
		// When multicompany is disabled, Dolibarr uses entity 1; ensure we never use 0
		$this->entity = (int)($conf->entity ?? 1);
		if ($this->entity < 1 && !isModEnabled('multicompany')) {
			$this->entity = 1;
		}
	}

	/**
	 * Check if a DB table exists (by table element name, without prefix).
	 *
	 * @param  string $tableNoPrefix
	 * @return bool
	 */
	private function tableExists($tableNoPrefix)
	{
		$tableNoPrefix = (string) $tableNoPrefix;
		if (isset($this->tableExistsCache[$tableNoPrefix])) return $this->tableExistsCache[$tableNoPrefix];
		$sql = "SHOW TABLES LIKE '".$this->db->escape(MAIN_DB_PREFIX.$tableNoPrefix)."'";
		$res = $this->db->query($sql);
		$ok = ($res && $this->db->num_rows($res) > 0);
		$this->tableExistsCache[$tableNoPrefix] = $ok;
		return $ok;
	}

	/**
	 * Check if sgpayroll_employee_jobpos has contract_currency and contract_salary columns (upgrade 12a).
	 *
	 * @return bool
	 */
	private function jobposHasContractColumns()
	{
		$key = 'sgpayroll_employee_jobpos_contract';
		if (isset($this->tableExistsCache[$key])) return $this->tableExistsCache[$key];
		if (!$this->tableExists('sgpayroll_employee_jobpos')) {
			$this->tableExistsCache[$key] = false;
			return false;
		}
		$sql = "SHOW COLUMNS FROM ".MAIN_DB_PREFIX."sgpayroll_employee_jobpos LIKE 'contract_currency'";
		$res = $this->db->query($sql);
		$ok = ($res && $this->db->num_rows($res) > 0);
		$this->tableExistsCache[$key] = $ok;
		return $ok;
	}

	/** Public check for contract columns (for UI upgrade notice). */
	public function hasJobposContractColumns()
	{
		return $this->jobposHasContractColumns();
	}

	/**
	 * Entity predicate of the core bank lines (llx_user_rib) of an entity-filtered user.
	 * Core creates every bank line with entity 1 whatever the current entity
	 * (UserBankAccount::create() writes no entity) and reads them by user without
	 * entity filter: 0 and 1 are therefore values core can have written, the current
	 * entity covers the lines written by this module. The join on the user row
	 * carries the entity restriction.
	 *
	 * @return string  SQL fragment, e.g. " IN (0, 1, 2)"
	 */
	private function ribEntityPredicate()
	{
		return " IN (0, 1, ".(int) $this->entity.")";
	}

	/**
	 * Load employee record by fk_user.
	 * @param  int  $userId  Dolibarr user ID
	 * @return int  1 if found, 0 if not found, -1 on error
	 */
	public function fetchByUser($userId)
	{
		$sql  = "SELECT e.*, u.gender as core_gender, u.job as core_job, ";
		$sql .= " u.salary as core_salary, u.thm as core_thm, u.birth as core_dob, ";
		$sql .= " u.dateemployment as core_dateemployment, u.dateemploymentend as core_cessation_date, u.fk_user as core_supervisor, u.statut as core_status, ";
		$sql .= " rib.bank as core_bank_name, rib.number as core_bank_account, rib.bic as core_bank_bic ";
		$sql .= " FROM ".MAIN_DB_PREFIX."sgpayroll_employee e";
		// Entity-scoped joins: the user row of another entity is never selected; the bank line
		// ("first bank line wins") is restricted by ribEntityPredicate()
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."user u ON u.rowid = e.fk_user AND u.entity IN (".getEntity('user').")";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."user_rib rib ON rib.fk_user = e.fk_user AND rib.entity".$this->ribEntityPredicate();
		$sql .= " WHERE e.fk_user = ".(int)$userId;
		$sql .= " AND e.entity = ".(int)$this->entity;
		// Several bank lines / legacy entity-0 rows are possible in core: deterministic choice
		// (own entity first, then oldest row)
		$sql .= " ORDER BY e.entity DESC, rib.entity DESC, rib.rowid ASC";

		$res = $this->db->query($sql);
		if (!$res) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		if ($this->db->num_rows($res) === 0 && !isModEnabled('multicompany')) {
			$this->db->free($res);
			// Without multicompany, accept entity 0 or 1 (legacy or default)
			$sql2  = "SELECT e.*, u.gender as core_gender, u.job as core_job, ";
			$sql2 .= " u.salary as core_salary, u.thm as core_thm, u.birth as core_dob, ";
			$sql2 .= " u.dateemployment as core_dateemployment, u.dateemploymentend as core_cessation_date, u.fk_user as core_supervisor, u.statut as core_status, ";
			$sql2 .= " rib.bank as core_bank_name, rib.number as core_bank_account, rib.bic as core_bank_bic ";
			$sql2 .= " FROM ".MAIN_DB_PREFIX."sgpayroll_employee e";
			$sql2 .= " LEFT JOIN ".MAIN_DB_PREFIX."user u ON u.rowid = e.fk_user AND u.entity IN (".getEntity('user').")";
			$sql2 .= " LEFT JOIN ".MAIN_DB_PREFIX."user_rib rib ON rib.fk_user = e.fk_user AND rib.entity".$this->ribEntityPredicate();
			$sql2 .= " WHERE e.fk_user = ".(int)$userId;
			$sql2 .= " AND e.entity IN (0, 1)";
			$sql2 .= " ORDER BY e.entity DESC, rib.entity DESC, rib.rowid ASC";
			$res = $this->db->query($sql2);
		}
		if (!$res || $this->db->num_rows($res) === 0) {
			if ($res) $this->db->free($res);
			return 0;
		}
		$obj = $this->db->fetch_object($res);
		$this->db->free($res);

		// Prioritize core data if available
		if (isset($obj->core_salary)) $obj->basic_salary = $obj->core_salary;
		if (isset($obj->core_thm))    $obj->hourly_rate  = $obj->core_thm;
		if (isset($obj->core_dob))    $obj->dob          = $obj->core_dob;
		if (isset($obj->core_gender)) $obj->gender       = $obj->core_gender; // Mapping core gender directly
		if (isset($obj->core_dateemployment)) $obj->work_contract_date = $obj->core_dateemployment;
		if (isset($obj->core_cessation_date)) $obj->cessation_date     = $obj->core_cessation_date;
		if (isset($obj->core_supervisor))     $obj->fk_supervisor      = $obj->core_supervisor;
		if (isset($obj->core_status))         $obj->status             = (int)$obj->core_status;
		
		if (isset($obj->core_bank_name))      $obj->bank_name          = $obj->core_bank_name;
		if (isset($obj->core_bank_account))   $obj->bank_account       = $obj->core_bank_account;
		if (isset($obj->core_bank_bic))       $obj->bank_branch_code   = $obj->core_bank_bic; // Mapping BIC to branch code for SG context
		if (isset($obj->core_job))            $obj->job_position_current = $obj->core_job;

		$this->setVarsFromDbObject($obj);
		return 1;
	}

	/**
	 * Create or update employee record and mirror the shared fields onto the core user (llx_user, llx_user_rib).
	 *
	 * Core user rules (details in syncCoreUser() and syncCoreBankAccount()):
	 * - statut and fk_user (supervisor) are written only by an administrator or a writer holding the core
	 *   right user->user->write; a non-administrator never changes the statut of an administrator account;
	 * - an existing core value is never replaced by an empty one, except a date (also supervisor and amounts)
	 *   deliberately emptied by the complete profile ($isCompleteProfile = true);
	 * - every core read and write carries the entity predicate (getEntity('user'));
	 * - each skipped concern adds a lang key to $this->warnings.
	 *
	 * @param  User  $user  Current Dolibarr user (writer)
	 * @return int   rowid on success, -1 on error ($this->error set)
	 */
	public function save($user)
	{
		$this->warnings = array();
		$this->error = '';

		// Normalize date fields to timestamps if they are strings (from fetch)
		$dateFields = array('pr_start_date', 'dob', 'pass_expiry', 'passport_expiry', 'work_contract_date', 'probation_end_date', 'cessation_date');
		foreach ($dateFields as $df) {
			if (!empty($this->$df) && !is_numeric($this->$df)) {
				$this->$df = $this->db->jdate($this->$df);
			}
		}

		// Determine insert or update (profile rows are always read and written by fk_user + entity)
		$existing = 0;
		$storedSupervisor = 0;
		$sql = "SELECT rowid, fk_supervisor FROM ".MAIN_DB_PREFIX."sgpayroll_employee WHERE fk_user = ".(int)$this->fk_user." AND entity = ".(int)$this->entity;
		$res = $this->db->query($sql);
		if ($res) {
			if ($this->db->num_rows($res) > 0) {
				$obj = $this->db->fetch_object($res);
				$existing = (int) $obj->rowid;
				$storedSupervisor = (int) $obj->fk_supervisor;
				$this->id = $existing; // Ensure ID is set for update
			}
			$this->db->free($res);
		}

		$fields = array(
			'fk_user'           => (int)$this->fk_user,
			'nric_fin'          => $this->nric_fin,
			'id_type'           => $this->id_type,
			'citizenship'       => $this->citizenship,
			'pr_start_date'     => $this->pr_start_date ? ("'".$this->db->idate($this->pr_start_date)."'") : 'NULL',
			'race'              => $this->race,
			'is_muslim'         => (int)$this->is_muslim,
			'dob'               => $this->dob ? ("'".$this->db->idate($this->dob)."'") : 'NULL',
			'employment_type'   => $this->employment_type,
			'pass_type'         => $this->pass_type,
			'pass_number'       => $this->pass_number,
			'pass_expiry'       => $this->pass_expiry ? ("'".$this->db->idate($this->pass_expiry)."'") : 'NULL',
			'passport_number'   => $this->passport_number,
			'passport_expiry'   => $this->passport_expiry ? ("'".$this->db->idate($this->passport_expiry)."'") : 'NULL',
			'work_contract_date'=> $this->work_contract_date ? ("'".$this->db->idate($this->work_contract_date)."'") : 'NULL',
			'probation_end_date'=> $this->probation_end_date ? ("'".$this->db->idate($this->probation_end_date)."'") : 'NULL',
			'weekly_schedule'   => $this->weekly_schedule,
			'cessation_date'    => $this->cessation_date ? ("'".$this->db->idate($this->cessation_date)."'") : 'NULL',
			'tax_residency'     => $this->tax_residency,
			'basic_salary'      => (float)$this->basic_salary,
			'hourly_rate'       => (float)$this->hourly_rate,
			'payment_mode'      => $this->payment_mode,
			'bank_name'         => $this->bank_name,
			'bank_branch_code'  => $this->bank_branch_code,
			'bank_account'      => $this->bank_account,
			'shg_opt_out_cdac'  => (int)$this->shg_opt_out_cdac,
			'shg_opt_out_ecf'   => (int)$this->shg_opt_out_ecf,
			'shg_opt_out_mbmf'  => (int)$this->shg_opt_out_mbmf,
			'shg_opt_out_sinda' => (int)$this->shg_opt_out_sinda,
			'status'            => (int)$this->status,
			'entity'            => (int)$this->entity,
			'pending_json'      => $this->pending_json,
			'fk_supervisor'     => ((int) $this->fk_supervisor > 0 ? (int) $this->fk_supervisor : 'NULL'),
			'workdays_per_month'=> (float)$this->workdays_per_month,
			'contract_currency' => $this->contract_currency,
			'contract_salary'   => (float)$this->contract_salary,
			'exchange_rate'     => (float)$this->exchange_rate,
			'allowances_json'   => $this->allowances_json,
			'fk_cost_centre'    => (int)$this->fk_cost_centre,
		);
		// Ids only: $fields carries NRIC, passport, bank account and salary, never log its values
		dol_syslog('sgpayroll SghrEmployee::save() fk_user='.(int)$this->fk_user.' existing='.(int)$existing.' entity='.(int)$this->entity, LOG_DEBUG);

		$this->db->begin();

		// 1. Sync to Core Dolibarr User table (rights, never-blank and entity rules inside)
		if ($this->syncCoreUser($user, $storedSupervisor) < 0) {
			$this->db->rollback();
			return -1;
		}

		// 2. Sync to Core Dolibarr User RIB table (never blank an existing bank line)
		if ($this->syncCoreBankAccount() < 0) {
			$this->db->rollback();
			return -1;
		}

		// 3. Save to SGPayroll specific table
		if ($existing) {
			$setSql = array();
			foreach ($fields as $col => $val) {
				if (in_array($col, array('pass_expiry','passport_expiry','pr_start_date','dob','work_contract_date','probation_end_date','cessation_date','fk_supervisor'))) {
					$setSql[] = $col.' = '.$val;
				} else {
					$setSql[] = $col." = '".$this->db->escape($val)."'";
				}
			}
			$setSql[] = "fk_user_modif = ".(int)$user->id;
			$setSql[] = "tms = '".$this->db->idate(dol_now())."'";
			// $existing was selected by fk_user + entity; the predicate is repeated so the row is never written outside its entity
			$sql = "UPDATE ".MAIN_DB_PREFIX."sgpayroll_employee SET ".implode(', ', $setSql)." WHERE rowid = ".(int)$existing." AND entity = ".(int)$this->entity;
			if (!$this->db->query($sql)) {
				$this->error = $this->db->lasterror();
				$this->db->rollback();
				return -1;
			}
		} else {
			$cols = array_keys($fields);
			$vals = array();
			foreach ($fields as $col => $val) {
				if (in_array($col, array('pass_expiry','passport_expiry','pr_start_date','dob','work_contract_date','probation_end_date','cessation_date','fk_supervisor'))) {
					$vals[] = $val;
				} else {
					$vals[] = "'".$this->db->escape($val)."'";
				}
			}
			$cols[] = 'fk_user_creat';
			$vals[] = (int)$user->id;
			$cols[] = 'date_creation';
			$vals[] = "'".$this->db->idate(dol_now())."'";
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."sgpayroll_employee (".implode(',', $cols).") VALUES (".implode(',', $vals).")";
			if (!$this->db->query($sql)) {
				$this->error = $this->db->lasterror();
				$this->db->rollback();
				return -1;
			}
			$this->id = $this->db->last_insert_id(MAIN_DB_PREFIX.'sgpayroll_employee');
		}

		$this->db->commit();
		return $this->id;
	}

	/**
	 * Mirror the shared fields onto the core user row (llx_user), inside the transaction opened by save().
	 *
	 * Rules:
	 * - the row is read and written with the entity predicate getEntity('user'); a user outside the current
	 *   entity space is an error, never silently skipped;
	 * - statut and fk_user (supervisor) are written only by an administrator or a writer holding the core right
	 *   user->user->write, and a non-administrator never changes the statut of an administrator account;
	 * - an existing core value is never replaced by an empty one: job and gender are kept; a date, the
	 *   supervisor or an amount left empty is written only when $isCompleteProfile is true (deliberate value);
	 * - each skipped concern adds its lang key to $this->warnings.
	 *
	 * @param  User  $writer            Dolibarr user performing the save
	 * @param  int   $storedSupervisor  fk_supervisor currently stored in the profile row
	 * @return int   1 on success, -1 on error ($this->error set, raw text to be escaped by the caller)
	 */
	private function syncCoreUser($writer, $storedSupervisor)
	{
		global $langs;

		$sql = "SELECT admin, statut, fk_user, job, gender, birth, dateemployment, dateemploymentend, salary, thm";
		$sql .= " FROM ".MAIN_DB_PREFIX."user";
		// Same rule as the reads (u.entity IN getEntity('user')): never read nor rewrite a user of another entity.
		// getEntity() and not a plain "current entity": in transverse mode every user sits in entity 1.
		$sql .= " WHERE rowid = ".(int) $this->fk_user." AND entity IN (".getEntity('user').")";
		$res = $this->db->query($sql);
		if (!$res) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		if ($this->db->num_rows($res) === 0) {
			$this->db->free($res);
			$this->error = $langs->transnoentitiesnoconv('ErrorRecordNotFound');
			return -1;
		}
		$core = $this->db->fetch_object($res);
		$this->db->free($res);

		$complete = (bool) $this->isCompleteProfile;
		$isAdmin = is_object($writer) && !empty($writer->admin);
		$canWriteProtected = $isAdmin || (is_object($writer) && $writer->hasRight('user', 'user', 'write'));

		// Supervisor: a user of the entity space, never the employee, never closing a loop in the reporting line
		$supervisor = ((int) $this->fk_supervisor > 0) ? (int) $this->fk_supervisor : 0;
		if ($supervisor > 0 && ($supervisor !== (int) $core->fk_user || $supervisor !== (int) $storedSupervisor)) {
			$reason = $this->validateSupervisor($supervisor);
			if ($reason !== '') {
				$this->error = $langs->transnoentitiesnoconv($reason);
				return -1;
			}
		}

		$set = array();

		// Amounts: 0 is "not given" for a partial writer and a real amount for the complete profile
		if ((float) $this->basic_salary != 0.0 || $complete) {
			$set['salary'] = (float) $this->basic_salary;
		}
		if ((float) $this->hourly_rate != 0.0 || $complete) {
			$set['thm'] = (float) $this->hourly_rate;
		}

		// Free text is never replaced by an empty value
		$job = trim((string) $this->job_position_current);
		if ($job !== '') {
			$set['job'] = "'".$this->db->escape($job)."'";
		} elseif ($complete && $core->job !== null && trim((string) $core->job) !== '') {
			$this->warnings[] = 'SghrWarnCoreJobKept';
		}
		$gender = trim((string) $this->gender);
		if ($gender !== '') {
			$set['gender'] = "'".$this->db->escape($gender)."'";
		} elseif ($complete && $core->gender !== null && trim((string) $core->gender) !== '') {
			$this->warnings[] = 'SghrWarnCoreGenderKept';
		}

		// Dates: always written when given; empty means "deliberately cleared" for the complete profile only
		$coreDates = array('dob' => 'birth', 'work_contract_date' => 'dateemployment', 'cessation_date' => 'dateemploymentend');
		foreach ($coreDates as $prop => $col) {
			if (!empty($this->$prop)) {
				$set[$col] = "'".$this->db->idate($this->$prop)."'";
			} elseif ($complete) {
				$set[$col] = 'NULL';
			}
		}

		// Supervisor (core fk_user): core write right required
		if ($supervisor !== (int) $core->fk_user && ($supervisor > 0 || $complete)) {
			if (!$canWriteProtected) {
				$this->warnings[] = 'SghrWarnCoreSupervisorNotWritten';
			} else {
				$set['fk_user'] = ($supervisor > 0) ? $supervisor : 'NULL';
			}
		}

		// Login status (core statut): core write right required, administrator only for an administrator account
		if ($complete && (($this->status ? 1 : 0) !== (int) $core->statut)) {
			if (!$canWriteProtected) {
				$this->warnings[] = 'SghrWarnCoreStatusNotWritten';
			} elseif (!empty($core->admin) && !$isAdmin) {
				$this->warnings[] = 'SghrWarnCoreAdminStatusNotWritten';
			} else {
				$set['statut'] = ($this->status ? 1 : 0);
			}
		}

		if (empty($set)) {
			return 1;	// nothing to change on the core user
		}
		$parts = array();
		foreach ($set as $col => $val) {
			$parts[] = $col." = ".$val;	// column names are hard-coded above, values are numeric or already quoted
		}
		$sql = "UPDATE ".MAIN_DB_PREFIX."user SET ".implode(', ', $parts);
		$sql .= " WHERE rowid = ".(int) $this->fk_user;
		$sql .= " AND entity IN (".getEntity('user').")";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 * Mirror the bank details onto the core bank line (llx_user_rib), inside the transaction opened by save().
	 * Only the lines of this user inside ribEntityPredicate() are touched, only the non-empty fields are
	 * written (an existing value is never replaced by an empty one) and nothing is created when every field
	 * is empty.
	 *
	 * @return int  1 on success, -1 on error ($this->error set)
	 */
	private function syncCoreBankAccount()
	{
		$values = array(
			'bank'   => trim((string) $this->bank_name),
			'number' => trim((string) $this->bank_account),
			'bic'    => trim((string) $this->bank_branch_code),
		);

		// Bank lines of this user inside ribEntityPredicate() only: never rewrite the bank line of another entity.
		// Same order as the reads (own entity first, then oldest row): the first line is the one core shows.
		$sql = "SELECT rowid, bank, number, bic FROM ".MAIN_DB_PREFIX."user_rib";
		$sql .= " WHERE fk_user = ".(int) $this->fk_user." AND entity".$this->ribEntityPredicate();
		$sql .= " ORDER BY entity DESC, rowid ASC";
		$res = $this->db->query($sql);
		if (!$res) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$lines = array();
		while ($obj = $this->db->fetch_object($res)) {
			$lines[] = $obj;
		}
		$this->db->free($res);

		$set = array();
		foreach ($values as $col => $val) {
			if ($val !== '') {
				$set[$col] = "'".$this->db->escape($val)."'";
			}
		}

		if (empty($lines)) {
			// Nothing to add when the profile carries no bank detail at all
			if (empty($set)) {
				return 1;
			}
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."user_rib (fk_user, bank, number, bic, entity) VALUES (";
			$sql .= (int) $this->fk_user.", '".$this->db->escape($values['bank'])."', '".$this->db->escape($values['number'])."', '".$this->db->escape($values['bic'])."', ".(int) $this->entity.")";
			if (!$this->db->query($sql)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			return 1;
		}

		if ($this->isCompleteProfile) {
			foreach ($values as $col => $val) {
				if ($val === '' && $lines[0]->{$col} !== null && trim((string) $lines[0]->{$col}) !== '') {
					$this->warnings[] = 'SghrWarnCoreBankKept';	// an existing bank detail is kept, not blanked
					break;
				}
			}
		}
		if (empty($set)) {
			return 1;	// only empty values: the core line is kept as it is
		}
		$parts = array();
		foreach ($set as $col => $val) {
			$parts[] = $col." = ".$val;
		}
		$sql = "UPDATE ".MAIN_DB_PREFIX."user_rib SET ".implode(', ', $parts);
		$sql .= " WHERE fk_user = ".(int) $this->fk_user." AND entity".$this->ribEntityPredicate();
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 * May $supervisorId be the supervisor of this employee?
	 * The supervisor must be a user of the entity space, not the employee themself, and must not close a loop
	 * in the reporting line. The chain is read with ONE query (both parent sources: core llx_user.fk_user and
	 * profile fk_supervisor, like sghr_get_subordinate_ids()) and walked in memory, 10 levels max.
	 *
	 * @param  int    $supervisorId  Proposed supervisor (0 = none: always valid)
	 * @return string               '' when valid, else the lang key of the reason ($this->error holds the SQL error if any)
	 */
	public function validateSupervisor($supervisorId)
	{
		$supervisorId = (int) $supervisorId;
		$employeeId = (int) $this->fk_user;
		if ($supervisorId <= 0) {
			return '';
		}
		if ($supervisorId === $employeeId) {
			return 'SghrErrSupervisorIsSelf';
		}

		$sql = "SELECT u.rowid, u.fk_user, e.fk_supervisor";
		$sql .= " FROM ".MAIN_DB_PREFIX."user u";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."sgpayroll_employee e ON e.fk_user = u.rowid AND e.entity = ".(int) $this->entity;
		$sql .= " WHERE u.entity IN (".getEntity('user').")";
		$res = $this->db->query($sql);
		if (!$res) {
			$this->error = $this->db->lasterror();
			return 'ErrorSQL';	// fail closed
		}
		$parents = array();	// user id => list of parent ids (both sources)
		while ($obj = $this->db->fetch_object($res)) {
			$list = array();
			if ((int) $obj->fk_user > 0) {
				$list[] = (int) $obj->fk_user;
			}
			if ((int) $obj->fk_supervisor > 0) {
				$list[] = (int) $obj->fk_supervisor;
			}
			$parents[(int) $obj->rowid] = $list;
		}
		$this->db->free($res);

		if (!isset($parents[$supervisorId])) {
			return 'SghrErrSupervisorNotFound';	// not a user of the entity space
		}

		// Walk upwards from the proposed supervisor: meeting the employee means the employee would end up
		// supervising themself through the chain
		$seen = array($supervisorId => 1);
		$frontier = array($supervisorId);
		for ($level = 0; $level < 10 && !empty($frontier); $level++) {
			$next = array();
			foreach ($frontier as $id) {
				foreach (isset($parents[$id]) ? $parents[$id] : array() as $parent) {
					if ($parent === $employeeId) {
						return 'SghrErrSupervisorCycle';
					}
					if (isset($seen[$parent])) {
						continue;
					}
					$seen[$parent] = 1;
					$next[] = $parent;
				}
			}
			$frontier = $next;
		}
		return '';
	}

	/**
	 * Map DB object properties to class properties.
	 * @param  stdClass  $obj
	 */
	protected function setVarsFromDbObject($obj)
	{
		$this->id               = $obj->rowid;
		$this->fk_user          = $obj->fk_user;
		$this->nric_fin         = $obj->nric_fin;
		$this->id_type          = $obj->id_type;
		$this->citizenship      = $obj->citizenship;
		$this->pr_start_date    = $obj->pr_start_date;
		$this->race             = $obj->race;
		$this->is_muslim        = $obj->is_muslim;
		$this->gender           = $obj->gender ?? $obj->core_gender;
		$this->dob              = $obj->dob;
		$this->employment_type  = $obj->employment_type;
		$this->pass_type        = $obj->pass_type;
		$this->pass_number      = $obj->pass_number;
		$this->pass_expiry      = $obj->pass_expiry;
		$this->passport_number  = $obj->passport_number;
		$this->passport_expiry  = $obj->passport_expiry;
		$this->work_contract_date  = $obj->work_contract_date;
		$this->probation_end_date  = $obj->probation_end_date;
		$this->cessation_date   = $obj->cessation_date;
		$this->tax_residency    = $obj->tax_residency;
		$this->fk_cost_centre   = (int) ($obj->fk_cost_centre ?? 0);
		$this->basic_salary     = $obj->basic_salary;
		$this->hourly_rate      = $obj->hourly_rate;
		$this->payment_mode     = $obj->payment_mode;
		$this->bank_name        = $obj->bank_name;
		$this->bank_branch_code = $obj->bank_branch_code;
		$this->bank_account     = $obj->bank_account;
		$this->shg_opt_out_cdac  = $obj->shg_opt_out_cdac;
		$this->shg_opt_out_ecf   = $obj->shg_opt_out_ecf;
		$this->shg_opt_out_mbmf  = $obj->shg_opt_out_mbmf;
		$this->shg_opt_out_sinda = $obj->shg_opt_out_sinda;
		$this->status           = $obj->status;
		$this->pending_json     = $obj->pending_json;
		$this->fk_supervisor    = $obj->fk_supervisor;
		$this->workdays_per_month = $obj->workdays_per_month ?? 0;
		$this->contract_currency = $obj->contract_currency ?? 'SGD';
		$this->contract_salary  = $obj->contract_salary ?? 0;
		$this->exchange_rate    = $obj->exchange_rate ?? 1.0;
		$this->weekly_schedule  = $obj->weekly_schedule ?? 'Mon,Tue,Wed,Thu,Fri';
		$this->allowances_json  = $obj->allowances_json ?? '';
		$this->job_position_current = $obj->job_position_current ?? ($obj->core_job ?? null);
	}

	/**
	 * Get all active employees as array.
	 * @param  DoliDB  $db
	 * @param  array   $filters  Optional ['employment_type'=>'...']
	 * @return array   Array of SghrEmployee objects
	 */
	public static function fetchAll($db, $filters = array())
	{
		global $conf;
		$entity = (int)($conf->entity ?? 1);
		$sql  = "SELECT e.*, u.lastname, u.firstname, u.email, u.login, u.gender as core_gender, ";
		$sql .= " u.salary as core_salary, u.thm as core_thm, u.birth as core_dob, ";
		$sql .= " u.dateemployment as core_dateemployment, u.dateemploymentend as core_cessation_date, u.fk_user as core_supervisor, u.statut as core_status, ";
		$sql .= " rib.bank as core_bank_name, rib.number as core_bank_account, rib.bic as core_bank_bic ";
		$sql .= " FROM ".MAIN_DB_PREFIX."sgpayroll_employee e";
		// Entity-scoped joins: the user row of another entity is never selected
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."user u ON u.rowid = e.fk_user AND u.entity IN (".getEntity('user').")";
		// Same predicate as ribEntityPredicate() (not callable here: static method)
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."user_rib rib ON rib.fk_user = e.fk_user AND rib.entity IN (0, 1, ".(int) $entity.")";
		$sql .= " WHERE e.entity = ".$entity;
		
		if (!empty($filters['status'])) {
			$status_val = (int)$filters['status'];
			if ($status_val >= 0) $sql .= " AND u.statut = ".$status_val;
		} else {
			// Default to active only if not specified
			$sql .= " AND u.statut = 1";
		}

		if (!empty($filters['employment_type'])) {
			$sql .= " AND e.employment_type = '".$db->escape($filters['employment_type'])."'";
		}
		// Deterministic bank line of each employee (own entity first, then oldest row)
		$sql .= " ORDER BY u.lastname, u.firstname, e.rowid, rib.entity DESC, rib.rowid ASC";

		$res  = $db->query($sql);
		$objs = array();
		$seen = array(); // One object per employee: several core bank lines of one user must not duplicate them
		while ($res && $obj = $db->fetch_object($res)) {
			if (isset($seen[(int) $obj->rowid])) {
				continue;
			}
			$seen[(int) $obj->rowid] = 1;
			// Prioritize core data if available
			if (isset($obj->core_salary)) $obj->basic_salary = $obj->core_salary;
			if (isset($obj->core_thm))    $obj->hourly_rate  = $obj->core_thm;
			if (isset($obj->core_dob))    $obj->dob          = $obj->core_dob;
			if (isset($obj->core_dateemployment)) $obj->work_contract_date = $obj->core_dateemployment;
			if (isset($obj->core_cessation_date)) $obj->cessation_date     = $obj->core_cessation_date;
			if (isset($obj->core_supervisor))     $obj->fk_supervisor      = $obj->core_supervisor;
			if (isset($obj->core_status))         $obj->status             = (int)$obj->core_status;
			
			if (isset($obj->core_bank_name))      $obj->bank_name          = $obj->core_bank_name;
			if (isset($obj->core_bank_account))   $obj->bank_account       = $obj->core_bank_account;
			if (isset($obj->core_bank_bic))       $obj->bank_branch_code   = $obj->core_bank_bic;

			$emp = new self($db);
			$emp->setVarsFromDbObject($obj);
			$emp->lastname  = $obj->lastname;
			$emp->firstname = $obj->firstname;
			$emp->email     = $obj->email;
			$emp->login     = $obj->login;
			$objs[]         = $emp;
		}
		if ($res) $db->free($res);
		return $objs;
	}

	/**
	 * Fetch latest job position record for a user.
	 *
	 * @param  int $userId
	 * @return array|null  ['rowid'=>int,'date_start'=>string,'date_end'=>?string,'job_position'=>string,'salary_sgd'=>float] or null
	 */
	public function fetchLatestJobPosition($userId)
	{
		if (!$this->tableExists('sgpayroll_employee_jobpos')) {
			return null;
		}
		$hasContract = $this->jobposHasContractColumns();
		$sql  = "SELECT rowid, date_start, date_end, job_position, salary_sgd";
		if ($hasContract) $sql .= ", contract_currency, contract_salary";
		$sql .= " FROM ".MAIN_DB_PREFIX."sgpayroll_employee_jobpos";
		$sql .= " WHERE fk_user = ".(int)$userId." AND entity = ".(int)$this->entity;
		$sql .= " ORDER BY date_start DESC, rowid DESC";
		$sql .= " LIMIT 1";

		$res = $this->db->query($sql);
		if (!$res) return null;
		if ($this->db->num_rows($res) === 0) {
			$this->db->free($res);
			return null;
		}
		$obj = $this->db->fetch_object($res);
		$this->db->free($res);
		return array(
			'rowid'            => (int) $obj->rowid,
			'date_start'       => $obj->date_start,
			'date_end'         => $obj->date_end,
			'job_position'     => (string) $obj->job_position,
			'salary_sgd'       => (float) $obj->salary_sgd,
			'contract_currency'=> ($hasContract && isset($obj->contract_currency)) ? (string) $obj->contract_currency : 'SGD',
			'contract_salary'  => ($hasContract && isset($obj->contract_salary)) ? (float) $obj->contract_salary : (float) $obj->salary_sgd,
		);
	}

	/**
	 * Fetch job position history records for a user.
	 *
	 * @param  int $userId
	 * @param  int $limit
	 * @return array<int,array>
	 */
	public function fetchJobPositionHistory($userId, $limit = 50)
	{
		if (!$this->tableExists('sgpayroll_employee_jobpos')) {
			return array();
		}
		$hasContract = $this->jobposHasContractColumns();
		$limit = max(1, (int)$limit);
		$sql  = "SELECT rowid, date_start, date_end, job_position, salary_sgd";
		if ($hasContract) $sql .= ", contract_currency, contract_salary";
		$sql .= " FROM ".MAIN_DB_PREFIX."sgpayroll_employee_jobpos";
		$sql .= " WHERE fk_user = ".(int)$userId." AND entity = ".(int)$this->entity;
		$sql .= " ORDER BY date_start DESC, rowid DESC";
		$sql .= " LIMIT ".$limit;

		$res = $this->db->query($sql);
		if (!$res) return array();
		$out = array();
		while ($obj = $this->db->fetch_object($res)) {
			$out[] = array(
				'rowid'            => (int) $obj->rowid,
				'date_start'       => $obj->date_start,
				'date_end'         => $obj->date_end,
				'job_position'     => (string) $obj->job_position,
				'salary_sgd'       => (float) $obj->salary_sgd,
				'contract_currency'=> ($hasContract && isset($obj->contract_currency)) ? (string) $obj->contract_currency : 'SGD',
				'contract_salary'  => ($hasContract && isset($obj->contract_salary)) ? (float) $obj->contract_salary : (float) $obj->salary_sgd,
			);
		}
		$this->db->free($res);
		return $out;
	}

	/**
	 * Insert a job position history record.
	 *
	 * @param int  $userId
	 * @param string $jobPosition
	 * @param int|null $dateStartTs
	 * @param int|null $dateEndTs
	 * @param float $salarySgd
	 * @param string $contractCurrency
	 * @param float $contractSalary
	 * @param User $actor
	 * @return int  rowid on success, -1 on error
	 */
	public function addJobPositionHistory($userId, $jobPosition, $dateStartTs, $dateEndTs, $salarySgd, $actor, $contractCurrency = 'SGD', $contractSalary = 0.0)
	{
		if (!$this->tableExists('sgpayroll_employee_jobpos')) {
			$this->error = 'Missing table: '.MAIN_DB_PREFIX.'sgpayroll_employee_jobpos (run SG Payroll → Setup → Install/Upgrade Tables)';
			return -1;
		}
		$jobPosition = trim((string)$jobPosition);
		if ($jobPosition === '') return -1;

		$dateStartTs = $dateStartTs ?: dol_now();
		$dbStart = "'".$this->db->idate($dateStartTs)."'";
		$dbEnd   = $dateEndTs ? ("'".$this->db->idate($dateEndTs)."'") : 'NULL';
		$hasContract = $this->jobposHasContractColumns();
		$ccy = preg_replace('/[^A-Z]/', '', strtoupper((string)$contractCurrency)) ?: 'SGD';
		$csal = (float)$contractSalary;

		$sql  = "INSERT INTO ".MAIN_DB_PREFIX."sgpayroll_employee_jobpos";
		$sql .= " (fk_user, date_start, date_end, job_position, salary_sgd";
		if ($hasContract) $sql .= ", contract_currency, contract_salary";
		$sql .= ", date_creation, fk_user_creat, entity) VALUES (";
		$sql .= (int)$userId.", ".$dbStart.", ".$dbEnd.", '".$this->db->escape($jobPosition)."', ".((float)$salarySgd);
		if ($hasContract) $sql .= ", '".$this->db->escape($ccy)."', ".$csal;
		$sql .= ", '".$this->db->idate(dol_now())."', ".(int)$actor->id.", ".(int)$this->entity;
		$sql .= ")";

		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'sgpayroll_employee_jobpos');
	}

	/**
	 * Fetch one job position history row, bounded by rowid + fk_user + entity.
	 * No fallback on another key: a row of another user or another entity does not exist for the caller.
	 *
	 * @param int $userId
	 * @param int $rowid
	 * @return array|null  null when the row is not in the scope (or the table is missing)
	 */
	public function fetchJobPositionHistoryRow($userId, $rowid)
	{
		if (!$this->tableExists('sgpayroll_employee_jobpos')) return null;
		$hasContract = $this->jobposHasContractColumns();
		$sql  = "SELECT rowid, date_start, date_end, job_position, salary_sgd";
		if ($hasContract) $sql .= ", contract_currency, contract_salary";
		$sql .= " FROM ".MAIN_DB_PREFIX."sgpayroll_employee_jobpos";
		$sql .= " WHERE rowid = ".(int)$rowid;
		$sql .= " AND fk_user = ".(int)$userId;
		$sql .= " AND entity = ".(int)$this->entity;
		$sql .= " LIMIT 1";
		$res = $this->db->query($sql);
		if (!$res) {
			$this->error = $this->db->lasterror();
			return null;
		}
		if ($this->db->num_rows($res) === 0) {
			$this->db->free($res);
			return null;
		}
		$obj = $this->db->fetch_object($res);
		$this->db->free($res);

		return array(
			'rowid'            => (int) $obj->rowid,
			'date_start'       => $obj->date_start,
			'date_end'         => $obj->date_end,
			'job_position'     => (string) $obj->job_position,
			'salary_sgd'       => (float) $obj->salary_sgd,
			'contract_currency'=> ($hasContract && isset($obj->contract_currency)) ? (string) $obj->contract_currency : 'SGD',
			'contract_salary'  => ($hasContract && isset($obj->contract_salary)) ? (float) $obj->contract_salary : (float) $obj->salary_sgd,
		);
	}

	/**
	 * Update one job position history row.
	 *
	 * @param int $userId
	 * @param int $rowid
	 * @param string $jobPosition
	 * @param int|null $dateStartTs
	 * @param int|null $dateEndTs
	 * @param float $salarySgd
	 * @param string $contractCurrency
	 * @param float $contractSalary
	 * @param User $actor
	 * @return int 1 on success, -1 on error
	 */
	public function updateJobPositionHistory($userId, $rowid, $jobPosition, $dateStartTs, $dateEndTs, $salarySgd, $actor, $contractCurrency = 'SGD', $contractSalary = 0.0)
	{
		if (!$this->tableExists('sgpayroll_employee_jobpos')) {
			$this->error = 'Missing table: '.MAIN_DB_PREFIX.'sgpayroll_employee_jobpos';
			return -1;
		}
		$jobPosition = trim((string)$jobPosition);
		if ($jobPosition === '') return -1;
		if (empty($dateStartTs)) return -1;

		$dbStart = "'".$this->db->idate($dateStartTs)."'";
		$dbEnd   = $dateEndTs ? ("'".$this->db->idate($dateEndTs)."'") : 'NULL';
		$hasContract = $this->jobposHasContractColumns();
		$ccy = preg_replace('/[^A-Z]/', '', strtoupper((string)$contractCurrency)) ?: 'SGD';

		$sql  = "UPDATE ".MAIN_DB_PREFIX."sgpayroll_employee_jobpos SET";
		$sql .= " date_start = ".$dbStart;
		$sql .= ", date_end = ".$dbEnd;
		$sql .= ", job_position = '".$this->db->escape($jobPosition)."'";
		$sql .= ", salary_sgd = ".((float)$salarySgd);
		if ($hasContract) {
			$sql .= ", contract_currency = '".$this->db->escape($ccy)."'";
			$sql .= ", contract_salary = ".((float)$contractSalary);
		}
		$sql .= ", fk_user_modif = ".(int)$actor->id;
		$sql .= " WHERE rowid = ".(int)$rowid;
		$sql .= " AND fk_user = ".(int)$userId;
		$sql .= " AND entity = ".(int)$this->entity;

		$res = $this->db->query($sql);
		if (!$res) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		// 0 affected row = an unchanged row (MySQL does not count it) or no row in the scope
		// rowid + fk_user + entity. No fallback on another key: the scoped read decides.
		if ($this->db->affected_rows($res) < 1 && $this->fetchJobPositionHistoryRow($userId, $rowid) === null) {
			$this->error = 'No row updated';
			return -1;
		}
		return 1;
	}

	/**
	 * Delete one job position history row, bounded by rowid + fk_user + entity.
	 * No fallback on another key: a row of another user or another entity is never deleted.
	 *
	 * @param int $userId
	 * @param int $rowid
	 * @return int 1 on success, -1 on error
	 */
	public function deleteJobPositionHistory($userId, $rowid)
	{
		if (!$this->tableExists('sgpayroll_employee_jobpos')) {
			$this->error = 'Missing table: '.MAIN_DB_PREFIX.'sgpayroll_employee_jobpos';
			return -1;
		}
		$sql  = "DELETE FROM ".MAIN_DB_PREFIX."sgpayroll_employee_jobpos";
		$sql .= " WHERE rowid = ".(int)$rowid;
		$sql .= " AND fk_user = ".(int)$userId;
		$sql .= " AND entity = ".(int)$this->entity;
		$res = $this->db->query($sql);
		if (!$res) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		if ($this->db->affected_rows($res) < 1) {
			$this->error = 'No row deleted';
			return -1;
		}
		return 1;
	}

	/**
	 * Sync core user.job and salary from latest history record.
	 * Also sync sgpayroll_employee.basic_salary for payroll calculations.
	 *
	 * @param int $userId
	 * @param User $actor
	 * @return int 1 if synced, 0 if no history, -1 on error
	 */
	public function syncCurrentJobPositionFromHistory($userId, $actor)
	{
		$latest = $this->fetchLatestJobPosition($userId);
		if (empty($latest)) return 0;

		$job = trim((string)$latest['job_position']);
		$salary = (float)$latest['salary_sgd'];
		$ccy = isset($latest['contract_currency']) ? $this->db->escape((string)$latest['contract_currency']) : 'SGD';
		$csal = isset($latest['contract_salary']) ? (float)$latest['contract_salary'] : $salary;

		$this->db->begin();

		$sqlU  = "UPDATE ".MAIN_DB_PREFIX."user SET";
		$sqlU .= " job = '".$this->db->escape($job)."'";
		$sqlU .= ", salary = ".$salary;
		// Same rule as the reads (u.entity IN getEntity('user')): never rewrite a user of another entity
		$sqlU .= " WHERE rowid = ".(int)$userId;
		$sqlU .= " AND entity IN (".getEntity('user').")";
		if (!$this->db->query($sqlU)) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}

		$sqlE  = "UPDATE ".MAIN_DB_PREFIX."sgpayroll_employee SET";
		$sqlE .= " basic_salary = ".$salary;
		$sqlE .= ", contract_currency = '".$ccy."'";
		$sqlE .= ", contract_salary = ".$csal;
		$sqlE .= ", fk_user_modif = ".(int)$actor->id;
		$sqlE .= ", tms = '".$this->db->idate(dol_now())."'";
		$sqlE .= " WHERE fk_user = ".(int)$userId;
		$sqlE .= " AND entity = ".(int)$this->entity;
		if (!$this->db->query($sqlE)) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}

		$this->db->commit();
		return 1;
	}

	/**
	 * Queue a change request for sensitive fields.
	 * Only the fields of CHANGE_REQUEST_FIELDS (scalar values) are queued: any other key of $changes is ignored.
	 * @param  array  $changes  Key-value pairs of proposed changes
	 * @return int              1 on success, -1 on error
	 */
	public function submitChangeRequest($changes)
	{
		$currentPending = array();
		if (!empty($this->pending_json)) {
			$decoded = json_decode($this->pending_json, true);
			if (is_array($decoded)) $currentPending = $decoded;
		}
		// Merge new changes into existing queue
		foreach ((array) $changes as $k => $v) {
			if (!in_array($k, self::CHANGE_REQUEST_FIELDS, true) || !is_scalar($v)) continue;
			$currentPending[$k] = $v;
		}
		$this->pending_json = json_encode($currentPending);

		$sql = "UPDATE ".MAIN_DB_PREFIX."sgpayroll_employee SET pending_json = '".$this->db->escape($this->pending_json)."'";
		$sql .= " WHERE rowid = ".(int)$this->id." AND entity = ".(int)$this->entity;
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 * Apply pending changes to the main record and save it (core right rules of save() apply to the approver).
	 * The whitelist is enforced here, whatever the stored payload contains: only the profile fields of
	 * CHANGE_REQUEST_FIELDS are applied, scalar values only (entity, fk_user, id, pending_json ... are ignored).
	 * @param  User  $user  Approving user
	 * @return int          1 on success, 0 when nothing was pending, -1 on error ($this->error set, $this->warnings filled)
	 */
	public function approveChangeRequest($user)
	{
		if (empty($this->pending_json)) return 0;
		$changes = json_decode($this->pending_json, true);
		if (!is_array($changes) || empty($changes)) return 0;

		// Loaded profile + approved changes = a complete, reviewed profile for the core user rules of save()
		$this->isCompleteProfile = true;
		foreach ($changes as $k => $v) {
			if (!in_array($k, self::CHANGE_REQUEST_FIELDS, true) || !is_scalar($v)) continue;
			$this->$k = $v;
		}
		$this->pending_json = null;
		return ($this->save($user) > 0) ? 1 : -1;
	}

	/**
	 * Clear the pending queue without applying changes (row bounded by rowid + entity).
	 * @return int  1 on success, -1 on error
	 */
	public function rejectChangeRequest()
	{
		$this->pending_json = null;
		$sql = "UPDATE ".MAIN_DB_PREFIX."sgpayroll_employee SET pending_json = NULL";
		$sql .= " WHERE rowid = ".(int)$this->id." AND entity = ".(int)$this->entity;
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}
}
