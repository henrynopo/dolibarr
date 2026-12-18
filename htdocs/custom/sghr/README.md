# SG HR & Payroll (`sghr`)

## 1. Overview

Singapore HR and payroll for Dolibarr, as a custom module: employee payroll profiles, monthly payroll runs with CPF / SDL / SHG / FWL / withholding tax, IRAS (AIS, IR8A, IR21) and CPF exports, MOM registers, leave, expense claims, an employee document vault, and a recruitment / CV module.

| Item | Value |
|---|---|
| Version | **2.3.0** — descriptor `core/modules/modSghr.class.php` (class `modSghr`, module number `501100`, rights family `sghr`) |
| Directory | `htdocs/custom/sghr` |
| Requires (declared in the descriptor) | Dolibarr 16 or newer, PHP 7.4 or newer, no other Dolibarr module |
| Tested on | Dolibarr 22 and 24 (statement of the descriptor) |
| Menu | one top menu, **SG Payroll** |
| Setup page | `admin/setup.php` |
| REST API | none — section 6 |
| Licence | GPL v3 or later — section 13 |

Version 2.3.0 merges four earlier modules into one: `sgpayroll` (payroll), `docsemployes` (employee documents), `ecv` (CV management) and `recrutement` (recruitment). Payroll tables keep the `llx_sgpayroll_` prefix; the tables of the absorbed modules keep their own names (section 7). The module ships no change log file; the only version history is the comment block at the top of the descriptor.

## 2. Features

- **Employee payroll profile** (`employee_list.php`, `employee_card.php`, `employee_jobpos.php`): NRIC/FIN, citizenship and PR start date, race and religion (SHG), date of birth, work pass and passport expiry, contract and probation dates, salary and contract currency, bank account, weekly schedule, supervisor, cost centre, job-position history. Saving a profile also updates the core Dolibarr user and bank account.
- **Self-service portal and change requests** (`employee_portal.php`, `portal_requests.php`): links to the employee's own payslips, IRAS rows, leave, claims and profile card; profile changes submitted by an employee are stored as a proposal and applied when HR approves it.
- **Payroll run** (`payslip_list.php`, `payslip_card.php`): one run per month (`PAY-YYYY-MM`) with one line per employee. Line status: `draft` → `submitted` → `approved` → `paid`, and `approved` → `draft`.
- **Calculation engine** (`class/payrollcalc.class.php`): prorated basic salary, allowances, bonus, commission, overtime, unpaid leave, AL encashment, claims, CPF (ordinary / additional wages, age, citizenship and PR tier, wage bands, annual ceiling), SDL, SHG, FWL, withholding tax, foreign-currency contracts.
- **Approval side effects** (`core/triggers/interface_99_modSghr_AccountingHook.class.php`): journal entries, salary payment record, CPF & levies social contribution, payslip PDF archived in the vault.
- **Documents and exports** (`core/modules/sgpayroll/pdf/`, `export/`): payslip, payroll summary and IR8A PDF, CPF export, bank GIRO file (DBS / UOB / OCBC), IR8A, IR21.
- **Statutory pages**: CPF & levies review (`cpf_review.php`), AIS review (`iras_ais_review.php`), withholding tax monthly review / IR37A (`iras_wht_review.php`), OED register, FWL statistics and compliance check (`mom_*.php`), payroll analytics (`payroll_dashboard.php`).
- **Leave and expense claims** (`leave_list.php`, `claims_list.php`) with the same three-level scope as payroll.
- **Employee document vault** (`documents_list.php`, legacy vault in `employeedocs/`) with expiry reminders.
- **Recruitment** (`recruitment/`) and **CV library** (`cv/`): job positions, candidates and candidacies (kanban, list, advanced search, reports), dictionaries (departments, tags, sources, educational levels), candidate → employee conversion (`candidate_convert.php`).

## 3. Requirements and optional dependencies

| Component | Status | Used for |
|---|---|---|
| Dolibarr 16+ with PHP 7.4+ | required | rights are tested with `User::hasRight()` |
| Dolibarr module `holiday` | required for leave | leave requests are stored through the core Holiday class (`llx_holiday`); `leave_list.php` shows an error without the module. The payroll page reads approved requests of the leave types coded `UPL` / `unpaid` as unpaid leave, and AL encashment is deducted from the balance of the type coded `AL` (section 9) |
| Dolibarr module `salaries` | optional | core salary payment record created when a line is approved |
| Dolibarr module `accounting` | optional | journal entries on approval, when the GL accounts are set (section 9) |
| Dolibarr module `expensereport` | optional | a new payroll line takes its claims total from the approved core expense reports of the pay month (`llx_expensereport`, not from the claims of `claims_list.php`), and the portal links to the core expense report pages when it is enabled. Independently of it, the SQL scripts register two extrafields on expense reports (`is_cpf_liable` on lines, `sgp_notes` on the header, section 7); no PHP file of the module reads them |
| Timesheet table `llx_timesheet_per_month` (from a third-party module, not a Dolibarr core table) | optional | pre-fills the overtime hours of a new payroll line (`SGHR_WORKING_HOURS_PER_DAY`); skipped when the table does not exist |
| Core right `user->user->write` (or administrator) | to create Dolibarr users | employee card and candidate conversion; without it an HR user edits profiles only |
| E-mail delivery configured in Dolibarr | optional | payslip e-mail, reminder e-mails |
| Multicompany | supported | `llx_sgpayroll_*` tables carry `entity` (exceptions in section 7); the cron job serves every entity |

## 4. Installation and upgrade

### 4.1 Fresh installation

1. Copy the directory to `htdocs/custom/sghr` (the `custom` directory must be enabled in `conf/conf.php`, as for any custom module).
2. **Home → Setup → Modules**: deploy and enable **SG HR & Payroll**. On activation `modSghr::init()` creates the tables from `sql/`, registers the user-card tab, hooks, the cron job (disabled), the menus and the 29 permission definitions, and grants every right to administrator users.
3. An administrator opens **SG Payroll → Setup** and follows the page "Required steps after activation" (section 9).
4. Grant rights to the other users (section 5). No right is given to a regular user by default.
5. **Setup → Scheduled jobs**: enable "SGPayroll reminders" if e-mail reminders are wanted (section 8).

