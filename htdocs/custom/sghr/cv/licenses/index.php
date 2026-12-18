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
dol_include_once('/sghr/cv/class/CvLicense.class.php');
dol_include_once('/core/class/html.form.class.php');
dol_include_once('/sghr/cv/lib/cv.lib.php');


$langs->load('cv@sghr');
$langs->load('sghr@sghr');	// InvalidToken

$modname = $langs->trans("ecv_permis");

// Initial Objects
$cvProfile  = new Cv($db);
$CvLicense = new CvLicense($db);
$form           = new Form($db);

$var 				= true;
$sortfield 			= GETPOST('sortfield', 'aZ09') ? GETPOST('sortfield', 'aZ09') : "rowid";
// Only real columns of the table can be used to sort
if (!in_array($sortfield, array('rowid', 'type', 'year', 'exist'), true)) $sortfield = 'rowid';
$sortorder 			= preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : "DESC";
$id 				= (int) GETPOST('id', 'int');
$action   			= GETPOST('action', 'aZ09');

// The cv read right is enforced by the entry gate above.

// Write/delete actions need their own right and a valid CSRF token, never the READ right alone.
$sghr_write_action = strtolower($action);
$sghr_is_post = (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST');
// A bad token never kills the page: the write action is just skipped
if (in_array($sghr_write_action, array('add', 'edit', 'create', 'update'), true) && !$user->admin && !$user->hasRight('sghr', 'cv', 'write')) accessforbidden();
if (in_array($sghr_write_action, array('delete', 'confirm_delete'), true) && !$user->admin && !$user->hasRight('sghr', 'cv', 'delete')) accessforbidden();
$sghr_is_write = in_array($sghr_write_action, array('create', 'update'), true) || ($sghr_is_post && $sghr_write_action === 'edit'); // confirm_delete is checked apart: the core confirm box (Form::formconfirm) sends it as a GET carrying the token
if (($sghr_is_write && ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyToken(GETPOST('token', 'aZ09')))) || ($sghr_write_action === 'confirm_delete' && !verifyToken(GETPOST('token', 'aZ09')))) {
	setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	$action = '';
}

$id_ecv = (int) GETPOST('id_ecv', 'int');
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
	$permis = GETPOST('permis_new');
	if (!is_array($permis)) {
		$permis = array();
	}
	$id_ecv = (int) GETPOST('id_ecv', 'int');
	if ($cvProfile->fetch($id_ecv) <= 0) {	// the CV must exist in the current entity
		setEventMessages($langs->trans('Error'), null, 'errors');
		header('Location: index.php?id_ecv='.(int) $id_ecv);
		exit;
	}
	foreach ($permis as $key => $value) {
		if (!is_array($value)) {
			continue;
		}
		$type = cvCleanText(isset($value['type']) ? $value['type'] : '');
		if ($type === '') {
			continue;
		}
		
		$data =  array( 
	        'type'       => strtoupper($type),
	        'year'      => (int) (isset($value['year']) ? $value['year'] : 0),
	        'fk_ecv'   	 => (int) $id_ecv,
	        'fk_user'  	 => (int) $cvProfile->fk_user,
	        'entity'  	 => (int) $conf->entity,
	    );
		$isvalid = $CvLicense->create($data, 1);
		
	}
    header('Location: index.php?id_ecv='.(int) $id_ecv);
    exit;
}
// print_r($action.'/'.$request_method);die();
if ($action == 'edit' && $request_method === 'POST') {
    $id = (int) GETPOST('id', 'int');
    $type = cvCleanText(GETPOST('type'));
    $year = (int) GETPOST('year', 'int');
    if ($cvProfile->fetch($id_ecv) <= 0) {	// the CV must exist in the current entity
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }
    $entity  = (int) $conf->entity;	// never taken from the request (multicompany)

    $data =  array( 
        'type'       =>  strtoupper($type),
        'year'       =>  $year,	
        'fk_ecv'   	     => (int) $id_ecv,
        'fk_user'  	     => (int) $cvProfile->fk_user,
        'entity'  	     =>  $entity,
    );
    $isvalid = $CvLicense->update($id, $data);
    if ($isvalid <= 0) {	// keep the page alive and explain what went wrong
        setEventMessages($langs->trans('Error'), $CvLicense->errors, 'errors');
    }
    if ($isvalid > 0) {
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    } 
}


