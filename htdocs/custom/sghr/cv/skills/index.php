<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }


// Entry gate: module enabled, internal user only, cv read right (checked before any data access).
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0) accessforbidden();
if (!$user->admin && !$user->hasRight('sghr', 'cv', 'read')) accessforbidden();

dol_include_once('/sghr/lib/sghr.lib.php');
dol_include_once('/sghr/cv/class/Cv.class.php');
dol_include_once('/sghr/cv/class/CvSkill.class.php');
dol_include_once('/sghr/cv/class/Skill.class.php');
dol_include_once('/core/class/html.form.class.php');
dol_include_once('/sghr/cv/lib/cv.lib.php');


$langs->load('cv@sghr');
$langs->load('sghr@sghr');	// InvalidToken

$modname = $langs->trans("ecv_competences");

// Initial Objects
$cvProfile  = new Cv($db);
$CvSkill = new CvSkill($db);
$Skill = new Skill($db);
$form           = new Form($db);

$var 				= true;
$sortfield 			= GETPOST('sortfield', 'aZ09') ? GETPOST('sortfield', 'aZ09') : "rowid";
// Only real columns of the table can be used to sort
if (!in_array($sortfield, array('rowid', 'value', 'fk_competance'), true)) $sortfield = 'rowid';
$sortorder 			= preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : "DESC";
$id 				= (int) GETPOST('id', 'int');
$action   			= GETPOST('action', 'aZ09');

// The cv read right is enforced by the entry gate above.

// Write/delete actions need their own right and a valid CSRF token, never the READ right alone.
$sghr_write_action = strtolower($action);
$sghr_is_post = (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST');
if (in_array($sghr_write_action, array('add', 'edit', 'create', 'update'), true) && !$user->admin && !$user->hasRight('sghr', 'cv', 'write')) accessforbidden();
if (in_array($sghr_write_action, array('delete', 'confirm_delete'), true) && !$user->admin && !$user->hasRight('sghr', 'cv', 'delete')) accessforbidden();
// A bad token never kills the page: the write action is just skipped
$sghr_is_write = in_array($sghr_write_action, array('create', 'update'), true) || ($sghr_is_post && $sghr_write_action === 'edit'); // confirm_delete is checked apart: the core confirm box (Form::formconfirm) sends it as a GET carrying the token
$id_ecv = (int) GETPOST('id_ecv', 'int');
if (($sghr_is_write && ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyToken(GETPOST('token', 'aZ09')))) || ($sghr_write_action === 'confirm_delete' && !verifyToken(GETPOST('token', 'aZ09')))) {
	setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	$action = '';
}
$request_method = $_SERVER['REQUEST_METHOD'];
$filter = '';
if (!empty($id_ecv)) {
	if ($cvProfile->fetch($id_ecv) > 0) {
		$filter .= " AND fk_ecv = ".(int) $id_ecv." AND fk_user = ".(int) $cvProfile->fk_user;
	} else {
		$filter .= " AND fk_ecv = -1";	// unknown CV or CV of another entity: nothing to list
	}
}

if ($action == 'create' && $request_method === 'POST') {
	$skillsnew = GETPOST('competances_new');
	if (!is_array($skillsnew)) {
		$skillsnew = array();
	}
	$id_ecv = (int) GETPOST('id_ecv', 'int');
	if ($id_ecv <= 0 || $cvProfile->fetch($id_ecv) <= 0) {		// unknown CV or CV of another entity: nothing to attach to
		setEventMessages($langs->trans('Error'), null, 'errors');
		header('Location: index.php?id_ecv='.(int) $id_ecv);
		exit;
	}
	foreach ($skillsnew as $value) {
		if (!is_array($value)) {
			continue;
		}
		$fkcompetance = (int) (isset($value['name']) ? $value['name'] : 0);
		if ($fkcompetance <= 0) {
			continue;	// no skill selected on this line: nothing to create
		}
		$data =  array(
	        'fk_competance' =>  $fkcompetance,
	        'fk_ecv'   	 	=>  $id_ecv,
	        'fk_user'  	 	=>  (int) $cvProfile->fk_user,
	        'entity'  	 	=>  (int) $conf->entity,
	    );
	    if (isset($value['value'])) {
	    	$data['value'] = (int) $value['value'];
	    }
	    // print_r($data);die();
		$isvalid = $CvSkill->create($data, 1);
	}
    header('Location: index.php?id_ecv='.$id_ecv);
    exit;
}
// print_r($action.'/'.$request_method);die();
if ($action == 'edit' && $request_method === 'POST') {
    $id = (int) GETPOST('id', 'int');
    $value = GETPOST('value', 'int');
    if ($cvProfile->fetch($id_ecv) <= 0) {		// unknown CV or CV of another entity
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }
    $entity      = (int) $conf->entity;	// never taken from the request: the row stays in the current entity

   
    $data =  array( 
        'value'       =>  $value,	
        'fk_ecv'   	     =>  $id_ecv,
        'fk_user'  	     =>  (int) $cvProfile->fk_user,
        'entity'  	     =>  $entity,
    );
    $isvalid = $CvSkill->update($id, $data);
    if ($isvalid > 0) {
        header('Location: index.php?id_ecv='.$id_ecv);
        exit;
    } 
}


