<?php
/* Copyright (C) 2026 HBC Group - Singapore Payroll Module
 * License: GPL v3+
 */
/** \file documents_list.php — Employee document vault with expiry reminders */

$res = 0;
if (!$res && file_exists("../main.inc.php"))      { $res = @include '../main.inc.php'; }
if (!$res && file_exists("../../main.inc.php"))    { $res = @include '../../main.inc.php'; }
if (!$res && file_exists("../../../main.inc.php")) { $res = @include '../../../main.inc.php'; }
if (!$res) die('Cannot load main.inc.php');

dol_include_once('sghr/lib/sghr.lib.php');
if (!isModEnabled("sghr")) accessforbidden();
$langs->loadLangs(array('sghr@sghr'));
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

if (empty($user->id) || $user->socid > 0) accessforbidden(); // external users never reach the vault

// ── Gate ─────────────────────────────────────────────────────────────────────
// Document vault: HR / document rights cover every employee; a self-service user only reaches
// their OWN vault, and only with a self-service right (sghr_can_view_employee_documents).
// Self-service is never implicit: a logged-in user holding no sghr right gets 403.
$fkUser = GETPOST('fk_user', 'int');
if ($fkUser <= 0) $fkUser = (int) $user->id; // no target given: own vault (still gated below)
$action = GETPOST('action', 'aZ');
if (!sghr_can_view_employee_documents($db, $user, $fkUser)) accessforbidden();

// The target employee must exist. Whatever the right (admins included), it must be a user of
// the current entity (same rule as every user read of the module: current entity or shared
// entity 0): the vault of another entity is never reachable by id.
$empUser = new User($db);
if (!sghr_user_is_in_entity_scope($db, $fkUser) || $empUser->fetch($fkUser) <= 0) accessforbidden();

// Write rights on the vault are separate from the view right (nobody writes through self-service):
// upload = employee->write or docs->write; delete = employee->write or docs->delete.
$canUpload = !empty($user->admin) || $user->hasRight('sghr', 'employee', 'write') || $user->hasRight('sghr', 'docs', 'write');
$canDelete = !empty($user->admin) || $user->hasRight('sghr', 'employee', 'write') || $user->hasRight('sghr', 'docs', 'delete');

// Archived payslips and IR8A are payroll data, even when they sit in the document vault: they
// follow the payroll scope over THIS employee (payroll read / read_team / read_own to read,
// payroll approve / approve_team to delete), never the HR / document rights alone.
$canViewPayrollDocs = sghr_can_view_payroll_user($db, $user, $fkUser);
$canEditPayrollDocs = sghr_can_edit_payroll_user($db, $user, $fkUser);

// CSRF: upload / delete are state-changing and must carry a valid session token. They also
// require their own right: a self-service viewer can never write, whatever token is sent.
if (in_array($action, array('upload', 'delete'), true)) {
	if (!verifyToken(GETPOST('token', 'aZ09'))) {
		setEventMessages($langs->trans('InvalidToken'), null, 'errors');
		$action = '';
	} elseif ($action === 'upload' ? !$canUpload : !$canDelete) {
		setEventMessages($langs->trans('NotEnoughPermissions'), null, 'errors');
		$action = '';
	}
}

// Hooks
$hookmanager->initHooks(array('sghrdocumentslist'));

$docTypes = array('NRIC'=>'NRIC / FIN','PASSPORT'=>'Passport','WORKPASS'=>'Work Pass',
                  'CONTRACT'=>'Employment Contract','QUALIFICATION'=>'Qualification',
                  'INSURANCE'=>'Insurance','REVIEW'=>'Performance Review',
                  'PAYSLIP'=>'Payslip','IR8A'=>'IR8A','OTHER'=>'Other');

