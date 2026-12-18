<?php 

// Requests for a file of the card (picture shown inline, download) are read only: they do not renew
// the CSRF token, so they can not invalidate the token carried by the forms of the page showing them.
if (isset($_GET['download']) || isset($_GET['viewimage'])) define('NOTOKENRENEWAL', 1);

$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../main.inc.php")) $res=@include("../main.inc.php");       // For root directory
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }

require_once DOL_DOCUMENT_ROOT.'/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';
// require_once DOL_DOCUMENT_ROOT.'/type_document/class/type_document.class.php';


dol_include_once('/sghr/employeedocs/class/EmployeeDocs.class.php');
dol_include_once('/core/class/html.form.class.php');
dol_include_once('/sghr/employeedocs/class/type_document.class.php');
dol_include_once('/sghr/lib/sghr.lib.php');

$langs->load('employeedocs@sghr');
$langs->load('sghr@sghr');   // InvalidToken
$langs->load('errors');

$modname = $langs->trans("docsemployes");

// Initial Objects
$employeeDocs  = new EmployeeDocs($db);
$object  = new EmployeeDocs($db);
$form           = new Form($db);
$type_document  = new type_document($db);
$user22 = new User($db);

// Get parameters
$request_method = $_SERVER['REQUEST_METHOD'];
$action         = GETPOST('action', 'alpha');
$page           = GETPOST('page', 'int');
$id             = GETPOST('id', 'int');

// Entry gate: module enabled, authenticated internal user, sghr documents read right
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0) {
    accessforbidden();
}
$docs_read   = ($user->admin || $user->hasRight('sghr', 'docs', 'read'));
$docs_write  = ($user->admin || $user->hasRight('sghr', 'docs', 'write'));
$docs_delete = ($user->admin || $user->hasRight('sghr', 'docs', 'delete'));
if (!$docs_read) {
    accessforbidden();
}
// Right of each action: add/edit/upload need docs->write, every deletion needs docs->delete
if (in_array($action, array("add", "edit", "create", "update"), true) && !$docs_write) {
    accessforbidden();
}
if (in_array($action, array("delete", "deleteall", "confirm_delete", "confirm_delete_all"), true) && !$docs_delete) {
    accessforbidden();
}


if ($id > 0) {
    $result = $object->fetch($id);   // limited to the current entity
    if ($result <= 0)
    {
        $langs->load("errors");
        http_response_code(404);
        print($langs->trans('ErrorRecordNotFound'));
        exit;
    }
}

// A payslip / an IR8A filed by hand in this vault is payroll data (see employeedocs/index.php): opening
// the card and its files needs the payroll view scope over the employee of the record, changing or
// deleting it the payroll edit scope. The document rights alone never cover it.
if ($id > 0) {
    $cardTypeName = EmployeeDocs::fetchTypeName($object->fk_type_document);
    // The stored file names are not recorded in the base: they are read in the two directories of the record
    $cardFileNames = EmployeeDocs::storedFileNames($id, sghr_legacy_data_dir('docsemployes', (int) $conf->entity));
    if (sghr_is_legacy_payroll_document($object->number, $cardTypeName, implode(',', $cardFileNames))) {
        $cardChangesRecord = in_array($action, array('add', 'edit', 'create', 'update', 'delete', 'deleteall', 'confirm_delete', 'confirm_delete_all'), true);
        $cardPayrollAllowed = sghr_can_access_legacy_payroll_document($db, $user, (int) $object->fk_user, $cardChangesRecord ? 'edit' : 'view');
        if (!$cardPayrollAllowed) accessforbidden();
    }
}

// Picture shown inline or file downloaded from the card: read only, limited to the directory of this record
if ($id > 0 && (GETPOSTISSET('download') || GETPOSTISSET('viewimage'))) {
    $filesubdir = (GETPOST('type', 'alpha') === 'pictures') ? 'pictures' : 'files';
    $filename = GETPOSTISSET('viewimage') ? GETPOST('viewimage', 'alpha') : GETPOST('download', 'alpha');
    $served = EmployeeDocs::outputStoredFile($id, sghr_legacy_data_dir('docsemployes', (int) $conf->entity), $filesubdir, $filename, GETPOSTISSET('viewimage'));
    if (!$served) {
        http_response_code(404);
        print $langs->trans('ErrorRecordNotFound');
    }
    exit;
} 


