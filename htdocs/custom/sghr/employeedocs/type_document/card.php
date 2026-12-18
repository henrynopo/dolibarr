<?php 

$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }

dol_include_once('/sghr/employeedocs/class/type_document.class.php');
dol_include_once('/core/class/html.form.class.php');
dol_include_once('/sghr/lib/sghr.lib.php');

$langs->load('employeedocs@sghr');
$langs->load('sghr@sghr');   // InvalidToken
$langs->load('errors');

$modname = $langs->trans("type_document");

// Initial Objects
$type_document  = new type_document($db);
$form           = new Form($db);

// Get parameters
$request_method = $_SERVER['REQUEST_METHOD'];
$action         = GETPOST('action', 'alpha');
$page           = GETPOST('page', 'int');
$id             = GETPOST('id', 'int');


// Entry gate: module enabled, authenticated internal user, sghr documents read right
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0) {
    accessforbidden();
}
$docs_write  = ($user->admin || $user->hasRight('sghr', 'docs', 'write'));
$docs_delete = ($user->admin || $user->hasRight('sghr', 'docs', 'delete'));
if (!($user->admin || $user->hasRight('sghr', 'docs', 'read'))) {
    accessforbidden();
}
// Right of each action: add/edit need docs->write, every deletion needs docs->delete
if (in_array($action, array("add", "edit", "create", "update"), true) && !$docs_write) {
    accessforbidden();
}
if (in_array($action, array("delete", "confirm_delete"), true) && !$docs_delete) {
    accessforbidden();
}

// Type shown by the card (fetch() limits to the current entity)
if ($id > 0) {
    $result = $type_document->fetch($id);
    if ($result <= 0)
    {
        http_response_code(404);
        print($langs->trans('ErrorRecordNotFound'));
        exit;
    }
}

// Every state change is a POST carrying a valid CSRF token: anything else is ignored (message shown by the form)
if (in_array($action, array('create', 'update', 'confirm_delete'), true) && $request_method === 'POST') {
    if (!verifyToken(GETPOST('token', 'aZ09'))) {
        setEventMessages($langs->trans('InvalidToken'), null, 'errors');
        $action = ($id > 0 ? '' : 'add');
    }
}

include_once(DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php');
$hookmanager=new HookManager($db);
$hookmanager->initHooks(array('typedocumentcard'));

$parameters=array();
$reshook=$hookmanager->executeHooks('doActions',$parameters,$type_document,$action); // See description below

if ($reshook < 0) setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');

// ------------------------------------------------------------------------- Actions "Create/Update/Delete"
if ($action == 'create' && $request_method === 'POST') {
    require_once 'z-actions/create.php';
}

if ($action == 'update' && $request_method === 'POST') {
    require_once 'z-actions/edit.php';
}

// If delete of request
if ($action == 'confirm_delete' && $request_method === 'POST' && GETPOST('confirm', 'alpha') == 'yes' ) {
    require_once 'z-actions/show.php';
}

// Answer "No" to a deletion confirmation: back to the card
if ($action == 'confirm_delete' && $request_method === 'POST' && GETPOST('confirm', 'alpha') !== 'yes') {
    header('Location: ./card.php?id='.(int) $id.'&page='.(int) $page);
    exit;
}

/* ------------------------ View ------------------------------ */

llxHeader(array(), $modname, '', '', 0, 0, array(), array());

print load_fiche_titre($modname);

// ------------------------------------------------------------------------- Views
if($action == "add")
    require_once 'z-actions/create.php';

if($action == "edit")
    require_once 'z-actions/edit.php';

if( ($id && empty($action)) || $action == "delete" )
    require_once 'z-actions/show.php';

llxFooter();

if (is_object($db)) $db->close();
?>