Every `sql/llx_*.sql` file runs again, in alphabetical order, on each activation and on each menu reload (`reload_menus.php`). The scripts can be re-run: tables are `CREATE TABLE IF NOT EXISTS`, seed rows are `INSERT IGNORE` or guarded with `WHERE NOT EXISTS`, and the core loader (`run_sql()`) tolerates the "already exists" errors of the plain `ALTER TABLE` statements of the upgrade scripts. Other SQL errors are only written to the Dolibarr log.

### 4.2 Upgrade to 2.3.0

From an earlier `sghr` version or from the old modules `sgpayroll` / `docsemployes` / `ecv` / `recrutement`: deploy the files and enable (or re-enable) the module. `init()` then:

- removes the previous registration of the module itself (module constant, tabs, hooks, menus, cron job and permission definitions of the current entity). No table and no setup value is deleted — the module declares no constants of its own;
- renames the rows of the old modules: `llx_rights_def.module` and `llx_cronjobs.module` `sgpayroll` / `docsemployes` / `ecv` / `recrutement` → `sghr`; constants `SGPAYROLL_*` → `SGHR_*`; document model names; cron job URLs to the new directories; deletes the old menu entries;
- runs all `sql/` scripts (upgrade scripts included) and registers menus, tab, hooks, cron job and rights again. Rights keep their ids, so existing user grants survive.

Then, in each entity:

1. An administrator opens `reload_menus.php` once (section 4.3).
2. Optional: an administrator opens **SG Payroll → Setup → SQL Upgrade Runner** (`admin/upgrade_sql.php`). It lists the `sql/llx_sgpayroll_upgrade_*.sql` files, runs them one by one or all at once with a result per file ("already exists" errors count as success) and records the applied files in the constant `SGHR_SQL_UPGRADES_DONE`. Activation and `reload_menus.php` have already run every `sql/` script silently.
3. Review the grants of the three legacy READ rights (section 5.2).

Table names are not renamed: `llx_sgpayroll_*` stays as it is. A complete fresh installation on an empty database was not executed for this README.

### 4.3 `reload_menus.php`

Administrator-only page (`custom/sghr/reload_menus.php`). A GET request shows a report and a form; POST `action=reload` with the CSRF token runs `delete_menus()` and `init()` for the current entity. The option `revokelegacyread=1` additionally deletes the direct user grants of the three legacy READ rights (ids `677720088` `docs->read`, `190961110` `cv->read`, `999119990` `rec->read`) for the non-admin users of the entity; grants given through user groups are not touched. `repair_menus.php` is retired and redirects to this page.

## 5. Menu and permissions

### 5.1 Menu

One top menu, **SG Payroll** (`/sghr/index.php?mainmenu=sghr`). `index.php` is a landing page that opens the first entry the user may use (`sggroup=sghr_grp_emp|sghr_grp_rec|sghr_grp_pay` opens the first entry of one section).

| Left-menu group | Entries (page) |
|---|---|
| My Payroll | My Payroll Portal (`employee_portal.php`) · My Payslips (`payslip_list.php?mode=own`) · My IRAS Reports (AIS / IR8A) (`iras_ais_review.php?mode=own`) · My Leave (`leave_list.php`) · My Expense Claims (`claims_list.php`) |
| Employees | Employees (`employee_list.php`) · Employee Documents (`employeedocs/index.php`) · Candidate to Employee (`candidate_convert.php`) · Change Requests (HR) (`portal_requests.php`) |
| Recruitment | Job Position (`recruitment/index.php`) · Candidate (`recruitment/candidates/kanban.php`) · List of candidacies (`recruitment/candidates/index.php`) · CV Management (`cv/index.php`) · Advanced search (`recruitment/search.php`) · Reports (`recruitment/rapports.php`) |
| Payroll | Payroll Run (`payslip_list.php`) · Payroll Analytics (`payroll_dashboard.php`) · CPF & Levies (`cpf_review.php`) · IRAS Tax Submissions (`iras_ais_review.php`) · Withholding Tax (Monthly) (`iras_wht_review.php`) · MOM Submissions (`mom_oed.php`) · Foreign Worker Levy (FWL) (`mom_levy.php`) · Compliance Check (`mom_compliance.php`) · Documents (`documents_list.php`) · Leave requests (all employees) (`leave_list.php`) · Expense claims (all employees) (`claims_list.php`) · links to core pages: Salary Payments (Finance) (`/salaries/list.php`), Leave Management (`/holiday/list.php`), Expense Claims (`/expensereport/list.php`), Time Tracking (`/projet/activity/index.php`) |
| Setup (administrators only) | Setup (`admin/setup.php`) · CPF Rate Table (`admin/cpfrates.php`) · Cost Centres (`admin/setup_costcentres.php`) · Schedule Presets (`admin/setup_schedule_presets.php`) · Statutory Rates (`admin/setup_statutory_rates.php`) · dictionaries: Departments, Tags, Source, Educational levels |

Each entry is shown only when the permission condition attached to it in the descriptor is true. The user card gets two tabs from the module: "Singapore Payroll" (`employee_card.php?fk_user=`, hook `ActionsSGPayroll::addTabs`, shown to whoever may open that page) and "Employee documents" (`employeedocs/index.php?id=`, needs `docs->read`).

### 5.2 Rights

All 29 rights belong to the family `sghr` (`$user->rights->sghr->…`). Every right has the default 0: a new user gets none of them. Administrators receive all of them when the module is activated or reloaded. Since 2.3.0 the READ rights of `docs`, `cv` and `rec` are also 0 by default; grants already given to users are kept until an administrator revokes them.

