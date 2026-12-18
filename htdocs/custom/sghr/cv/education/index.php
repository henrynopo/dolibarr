<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }


// Entry gate: module enabled, internal user only, cv read right (checked before any data access).
if (!isModEnabled('sghr')) accessforbidden();
if (empty($user->id) || $user->socid > 0) accessforbidden();
dol_include_once('/sghr/lib/sghr.lib.php');
if (!$user->admin && !sghr_user_has_right($user, 'cv->read')) accessforbidden();

dol_include_once('/sghr/cv/class/Cv.class.php');
dol_include_once('/sghr/cv/class/CvEducation.class.php');
dol_include_once('/core/class/html.form.class.php');
dol_include_once('/sghr/cv/lib/cv.lib.php');


$langs->load('cv@sghr');
$langs->load('sghr@sghr'); // InvalidToken

$modname = $langs->trans("ecv_formations");

// Initial Objects
$cvProfile  = new Cv($db);
$CvEducation = new CvEducation($db);
$form           = new Form($db);

$var 				= true;
$sortfield 			= GETPOST('sortfield', 'aZ09') ? GETPOST('sortfield', 'aZ09') : "rowid";
// Only real columns of the table can be used to sort
if (!in_array($sortfield, array('rowid', 'etablissement', 'intitule', 'filiere', 'niveau', 'debut', 'fin'), true)) $sortfield = 'rowid';
$sortorder 			= preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : "DESC";
$id 				= (int) GETPOST('id', 'int');
$action   			= GETPOST('action', 'aZ09');

// The cv read right is enforced by the entry gate above.

// Write/delete actions need their own right and a valid CSRF token, never the READ right alone.
$sghr_write_action = strtolower((string) GETPOST('action', 'aZ09'));
if ($sghr_write_action === '' && isset($action) && is_string($action)) $sghr_write_action = strtolower(trim($action));
$sghr_is_post = (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST');
dol_include_once('/sghr/lib/sghr.lib.php');
if (in_array($sghr_write_action, array('add', 'edit', 'create', 'update'), true) && !$user->admin && !sghr_user_has_right($user, 'cv->write')) accessforbidden();
if (in_array($sghr_write_action, array('delete', 'confirm_delete'), true) && !$user->admin && !sghr_user_has_right($user, 'cv->delete')) accessforbidden();
// The token is checked below, once $action is known: a bad token never kills the page, the action is just skipped
$sghr_needs_token = in_array($sghr_write_action, array('create', 'update'), true) || ($sghr_is_post && $sghr_write_action === 'edit'); // confirm_delete is checked apart: the core confirm box (Form::formconfirm) sends it as a GET carrying the token

$id_ecv = (int) GETPOST('id_ecv', 'int');
$id = (int) GETPOST('id', 'int');
$action = GETPOST('action', 'aZ09');
if (($sghr_needs_token && ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyToken(GETPOST('token', 'aZ09')))) || ($sghr_write_action === 'confirm_delete' && !verifyToken(GETPOST('token', 'aZ09')))) {
	setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	$action = '';
}
$request_method = $_SERVER['REQUEST_METHOD'];