$limit 	= $conf->liste_limit+1;

$page 	= (int) GETPOST("page", 'int');
if ($page < 0) $page = 0;
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;


if ($action == 'confirm_delete' && GETPOST('confirm') == 'yes' ) {
    if (!$id || $id <= 0) {
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }

    $page  = (int) GETPOST('page', 'int');
    $id_ecv = (int) GETPOST('id_ecv', 'int');
    $error = ($CvLicense->fetch($id) > 0) ? $CvLicense->delete() : -1;	// a row of another entity is never deleted
    if ($error > 0) {
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }
    else {      
        setEventMessages($langs->trans('Error'), $CvLicense->errors, 'errors');
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }
}

$nbrtotal = $CvLicense->fetchAll($sortorder, $sortfield, $limit, $offset, $filter);

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);


print_barre_liste($modname, $page, dol_escape_htmltag($_SERVER["PHP_SELF"]), "", $sortfield, $sortorder, "", max(0, (int) $nbrtotal), '');

if( ($id && empty($action)) || $action == "delete" ){

    if($action == "delete"){
        print $form->formconfirm("index.php?id=".(int) $id."&amp;id_ecv=".(int) $id_ecv, $langs->trans('Confirmation'), $langs->trans('msgconfirmdelet'), "confirm_delete", 'index.php?id_ecv='.(int) $id_ecv.'&amp;page='.(int) $page, 0, 1);
    }
}

$id_ecv = (int) GETPOST('id_ecv', 'int');
if(!empty($id_ecv)){
	$head = ecvAdminPrepareHead($id_ecv);
    print dol_get_fiche_head($head,'permis','',	0,"cv@sghr");
}
print '<link rel="stylesheet" href= "'.dol_buildpath('/sghr/cv/licenses/css/rating.css',2).'">';

print '<form method="get" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" class="form_ecv index_permisecv">'."\n";
print '<input name="pagem" type="hidden" value="'.(int) $page.'">';
print '<input name="offsetm" type="hidden" value="'.(int) $offset.'">';
print '<input name="limitm" type="hidden" value="'.(int) $limit.'">';
print '<input name="filterm" type="hidden" value="'.dol_escape_htmltag($filter).'">';
print '<input name="id_ecv" type="hidden" value="'.(int) $id_ecv.'">';

// print '<div style="float: right; margin: 8px;">';
// if(!empty($id_ecv))
// 	print '<a href="card.php?action=add&id_ecv='.$id_ecv.'" class="butAction" >'.$langs->trans("Add").'</a>';
// else
// 	print '<a href="card.php?action=add" class="butAction" >'.$langs->trans("Add").'</a>';
// print '</div>';

print '<table id="table-1" class="noborder" style="width: 100%;" >';
print '<thead>';

print '<tr class="liste_titre">';


field($langs->trans("ecv_permis_type"),'ecv_permis_type');
field($langs->trans("ecv_annee_acquisition"),'ecv_annee_acquisition');
print '<th align="center">'.$langs->trans("Action").'</th>';


print '</tr>';


print '</thead><tbody>';
	$colspn = 5;
	$bc = array(0 => 'class="pair"', 1 => 'class="impair"');	// line styles (the legacy code relied on an undefined $bc)
	$canwrite = ($user->admin || $user->hasRight('sghr', 'cv', 'write'));
	$candelete = ($user->admin || $user->hasRight('sghr', 'cv', 'delete'));

		if (count($CvLicense->rows) > 0) {
			for ($i=0; $i < count($CvLicense->rows) ; $i++) {


				$var = !$var;
				$item = $CvLicense->rows[$i];
				// $langs->loadLangs(array('admin', 'languages', 'other', 'companies', 'products', 'members', 'projects', 'hrm', 'agenda'));
				print '<tr '.$bc[$var].' >';
                    print '<td align="left" style=""> '.dol_escape_htmltag($item->type).'</td>';
		    		print '<td align="center" style=""> '.(int) $item->year.'</td>';
		            
					print '<td align="center" style="width:10%; ">';
						if ($canwrite) print '<img src="'.dol_buildpath('/sghr/cv/images/edit.png',2).'" class="img_edit" data-id="'.(int) $item->rowid.'">';
						if ($candelete) print '<a href="./index.php?id='.(int) $item->id.'&amp;action=delete&amp;id_ecv='.(int) $id_ecv.'" ><img src="'.DOL_MAIN_URL_ROOT.'/theme/md/img/delete.png" class="img_delete"></a>';
					print '</td>';
				print '</tr>';
			}
		}else{
			print '<tr><td align="center" colspan="'.$colspn.'">'.$langs->trans("NoResults").'</td></tr>';
		}