| Group | Right — effect |
|---|---|
| `employee` | `read` — every employee profile of the entity (`employee_list.php`); opens every vault (section 5.4) |
| | `write` — create / edit any profile; upload and delete in the vault; change-request queue (`portal_requests.php`); candidate conversion together with `rec->read` |
| | `self_write` — edit own profile (self-service) |
| `payroll` | `read` — view scope `all`: payslips and IRAS rows of every employee |
| | `approve` — view and edit scope `all`: create and change payroll lines, approve, GIRO export |
| | `read_team` — view scope `sub` · `approve_team` — edit scope `sub` |
| | `read_own` — view scope `own`: own payslips and IRAS rows (self-service) |
| `ais` | `review` — opens the AIS review (refresh / review rows) and the WHT monthly review · `confirm` — opens the AIS review and confirms rows |
| `export` | `iras` — opens the AIS review; IR8A and IR21 exports; IR8A PDF of any employee · `cpf` — CPF export; opens the CPF & levies review |
| `leave` | `apply` — view scope `own`, apply for own leave · `approve_team` — view and edit scope `sub` · `approve` — view and edit scope `all` · `read` — view scope `all` |
| `claims` | `submit` — view scope `own`, submit own claims · `approve_team` — view and edit scope `sub` · `approve` — view and edit scope `all` · `read` — view scope `all` |
| `docs` | `read`, `write`, `delete` — legacy vault and, together with `employee` rights, the new vault (section 5.4) |
| `cv` | `read` — CV library (`cv/`) · `write`, `delete` — write actions of the CV library |
| `rec` | `read` — recruitment pages (`recruitment/`) · `write`, `delete` — write actions of the recruitment pages |

The page-by-page permission reference and role suggestions are in `docs/PERMISSIONS_BY_ROLE.md` (Chinese).

### 5.3 Data scope (payslips, IR8A / AIS rows, leave, claims)

| Domain | view: company-wide (`all`) | view: subordinates (`sub`) | view: own (`own`) | edit: company-wide | edit: subordinates |
|---|---|---|---|---|---|
| `payroll` | `payroll->read`, `payroll->approve` | `payroll->read_team`, `payroll->approve_team` | `payroll->read_own` | `payroll->approve` | `payroll->approve_team` |
| `leave` | `leave->read`, `leave->approve` | `leave->approve_team` | `leave->apply` | `leave->approve` | `leave->approve_team` |
| `claims` | `claims->read`, `claims->approve` | `claims->approve_team` | `claims->submit` | `claims->approve` | `claims->approve_team` |

Rules (`sghr_get_scope()` in `lib/sghr.lib.php`): administrators are `all` everywhere; the highest scope wins; `sub` on view includes the user's own records; `edit` is never `own` — a team approver cannot approve their own record and a self-service right never grants an edit scope. Subordinates are found through `llx_user.fk_user` and `llx_sgpayroll_employee.fk_supervisor`, up to 10 levels, inside the entity. A logged-in internal user without any sghr right gets "access forbidden" on every page of the module; the `mode=own` URL parameter is never used for a security decision.

### 5.4 Employee documents (two vaults)

- **Legacy vault** `employeedocs/index.php` and `employeedocs/card.php` (table `llx_docsemployes`): the entry gate is `docs->read` (or Dolibarr administrator) and it is **company-wide** — the holder sees the documents of every employee of the current entity. Writes need `docs->write`, deletions need `docs->delete`. `docs->read` alone does **not** restrict a user to their own documents.
- **New vault** `documents_list.php` (table `llx_sgpayroll_documents`), gate `sghr_can_view_employee_documents()`: an administrator, or any of `employee->read`, `employee->write`, `docs->read`, `docs->write`, opens the vault of any employee of the entity; any other user may open only their **own** vault and only when holding a self-service right. Upload needs `employee->write` or `docs->write`; delete needs `employee->write` or `docs->delete`. A `docs->delete` holder without a view right cannot open the page. Accepted files: pdf, jpg, jpeg, png, doc, docx, xls, xlsx, up to 10 MB each.
- **In both vaults**, a record recognised as an archived payslip / IR8A is payroll data and additionally needs the payroll scope over the employee (`payroll->read*` to read, `payroll->approve*` to change or delete). In the legacy vault the recognition is by name only: document number, type name or stored file name containing "payslip" / "ir8a". In the new vault it is by `doc_type` `PAYSLIP` / `IR8A`, file name prefix `Payslip_` / `IR8A_` or label starting with "Payslip" / "IR8A".

### 5.5 Pages whose gate combines several rights

All other pages follow directly from 5.2–5.4 (`employee_list.php`: administrator, `employee->read` or `employee->write`; `leave_list.php` and `claims_list.php`: view scope of the domain not empty; `cv/index.php`: `cv->read`; `recruitment/…`: `rec->read`).

| Page | Opens with |
|---|---|
| `employee_card.php` | administrator; `employee->write` (full edit); `employee->read` (view); own card with any self-service right (view) or `employee->self_write` (edit own). A non-administrator never processes a change request on their own card |
| `employee_portal.php` | `sghr_has_selfservice_access()`: administrator, any payroll view scope, `employee->self_write`, `claims->submit`, `claims->approve_team`, `leave->apply`, `leave->approve_team`; own data only |
| `payslip_list.php`, `payslip_card.php` | payroll view scope not empty; creating a line needs the company-wide edit scope · `export/pdf_payslip.php`: `sghr_can_view_payroll_line()` |
| `payroll_dashboard.php`, `export/pdf_summary.php` | administrator, `payroll->read` or `payroll->approve` |
| `cpf_review.php` | administrator, `payroll->read`, `payroll->approve` or `export->cpf` |
| `iras_ais_review.php` | administrator, a payroll view scope, or `ais->review` / `ais->confirm` / `export->iras`; company-wide functions only for administrators, company-wide payroll viewers and the holders of those three rights, each action with its own right |
| `iras_wht_review.php` | administrator or `ais->review` |
| `mom_oed.php`, `mom_levy.php`, `mom_compliance.php` | company-wide payroll view scope |
| `export/` | `pdf_ir8a.php`: `export->iras` or payroll view scope over the employee · `cpf_export.php`: `export->cpf` · `bank_giro_export.php`: `payroll->approve` · `iras_ir8a_export.php`, `iras_ir21_export.php`: `export->iras` |
| `candidate_convert.php` | administrator, or `employee->write` and `rec->read`; creating the Dolibarr user needs core `user->user->write` |

Every page of the module has `isModEnabled('sghr')` as entry gate and refuses anonymous and external users (checked on every file that loads `main.inc.php`); the entry gates accept administrators. Write actions follow the POST + CSRF token convention of section 6.5.

### 5.6 Role suggestions

