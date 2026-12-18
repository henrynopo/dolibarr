<?php

// CSRF: every state-changing action below is checked with verifyToken() (NOCSRFCHECK removed)

$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "
if (! $res) { die('Include of main fails'); }
// Entry gate: module enabled, internal user and recruitment read right, before any data is read
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0) accessforbidden();
if (!$user->admin && !$user->hasRight('sghr', 'rec', 'read')) accessforbidden();

dol_include_once('/sghr/lib/sghr.lib.php');        // verifyToken(), sghr_user_has_right()
dol_include_once('/sghr/recruitment/class/Candidate.class.php');
dol_include_once('/sghr/recruitment/class/CandidateStage.class.php');
dol_include_once('/sghr/recruitment/class/Department.class.php');
dol_include_once('/sghr/recruitment/class/Tag.class.php');
dol_include_once('/sghr/recruitment/class/Source.class.php');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');
dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
dol_include_once('/sghr/recruitment/class/RecruitCv.class.php');
dol_include_once('/core/class/html.form.class.php');
dol_include_once('/core/class/html.formother.class.php');


include_once DOL_DOCUMENT_ROOT.'/core/class/doleditor.class.php';
require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';

$langs->loadLangs(array('recrutement','users'));
$langs->load('sghr@sghr');    // InvalidToken
$modname = $langs->trans("candidature");

// Initial Objects
$candidature  = new Candidate($db);
$JobPosition       = new JobPosition($db);
$cv           = new cv_recrutement($db);
$form         = new Form($db);
$formother    = new FormOther($db);
$poste = new JobPosition($db);

$departements = new departements($db);
$etiquette    = new Tag($db);
$origine      = new Source($db);
$contact      = new Contact($db);
$etapes       = new CandidateStage($db);
$user_        = new User($db);

// Get parameters
$etat           = GETPOST('etat', 'aZ09');
$request_method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
$action         = GETPOST('action', 'aZ09');
$page           = GETPOST('page', 'int');
$id             = GETPOST('id', 'int');



if(!empty($id)){
    $object = new Candidate($db);
    $object->fetch($id);
    if (!($object->rowid > 0))
    {
        $langs->load("errors");
        print($langs->trans('ErrorRecordNotFound'));
        exit;
    }
} 


// print_r($user->rights);die;

$error  = false;

// Security hardening: every state-changing action needs its own right, the POST method and a valid CSRF token.
$isWrite  = in_array($action, array('add', 'edit', 'create', 'update'), true) || in_array($etat, array('refuse', 'relance', 'cree_employe'), true);
$isDelete = in_array($action, array('delete', 'confirm_delete'), true);
if ($isDelete && !$user->admin && !$user->hasRight('sghr', 'rec', 'delete')) accessforbidden();
if ($isWrite && !$user->admin && !$user->hasRight('sghr', 'rec', 'write')) accessforbidden();
// add/edit/delete only display a form or ask a confirmation: the data is changed by their POST counterpart.
$isWrite = $isWrite && !in_array($action, array('add', 'edit', 'delete'), true);
if (($isWrite || $isDelete) && ($request_method !== 'POST' || !verifyToken(GETPOST('token', 'aZ09')))) {
	setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	$action = '';
	$etat = '';
}


