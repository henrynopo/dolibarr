<?php 


$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }

require_once DOL_DOCUMENT_ROOT.'/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';

dol_include_once('/sghr/recruitment/class/RecruitCv.class.php');
dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
dol_include_once('/sghr/recruitment/class/Candidate.class.php');
dol_include_once('/core/class/html.form.class.php');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');



$langs->load('recruitment@sghr');

$modname = $langs->trans("cv");
// Initial Objects
$candidature  = new Candidate($db);
$JobPosition  = new JobPosition($db);
$cv = new cv_recrutement($db);
$form        = new Form($db);

// Get parameters
$request_method = $_SERVER['REQUEST_METHOD'];
$action         = GETPOST('action', 'aZ09');
// Entry gate: module enabled, internal user, recruitment read right
if (!isModEnabled('sghr') || (empty($user->id) || $user->socid > 0) || (!$user->admin && !$user->hasRight('sghr', 'rec', 'read'))) accessforbidden();
$page           = (int) GETPOST('page', 'int');
$id             = (int) GETPOST('id', 'int');


if(!empty($id)){
    $object = new cv_recrutement($db);
    $object->fetch($id);
    if (!($object->rowid > 0))
    {
        $langs->load("errors");
        print($langs->trans('ErrorRecordNotFound'));
        exit;
    }
} 
$error  = false;
if (!$user->rights->sghr->rec->read) {
    accessforbidden();
}

// Security hardening: write/delete actions need their own right and a valid CSRF token, never the READ right alone.
$sghr_write_action = strtolower((string) GETPOST('action', 'aZ09'));
if ($sghr_write_action === '' && isset($action) && is_string($action)) $sghr_write_action = strtolower(trim($action));
$sghr_is_post = (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST');
dol_include_once('/sghr/lib/sghr.lib.php');
if (in_array($sghr_write_action, array('add', 'edit', 'create', 'update'), true) && !$user->admin && !sghr_user_has_right($user, 'rec->write')) accessforbidden();
if (in_array($sghr_write_action, array('delete', 'confirm_delete', 'confirm_deconstruction', 'confirm_rebut'), true) && !$user->admin && !sghr_user_has_right($user, 'rec->delete')) accessforbidden();
// Any POST request (create, update, upload, delete confirmation) must carry a valid CSRF token: the action is skipped and the page stays usable
if ($sghr_is_post && !verifyToken(GETPOST('token', 'aZ09'))) {
	recrutement_csrf_fail();
	$action = '';
	$sghr_write_action = '';
}

// Action download: stream a stored CV file (the core document.php link is dead: modulepart "recrutement" is not registered by the sghr module)
if ($sghr_write_action === 'download') {
	$cvdl = new cv_recrutement($db);
	$cvdl_loaded = ($id > 0 && $cvdl->fetch($id) > 0) ? 1 : 0;
	if ($cvdl_loaded && recrutement_cv_output($cvdl, (int) GETPOST('inline', 'int'))) exit;
	$langs->load('errors');
	setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
	header('Location: '.($cvdl_loaded ? './card.php?id='.(int) $cvdl->rowid : './index.php'));
	exit;
}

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

// Delete confirmations are only accepted on POST (the confirmation form carries the CSRF token)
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
$candidature_id = (int) GETPOST('candidature', 'int');
// echo $candidature_id;

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);
print load_fiche_titre($modname);

$cv->fetch($id);
if($cv->poste){
    $id_general=$cv->poste;
}elseif($cv->candidature){
    $id_general=$cv->candidature;
}
$head = menu_candidature($candidature_id);
// if($action != 'add'){
    print dol_get_fiche_head(
        $head,
        'cv',
        '', 
        0,
        "recruitment@sghr"
    );
// }

?>
<style type="text/css">
    #wrapper ul{
        padding: 0;
        list-style: none;
    }
    #wrapper ul li{
        display: inline-block;
        padding: 6px;
        position: relative;
    }
    #wrapper ul li img{
        width: auto !important;
        height: 80px;
        border: solid 1px #ccc;
        background: #fff;
    }
    #wrapper ul li span{
        position: absolute;
        width: 100%;
        height: 83px;
        top: 0;
        left: 0;
        text-align: center;
        line-height: 75px;
        border: solid 1px #ccc;
        background: #fff;
        display: none;
        font-size: 13px;
    }
    #wrapper ul li:hover span{
        display: block;
    }

    #lightbox {
        position:fixed; /* keeps the lightbox window in the current viewport */
        top:0; 
        left:0; 
        width:100%; 
        height:100%; 
        background-color: rgba(0,0,0,0.5);
        text-align:center;
        //padding-top: 3%;
    z-index: 5000;
            overflow: auto;
    }
    #lightbox p {
        text-align:right; 
        color:#fff; 
        margin-right:20px; 
        font-size: 2em;
        font-weight: bold;
        cursor: pointer;
        font-family: cursive;
    }
    #lightbox img {
        box-shadow:0 0 25px #111;
        -webkit-box-shadow:0 0 25px #111;
        -moz-box-shadow:0 0 25px #111;
        max-width:800px;
        background: #fff;
    }
    table.nc_table_ tr td:first-child {
        width: 20%;
    }
    .modele_cv:hover{
        cursor: pointer;
    }
    .valider{
        background-color:green;
        color:white !important;
        padding:5px;
        border-radius:3px;
        font-size:16px;
    }
    .valider:hover{
        cursor: pointer;
        color:white;
        text-decoration: none;
        padding: 8px;
    }

    #deconstruction{
        background-color:#b30000;
        color:white;
        padding:5px;
        border-radius:3px;
        font-size:16px;
    }
    #deconstruction:hover{
        cursor: pointer;
        text-decoration: none;
        padding: 8px;
    }
    .table_ td{
        border: 1px solid rgb(169, 169, 169); 
        padding:5px;"
    }
    .select2{
        /*width: 20% !important;*/
     }
    #importer{
        background-color: rgb(60,70,100);
        color: white;
    }
    #url{
            width: 265px;
    }
    #name{
        width: 85%;
    }
</style>
<?php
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
        $('#fk_user').select2();
        $('#add_composant').click(function(){
            $id=$('#composantes tr').length+1;
            $('#composantes').append('<tr> <td><select name="composantes_new['+$id+'][product]" class="select_product"><?php /* legacy dead snippet: the referenced object does not exist in this page */ ?></select></td> <td align="center"><input type="number" name="composantes_new['+$id+'][quantite]" class="quantite" value="" min="0"  autocomplete="off"/></td> <td align="center"><img src="<?php echo DOL_MAIN_URL_ROOT.'/theme/md/img/delete.png' ?>" class="delete_projet" onclick="delete_tr(this);"></td> </tr>');
            $('.select_product').select2();
            $('.select2').css('width','100%');
            $('.quantite').css('width','30%');
        });
        $('.select_product').select2();
        $('.select2').css('width','100%');
        // $('.quantite').css('width','30%');
        // Handlers calling recruitment/verifierdisponibilite.php were removed: that file does not exist and their
        // targets (#valider, #produire, .verification, #fk_entrepot) are rendered by no view of this page

        $('.lightbox_trigger').click(function(e) {
            e.preventDefault();
            var image_href = $(this).attr("href");
            $('#lightbox #content').html('<img src="' + image_href + '" />');
            $('#lightbox').show();
        });

        $('#lightbox,#lightbox p').click(function() {
            $('#lightbox').hide();
        });

        $('#validatesumitbutton').click(function(){
            $('.inpt_submit').trigger('click');            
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
    
    
</script>
<?php

llxFooter();

if (is_object($db)) $db->close();
?>