Starting points (details and trade-offs in `docs/PERMISSIONS_BY_ROLE.md`):

| Role | Rights |
|---|---|
| Employee (self-service) | `payroll->read_own`, `employee->self_write`, `leave->apply`, `claims->submit` |
| Manager (team) | employee rights + `payroll->read_team`, `leave->approve_team`, `claims->approve_team`; `payroll->approve_team` optional |
| HR payroll | `employee->read`, `employee->write`, `payroll->read`, `payroll->approve`, `leave->approve`, `ais->review`, `ais->confirm`, `export->cpf`, `export->iras`; `docs->write` and the self-service rights optional |
| HR read-only | `employee->read`, `payroll->read`, `leave->read`, `claims->read` |
| Finance | `payroll->read`, `claims->approve`, `export->iras`, `export->cpf`; `payroll->approve` only when Finance produces the GIRO file; `ais->confirm` according to the division of work |
| Recruiter | `rec->read`, `rec->write`, `cv->read`, `cv->write`; `employee->write` when recruiters convert candidates to employees (it opens `candidate_convert.php`) |
| Business administrator (not Dolibarr administrator) | HR payroll and Finance rights as needed; delete rights of `rec`, `cv`, `docs` as needed |

## 6. For developers and agents

### 6.1 No REST API

The module exposes no REST API (the descriptor declares no `api` entry and there is no `class/api_*.class.php`). Business logic is called from PHP running inside Dolibarr — a page, a script started with `master.inc.php` or a cron job — where `$db` and `$user` are available. **The classes do not check sghr rights**: the caller must apply the same gate as the pages (section 6.4) before it reads or writes data.

### 6.2 Classes and main methods

| Class — file | Role |
|---|---|
| `SghrCalc` (static) — `class/payrollcalc.class.php` | statutory calculations, working days, public holidays, `computePayrollLine()` |
| `SghrRecord extends CommonObject` — `class/payrollrecord.class.php` | one payroll line (`llx_sgpayroll_payroll_line`): fetch, save, status transitions, triggers |
| `SghrEmployee extends CommonObject` — `class/employee.class.php` | employee payroll profile (`llx_sgpayroll_employee`), job-position history, change requests |
| `SghrReminderCron` — `cron/reminder_cron.php` | `run($parameters = array())`: the scheduled job |
| `pdf_payslip_sgpayroll`, `pdf_ir8a_sgpayroll`, `pdf_summary_sgpayroll` — `core/modules/sgpayroll/pdf/` | PDF documents |

| Method (signatures from the docblocks) | Returns / notes |
|---|---|
| `SghrCalc::computePayrollLine($db, $emp, $inputs)` | array of the full line (`gross_salary`, `net_pay`, `employee_cpf`, …). `$emp`: `SghrEmployee` object or array row. `$inputs`: `pay_date`, `work_days`, `allowances` (`[{label, amount, cpf_liable}]`), `bonus`, `commission`, `ot_hours`, `ot_multiplier`, `al_days_encash` or `al_encashment`, `other_aw`, `upl_days`, `advance_recovery`, `other_deductions`, `claims_total`, `bik_value`, `ow_contrib_ytd`; optional `basic_salary` and `exchange_rate` override the profile |
| `SghrCalc::calculateCPF($db, $ordinaryWage, $additionalWage, $age, $citizenship, $payDate, $owContribYTD = 0)` | `['employer', 'employee', 'total', 'ow_cpf_base', 'aw_cpf_base', 'aw_ceiling_remaining', 'aw_capped', 'ow_ceiling', 'annual_ceiling', 'applicable']`. Needs a database handler (rate lookup). Zeros for `FIN` / `FREELANCER`, for ordinary wages ≤ 50, and when no rate row exists for the age, citizenship and pay date |
| `SghrCalc::calculateSDL($db, $totalWages, $payDate = '')` · `calculateSHG($db, $totalWages, $race, $isMuslim, $optOut = array(), $payDate = '')` | float · `['cdac', 'ecf', 'mbmf', 'sinda', 'total']` (`$race` = `Chinese`, `Malay`, `Indian`, `Eurasian`, `Others`); both fall back to built-in rates when the table has no row |
| `SghrCalc::calculateWithholdingTax($grossEmploymentIncome, $taxResidency)` | 15 % flat for `non_resident`, 0 otherwise |
| `SghrCalc::convertToSGD($db, $amount, $fromCurrency, $manualRate = 1.0, $payDate = '')` | `['sgd_amount', 'rate', 'source']` |
| `SghrCalc::derivePRTier($prStartDate, $asOfDate)` · `normalizeCitizenshipTier($citizenship, $prStartDate, $asOfDate)` | `PR1Y`, `PR2Y`, `PR3Y` or `null` (the tier changes on the first day of the month following the anniversary) · `SC`, `PR1Y`, `PR2Y`, `PR3Y`, `FIN` or the given value |
| `SghrCalc::countWorkingDays($year, $month, $schedule = '', $excludePublicHolidays = true)` · `countWorkingDaysInRange($startDate, $endDate, $schedule = '', $phList = null)` · `getSingaporePublicHolidays($year)` · `isSingaporePublicHoliday($date)` | working days with the public-holiday dictionary first and the built-in list as fallback |
| `SghrCalc::calculateUnpaidLeaveDeduction($basicSalary, $workingDaysInMonth, $uplDays)` · `calculateALEncashment($basicSalary, $workingDaysInMonth, $alDays)` · `calculateOvertimePay($monthlyBasicSalary, $otHours, $multiplier = 1.5)` · `calculateOvertimeByType($monthlyBasicSalary, $otHoursWD = 0, $otHoursREST = 0, $otHoursPH = 0)` · `calculateNetPay($gross, $employeeCPF, $shgTotal, $withholdingTax, $otherDeductions, $claimsTotal)` · `calculateFWL($citizenship, $passType, $fwlSector = '', $skillLevel = '')` · `calcAge($dob, $payYear = 0, $payMonth = 0)` | pure arithmetic, no database |
| `SghrRecord::fetch($rowid)` · `SghrRecord::fetchList($db, $year, $month, $ownUserId = 0)` (static) | 1 or 0, restricted to the current entity · array of `SghrRecord` |
| `SghrRecord::savePayslipLine(User $user)` | rowid, or -1 (`$this->error`). Insert-or-update on run + user + entity; finds or creates the run `PAY-YYYY-MM` when `fk_payroll` is empty; refuses (`ErrorPayslipNotDraft`) when the existing line is not `draft`; recalculates the run totals. The caller fills the properties from `computePayrollLine()` |
| `SghrRecord::saveStatus(User $user)` | 1 or -1. Only the transitions of section 2; fires `SGHR_PAYROLLLINE_APPROVED` and `SGHR_PAYROLLLINE_UNAPPROVED`; updates the run status |
| `SghrEmployee::fetchByUser($userId)` · `SghrEmployee::fetchAll($db, $filters = array())` (static) | 1, 0 or -1 · array of `SghrEmployee` |
| `SghrEmployee::save($user)` | rowid or -1; warnings in `$this->warnings`; mirrors the core user and bank account — the user status and the user link only for an administrator or a holder of `user->user->write` |
| `SghrEmployee::validateSupervisor($supervisorId)`, `addJobPositionHistory(…)`, `updateJobPositionHistory(…)`, `deleteJobPositionHistory($userId, $rowid)`, `submitChangeRequest($changes)`, `approveChangeRequest($user)`, `rejectChangeRequest()` | profile management |