if ($action == 'create' && $request_method === 'POST') {
	$formations = GETPOST('formations');
	if (!is_array($formations)) {
		$formations = array();
	}
	$id_ecv = (int) GETPOST('id_ecv', 'int');
	if ($id_ecv <= 0 || $cvProfile->fetch($id_ecv) <= 0) {		// unknown CV or CV of another entity: nothing to attach to
		setEventMessages($langs->trans('Error'), null, 'errors');
		header('Location: index.php?id_ecv='.(int) $id_ecv);
		exit;
	}
	// print_r($formations);die;
	foreach ($formations as $key => $value) {
		if (!is_array($value)) {
			continue;
		}
		$etablissement = cvCleanText(isset($value['etablissement']) ? $value['etablissement'] : '');
		$filiere = cvCleanText(isset($value['filiere']) ? $value['filiere'] : '');
		$intitule = cvCleanText(isset($value['intitule']) ? $value['intitule'] : '');
		$niveau = cvCleanText(isset($value['niveau']) ? $value['niveau'] : '');
		// dates are optional here, but must be valid dd/mm/YYYY values when filled
		$debut = cvDateDmyToSql(isset($value['debut']) ? $value['debut'] : '');
		$fin = cvDateDmyToSql(isset($value['fin']) ? $value['fin'] : '');
		if (($debut === '' && !empty($value['debut'])) || ($fin === '' && !empty($value['fin']))) {
			setEventMessages($langs->trans('ErrorFieldFormat'), null, 'errors');
			continue;
		}
		/* legacy explode() based date parsing, replaced by cvDateDmyToSql() above:
			$date_d = explode('/',$value['debut']);
		    $debut = $date_d[2]."-".$date_d[1]."-".$date_d[0];
		}

		if(!empty($value['fin'])){
	    	$date_f = explode('/',$value['fin']);
	    	$fin = $date_f[2]."-".$date_f[1]."-".$date_f[0];
		*/
     	if(!empty($value['no_jours'])){
	    	$nosjours=1;
	    }else
	    	$nosjours=0;

		$data =  array( 
	        'etablissement' =>  $etablissement,
	        'debut'    	   	=>  $debut,
	        'fin'      	   	=>  $fin,
	        'niveau'  	   	=>  $niveau,
	        'filiere' 		=>  $filiere,
	        'intitule'      =>  $intitule,
	        'fk_ecv'   	    =>  $id_ecv,
	        'nosjours'      =>  $nosjours,
	        'fk_user'  	    =>  $cvProfile->fk_user,
	        'entity'  	    =>  (int) $conf->entity,
	    );
		$isvalid = $CvEducation->create($data, 1);
		
	}
    header('Location: index.php?id_ecv='.(int) $id_ecv);
    exit;
}

if ($action == 'edit' && $request_method === 'POST') {
    $niveau = GETPOST('niveau');
    $filiere = trim(GETPOST('filiere'));
    $intitule = trim(GETPOST('intitule'));
    $etablissement = trim(GETPOST('etablissement'));
    $niveau = GETPOST('niveau');
    $no_jours = GETPOST('no_jours');
    $debut = cvDateDmyToSql(GETPOST('debut'));

    $fin = cvDateDmyToSql(GETPOST('fin'));
    if ((GETPOST('debut') !== '' && $debut === '') || (GETPOST('fin') !== '' && $fin === '')) {	// a filled date must be a valid dd/mm/YYYY
        setEventMessages($langs->trans('ErrorFieldFormat'), null, 'errors');
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }
    if ($cvProfile->fetch($id_ecv) <= 0) {		// unknown CV or CV of another entity
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }

    $entity  = (int) $conf->entity;	// never taken from the request: the row stays in the current entity

    	
    // (CV already fetched and checked above)
    if(!empty($no_jours)){
    	$nojours=1;
    }else
    	$nojours=0;
    $data =  array( 
        'etablissement'  =>  $etablissement,
        'debut'    	     =>  $debut,
        'fin'      	     =>  $fin,
        'filiere'  	     =>  $filiere,	
        'niveau'         =>  $niveau,	
        'intitule'       =>  $intitule,	
        'fk_ecv'   	     =>  $id_ecv,
	    'nosjours'       =>  $nojours,
        'fk_user'  	     =>  $cvProfile->fk_user,
        'entity'  	     =>  $entity,
    );


    $isvalid = $CvEducation->update($id, $data);
    if ($isvalid > 0) {
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    } 
}

$filter = '';
if (!empty($id_ecv)) {
	if ($cvProfile->fetch($id_ecv) > 0) {
		$filter .= " AND fk_ecv = ".(int) $id_ecv." AND fk_user = ".(int) $cvProfile->fk_user;
	} else {
		$filter .= " AND fk_ecv = -1";	// unknown CV or CV of another entity: nothing to list
	}
}

