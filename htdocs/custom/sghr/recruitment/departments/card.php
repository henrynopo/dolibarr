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
dol_include_once('/sghr/recruitment/class/Department.class.php');
dol_include_once('/core/class/html.form.class.php');



$langs->load('recruitment@sghr');
$langs->load('sghr@sghr');

$modname = $langs->trans("Department");
// Initial Objects
$Department = new departements($db);
$poste       = new JobPosition($db);
$form        = new Form($db);
// Get parameters
$request_method = $_SERVER['REQUEST_METHOD'];
$action         = GETPOST('action', 'aZ09');
$page           = (int) GETPOST('page', 'int');
$id             = (int) GETPOST('id', 'int');

// Access gate before any record lookup (ids can not be probed without the right)
if (!isModEnabled('sghr') || (empty($user->id) || $user->socid > 0) || (!$user->admin && !$user->hasRight('sghr', 'rec', 'read'))) accessforbidden();
// Helpers of the recruitment library (recrutement_csrf_fail() below) must not rely on a transitive include
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');

if(!empty($id)){
    $object = new departements($db);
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

$action_export=GETPOST('action_export', 'aZ09');
$id_cv = (int) GETPOST('id_cv', 'int');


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
llxFooter();
$db->close();
    ?>


<script>
    
    $(document).ready(function(){
        $("#date").datepicker({
            dateFormat: "dd/mm/yy"
        });
        $("#date_d").datepicker({
            dateFormat: "dd/mm/yy"
        });
        $('#fk_user').select2();
        $('#add_composant').click(function(){
            $id=$('#composantes tr').length+1;
            $('#composantes').append('<tr> <td><select name="composantes_new['+$id+'][product]" class="select_product"></select></td> <td align="center"><input type="number" name="composantes_new['+$id+'][quantite]" class="quantite" value="" min="0"  autocomplete="off"/></td> <td align="center"><img src="<?php echo DOL_MAIN_URL_ROOT.'/theme/md/img/delete.png' ?>" class="delete_projet" onclick="delete_tr(this);"></td> </tr>');
            $('.select_product').select2();
            $('.select2').css('width','100%');
            $('.quantite').css('width','30%');
        });
        $('.select_product').select2();
        $('.select2').css('width','100%');
        // $('.quantite').css('width','30%');
        // Handlers calling recruitment/verifierdisponibilite.php were removed: that file does not exist and their
        // targets (#valider, #produire, .verification, #fk_entrepot) are rendered by no view of this page

         $('.delete_copie').click(function(e) {
            e.preventDefault();
            var filename = $(this).data("file");
            var file_deleted = $('#copie_deleted').val();
            if( file_deleted == '' )
                $('#copie_deleted').val(filename);            
            else
                $('#copie_deleted').val(file_deleted+','+filename);
            $(this).parent('li').remove();
        });

        $('.lightbox_trigger').click(function(e) {
            e.preventDefault();
            var image_href = $(this).attr("href");
            $('#lightbox #content').html('<img src="' + image_href + '" />');
            $('#lightbox').show();
        });

        $('#lightbox,#lightbox p').click(function() {
            $('#lightbox').hide();
        });
        
    });
    
    function delete_tr(tr){
        $(tr).parent().parent().remove();
        if($(tr).data('id')){
            $id=$(tr).data('id')
            $data=$('#composants_deleted').val();
            if ($data =='') {
                $('#composants_deleted').val($id);
            }else
                $('#composants_deleted').val($data+","+$id);
        }
    }
    function change_qt(x) {
        $('#qtt').val($(x).val());
    }
    function change_qt_rebut(x) {
        $('#qtt_rebut').val($(x).val());
    }
    function show_composante(x){
        // if($(x).val()=='Valider'){
        //     $('#listcomposante').show();
        // }
        // else{
        //     $('#listcomposante').hide();
        // }
    }
    
</script>
<?php

// llxFooter();

// if (is_object($db)) $db->close();
?>