Two behaviours stay in `payslip_card.php` and are not executed by the classes: the annual-leave balance deduction for AL encashment (helpers `sghr_get_al_balance_from_hrm()` / `sghr_deduct_al_balance_hrm()` of `lib/sghr.lib.php`: leave type with the code `AL` of the dictionary `llx_c_holiday_types`, balance updated through the core Holiday class), and the e-mail with its per-entity PDF copy after approval.

### 6.3 Scope helpers (`lib/sghr.lib.php`)

| Function | Result |
|---|---|
| `sghr_get_scope($db, $user, $domain, $action = 'view')` | `'all'`, `'sub'`, `'own'` or `''` (no access); `$domain` = `payroll`, `claims`, `leave`; `$action` = `view`, `edit` · `sghr_get_payroll_scope($db, $user, $action = 'view')`: shorthand for `payroll` |
| `sghr_can_view_user($db, $user, $domain, $targetUserId)`, `sghr_can_edit_user(...)` · `sghr_can_view_payroll_user(...)`, `sghr_can_edit_payroll_user(...)` | may the user view / change the data of this employee (payroll shorthand) |
| `sghr_can_view_payroll_line($db, $user, $targetUserId, $status)` | list and card rule: a `draft` line is visible only to company-wide payroll viewers and to users who may edit the owner's payroll |
| `sghr_restrict_sql($db, $user, $domain, $action, $field)`, `sghr_payroll_restrict_sql(...)` | SQL fragment ` AND <field> IN (…)` to append to a list query; `''` when company-wide; ` AND 1 = 0` when nothing may be seen · `sghr_payroll_hide_draft_sql($db, $user, $ownerField, $statusField)`: the draft rule as SQL fragment |
| `sghr_allowed_userids($db, $user, $domain, $action = 'view')`, `sghr_payroll_allowed_userids(...)` | user ids inside the scope (`null` = no restriction, `array()` = nothing) |
| `sghr_get_subordinate_ids($db, $userId)` | subordinate user ids (both supervisor sources), max. 10 levels |
| `sghr_user_is_in_entity_scope($db, $userId)` | the user exists and is visible in the current entity — add it to every test on a request-supplied id |
| `sghr_has_selfservice_access($db, $user)` | section 5.5 (`employee_portal.php`) |
| `sghr_can_view_employee_documents($db, $user, $fkUser)` · `sghr_is_payroll_document($docType, $filePath, $docLabel)`, `sghr_is_legacy_payroll_document($number, $typeName, $fileNames = '')` | new vault rule (section 5.4) · is a vault record an archived payslip / IR8A |
| `sghr_can_access_legacy_payroll_document($db, $user, $targetUserId, $action = 'view')` · `sghr_legacy_payroll_document_hide_sql($db, $user)` · `sghr_legacy_data_dir($legacyModule, $entity = 0)` | legacy vault: payroll scope test on an archived payslip / IR8A (a record without employee only with the company-wide scope) · ` AND …` fragment hiding them from the legacy list · directory of the files of the old modules |
| `sghr_user_has_right($user, $perm)`, `sghr_user_has_any_right($user, $perms)` | right test with `'level->perm'` strings such as `'payroll->read'`; **no administrator bypass** — test `$user->admin` separately |
| `verifyToken($token)` · core `newToken()` | CSRF token check of the module (fails closed) · core token to put in a form |
| `sgpayroll_rebuild_ais_rows($db, $incomeYear, $ya, $user)` · `sgpayroll_send_payslip_email($db, $payLine, $empUser, $langs, $conf)` · `sgpayroll_working_days($year, $month, $customWorkDays = 0, $schedule = '')`, `sgpayroll_worked_days_in_month($year, $month, $emp)` | AIS rows of an income year · 1, 0 or -1 · working / worked days of the payroll page |

### 6.4 Examples

Calculation (inside Dolibarr, `$db` loaded):

```php
dol_include_once('sghr/class/payrollcalc.class.php');
dol_include_once('sghr/class/employee.class.php');

$cpf = SghrCalc::calculateCPF($db, 5200.0, 1000.0, 36, 'SC', '2026-11-30');    // OW, AW, age, citizenship, pay date
$sdl = SghrCalc::calculateSDL($db, 6200.0, '2026-11-30');                     // total wages, pay date -> float
$shg = SghrCalc::calculateSHG($db, 6200.0, 'Chinese', false, array(), '2026-11-30'); // -> $shg['cdac'], $shg['total'], ...

$emp = new SghrEmployee($db);
$emp->fetchByUser($userId);
$line = SghrCalc::computePayrollLine($db, $emp, array(
	'pay_date' => '2026-11-30', 'work_days' => 22, 'upl_days' => 0, 'allowances' => array(), 'ot_hours' => 0,
	'bonus' => 0, 'commission' => 0, 'ot_multiplier' => 1.5, 'al_days_encash' => 0, 'other_aw' => 0,
	'advance_recovery' => 0, 'other_deductions' => 0, 'claims_total' => 0, 'bik_value' => 0, 'ow_contrib_ytd' => 0,
));
// $line['gross_salary'], $line['net_pay'], $line['employee_cpf'], ...
```