// ── UPLOAD ───────────────────────────────────────────────────────────────────
if ($action === 'upload' && $canUpload) {
	$db->begin();
	$docType   = GETPOST('doc_type',  'aZ09'); // 'aZ' would reject the digits of IR8A
	// Unknown type falls into the neutral bucket. The payroll types are reserved to whoever may
	// CHANGE the payroll documents of this employee (payroll approve / approve_team), like the
	// filing of a payslip / an IR8A in the legacy vault (employeedocs/): a document right alone
	// never files payroll data, and a viewer who may not change it never sees the type offered.
	if (!isset($docTypes[$docType]) || (!$canEditPayrollDocs && ($docType === 'PAYSLIP' || $docType === 'IR8A'))) $docType = 'OTHER';
	$docLabel  = GETPOST('doc_label', 'alphanohtml');
	// Dates must be real calendar dates (YYYY-MM-DD): anything else is stored as "not set"
	$issueDate  = sghr_documents_post_date(GETPOST('issue_date',  'alpha'));
	$expiryDate = sghr_documents_post_date(GETPOST('expiry_date', 'alpha'));
	$notes     = GETPOST('notes',     'restricthtml');

	// Handle file upload
	$uploadPath = '';
	if (!empty($_FILES['doc_file']['name'])) {
		$allowedExt = array('pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx');
		// No control character either: the name is echoed back into the download headers
		$safeName   = preg_replace('/[\x00-\x1F\x7F]/', '', trim(dol_sanitizeFileName($_FILES['doc_file']['name'])));
		// The name must be "something.extension": a bare "pdf" must not pass the extension allow-list
		$fileExt    = (preg_match('/^.+\.([a-z0-9]+)$/i', $safeName, $extMatch)) ? strtolower($extMatch[1]) : '';
		if (!in_array($fileExt, $allowedExt, true)) {
			$db->rollback();
			setEventMessages($langs->trans('SgpayrollFileExtensionNotAllowed', implode(', ', $allowedExt)), null, 'errors');
			header('Location: documents_list.php?fk_user='.(int)$fkUser); exit;
		}
		if ((int)$_FILES['doc_file']['size'] > 10 * 1024 * 1024) {
			$db->rollback();
			setEventMessages($langs->trans('SgpayrollFileTooLarge'), null, 'errors');
			header('Location: documents_list.php?fk_user='.(int)$fkUser); exit;
		}
		// Per-entity vault layout: a file uploaded while entity 2 is active is stored under
		// sghr/documents/<entity>/<userId>/ and its row keeps entity = current entity, so a query
		// bounded by entity can never serve or delete another entity's file even on a shared user id.
		$uploadDir = DOL_DATA_ROOT.'/sghr/documents/'.(int)$conf->entity.'/'.(int)$fkUser.'/';
		if (!is_dir($uploadDir)) {
			dol_mkdir($uploadDir, 0777, true);
		}
		// Never overwrite an existing file of the vault (e.g. an archived payslip PDF): a same-name
		// upload gets a unique time stamp prefix, so the stored file is always a file of THIS record.
		if (file_exists($uploadDir.$safeName)) {
			$baseName = $safeName;
			$safeName = date('YmdHis').'_'.$baseName;
			for ($n = 2; file_exists($uploadDir.$safeName); $n++) $safeName = date('YmdHis').'_'.$n.'_'.$baseName;
		}
		$destPath   = $uploadDir.$safeName;
		if (move_uploaded_file($_FILES['doc_file']['tmp_name'], $destPath)) {
			// Stored path mirrors the per-entity layout so a later download resolves the same file
			$uploadPath = 'sghr/documents/'.(int)$conf->entity.'/'.(int)$fkUser.'/'.$safeName;
		} else {
			// The record is still saved, without a file: warn instead of reporting a silent success
			setEventMessages($langs->trans('NoFile'), null, 'warnings');
		}
	}

	// The record always belongs to $fkUser (inside the viewer's scope, see gate) and to the current entity
	$sql = "INSERT INTO ".MAIN_DB_PREFIX."sgpayroll_documents"
	     . " (fk_user, doc_type, doc_label, file_path, issue_date, expiry_date, notes, entity, date_creation, fk_user_creat)"
	     . " VALUES (".(int)$fkUser.",'".$db->escape($docType)."','".$db->escape($docLabel)."',"
	     . "'".$db->escape($uploadPath)."',"
	     . ($issueDate  ? "'".$db->escape($issueDate)."'" : 'NULL')  .','
	     . ($expiryDate ? "'".$db->escape($expiryDate)."'" : 'NULL') .",'"
	     . $db->escape($notes)."',".(int)$conf->entity.",'".$db->idate(dol_now())."',".(int)$user->id.")";
	if ($db->query($sql)) {
		$db->commit();
		dol_syslog('sgpayroll documents_list: uploaded doc for user='.$fkUser, LOG_INFO);
		setEventMessages($langs->trans('DocumentSaved'), null, 'mesgs');
	} else {
		$db->rollback();
		dol_syslog('sgpayroll documents_list: upload error '.$db->lasterror(), LOG_ERR);
		// The file received a moment ago belongs to this failed record only: remove it again
		if ($uploadPath !== '' && !empty($destPath) && is_file($destPath)) dol_delete_file($destPath, 1, 1, 1, null, false, 0);
		setEventMessages($langs->trans('Error'), null, 'errors'); // SQL text stays in the log only
	}
	header('Location: documents_list.php?fk_user='.(int)$fkUser); exit;
}

