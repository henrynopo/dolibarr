<?php 

// CSRF: every POST below is checked with verifyToken() (NOCSRFCHECK removed)

$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }

dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
dol_include_once('/sghr/recruitment/class/Tag.class.php');
dol_include_once('/core/class/html.form.class.php');



$langs->load('recruitment@sghr');

$modname = $langs->trans("etiquette");
// Initial Objects
$etiquette = new Tag($db);
$poste       = new JobPosition($db);
$form        = new Form($db);
// Get parameters
$request_method = $_SERVER['REQUEST_METHOD'];
$action         = GETPOST('action', 'aZ09');
$page           = (int) GETPOST('page', 'int');
$id             = (int) GETPOST('id', 'int');


// Access gate before any record lookup (ids can not be probed without the right)
if (!isModEnabled('sghr') || (empty($user->id) || $user->socid > 0) || (!$user->admin && !$user->hasRight('sghr', 'rec', 'read'))) accessforbidden();

if(!empty($id)){
    $object = new Tag($db);
    $object->fetch($id);
    if (!($object->rowid > 0))
    {
        $langs->load("errors");
        print($langs->trans('ErrorRecordNotFound'));
        exit;
    }
} 


$error  = false;

// Security hardening: write/delete actions need their own right and a valid CSRF token, never the READ right alone.
$sghr_write_action = strtolower((string) GETPOST('action', 'aZ09'));
if ($sghr_write_action === '' && isset($action) && is_string($action)) $sghr_write_action = strtolower(trim($action));
$sghr_is_post = (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST');
dol_include_once('/sghr/lib/sghr.lib.php');
if (in_array($sghr_write_action, array('add', 'edit', 'create', 'update'), true) && !$user->admin && !sghr_user_has_right($user, 'rec->write')) accessforbidden();
if (in_array($sghr_write_action, array('delete', 'confirm_delete', 'confirm_deconstruction', 'confirm_rebut'), true) && !$user->admin && !sghr_user_has_right($user, 'rec->delete')) accessforbidden();
if ($sghr_is_post && !verifyToken(GETPOST('token', 'aZ09'))) {
	recrutement_csrf_fail();
	$action = '';
	$sghr_write_action = ''; }

if(in_array($action, ["add","edit"])) {
    if (!$user->rights->sghr->rec->write) {
      accessforbidden();
    }
}
if($action == "delete") {
    if (!$user->rights->sghr->rec->delete) {
      accessforbidden();
    }

}

// ------------------------------------------------------------------------- Actions "Create/Update/Delete"
if ($action == 'create' && $request_method === 'POST') {
    require_once 'z-actions/create.php';
}

if ($action == 'update' && $request_method === 'POST') {
    require_once 'z-actions/edit.php';
}

// If delete of request
if ($action == 'confirm_delete' && $request_method === 'POST' && GETPOST('confirm', 'aZ09') == 'yes' ) {
    require_once 'z-actions/show.php';
}

if ($action == 'confirm_deconstruction' && $request_method === 'POST' && GETPOST('confirm', 'aZ09') == 'yes' ) {
    require_once 'z-actions/edit.php';
}

if ($action == 'confirm_rebut' && $request_method === 'POST' && GETPOST('confirm', 'aZ09') == 'yes' ) {
    require_once 'z-actions/edit.php';
}


$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);
print load_fiche_titre($modname);


    // die($action);
    // ------------------------------------------------------------------------- Views
    if($action == "add")
        require_once 'z-actions/create.php';

    if($action == "edit")
        require_once 'z-actions/edit.php';

    if( ($id && empty($action)) || $action == "delete" )
        require_once 'z-actions/show.php';

    ?>


<script>
    
    $(document).ready(function(){
        $("#date").datepicker({
            dateFormat: "dd/mm/yy"
        });
        $("#date_d").datepicker({
            dateFormat: "dd/mm/yy"
        });
    });
        
</script>
<?php

llxFooter();

if (is_object($db)) $db->close();
?>