`test/test_calc.php` shows how to call the calculation functions without a database (`calculateSDL()` and `calculateSHG()` accept `null` as handler; `calculateCPF()` needs a handler that answers `query()`, `num_rows()`, `fetch_array()` and `escape()`).

Page pattern (entry gate first, then scope filters, then CSRF and edit scope for writes):

```php
require_once DOL_DOCUMENT_ROOT.'/main.inc.php';
dol_include_once('sghr/lib/sghr.lib.php');
dol_include_once('sghr/class/payrollrecord.class.php');

if (!isModEnabled('sghr')) accessforbidden();
if (empty($user->id) || $user->socid > 0) accessforbidden();             // internal users only
if (sghr_get_scope($db, $user, 'payroll', 'view') === '') accessforbidden();

$sql .= sghr_payroll_restrict_sql($db, $user, 'view', 'pl.fk_user');       // list query on pl.fk_user
$sql .= sghr_payroll_hide_draft_sql($db, $user, 'pl.fk_user', 'pl.status');

$line = new SghrRecord($db);
if ($line->fetch($id) <= 0 || !sghr_user_is_in_entity_scope($db, $line->fk_user)) accessforbidden();
if (!sghr_can_view_payroll_line($db, $user, (int) $line->fk_user, $line->status)) accessforbidden();
if (in_array($action, array('approve', 'delete'), true)) {
	if (!verifyToken(GETPOST('token', 'aZ09'))) accessforbidden();
	if (!sghr_can_edit_user($db, $user, 'payroll', (int) $line->fk_user)) accessforbidden();
}
```

The form carries `<input type="hidden" name="token" value="<?php echo newToken(); ?>">`.

### 6.5 Conventions

- Entry gate as the first statements of every page; never rely on menu visibility.
- Every write: POST + `verifyToken()`; every output escaped (`dol_escape_htmltag()` / `dol_escape_js()`); every id cast to int.
- SQL: entity filter on every module table; lists are restricted with the SQL helpers, not by hiding rows after the fetch; no query inside a loop (batch loads, see `sghr_get_subordinate_ids()`, `sghr_user_is_in_entity_scope()`).
- `User::hasRight()` has no administrator bypass in this module: pages test `$user->admin` explicitly.
- A CLI bootstrap through `master.inc.php` was not executed on the machine where this README was written (the local `conf.php` points to another document root).

## 7. Data model

| Table | Content | Created by `sql/` | `entity` |
|---|---|---|---|
| `llx_sgpayroll_employee` | employee payroll profile | yes | yes |
| `llx_sgpayroll_employee_jobpos` | job-position history | yes | yes |
| `llx_sgpayroll_payroll` | monthly run `PAY-YYYY-MM`, totals, status | yes | yes |
| `llx_sgpayroll_payroll_line` | one line per employee and month | yes | yes |
| `llx_sgpayroll_claims` | expense claims handled by the module | yes | yes |
| `llx_sgpayroll_documents` | new vault: type, file, expiry date, reminder flags | yes | yes |
| `llx_sgpayroll_ais_review` | AIS rows per employee and year of assessment | yes | yes |
| `llx_sgpayroll_appendix8a`, `llx_sgpayroll_appendix8b` | IR8A appendices | yes | yes |
| `llx_sgpayroll_portal_requests` | profile change requests | yes | yes |
| `llx_sgpayroll_email_log` | payslip e-mail log | yes | yes |
| `llx_sgpayroll_cost_centre`, `llx_sgpayroll_schedule_preset` | cost centres, schedule presets | yes | yes |
| `llx_sgpayroll_cpfrates` | CPF rates by age, citizenship tier, wage band, effective date (seeded for 2024, 2025, 2026) | yes | **no** (shared reference data, by design) |
| `llx_sgpayroll_statutory_rates` | SDL and SHG rates by effective date (seeded for 2025–2027) | yes | **no** |
| `llx_sgpayroll_leave_accrual` | created by the scripts, used by no PHP file of the module | yes | **no** |
| `llx_ecv`, `llx_ecvexperiences`, `llx_ecvformations`, `llx_ecvcertificats`, `llx_ecvcompetances`, `llx_competances`, `llx_ecvlangues`, `llx_ecvqualifications`, `llx_ecvpermis` | CV library | **no** | not verified |
| `llx_docsemployes`, `llx_type_document` | legacy vault | **no** | not verified |
| `llx_JobPosition`, `llx_Candidate`, `llx_candidatures`, `llx_candid_events`, `llx_etapescandidature`, `llx_departements`, `llx_Source`, `llx_Tag`, `llx_RecruitmentDegree`, `llx_rect_majors`, `llx_rect_degrees`, `llx_levels_candid`, `llx_cv_recrutement` | recruitment | **no** | not verified |

The tables of the three absorbed modules are not created by this module: `sql/` contains only `llx_sgpayroll_*` scripts, the SQL files of `cv/`, `employeedocs/` and `recruitment/` are not loaded by the descriptor, and the old self-upgrade functions of their classes are retired. They exist only on a database where the old modules were installed before.

Core tables touched. By the SQL scripts: `llx_extrafields` and the columns `llx_expensereport_det.options_is_cpf_liable`, `llx_expensereport.options_sgp_notes` (two extrafields on expense reports, `llx_sgpayroll_upgrade_6a.sql`), `llx_c_hrm_public_holiday` (Singapore public holidays: fixed holidays with year 0 and Good Friday rule, variable dates for 2024–2026), `llx_c_chargesociales` (dictionary type `SGCPFLEVY`). At run time: `llx_user` and `llx_user_rib` (profile synchronisation), `llx_salary` (salary payment), `llx_chargesociales` (one monthly "CPF & Levies (SG Payroll)" record), `llx_bookkeeping` (`doc_type = 'sghr'`), `llx_holiday` and `llx_holiday_users` (leave requests and AL balance, through the core Holiday class).