// print_r($filter);

$limit 	= $conf->liste_limit+1;

$page 	= GETPOST("page",'int');
$page = is_numeric($page) ? $page : 0;
$page = (int) $page;
if ($page < 0) $page = 0;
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
	// (the delete() method is itself restricted to the current entity)
    $CvEducation_found = ($CvEducation->fetch($id) > 0);
    $error = $CvEducation_found ? $CvEducation->delete() : -1;
    if ($error == 1) {
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }
    else {      
        setEventMessages($langs->trans('Error'), $CvEducation->errors, 'errors');
        header('Location: index.php');
        exit;
    }
}

$nbrtotal = $CvEducation->fetchAll($sortorder, $sortfield, $limit, $offset, $filter);

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);


print_barre_liste($modname, $page, dol_escape_htmltag($_SERVER["PHP_SELF"]), "", $sortfield, $sortorder, "", max(0, (int) $nbrtotal), '');
if( ($id && empty($action)) || $action == "delete" ){

    if($action == "delete"){
        print $form->formconfirm("index.php?id=".(int) $id."&id_ecv=".(int) $id_ecv, $langs->trans('Confirmation'), $langs->trans('msgconfirmdelet'), "confirm_delete", '', 0, 1);
    }
}
if(!empty($id_ecv)){
	$head = ecvAdminPrepareHead($id_ecv);
    print dol_get_fiche_head($head,'formations','',	0,"CvEducation@CvEducation");
}

print '<form method="get" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" class="form_ecv">'."\n";
print '<input name="pagem" type="hidden" value="'.(int) $page.'">';
print '<input name="offsetm" type="hidden" value="'.(int) $offset.'">';
print '<input name="limitm" type="hidden" value="'.(int) $limit.'">';
print '<input name="filterm" type="hidden" value="'.dol_escape_htmltag($filter).'">';
print '<input name="id_ecv" type="hidden" value="'.(int) $id_ecv.'">';



print '<table id="table-1" class="noborder" style="width: 100%;" >';
print '<thead>';

print '<tr class="liste_titre">';


field($langs->trans("ecv_etablissement_formation"),'etablissement_formation');
field($langs->trans("ecv_niveau"),'ecv_niveau');
field($langs->trans("ecv_intitule_formation"),'ecv_intitule_formation');
field($langs->trans("ecv_filiere"),'ecv_filiere');
field($langs->trans("ecv_debut_formation"),'ecv_debut_formation');
field($langs->trans("ecv_fin_formation"),'ecv_fin_formation');
print '<th align="center">'.$langs->trans("Action").'</th>';


print '</tr>';

