<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom"
if (! $res) { die('Include of main fails'); }



// Entry gate: module enabled, internal user with the recruitment read right, before any data is read
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0) accessforbidden();
if (!$user->admin && !$user->hasRight('sghr', 'rec', 'read')) accessforbidden();

dol_include_once('/sghr/recruitment/class/CandidateStage.class.php');
dol_include_once('/sghr/recruitment/class/Candidate.class.php');
dol_include_once('/sghr/recruitment/class/Department.class.php');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');
dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
dol_include_once('/core/class/html.form.class.php');

require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';


$langs->load('recruitment@sghr');
$langs->load('sghr@sghr');

$modname = $langs->trans("fiche_employe");
// print_r(picto_from_langcode($langs->defaultlang));die();
// Initial Objects
$candidature = new Candidate($db);
$JobPosition       = new JobPosition($db);
$employe      = new User($db);
$respon      = new User($db);
$form         = new Form($db);

// (rights are checked by the entry gate at the top of this page)
$action = GETPOST('action', 'aZ09');    // only compared with 'add' below
$id = (int) GETPOST('candidature', 'int');

// The candidature must exist in the current entity (fetch() is entity-filtered), before anything is printed
if ($id <= 0 || $candidature->fetch($id) <= 0) {
	$langs->load('errors');
	print $langs->trans('ErrorRecordNotFound');
	exit;
}

// Employee (Dolibarr user) linked to the candidature and its hierarchy manager.
// User::fetch() is NOT entity-filtered: a user is only displayed when it belongs to the entities the current user may see
// (same rule as z-actions/show.php). Out of scope or not found => the user object stays empty, nothing is displayed.
$userEntities = array_map('intval', explode(',', getEntity('user')));
$isUserInScope = function ($userId) use ($db, $userEntities) {
	if ((int) $userId <= 0) {
		return null;
	}
	$tmpuser = new User($db);
	return ($tmpuser->fetch((int) $userId) > 0 && in_array((int) $tmpuser->entity, $userEntities, true)) ? $tmpuser : null;
};
$employeLoaded = $isUserInScope($candidature->employe);
if ($employeLoaded) {
	$employe = $employeLoaded;
	$responLoaded = $isUserInScope($employe->fk_user);
	if ($responLoaded) {
		$respon = $responLoaded;
	}
}

// echo $filter;

// $nbrtotal = $Candidate->fetchAll($sortorder, $sortfield, $limit, $offset, $filter);

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);
print load_fiche_titre($modname);


$head = menu_candidature($id);
if($action != 'add'){
    print dol_get_fiche_head(
        $head,
        'fiche_employe',
        '', 
        0,
        "recruitment@sghr"
    );
}
// print_barre_liste($modname, $page, $_SERVER["PHP_SELF"], "", $sortfield, $sortorder, "", $nbrtotal, $nbrtotalnofiltr);

// The candidature was already loaded (entity-filtered) before the header was printed
// print_r($employe);die();
// print '<span class="createemployrecrutbutt">';
//  print '<a class="butAction" style="background-color:green !important;color:white !important; float: right; " data-id="'.$id.'" id="delete" >'.$langs->trans('delete').'</a>';
// print '</div>';
 print '<table class="border" width="100%">';

    print '<tbody>';
        print '<tr>';
            print '<td class="firsttd200px">'.$langs->trans('nom_employe').'</td>';
            // print '<td style="width:80% !important">'.$employe->lastname.' '.$employe->firstname.'</td>';
            print '<td>'.($employeLoaded ? $employe->getNomUrl(1) : '').'</td>';
        print '</tr>';
            print '<td class="firsttd200px">'.$langs->trans('email').'</td>';
            print '<td>'.dol_escape_htmltag($employe->email).'</td>';
        print '</tr>';
            print '<td class="firsttd200px">'.$langs->trans('tel').'</td>';
            print '<td>'.dol_escape_htmltag($employe->office_phone).'</td>';
        print '</tr>';
            print '<td class="firsttd200px">'.$langs->trans('mobile').'</td>';
            print '<td>'.dol_escape_htmltag($employe->user_mobile).'</td>';
        print '</tr>';
            print '<td class="firsttd200px">'.$langs->trans('poste').'</td>';
            print '<td>'.dol_escape_htmltag($employe->job).'</td>';
        print '</tr>';
            print '<td class="firsttd200px">'.$langs->trans('responsable').'</td>';
            print '<td>'.(!empty($responLoaded) ? $respon->getNomUrl(1) : '').'</td>';
        print '</tr>';
  
    print '</tbody>';
print '</table>';

// print '<span class="createemployrecrutbutt" style="display: inline-block;">';
    // print '<a class="butActionBTNC butActionDelete" style="float: right; " data-id="'.$id.'" id="delete" >'.$langs->trans('Delete').'</a>';
// print '</div>';

?>
<script>
	$(function(){
        $('#list').css('background-color','rgba(0, 0, 0, 0.15)');
		$( ".datepicker" ).datepicker({
	    	dateFormat: 'dd/mm/yy'
		});
		$('#srch_fk_user').select2();
		$('#srch_fk_product').select2();

		$('.icon_list').click(function(){
        	$type=$(this).data('type');
        	if($type == 'list'){
        		$('#grid').css('background-color','white');
        		$('#list').css('background-color','rgba(0, 0, 0, 0.15)');
        		$('.board').hide();
        		$('.list').show();
        	}
        	if($type == 'grid'){
        		$('#list').css('background-color','white');
        		$('#grid').css('background-color','rgba(0, 0, 0, 0.15)');
        		$('.board').show();
        		$('.list').hide();
        	}
        });
         $('#delete').click(function(){
            $id=$('#delete').data('id');
            // console.log($id);
            $.ajax({
                data:{token:'<?php echo currentToken(); ?>','id_candidature':$id,},
                url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=delete_user',2) ?>",
                type:'POST',
                success:function($data){
                    console.log($data);
                    if($data == 'Ok'){
                        window.location.href="<?php echo dol_buildpath('/sghr/recruitment/candidates/card.php?id='.$id,2) ;?>";
                    }else
                    location.reload();

                }
            });
        });


	});
</script>


<?php

llxFooter();