$limit 	= $conf->liste_limit+1;

$page 	= GETPOST("page",'int');
$page = (int) $page;
if ($page < 0) $page = 0;	// no "show all" mode on this list
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;

if ($action == 'confirm_delete' && GETPOST('confirm') == 'yes' ) {
    if (!$id || $id <= 0) {
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: ./index.php?id_ecv='.(int) $id_ecv);
        exit;
    }

    $page  = (int) GETPOST('page', 'int');
    $id_ecv = (int) GETPOST('id_ecv', 'int');
    // delete() works on the fetched row: a failed fetch (unknown row or row of another entity) is an error, never a success
    $error = ($CvSkill->fetch($id) > 0) ? $CvSkill->delete() : -1;
    if ($error == 1) {
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }
    else {
        setEventMessages($langs->trans('Error'), $CvSkill->errors, 'errors');
        header('Location: index.php');
        exit;
    }
}

$nbrtotal = $CvSkill->fetchAll($sortorder, $sortfield, $limit, $offset, $filter);

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);


print_barre_liste($modname, $page, dol_escape_htmltag($_SERVER["PHP_SELF"]), "", $sortfield, $sortorder, "", max(0, (int) $nbrtotal), '');
if( ($id && empty($action)) || $action == "delete" ){

    if($action == "delete"){
        print $form->formconfirm("index.php?id=".(int) $id."&id_ecv=".(int) $id_ecv, $langs->trans('Confirmation'), $langs->trans('msgconfirmdelet'), "confirm_delete", 'index.php?id_ecv='.(int) $id_ecv.'&page='.(int) $page, 0, 1);
    }
}

$id_ecv = (int) GETPOST('id_ecv', 'int');
if(!empty($id_ecv)){
	$head = ecvAdminPrepareHead($id_ecv);
    print dol_get_fiche_head($head,'Skill','',	0,"CvSkill@CvSkill");
}
print '<link rel="stylesheet" href= "'.dol_escape_htmltag(dol_buildpath('/sghr/cv/skills/css/rating.css', 1)).'">';
 // print_r($CvSkill->select_competances());die();
print '<form method="get" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" class="form_ecv competcecv">'."\n";
print '<input name="pagem" type="hidden" value="'.(int) $page.'">';
print '<input name="offsetm" type="hidden" value="'.(int) $offset.'">';
print '<input name="limitm" type="hidden" value="'.(int) $limit.'">';
print '<input name="filterm" type="hidden" value="'.dol_escape_htmltag($filter).'">';

// print '<div style="float: right; margin: 8px;">';
// if(!empty($id_ecv))
// 	print '<a href="card.php?action=add&id_ecv='.$id_ecv.'" class="butAction" >'.$langs->trans("Add").'</a>';
// else
// 	print '<a href="card.php?action=add" class="butAction" >'.$langs->trans("Add").'</a>';
// print '</div>';

print '<table id="table-1" class="noborder" style="width: 100%;" >';
print '<thead>';

print '<tr class="liste_titre">';


field($langs->trans("ecv_titre_competence"),'ecv_titre_competence');
field($langs->trans("ecv_valeur_competence"),'ecv_valeur_competence');
print '<th align="center">'.$langs->trans("Action").'</th>';


print '</tr>';