if ($action === 'delete' && $canDelete) {
	$rid = GETPOST('rowid','int');
	// Ownership is part of the lookup itself: the row must belong to $fkUser (already inside the
	// viewer's scope, see gate) AND to the current entity.
	$row = null;
	$sql = "SELECT doc_type, doc_label, file_path FROM ".MAIN_DB_PREFIX."sgpayroll_documents";
	$sql .= " WHERE rowid=".(int)$rid." AND fk_user=".(int)$fkUser." AND entity=".(int)$conf->entity;
	$resql = $db->query($sql);
	if ($resql && ($obj = $db->fetch_object($resql))) $row = $obj;
	if ($resql) $db->free($resql);

	if ($row === null) {
		// already gone (or never here): nothing to do, the row is not disclosed either way
	} elseif (!$canEditPayrollDocs && sghr_is_payroll_document($row->doc_type, $row->file_path, $row->doc_label)) {
		// An archived payslip / IR8A is a payroll record: a document right alone never deletes it
		setEventMessages($langs->trans('NotEnoughPermissions'), null, 'errors');
	} else {
		$deleted = $db->query("DELETE FROM ".MAIN_DB_PREFIX."sgpayroll_documents WHERE rowid=".(int)$rid." AND fk_user=".(int)$fkUser." AND entity=".(int)$conf->entity);
		dol_syslog('sgpayroll documents_list: '.($deleted ? 'deleted' : 'delete FAILED').' doc rowid='.(int)$rid.' fk_user='.(int)$fkUser.' by user='.(int)$user->id, $deleted ? LOG_INFO : LOG_ERR);
	}
	header('Location: documents_list.php?fk_user='.(int)$fkUser); exit;
}

// ── DOWNLOAD ──────────────────────────────────────────────────────────────────
// Serves one vault file. The record is fetched by rowid AND fk_user AND entity (nothing is ever
// served by name alone), and the path must resolve inside the module vault (sghr_documents_vault_file).
if ($action === 'download') {
	$rid   = GETPOST('rowid', 'int');
	$sql   = "SELECT file_path, doc_type, doc_label FROM ".MAIN_DB_PREFIX."sgpayroll_documents";
	$sql  .= " WHERE rowid=".(int)$rid." AND fk_user=".(int)$fkUser." AND entity=".(int)$conf->entity;
	$resql = $db->query($sql);
	$row = ($resql && ($obj = $db->fetch_object($resql))) ? $obj : null;
	if ($resql) $db->free($resql);
	$storedPath = ($row === null) ? '' : $row->file_path;

	// Same rule as the list: an archived payslip / IR8A needs the payroll scope over this employee
	if ($row !== null && !$canViewPayrollDocs && sghr_is_payroll_document($row->doc_type, $row->file_path, $row->doc_label)) {
		setEventMessages($langs->trans('NotEnoughPermissions'), null, 'errors');
		header('Location: documents_list.php?fk_user='.(int)$fkUser); exit;
	}

	$document = sghr_documents_vault_file($storedPath);
	if ($document === '') {
		setEventMessages($langs->trans('NoFile'), null, 'errors');
		header('Location: documents_list.php?fk_user='.(int)$fkUser); exit;
	}

	$fileName = preg_replace('/[\x00-\x1F\x7F]/', '', dol_sanitizeFileName(basename(str_replace('\\', '/', $document))));
	$fileType = dol_mimetype($document);
	dol_syslog('sgpayroll documents_list: download rowid='.(int)$rid.' fk_user='.(int)$fkUser.' by user='.(int)$user->id, LOG_INFO); // ids only, never the file name
	// Forced download: user-uploaded content is never rendered inline by the browser
	top_httphead($fileType);
	header('Content-Description: File Transfer');
	header('Content-Disposition: attachment; filename="'.$fileName.'"');
	header('X-Content-Type-Options: nosniff');
	// The vault holds personal documents (NRIC, passport, payslips): nothing may be kept in a shared cache
	header('Cache-Control: private, no-store, max-age=0');
	header('Content-Length: '.dol_filesize($document));
	$db->close();
	if (function_exists('readfileLowMemory')) {
		readfileLowMemory(dol_osencode($document));
	} else {
		readfile(dol_osencode($document));
	}
	exit;
}