// Every state change is a POST carrying a valid CSRF token: anything else is ignored (message shown on the card)
if (in_array($action, array('create', 'update', 'deleteall', 'confirm_delete', 'confirm_delete_all'), true) && $request_method === 'POST') {
    if (!verifyToken(GETPOST('token', 'aZ09'))) {
        setEventMessages($langs->trans('InvalidToken'), null, 'errors');
        // back to the page the form came from, so the message is shown with the form (an empty action shows the card)
        $action = (($action == 'create' || $id <= 0) ? 'add' : (($action == 'update') ? 'edit' : ''));
    }
}

include_once(DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php');
$hookmanager=new HookManager($db);
$hookmanager->initHooks(array('employeedocscard'));

$parameters=array();
$reshook=$hookmanager->executeHooks('doActions',$parameters,$object,$action); // See description below

if ($reshook < 0) setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');




// Record of the card for the action handlers and views (already limited to the current entity), null if unknown
$item = null;
if ($id > 0) {
    $employeeDocs->fetchAll('rowid', 'rowid', 0, 0, ' AND rowid = '.(int) $id);
    if (is_array($employeeDocs->rows) && count($employeeDocs->rows)) $item = $employeeDocs->rows[0];
}

// ------------------------------------------------------------------------- Actions "Create/Update/Delete"
if ($action == 'create' && $request_method === 'POST') {
    require_once 'z-actions/create.php';
}

if ($action == 'update' && $request_method === 'POST') {
    require_once 'z-actions/edit.php';
}

// If delete of request
if ($action == 'confirm_delete' && $request_method === 'POST' && GETPOST('confirm') == 'yes' ) {
    require_once 'z-actions/show.php';
}

// If delete of request
if ($action == 'confirm_delete_all' && $request_method === 'POST' && GETPOST('confirm') == 'yes' ) {
    require_once 'z-actions/show.php';
}

// Answer "No" to a deletion confirmation: back to the card
if (in_array($action, array('confirm_delete', 'confirm_delete_all'), true) && $request_method === 'POST' && GETPOST('confirm', 'alpha') !== 'yes') {
    header('Location: ./card.php?id='.(int) $id.'&page='.(int) $page);
    exit;
}

/* ------------------------ View ------------------------------ */

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);




print load_fiche_titre($modname);

?>

<style type="text/css">

</style>

<?php

// Call JS.php
// require_once 'script/js.php';

// ------------------------------------------------------------------------- Views


// $hookmanager->initHooks(array('employeedocscard','globalcard'));
// $parameters=array();
// $reshook=$hookmanager->executeHooks('doActions',$parameters,$object,$action);    // Note that $action and $object may have been modified by some hooks
// if ($reshook < 0) setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
// if (empty($reshook)){



    if($action == "add")
        require_once 'z-actions/create.php';

    if($action == "edit")
        require_once 'z-actions/edit.php';

    if($action == "deleteall")
        require_once 'z-actions/edit.php';

    if( ($id && empty($action)) || $action == "delete" )
        require_once 'z-actions/show.php';


?>
<script>
    $(function(){
        $('select#fk_user').select2();

        $('.card_docsemploys .remove_file').click(function() {
            console.log('remove_file');
            var filename = $(this).data("file");
            var file_deleted = $('#file_deleted').val();
            if( file_deleted == '' )
                $('#file_deleted').val(filename);            
            else
                $('#file_deleted').val(file_deleted+','+filename);
            $(this).parent().hide();
        });

        $('.card_docsemploys .remove_picture').click(function() {
            console.log('ghklm');
            var filename = $(this).parent().data("file");
            var photo_deleted = $('#photo_deleted').val();
            if( photo_deleted == '' )
                $('#photo_deleted').val(filename);            
            else
                $('#photo_deleted').val(photo_deleted+','+filename);
            $(this).parent().parents('li').hide();
        });

        $('.bt_valid').click(function(){
            $('.inpt_valid').trigger('click');
        });

        $('#fk_user').change(function(){
            var id = $(this).val();
            $.ajax({
                data:{'id_user':id},
                url:<?php echo json_encode(dol_buildpath('/sghr/employeedocs/get_info.php', 2), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                type:'GET',
                success:function($data){
                    $('.destinataire').find('input').val($data);
                }
            })
        });

    });
</script>
<?php
llxFooter();

if (is_object($db)) $db->close();
?>