print '</thead><tbody>';
	$colspn = 5;
	$cvProfile->fetch($id_ecv);

	$bc = array(0 => 'class="pair"', 1 => 'class="impair"');	// line styles (the legacy code relied on an undefined $bc)
	$canwrite = ($user->admin || $user->hasRight('sghr', 'cv', 'write'));
	$candelete = ($user->admin || $user->hasRight('sghr', 'cv', 'delete'));
	// one query for every skill definition of the entity, then array lookups inside the listing loop
	$skillsbyid = array();
	if ($Skill->fetchAll('ASC', 'rowid') > 0 && !empty($Skill->rows) && is_array($Skill->rows)) {
		foreach ($Skill->rows as $skilldef) {
			$skillsbyid[(int) $skilldef->rowid] = $skilldef;
		}
	}
		if (count($CvSkill->rows) > 0) {
			for ($i=0; $i < count($CvSkill->rows) ; $i++) {


				$var = !$var;
				$item = $CvSkill->rows[$i];
				// the skill definition comes from the array batch-loaded before the loop: no fetch() per row
				$skilldef = isset($skillsbyid[(int) $item->fk_competance]) ? $skillsbyid[(int) $item->fk_competance] : null;
				$skillname = ($skilldef && isset($skilldef->name)) ? (string) $skilldef->name : '';
				$skillicon = ($skilldef && isset($skilldef->icon)) ? (string) $skilldef->icon : '';

				$minifile = basename(getImageFileNameForSize($skillicon, ''));  
                // $dt_files = getAdvancedPreviewUrl('ecv', 'Skill/'.$Skill->rowid.'/'.$minifile, 1, '&entity='.$conf->entity);
                // $dt_files = getAdvancedPreviewUrl('ecv', 'Skill/'.$minifile, 1, '&entity='.$conf->entity);
                $linkcomp = DOL_URL_ROOT.'/viewimage.php?modulepart=ecv&amp;entity='.(int) $conf->entity.'&amp;file=Skill/'.urlencode($minifile).'&amp;perm=download';

                $urlfile = DOL_DATA_ROOT.'/ecv'.'/Skill/'.$minifile;

				print '<tr '.$bc[$var].' >';
		    		print '<td align="left" style="">';
		    		if(@getimagesize($urlfile))
		    		print '<img alt="Photo" src="'.$linkcomp.'" height="10px" > ';
		    		print dol_escape_htmltag($skillname).'</td>';
		    		print '<td align="center" style="">';
		    		print '<div class="rating" style="float:none;">';
		    			$rating='<input type="radio" disabled id="star5_'.(int) $item->rowid.'" name="Skill['.(int) $item->rowid.'][rating]" value="5" /><label for="star5_'.(int) $item->rowid.'"></label>';

		                $rating.='<input type="radio" disabled id="star4_'.(int) $item->rowid.'" name="Skill['.(int) $item->rowid.'][rating]" value="4" /><label for="star4_'.(int) $item->rowid.'"></label>';

		                $rating.='<input type="radio" disabled id="star3_'.(int) $item->rowid.'" name="Skill['.(int) $item->rowid.'][rating]" value="3" /><label for="star3_'.(int) $item->rowid.'"></label>';

		                $rating.='<input type="radio" disabled id="star2_'.(int) $item->rowid.'" name="Skill['.(int) $item->rowid.'][rating]" value="2" /><label for="star2_'.(int) $item->rowid.'"></label>';

		                $rating.='<input type="radio" disabled id="star1_'.(int) $item->rowid.'" name="Skill['.(int) $item->rowid.'][rating]" value="1" /><label for="star1_'.(int) $item->rowid.'"></label>';

	    				$rating = str_replace('value="'.(int) $item->value.'"', 'value="'.(int) $item->value.'" checked', $rating);
	    				print $rating;
		            print '</div></td>';
					print '<td align="center" style="width:10%; ">';
						if ($canwrite) {
							print '<img src="'.dol_buildpath('/sghr/cv/images/edit.png',2).'" class="img_edit" data-id="'.(int) $item->rowid.'">  ';
						}
						if ($candelete) {
							print '<a href="./index.php?id='.(int) $item->id.'&amp;action=delete&amp;id_ecv='.(int) $id_ecv.'" ><img src="'.DOL_MAIN_URL_ROOT.'/theme/md/img/delete.png" class="img_delete"></a>';
						}
					print '</td>';
				print '</tr>';
			}
		}else{
			print '<tr><td align="center" colspan="'.$colspn.'">'.$langs->trans("NoResults").'</td></tr>';
		}

print '</tbody></table></form>';