Files: vault uploads and archived payslips in `documents/sghr/documents/<entity>/<user id>/` (per-entity, matching the `entity` column of each `llx_sgpayroll_documents` row); the per-entity payslip copy of `payslip_card.php` in `documents/sghr/<entity>/<user id>/Payslip_MM_YYYY.pdf`; files of the absorbed modules stay in their historical directories (`documents/docsemployes`, `documents/recrutement`, `documents/ecv`). The payslip PDF prints the NRIC/FIN of the payroll profile or, when the profile has none, the extrafield `national_id` of the core user.

## 8. Scheduled tasks, hooks and triggers

### 8.1 Scheduled job

| Job | What it does | Registration | Needs |
|---|---|---|---|
| "SGPayroll reminders" — `cron/reminder_cron.php`, `SghrReminderCron::run($parameters = array())` (returns 0, or the number of errors) | One run for **every** entity where the module is enabled. Recipients: the enabled users holding `leave->approve` (used as the HR manager list), fallback `MAIN_INFO_SOCIETE_MAIL`; nothing is sent when there is no recipient. E-mails: (1) vault documents expiring in 60, 30 and 7 days (flags `reminder_sent_60/30/7` on `llx_sgpayroll_documents`); (2) work-pass and passport expiry of active employees (sent state kept in the per-entity constant `SGHR_REMINDER_LOG`); (3) an AIS review reminder on 15 January and 1 February while draft AIS rows remain | registered by the descriptor with entity 0, daily, **disabled** — enable it in **Setup → Scheduled jobs**; daily is the suitable frequency | module enabled, e-mail configured, Dolibarr cron running |

`employeedocs/cronjob.php` is a leftover of the old module; it is not registered as a scheduled job.

### 8.2 Hooks

The descriptor subscribes the module to the hook contexts `usercard`, `employeedocsindex`, `employeedocscard`, `completetabs` and `main` (action classes: `core/modules/ActionsSGPayroll.class.php`, `employeedocs/class/actions_docsemployes.class.php`, `employeedocs/class/actions_gestionnotifs.class.php`). Module pages fire hook contexts that other modules can use: `sghrpaysliplist`, `sghrpayslipcard`, `sghrleavelist`, `sghrclaimslist`, `sghremployeelist`, `sghremployeecard`, `sghrdocumentslist`, `sghraisreview`, `sghrwhtreview`, `employeedocsindex`, `employeedocscard`, `typedocumentcard`.

### 8.3 Triggers

`SghrRecord::saveStatus()` fires `SGHR_PAYROLLLINE_APPROVED` and `SGHR_PAYROLLLINE_UNAPPROVED` (`core/triggers/interface_99_modSghr_AccountingHook.class.php`):

| On approval | Condition | Result |
|---|---|---|
| Journal entries | module `accounting` enabled and `SGHR_GL_SALARY` + `SGHR_GL_BANK` set; `SGHR_GL_SDL_PAYABLE` is optional (no SDL entry without it), `SGHR_GL_CPF_PAYABLE` must be set as soon as a CPF amount is booked | `llx_bookkeeping` rows with `doc_type = 'sghr'`, `doc_ref = PAY-YYYY-MM`, entry date = 28th of the pay month (today when that date is outside the active fiscal period). A failure is logged and shown as a warning, the approval goes through; already existing entries are skipped |
| Salary payment | module `salaries` enabled | unpaid `llx_salary` record, amount = net pay; an existing unpaid record of the same user and period is updated |
| CPF & levies | dictionary type `SGCPFLEVY` exists | one `llx_chargesociales` record per month and entity, updated with the totals of the approved lines; paid records are not touched |
| Payslip PDF | — | `Payslip_<Name>_<yyyy-mm>.pdf` written to `documents/sghr/documents/<entity>/<user id>/` and indexed in `llx_sgpayroll_documents` as `PAYSLIP` |

On un-approval only the CPF & levies record is refreshed.

## 9. Configuration

**SG Payroll → Setup** (`admin/setup.php`, administrators; values are Dolibarr constants of the current entity).

The top of the page lists "Required steps after activation": *Install/Upgrade tables* and *Register CPF ExtraFields* (both open the SQL Upgrade Runner of section 4.2; the activation has already run these scripts silently), and the optional link to the public-holiday dictionary (reference data below).

| Constant | Meaning |
|---|---|
| `SGHR_COMPANY_UEN` | company UEN, printed on the CPF, GIRO, IR21 and IR8A exports |
| `SGHR_CPF_ACCOUNT` | CPF bank account number (CPF export, IR21) |
| `SGHR_GLOBAL_WEEKLY_SCHEDULE` | default weekly schedule of new profiles, e.g. `Mon:1;Tue:1;Wed:1;Thu:1;Fri:1` |
| `SGHR_WORKING_HOURS_PER_DAY` | hours per day used to derive overtime hours from `llx_timesheet_per_month` (section 3); default 8 |
| `SGHR_FWL_SECTOR` | `services`, `construction`, `marine`, `process` or none (levy rate for foreign workers) |
| `SGHR_GL_SALARY`, `SGHR_GL_CPF_PAYABLE`, `SGHR_GL_SDL_PAYABLE`, `SGHR_GL_BANK` | general ledger accounts of the journal entries |
| `SGHR_DEFAULT_PAYMENT_DAY` | default pay date of new lines (saved automatically from the first computed payment date) |
| `SGHR_NAME_DISPLAY_ORDER` | `lastname_firstname` (default) or `firstname_lastname` in lists and PDFs |
| `SGHR_SEND_PAYSLIP_EMAIL` | 1 = e-mail the payslip when a line is approved and the payment date is reached |
| `SGHR_EMAIL_SUBJECT`, `SGHR_EMAIL_BODY` | e-mail templates. Subject placeholders: `{PERIOD}`, `{COMPANY}`, `{employee}` (default `[Payslip] {COMPANY} - {employee} - {PERIOD}`); body placeholders (HTML): `{NAME}`, `{PERIOD}`, `{NET_PAY}`, `{COMPANY}`; the attached PDF is `documents/sghr/<entity>/<user id>/Payslip_MM_YYYY.pdf` |

Other constants: `SGHR_REMINDER_LOG` (cron, per entity), `SGHR_SQL_UPGRADES_DONE` (SQL Upgrade Runner).