print '</thead><tbody>';
	$colspn = 7;
	
		$bc = array(0 => 'class="pair"', 1 => 'class="impair"');
		$cv_niveaux = array('Qualifiant', 'Bac', 'Bac+1', 'Bac+2', 'Bac+3', 'Bac+4', 'Bac+5', 'Master_specialisé', 'Master_recherche', 'Doctorat');
		$canwrite = ($user->admin || sghr_user_has_right($user, 'cv->write'));
		$candelete = ($user->admin || sghr_user_has_right($user, 'cv->delete'));
		if (count($CvEducation->rows) > 0) {
			for ($i=0; $i < count($CvEducation->rows) ; $i++) {
				$var = !$var;
				$item = $CvEducation->rows[$i];

				// $d=explode(' ', $item->debut);
				$debut = cvFormatDmy($item->debut);
		    	// $debut = $date_d[2]."/".$date_d[1]."/".$date_d[0];

		    	// $f=explode(' ', $item->fin);
				$fin = cvFormatDmy($item->fin);
		    	// $fin = $date_f[2]."/".$date_f[1]."/".$date_f[0];

				print '<tr '.$bc[$var].' >';
		    		print '<td align="left" style=""> '.dol_escape_htmltag($item->etablissement).'</td>';
		    		print '<td align="center" style="">'.cvTransAllowed($item->niveau, $cv_niveaux).'</td>';
		    		print '<td align="left" style="">'.dol_escape_htmltag($item->intitule).'</td>';
		    		print '<td align="left" style="">'.dol_escape_htmltag($item->filiere).'</td>';
		    		print '<td align="center" style="">'.$debut.'</td>';
		    		print '<td align="center" style="">';
		    		if($item->nosjours == 1){
		    			print 'Nos jours';
		    		}elseif($item->nosjours == 0)
		    			print $fin;
		    		print '</td>';
					print '<td align="center" style="width:10%; ">';
					if ($canwrite) {
						print '<img src="'.dol_buildpath('/sghr/cv/images/edit.png', 2).'" class="img_edit" data-id="'.(int) $item->id.'">  ';
					}
					if ($candelete) {
						print '<a href="./index.php?id='.(int) $item->id.'&amp;action=delete&amp;id_ecv='.(int) $id_ecv.'" ><img src="'.DOL_MAIN_URL_ROOT.'/theme/md/img/delete.png" class="img_delete"></a>';
					}
					print '</td>';
				print '</tr>';
			}
		}
		else{
			print '<tr><td align="center" colspan="'.$colspn.'">'.$langs->trans("NoResults").'</td></tr>';
		}

print '</tbody></table></form><br><br>';

	print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="form_ecv"><input type="hidden" name="token" value="'.newToken().'">';
		print '<div class="nouveau" style="display:none">';
			print '<div style="background-color:#3c4664;padding:8px; color:white" width="100%" class="titre_ecv">Détails d\'une expérience';
			print '</div>';
			print '<div>';
				print '<table id="exp" width="100%" cellpadding="5px"; cellspadding="5px">';
					print '<thead>';
						print '<tr>';
							print '<th align="center">'.$langs->trans('ecv_etablissement_formation').'</th>';
							print '<th align="center">'.$langs->trans('ecv_niveau').'</th>';
							print '<th align="center">'.$langs->trans('ecv_intitule_formation').'</th>';
							print '<th align="center">'.$langs->trans('ecv_filiere').'</th>';
							print '<th align="center">'.$langs->trans('ecv_debut_formation').'</th>';
							print '<th align="center">'.$langs->trans('ecv_fin_formation').'</th>';
							print '<th align="center" id="action">'.$langs->trans('Action').'</th>';
						print '</tr>';
					print '</thead>';
					print '<tbody id="tr_formations"><input name="id_ecv" type="hidden" value="'.(int) $id_ecv.'">';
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


$Qualifiant = preg_replace('/\s\s+/', '', $langs->trans("Qualifiant")." ");
$Master_recherche = preg_replace('/\s\s+/', '', $langs->trans("Master_recherche")." ");
$Master_recherche = preg_replace('/\s\s+/', '', $langs->trans("Master_recherche")." ");