print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="form_ecv competcecv"><input type="hidden" name="token" value="'.newToken().'">';
	print '<div class="nouveau" style="display:none">';
		print '<div style="background-color:#3c4664;padding:8px; color:white" width="100%" class="titre_ecv">Détails d\'une compètance';
		print '</div>';
		print '<div>';
			print '<table id="exp" width="100%" cellpadding="5px"; cellspadding="5px">';
				print '<thead>';
					print '<tr>';
						print '<th align="center">'.$langs->trans('ecv_titre_competence').'</th>';
						print '<th align="center">'.$langs->trans('ecv_valeur_competence').'</th>';
						print '<th align="center" id="action">'.$langs->trans('Action').'</th>';
					print '</tr>';
				print '</thead>';
				print '<tbody id="new_langue"><input name="id_ecv" type="hidden" value="'.(int) $id_ecv.'">';
				print '</tbody>';
			print '</table>';
		print '</div>';
	print '</div>';
	print '<div style="float: right; margin: 8px;">';
		if ($canwrite) {
			print '<a  class="butAction" id="nouveau" style="background-color:#3c4664; color:white" > '.$langs->trans('New').' </a>';
		}
	print '</div>';
	print '<div style="text-align: center; margin: 8px;">';
		print '<input type="submit" value="'.$langs->trans('Validate').'" name="bouton" style="display:none;" class="butAction" id="valider" />';
	print '</div>';
print '</form>';

function field($titre,$champ){
	global $langs;
	print '<th class="" style="padding:5px; 0 5px 5px; text-align:center;">'.$langs->trans($titre).'<br>';
		
	print '</th>';
}





?>
<script>
	$(document).ready(function(){
		$('.fiche').find('.tabBar').removeClass('tabBarWithBottom');
		$('#select_onechambre>select').select2();

		$('#nouveau').click(function(){
        	$('#action').html('<?php echo dol_escape_js($langs->trans("Delete")); ?>');
        	$('.titre_ecv').html('<?php echo dol_escape_js(trim(preg_replace('/\s\s+/', '', $langs->trans("ecv_nouveau_competence")))); ?>');
			$('.nouveau').show();
			$('#valider').show();
            $id=$('#new_langue tr').length+1;
			// console.log($id);
           		$.ajax({
           			url:"<?php echo dol_escape_js(dol_buildpath('/sghr/cv/skills/data_competances.php?data=select', 1)); ?>",
		            type:"POST",
		            data:{'langue_id':$id},
		            success:function(data){
		                $('#select_langue_'+$id).html(data);
		            }
           		})
            	$('#new_langue').append('<tr > <input name="action"  type="hidden" value="create"><td><select name="competances_new['+$id+'][name]" class="select_competances"> <?php echo dol_escape_js($CvSkill->select_competances()); ?> </select></td> <td><div class="rating"><input type="radio" id="star_new5_'+$id+'" name="competances_new['+$id+'][value]" value="5" /><label for="star_new5_'+$id+'"></label> <input type="radio" id="star_new4_'+$id+'" name="competances_new['+$id+'][value]" value="4" /><label for="star_new4_'+$id+'"></label> <input type="radio" id="star_new3_'+$id+'" name="competances_new['+$id+'][value]" value="3" /><label for="star_new3_'+$id+'"></label><input type="radio" id="star_new2_'+$id+'" name="competances_new['+$id+'][value]" value="2" /><label for="star_new2_'+$id+'"></label><input type="radio" id="star_new1_'+$id+'" name="competances_new['+$id+'][value]" value="1" /><label for="star_new1_'+$id+'"></label> </div> </td><td style="width:10%" align="center"><img src="<?php echo DOL_MAIN_URL_ROOT.'/theme/md/img/delete.png' ?>" class="img_delete" onclick="delete_tr(this);"></td></tr>');
            $('.select_competances').select2();
        });

        $('.img_edit').click(function(){
        	$('#action').html('<?php echo dol_escape_js($langs->trans("Modify")); ?>');
        	$('.titre_ecv').html('<?php echo dol_escape_js(trim(preg_replace('/\s\s+/', '', $langs->trans("ecv_detail_competence")))); ?>');
			$('.nouveau').show();
			$('#nouveau').hide();
			$('#valider').hide();
			$id=$(this).data('id');
			$.ajax({
				data:{'langue_id':$id},
				url:"<?php echo dol_escape_js(dol_buildpath('/sghr/cv/skills/data_competances.php?data=edit', 1)); ?>",
				type:'POST',
				success:function(data){
					$('#new_langue').html(data);
				}
			});
		});
	});
	function delete_tr(tr){
		$(tr).parent().parent().remove();
	}

</script>
<?php

// close the tab box opened by dol_get_fiche_head()
if (!empty($id_ecv)) {
	print dol_get_fiche_end();
}

llxFooter();