// ── FETCH ─────────────────────────────────────────────────────────────────────
// Without the payroll scope over this employee, the payroll documents are removed by the query
// AND checked again on every fetched row (sghr_is_payroll_document): they are payroll data.
$sql  = "SELECT * FROM ".MAIN_DB_PREFIX."sgpayroll_documents WHERE fk_user=".(int)$fkUser." AND entity=".(int)$conf->entity;
if (!$canViewPayrollDocs) $sql .= sghr_payroll_document_sql_exclude();
$sql .= " ORDER BY doc_type, issue_date DESC";
$res  = $db->query($sql); $rows = array();
while ($res && ($obj = $db->fetch_object($res))) {
	if (!$canViewPayrollDocs && sghr_is_payroll_document($obj->doc_type, $obj->file_path, $obj->doc_label)) continue;
	$rows[] = $obj;
}
if ($res) $db->free($res);

// ── PAGE ─────────────────────────────────────────────────────────────────────
llxHeader('', $langs->trans('Documents'), '');

$employeeName = dol_escape_htmltag($empUser->getFullName($langs));
if ($fkUser > 0) {
	print load_fiche_titre($langs->trans('EmployeeProfile').' — '.$employeeName, '', 'title_hrm');

	$head = sghr_employee_prepare_head($fkUser);
	print dol_get_fiche_head($head, 'docs', '', 0, '');
}

print load_fiche_titre($langs->trans('Documents').' — '.$employeeName, '', 'sghr@sghr');

// Upload form
if ($canUpload) {
	print '<form method="POST" action="documents_list.php" enctype="multipart/form-data">';
	print '<input type="hidden" name="action" value="upload">';
	print '<input type="hidden" name="fk_user" value="'.(int)$fkUser.'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<table class="noborder" style="width:auto"><tr class="liste_titre"><td colspan="7">'.$langs->trans('UploadDocument').'</td></tr><tr>';
	print '<td><select name="doc_type" class="flat">';
	foreach ($docTypes as $v=>$l) {
		// The payroll types are only offered to whoever may change the payroll documents of this employee
		if (($v === 'PAYSLIP' || $v === 'IR8A') && !$canEditPayrollDocs) continue;
		print '<option value="'.$v.'">'.$l.'</option>';
	}
	print '</select></td>';
	print '<td><input type="text" name="doc_label" placeholder="'.$langs->trans('DocLabel').'" class="flat" style="width:180px"></td>';
	print '<td>'.$langs->trans('IssueDate').': <input type="date" name="issue_date" class="flat"></td>';
	print '<td>'.$langs->trans('ExpiryDate').': <input type="date" name="expiry_date" class="flat"></td>';
	print '<td><input type="file" name="doc_file" class="flat"></td>';
	print '<td><input type="text" name="notes" placeholder="'.$langs->trans('Notes').'" class="flat" style="width:150px"></td>';
	print '<td><input type="submit" value="'.$langs->trans('Upload').'" class="button"></td>';
	print '</tr></table></form><br>';
}

// Documents table
print '<div class="div-table-responsive"><table class="tagtable liste">';
print '<tr class="liste_titre">';
foreach (array('DocType','DocLabel','IssueDate','ExpiryDate','File','Notes','') as $h) print '<td>'.$langs->trans($h?:'&nbsp;').'</td>';
print '</tr>';