?>
<script>
	$(document).ready(function() {
		$('.fiche').find('.tabBar').removeClass('tabBarWithBottom');
		$( ".datepickerecvmod" ).datepicker({
	    	dateFormat: 'dd/mm/yy'
		});
	    $('#select_projet').select2();
	    $('#select_tache').select2();
		$('#select_onechambre>select').select2();

		var $txtform = '';
		$('#nouveau').click(function(){
			$txtform = '';
        	$('#action').html('<?php echo dol_escape_js($langs->trans("Delete")); ?>');
        	$('.titre_ecv').html('<?php echo dol_escape_js($langs->trans("ecv_nouveau_formation")); ?>');
			$('.nouveau').show();
			$('#valider').show();
			$id=$('#tr_formations tr').length+1; 

			$txtform += '<tr><td><input name="action" type="hidden" value="create"><input type="text" name="formations['+$id+'][etablissement]" autocomplete="off" style="width:95%" /></td> <td style="width:10%;"> <select class="niveau flat" id="niveau" name="formations['+$id+'][niveau]" ><option value="0" ></option><option value="Qualifiant"  ><?php echo dol_escape_js($Qualifiant); ?></option><option value="Bac" >Bac</option> <option value="Bac+1" >Bac+1</option><option value="Bac+2" >Bac+2</option><option value="Bac+3" >Bac+3</option><option value="Bac+4" >Bac+4</option><option value="Bac+5" >Bac+5</option><option value="Master_specialisé" ><?php echo dol_escape_js($Master_recherche); ?></option><option value="Master_recherche" ><?php echo dol_escape_js($Master_recherche); ?></option> <option value="Doctorat" >Doctorat</option></select> </td> <td ><input type="text"  name="formations['+$id+'][intitule]" autocomplete="off" style="width:95%" /></td> <td><input type="text"  name="formations['+$id+'][filiere]" autocomplete="off" style="width:95%" /></td><td style="width:8%;"><input type="text" name="formations['+$id+'][debut]" class="datepickerecvmod debut" value="<?php echo date('d/m/Y'); ?>" onchange="MinDate(this);" autocomplete="off" /></td> <td style="width:8%;"><input type="text" name="formations['+$id+'][fin]" value="<?php echo date('d/m/Y'); ?>" class="datepickerecvmod fin" onchange="MaxDate(this);" autocomplete="off" /><div align="center"><label><input type="checkbox" name="formations['+$id+'][no_jours]" onchange="no_jourss(this);"> <b class="nos_jour"><?php echo dol_escape_js($langs->trans("ecv_no_jours")); ?></b></label></div> </td><td align="center"><img src="<?php echo dol_escape_js(DOL_MAIN_URL_ROOT.'/theme/md/img/delete.png'); ?>" class="img_delete" onclick="delete_tr(this);"></td></tr>';

			$txtform = $txtform.replace( /[\r\n]+/gm, "" );
			$('#tr_formations').append($txtform);

			$( ".datepickerecvmod" ).datepicker({
		    	dateFormat: 'dd/mm/yy'
			});
			// $(".niveau").select2()
		});

		$('.img_edit').click(function(){
        	$('#action').html('<?php echo dol_escape_js($langs->trans("Modify")); ?>');
        	$('.titre_ecv').html('<?php echo dol_escape_js($langs->trans("ecv_detail_formation")); ?>');
			$('.nouveau').show();
			$('#valider').hide();
			$('#nouveau').hide();
			$id=$(this).data('id');
			$.ajax({
				data:{'id':$id},
				url:"<?php echo dol_escape_js(dol_buildpath('/sghr/cv/education/data_edit.php',2)) ;?>",
				type:'POST',
				success:function(data){
					$('#tr_formations').html(data);
            		no_jourss('#no_jours');
					textarea_autosize();
				}
			});
		});

		$( ".datepickerecvmod" ).datepicker({
	    	dateFormat: 'dd/mm/yy'
		});

	});
	function delete_tr(tr){
		$(tr).parent().parent().remove();
	}

	function MaxDate(max) {
		$max=$(max).val();
		$(max).parent().parent().find('.debut').datepicker( "option", "maxDate", $max );
	}

	function MinDate(min) {
		$min=$(min).val();
		$(min).parent().parent().find('.fin').datepicker( "option", "minDate", $min );
	}
	function textarea_autosize(){
	  	$(".form_ecv textarea").each(function(textarea) {
		    $(this).height($(this)[0].scrollHeight);
		    $(this).css('resize', 'none');
		});
	}
	
	function no_jourss(check){
		$checked_=$(check).prop('checked');
		if($checked_ == true){
			$(check).parent().parent().parent().find('.fin').hide();
		}else
			$(check).parent().parent().parent().find('.fin').show();
		
	}

</script>

<?php

// close the tab box opened by dol_get_fiche_head()
if (!empty($id_ecv)) {
	print dol_get_fiche_end();
}
llxFooter();