if($etat == 'refuse'){
    $resu = $candidature->update((int) GETPOST('id', 'int'), ['refuse'=>1]);
    header('Location: ./card.php?id='.$id);
    exit();
   
}
if($etat == 'relance'){
    $candidature->fetch($id);
    $candidature->update($id,['refuse'=>0]);
    header('Location: ./card.php?id='.$id);
    exit();
   
}
if($etat == 'cree_employe'){
	// Create the Dolibarr user of a candidate whose recruitment reached the last stage
	// (the core right to create users is required; User::hasRight() is the test valid on every supported version)
	$isvalid = 0;
	$msg = 'Les étapes de candidature incomplètes';
	$type_msg = 'errors';
	$candidature->fetch($id);
	if ($candidature->rowid > 0 && $candidature->etape == 5) {
		if ($user->admin || $user->hasRight('user', 'user', 'write')) {
			if ($poste->fetch($candidature->poste) <= 0) {
				$poste->label = '';
			}
			$newuser = new User($db);
			$newuser->entity = $conf->entity;
			$newuser->login = $candidature->nom.'_'.$candidature->prenom;
			$newuser->lastname = $candidature->nom;
			$newuser->firstname = $candidature->prenom;
			$newuser->email = $candidature->email;
			$newuser->job = $poste->label;
			$newuser->office_phone = $candidature->tel;
			$newuser->user_mobile = $candidature->mobile;
			$newuser->fk_user = $candidature->responsable;
			$employe = $newuser->create($user);
			if ($employe > 0) {
				$data = array('employe' => $employe);
				$isvalid = $candidature->update($id, $data);
				$msg = 'L\'employé a été créé avec succès';
				$type_msg = 'warnings';
			} else {
				$msg = 'Erreur';
				$type_msg = 'errors';
			}
		} else {
			$msg = $langs->trans('ErrorForbidden');
			$type_msg = 'errors';
		}
	}
	setEventMessages($msg, null, $type_msg);

	header('Location: ./card.php?id='.(int) $id);
	exit();

}
// ------------------------------------------------------------------------- Actions "Create/Update/Delete"
if ($action == 'create' && $request_method === 'POST') {
    require_once 'z-actions/create.php';
}

if ($action == 'update' && $request_method === 'POST') {
    require_once 'z-actions/edit.php';
}

// If delete of request
if (strpos($action, 'confirm_') === 0 && GETPOST('confirm', 'aZ09') !== 'yes') {
	// The confirmation was answered "no": nothing is done and the card is shown again (never re-print the form)
	$action = '';
}

if ($action == 'confirm_delete' && GETPOST('confirm', 'aZ09') == 'yes' ) {
	require_once 'z-actions/show.php';
}

// confirm_deconstruction / confirm_rebut were never wired to a handler: those branches were dead code and are removed

$action_export  = GETPOST('action_export', 'aZ09');
$id_cv          = GETPOST('id_cv', 'int');


$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);
print load_fiche_titre($modname);

$head = menu_candidature($id);
print dol_get_fiche_head(
    $head,
    'general',
    '', 
    0,
    "recruitment@sghr"
);


?>
<style type="text/css">


   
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

    llxFooter();
    if (is_object($db)) $db->close();

    ?>


<script>
    $(document).ready(function(){
        $('#niveau').select2();
        // $('#validatesumitbutton').click(function(e){
        //      e.preventDefault();
        //     $('input[type="submit"]').click();
        // });
        $('#select_contact').change(function(){
            get_contact($(this));
        });
        $('#cree_employe').click(function(){
            $id=$('#cree_employe').data('id');
            $.ajax({
                data:{token:'<?php echo currentToken(); ?>','id_':$id,},
                url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=cree_employe',2) ?>",
                type:'POST',
                success:function($data){
                    if($data == 'Ok'){
                        $('#cree_employe').css('display','none');
                        $('#refuse').css('display','block');
                    }
                        location.reload();
                }
            });
        });

        $('#refuse').click(function(){
            $id=$('#refuse').data('id');
            $.ajax({
                data:{token:'<?php echo currentToken(); ?>','id_':$id,},
                url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=refuse',2) ?>",
                type:'POST',
                success:function($data){
                    if($data == 'Ok'){
                        $('#refuse').css('display','none');
                        $('#relance').css('display','block');
                    }
                        location.reload();
                }
            });
        });

        $('#relance').click(function(){
            $id=$('#relance').data('id');
            $.ajax({
                data:{token:'<?php echo currentToken(); ?>','id_':$id,},
                url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=relance',2) ?>",
                type:'POST',
                success:function($data){
                    if($data == 'Ok'){
                        $('#relance').css('display','none');
                        $('#refuse').css('display','block');
                    }
                        location.reload();
                }
            });
        });
        
    });
    function get_contact(that) {
        $id = $(that).val();
        console.log($id);
        $.ajax({
            data:{token:'<?php echo currentToken(); ?>','id':$id,},
            url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=get_contact',2) ?>",
            type:'POST',
            dataType: 'json',
            success:function(data){
                // console.log(data);
                    $('#email').val( data['email']);
                    $('#tel').val( data['tel']);
                    $('#mobile').val( data['mobil']);
                    // $('#email').val( data['email']);
                    // location.reload();
               
            }
            

        });
    }
</script>