Reference data (Setup menu and **Setup → Dictionaries**): CPF rate table (`admin/cpfrates.php`, `docs/CPF_RATES_2024-2026.md`), statutory rates (`admin/setup_statutory_rates.php`), cost centres, schedule presets, Singapore public holidays (dictionary "Leave - Public holidays", country Singapore — used for working-day counts and public-holiday overtime). The built-in variable holiday dates cover 2024, 2025 and 2026; later years must be entered in the dictionary. Leave types (dictionary "Leave - Types of leave") are not created by the module: AL encashment deducts the balance of the active type coded `AL` (nothing is deducted without that type or without the `holiday` module). `docs/standardize_leave_types.sql.archive` is an archived script that inserts ten Singapore leave types (`AL`, `SL`, `HL`, `ML`, `PL`, `CCL`, `UPL`, `CL`, `MRL`, `OIL`); the module does not run it. Regulatory rules change: validate rates and exports against the current MOM / IRAS / CPF Board publications.

## 10. Testing and static verification

```
php htdocs/custom/sghr/test/test_calc.php              # calculation engine, no database needed
php htdocs/custom/sghr/test/test_accounting_keys.php   # journal entry key computation, no database
php -l <file>                                          # syntax check of a PHP file
```

Result of `php test/test_calc.php` on 2026-12-18 (PHP 8.1.34, CLI): exit code 0, **38 lines `[PASS]`, 0 lines `[FAIL]`**, last line `All tests completed.` Sections: SDL (5), SHG (10), unpaid leave (3), overtime (4), withholding tax (2), age calculation for CPF (5), SPR tier at month boundary (4), CPF rate lookup with a mock database (5).

`php test/test_accounting_keys.php` (same day, same PHP): exit code 0, 4 lines `[PASS]`, 3 lines `[FAIL]`. Sections 2–4 pass (new keys accepted, second employee of the month accepted, re-approval skipped as already existing); section 1 prints the 3 `[FAIL]` lines on purpose — it replays the old journal key, reports the 3 duplicate collisions on a single payslip and counts that as its own pass. The exit code is 0 in every case: read the printed lines.

Both scripts stop when they are not run from the command line.

## 11. Directory layout

```
custom/sghr/
├── core/modules/modSghr.class.php            descriptor (rights, menus, cron job, tabs, init())
├── core/modules/ActionsSGPayroll.class.php   hooks (user-card tab)
├── core/modules/sgpayroll/pdf/               payslip, IR8A, summary PDF models
├── core/triggers/interface_99_modSghr_AccountingHook.class.php
├── class/                                    SghrCalc, SghrRecord, SghrEmployee
├── lib/sghr.lib.php                          scope helpers, tokens, formatting, e-mail
├── admin/                                    setup, CPF rates, statutory rates, cost centres, schedule presets, SQL Upgrade Runner
├── cron/reminder_cron.php                    SghrReminderCron
├── sql/                                      llx_sgpayroll_*.sql (base tables + upgrade scripts)
├── export/                                   CPF, GIRO, IR8A, IR21 exports; PDF downloads
├── employeedocs/                             legacy vault (module docsemployes)
├── cv/                                       CV library (module ecv)
├── recruitment/                              recruitment (module recrutement)
├── docs/                                     PERMISSIONS_BY_ROLE.md, CPF_RATES_2024-2026.md, archived leave-types script
├── langs/                                    en_SG, en_US, zh_CN (sghr.lang); en_US for cv, employeedocs, recruitment
├── css/                                      sghr.css (the absorbed directories ship their own css / js, loaded by the descriptor)
├── test/                                     test_calc.php, test_accounting_keys.php
└── *.php                                     pages listed in section 5.1, reload_menus.php, index.php
```

## 12. Known limitations and security notes

- Tables of the absorbed modules (`llx_ecv*`, `llx_docsemployes`, recruitment tables) are not created by this module (section 7).
- `llx_sgpayroll_statutory_rates` and `llx_sgpayroll_leave_accrual` have no `entity` column (only `llx_sgpayroll_cpfrates` is commented as intentional shared data). `llx_sgpayroll_leave_accrual` is unused.
- Reference data shipped: CPF rates effective 2024–2026, SDL / SHG rates 2025–2027, public holidays 2024–2026. Nothing is generated for later dates.
- `calculateCPF()` returns zeros when no rate row matches: check `applicable` in the result.
- Company-wide approvers (`payroll->approve`, `claims->approve`, `leave->approve`) can approve their own records; `ais->review`, `ais->confirm` and the export rights are company-wide by nature and are not limited by the payroll scope.
- `employee->read` shows every profile of the entity and opens every vault; `docs->read` is company-wide in the legacy vault. Use `employee->self_write`, `payroll->read_own`, `leave->apply`, `claims->submit` for self-service users.
- The claims of `claims_list.php` (`llx_sgpayroll_claims`) and the core expense reports are two unrelated stores: a new payroll line pre-fills its claims total from the approved core expense reports only (section 3).
- Leave and expense claims opened through the core Dolibarr pages (`/holiday/…`, `/expensereport/…`) are governed by the core rights, not by the sghr scope.
- Disabling the module removes its registration (menus, tab, cron job, permission definitions of the entity); tables, files and setup values stay.
- The pages of `cv/`, `recruitment/` and `employeedocs/` were reviewed for their entry gate only (module enabled, internal user, administrator or the read right of `cv` / `rec` / `docs`; the write and delete gates of their action files check `write` / `delete`); the rest of their code was not reviewed for this README.

## 13. Documentation and licence

| Document | Content |
|---|---|
| `docs/PERMISSIONS_BY_ROLE.md` | page-by-page permission reference, role suggestions, trade-offs (Chinese) |
| `docs/CPF_RATES_2024-2026.md` | CPF rates shipped with the module |
| `THIRD-PARTY-NOTICE.md` | origin of the absorbed modules (GPL v3) — names the old module directories |

Licence: GPL v3 or later (source headers "Copyright (C) 2026 HBC Group"; descriptor "Copyright (C) 2024-2026 SgPayroll"). The module modifies no Dolibarr core file; the core tables it touches are listed in section 7.