print '</tbody></table></form><br><br>';

	print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="form_ecv index_permisecv"><input type="hidden" name="token" value="'.newToken().'">';
		print '<div class="nouveau" style="display:none">';
			print '<div style="background-color:#3c4664;padding:8px; color:white" width="100%" class="titre_ecv">Les détails de la permis';
			print '</div>';
			print '<div>';
				print '<table id="exp" width="100%" cellpadding="5px"; cellspadding="5px">';
					print '<thead>';
						print '<tr>';
							print '<th align="center">'.$langs->trans('ecv_permis_type').'</th>';
							print '<th align="center">'.$langs->trans('ecv_annee_acquisition').'</th>';
							print '<th align="center" id="action">'.$langs->trans('Action').'</th>';
						print '</tr>';
					print '</thead>';
					print '<tbody id="new_permis"><input name="id_ecv" type="hidden" value="'.(int) $id_ecv.'">';
					print '</tbody>';
				print '</table>';
			print '</div>';
		print '</div>';
		print '<div style="float: right; margin: 8px;">';
			if ($canwrite) print '<a  class="butAction" id="nouveau" style="background-color:#3c4664; color:white" > '.$langs->trans('New').' </a>';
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
        	$('.titre_ecv').html('<?php echo dol_escape_js($langs->trans("Nouveau_permis")); ?>');
			$('.nouveau').show();
			$('#valider').show();
            $id=$('#new_permis tr').length+1;
			// console.log($id);
           		$.ajax({
           			url:"<?php echo dol_escape_js(dol_buildpath('/sghr/cv/licenses/data_permis.php?data=select',2)); ?>",
		            type:"POST",
		            data:{'permis_id':$id},
		            success:function(data){
		                $('#select_permis_'+$id).html(data);
		            }
           		})
            	$('#new_permis').append('<tr > <input name="action"  type="hidden" value="create"><td align="center"><input type="text" style="width:95%;" name="permis_new['+$id+'][type]" value="" autocomplete="off"/></td> <td align="center"><input type="number" style="width:60px;" name="permis_new['+$id+'][year]" value="'+<?php echo date('Y'); ?>+'" autocomplete="off"/></td><td style="width:10%" align="center"><img src="<?php echo dol_escape_js(DOL_MAIN_URL_ROOT.'/theme/md/img/delete.png'); ?>" class="img_delete" onclick="delete_tr(this);"></td></tr>');
            $('.select_permis').select2();
        });

        $('.img_edit').click(function(){
        	$('#action').html('<?php echo dol_escape_js($langs->trans("Modify")); ?>');
        	$('.titre_ecv').html('Détails permis');
			$('.nouveau').show();
			$('#nouveau').hide();
			$('#valider').hide();
			$id=$(this).data('id');
			$.ajax({
				data:{'permis_id':$id},
				url:"<?php echo dol_escape_js(dol_buildpath('/sghr/cv/licenses/data_permis.php?data=edit',2)); ?>",
				type:'POST',
				success:function(data){
					$('#new_permis').html(data);
				}
			});
		});
	});
	function delete_tr(tr){
		$(tr).parent().parent().remove();
	}

</script>
<style type="text/css">
	
</style>
<?php
// close the tab box opened by dol_get_fiche_head()
if (!empty($id_ecv)) {
	print dol_get_fiche_end();
}

llxFooter();