$today = dol_now();
foreach ($rows as $r) {
	// Expiry warning colour
	$rowStyle = '';
	if ($r->expiry_date) {
		$exp   = $db->jdate($r->expiry_date);
		$diffD = (int)(($exp - $today) / 86400);
		if ($diffD <= 30)       $rowStyle = 'style="background:#fff0f0"'; // red
		elseif ($diffD <= 60)   $rowStyle = 'style="background:#fffbe6"'; // yellow
	}
	print '<tr class="oddeven" '.$rowStyle.'>';
	print '<td><b>'.dol_escape_htmltag($docTypes[$r->doc_type] ?? $r->doc_type).'</b></td>';
	print '<td>'.dol_escape_htmltag($r->doc_label).'</td>';
	print '<td>'.dol_print_date($db->jdate($r->issue_date), 'day').'</td>';
	print '<td>';
	echo dol_print_date($db->jdate($r->expiry_date), 'day');
	if ($r->expiry_date && (int)(($today - $db->jdate($r->expiry_date)) / 86400) >= 0) echo ' '.img_picto('Expired!','warning');
	print '</td>';
	// The file is served by this page (action=download), after an ownership check on the record:
	// core document.php cannot serve it (the module declares no modulepart).
	$documentFile = sghr_documents_vault_file($r->file_path ?? '');
	if ($documentFile !== '') {
		print '<td><a href="documents_list.php?action=download&rowid='.(int)$r->rowid.'&fk_user='.(int)$fkUser.'">'.img_picto('', 'pdf').' '.$langs->trans('Download').'</a></td>';
	} else {
		print '<td class="opacitymedium">'.$langs->trans('NoFile').'</td>';
	}
	print '<td>'.dol_escape_htmltag($r->notes ?? '').'</td>';
	print '<td>';
	// An archived payslip / IR8A is deleted with the payroll edit scope only (see action=delete)
	if ($canDelete && ($canEditPayrollDocs || !sghr_is_payroll_document($r->doc_type, $r->file_path ?? '', $r->doc_label ?? ''))) {
		print '<form method="POST" action="documents_list.php" style="display:inline">';
		print '<input type="hidden" name="action" value="delete"><input type="hidden" name="rowid" value="'.(int)$r->rowid.'">';
		print '<input type="hidden" name="fk_user" value="'.(int)$fkUser.'"><input type="hidden" name="token" value="'.newToken().'">';
		print '<button type="submit" class="button buttongen smallpaddingimp" onclick="return confirm(\''.dol_escape_js($langs->transnoentitiesnoconv('Delete')).'?\')">'.img_picto('','delete').'</button>';
		print '</form>';
	}
	print '</td></tr>';
}
if (empty($rows)) print '<tr><td colspan="7" class="opacitymedium center">'.$langs->trans('NoDocumentFound').'</td></tr>';
print '</table></div>';
if ($fkUser > 0) {
	print dol_get_fiche_end();
}

llxFooter(); $db->close();

/**
 * Validate a posted date: only a real calendar day written YYYY-MM-DD is returned (as posted),
 * anything else (missing, other format, 2026-02-31, ...) gives null = "not set".
 *
 * @param  string      $value Raw posted value
 * @return string|null Valid YYYY-MM-DD date, or null
 */
function sghr_documents_post_date($value)
{
	if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $value, $m)) return null;
	return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? ($m[1].'-'.$m[2].'-'.$m[3]) : null;
}

/**
 * Resolve a vault record's file_path into a real file of the module vault.
 * Only relative paths stored as "sghr/..." (relative to DOL_DATA_ROOT) are accepted. Anything
 * empty, absolute, traversing, or resolving outside DOL_DATA_ROOT/sghr returns '' so that
 * nothing outside the vault can ever be listed or served.
 *
 * @param  string $filePath Value of llx_sgpayroll_documents.file_path
 * @return string           Real path of an existing regular file inside the vault, or ''
 */
function sghr_documents_vault_file($filePath)
{
	$filePath = trim((string) $filePath);
	if ($filePath === '' || strpos($filePath, "\0") !== false) return '';
	// Relative "sghr/..." only: no drive letter, no leading slash, no backslash, no ".." segment
	if (strpos($filePath, 'sghr/') !== 0) return '';
	if (preg_match('/^[a-zA-Z]:|^[\/\\\\]|\\\\|(^|\/)\.\.(\/|$)/', $filePath)) return '';

	clearstatcache();
	$realRoot = realpath(rtrim(DOL_DATA_ROOT, '/\\').'/sghr');
	$realPath = realpath(DOL_DATA_ROOT.'/'.$filePath);
	if ($realRoot === false || $realPath === false || !is_file($realPath)) return '';

	// The resolved path must sit inside the vault root (case-insensitive check on Windows)
	$realRoot = rtrim($realRoot, '/\\').DIRECTORY_SEPARATOR;
	$inside = (DIRECTORY_SEPARATOR === '\\') ? (stripos($realPath, $realRoot) === 0) : (strpos($realPath, $realRoot) === 0);

	return $inside ? $realPath : '';
}
?>
