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
dol_include_once('/sghr/cv/class/CvCertificate.class.php');
dol_include_once('/core/class/html.form.class.php');
dol_include_once('/sghr/cv/lib/cv.lib.php');

require_once DOL_DOCUMENT_ROOT.'/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

$langs->load('cv@sghr');
$langs->load('sghr@sghr'); // InvalidToken

$modname = $langs->trans("ecv_certificats");

// Initial Objects
$cvProfile  = new Cv($db);
$CvCertificate = new CvCertificate($db);
$form           = new Form($db);

$var 				= true;
$sortfield 			= GETPOST('sortfield', 'aZ09') ? GETPOST('sortfield', 'aZ09') : "rowid";
// Only real columns of the table can be used to sort
if (!in_array($sortfield, array('rowid', 'etablissement', 'intitule', 'debut', 'fin'), true)) $sortfield = 'rowid';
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
	$certificats = GETPOST('certificats');
	if (!is_array($certificats)) {
		$certificats = array();
	}
	$id_ecv = (int) GETPOST('id_ecv', 'int');
	if ($id_ecv <= 0 || $cvProfile->fetch($id_ecv) <= 0) {		// unknown CV or CV of another entity: nothing to attach to
		setEventMessages($langs->trans('Error'), null, 'errors');
		header('Location: index.php?id_ecv='.(int) $id_ecv);
		exit;
	}
	foreach ($certificats as $key => $value) {
		if (!is_array($value)) {
			continue;
		}
		$etablissement = cvCleanText(isset($value['etablissement']) ? $value['etablissement'] : '');
		$intitule = cvCleanText(isset($value['intitule']) ? $value['intitule'] : '');
		$description = cvCleanText(isset($value['description']) ? $value['description'] : '');
		$debut = cvDateDmyToSql(isset($value['debut']) ? $value['debut'] : '');
		$fin = cvDateDmyToSql(isset($value['fin']) ? $value['fin'] : '');

		$data =  array( 
	        'etablissement' =>  $etablissement,
	        'debut'    	   	=>  $debut,
	        'fin'      	   	=>  $fin,
	        'description'  	=>  $description,
	        'intitule'      =>  $intitule,
	        'fk_ecv'   	    =>  $id_ecv,
	        'fk_user'  	    =>  $cvProfile->fk_user,
	        'entity'  	    =>  (int) $conf->entity,
	    );
		$isvalid =  $CvCertificate->create($data, 1);
		if ($isvalid > 0) {
			if (isset($_FILES['certificats']['name'][$key]) && $_FILES['certificats']['name'][$key] !== '') { 
	            $TFile = $_FILES['certificats'];
				// validate the uploaded copy (real upload, extension allow-list, content check) and never trust its name
				$copie_name = cvValidateDocumentUpload($TFile['tmp_name'][$key], $TFile['name'][$key]);
				$copie = array('copie' => $copie_name);
	            $upload_dir = DOL_DATA_ROOT.'/ecv/'.(int) $id_ecv.'/certificates/'.(int) $isvalid.'/';
	            if ($copie_name === '') {
					setEventMessages($langs->trans('ErrorFieldFormat').' ('.$langs->trans('ecv_copie').')', null, 'errors');
				} elseif (dol_mkdir($upload_dir) >= 0)
	            {
	                $destfull = $upload_dir.$copie_name;
	                $info     = pathinfo($destfull); 
	                
	                $filname    = dol_sanitizeFileName($copie_name,'');
	                $destfull   = $info['dirname'].'/'.$filname;
	                $destfull   = dol_string_nohtmltag($destfull);
	                $resupload  = dol_move_uploaded_file($TFile['tmp_name'][$key], $destfull, 0, 0, (int) $TFile['error'][$key], 0);
					if (is_string($resupload) || $resupload <= 0) {
						setEventMessages($langs->trans('Error').' ('.$langs->trans('ecv_copie').')', null, 'errors');
						$copie = array();
					}
	                // no need to fetch the row again before updating it
                    if (!empty($copie)) { $CvCertificate->update($isvalid, $copie); }
	            }
	        }
	    }
	}
    header('Location: index.php?id_ecv='.(int) $id_ecv);
    exit;
}

if ($action == 'edit' && $request_method === 'POST') {
    $intitule = trim(GETPOST('intitule'));
    $description = trim(GETPOST('description'));
    $etablissement = trim(GETPOST('etablissement'));

    $entity      = (int) $conf->entity;	// never taken from the request: the row stays in the current entity

    $date_d = explode('/',GETPOST('debut'));
    $debut  = cvDateDmyToSql(GETPOST('debut'));

    $date_f = explode('/',GETPOST('fin'));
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
    
    // (CV already fetched and checked above)
    $data =  array( 
        'etablissement'  =>  $etablissement,
        'description'  	 =>  $description,	
        'intitule'       =>  $intitule,	
        'debut'    	     =>  $debut,
        'fin'      	     =>  $fin,	
        'fk_ecv'   	     =>  $id_ecv,
        'fk_user'  	     =>  $cvProfile->fk_user,
        'entity'  	     =>  $entity,
    );
    $isvalid = $CvCertificate->update($id, $data);
    if ($isvalid > 0) {
    	$CvCertificate->fetch($id);
    	if (isset($_FILES['copie']['name']) && $_FILES['copie']['name'] !== '') {
		    $dir = DOL_DATA_ROOT.'/ecv/'.(int) $id_ecv.'/certificates/'.(int) $id.'/';
			// validate the uploaded copy (real upload, extension allow-list, content check) and never trust its name
				$copie_name = cvValidateDocumentUpload($_FILES['copie']['tmp_name'], $_FILES['copie']['name']);
				$copie = array('copie' => $copie_name);
				if ($copie_name === '') {
					setEventMessages($langs->trans('ErrorFieldFormat').' ('.$langs->trans('ecv_copie').')', null, 'errors');
				}
				$oldcopie = (string) $CvCertificate->copie;
				$removeoldfile = false;
	    	if ($copie_name !== '' && $oldcopie !== '' && $oldcopie !== $copie_name && basename($oldcopie) === $oldcopie && is_file($dir.$oldcopie)) {
	            $file = $dir.$oldcopie;
	            $removeoldfile = true;	// removed below, only once the new file has been stored
	        }
		    $TFile = $_FILES['copie'];
	       if ($copie_name !== '' && dol_mkdir($dir) >= 0)
	        {
	            $destfull = $dir.$copie_name;
	            $info     = pathinfo($destfull); 
	            
	            $filname    = dol_sanitizeFileName($copie_name,'');
	            $destfull   = $info['dirname'].'/'.$filname;
	            $destfull   = dol_string_nohtmltag($destfull);
	            $resupload  = dol_move_uploaded_file($TFile['tmp_name'], $destfull, 0, 0, (int) $TFile['error'], 0);
	            if (is_string($resupload) || $resupload <= 0) {
					setEventMessages($langs->trans('Error').' ('.$langs->trans('ecv_copie').')', null, 'errors');
				} else {
					if ($removeoldfile && is_file($file)) {
						unlink($file);	// the previous file has been replaced
					}
					if (!empty($copie)) {
						$CvCertificate->update($id, $copie);
					}
				}
	        }
    	}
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

$limit 	= $conf->liste_limit+1;

$page 	= GETPOST("page",'int');
$page = (int) $page;
if ($page < 0) $page = 0;	// no "show all" mode on this list
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;



$nbrtotal = $CvCertificate->fetchAll($sortorder, $sortfield, $limit, $offset, $filter);
if ($action == 'confirm_delete' && GETPOST('confirm') == 'yes' ) {
    
    if (!$id || $id <= 0) {
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: ./index.php?id_ecv='.(int) $id_ecv);
        exit;
    }

    $page  = (int) GETPOST('page', 'int');
    $id_ecv = (int) GETPOST('id_ecv', 'int');
	$cvProfile->fetch($id_ecv);
    // delete() works on the fetched row: a failed fetch (unknown row or row of another entity) is an error, never a success
    $error = ($CvCertificate->fetch($id) > 0) ? $CvCertificate->delete() : -1;
    if ($error == 1 && !empty($id_ecv)) {
        // the uploaded copy of the deleted certificate is removed with it
        $dir = DOL_DATA_ROOT.'/ecv/'.(int) $id_ecv.'/certificates/'.(int) $id.'/';
        if (is_dir($dir)) {
            dol_delete_dir_recursive($dir);
        }
    }
    if ($error == 1) {
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }
    else {      
        setEventMessages($langs->trans('Error'), $CvCertificate->errors, 'errors');
        header('Location: index.php');
        exit;
    }
}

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
    print dol_get_fiche_head($head,'certificats','',	0,"CvCertificate@CvCertificate");
}

print '<form method="get" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" class="certifcecv form_ecv">'."\n";
print '<input name="pagem" type="hidden" value="'.(int) $page.'">';
print '<input name="offsetm" type="hidden" value="'.(int) $offset.'">';
print '<input name="limitm" type="hidden" value="'.(int) $limit.'">';
print '<input name="filterm" type="hidden" value="'.dol_escape_htmltag($filter).'">';
print '<input name="id_ecv" type="hidden" value="'.(int) $id_ecv.'">';


print '<table id="table-1" class="noborder" style="width: 100%;" >';
print '<thead>';

print '<tr class="liste_titre">';


field($langs->trans("ecv_etablissement_certificat"),'etablissement_certificat');
field($langs->trans("ecv_intitule_certificat"),'intitule_certificat');
field($langs->trans("ecv_debut_certificat"),'debut');
field($langs->trans("ecv_fin_certificat"),'fin');
field($langs->trans("ecv_description_certificat"),'description_certificat');
field($langs->trans("ecv_copie"),'copie');
print '<th align="center">'.$langs->trans("Action").'</th>';


print '</tr>';

print '</thead><tbody>';
	$colspn = 7;

	
$bc = array(0 => 'class="pair"', 1 => 'class="impair"');	// line styles (the legacy code relied on an undefined $bc)
		$canwrite = ($user->admin || sghr_user_has_right($user, 'cv->write'));
		$candelete = ($user->admin || sghr_user_has_right($user, 'cv->delete'));
		if (count($CvCertificate->rows) > 0) {
			for ($i=0; $i < count($CvCertificate->rows) ; $i++) {


				$var = !$var;
				$item = $CvCertificate->rows[$i];
    			// (the legacy Cv fetch done once per row has been removed: its result was never used)

				$debut = cvFormatDmy($item->debut);
					$fin = cvFormatDmy($item->fin);
				// (date formatted above)
		    	//

		    	// (dates formatted above)
				//
		    	//

				print '<tr '.$bc[$var].' >';
		    		print '<td align="left" style="width:20%"> '.dol_escape_htmltag($item->etablissement).'</td>';
		    		print '<td align="left" style="width:10%"> '.dol_escape_htmltag($item->intitule).'</td>';
		    		print '<td align="center" style="width:10%"> '.$debut.'</td>';
		    		print '<td align="center" style=""> '.$fin.'</td>';
		    		print '<td align="left" style="width:30%; text-align:justify;"> '.nl2br(dol_escape_htmltag($item->description, 0, 1)).'</td>';
					print '<td align="center" style="width:20%">';
					print '<div id="wrapper"> <ul>';
				        if($item->copie){
				        	print '<li>';
                            	$minifile = basename((string) $item->copie);  
	                            $dt_files = getAdvancedPreviewUrl('ecv', (int) $item->fk_ecv.'/certificates/'.(int) $item->rowid.'/'.urlencode($minifile), 1, '&entity='.(int) $conf->entity);

                            // getAdvancedPreviewUrl() returns an empty array when the file type is not allowed for preview
                            if (is_array($dt_files) && !empty($dt_files['url'])) {

	                            print ' <a href="'.dol_escape_htmltag($dt_files['url']).'" class="'.dol_escape_htmltag($dt_files['css']).'" target="'.dol_escape_htmltag($dt_files['target']).'" mime="'.dol_escape_htmltag($dt_files['mime']).'">' ;
	                                print '<img class="photo" title="'.dol_escape_htmltag($minifile).'" alt="Fichier binaire" src="'.DOL_URL_ROOT.'/viewimage.php?modulepart=ecv&amp;entity='.(int) $conf->entity.'&amp;file='.urlencode((int) $item->fk_ecv.'/certificates/'.(int) $item->rowid.'/'.$minifile).'&amp;perm=download" border="0" name="image" >';
	                            print '</a> ';
                            }
	                        print '</li>';
				        }
				        print '</ul></div>';
				        print '</td>';
		    		print '<td align="center" style="width:10%; ">';
		    			if ($canwrite) {
		    			print '<img src="'.dol_buildpath('/sghr/cv/images/edit.png',2).'" class="img_edit" data-id="'.(int) $item->id.'">  ';
		    			}
		    			if ($candelete) {
		    			print '<a href="./index.php?id='.(int) $item->id.'&amp;action=delete&amp;id_ecv='.(int) $id_ecv.'" ><img src="'.DOL_MAIN_URL_ROOT.'/theme/md/img/delete.png" class="img_delete"></a>';
		    			}
		    		print'</td>';
				print '</tr>';
			}
		}else{
			print '<tr><td align="center" colspan="'.$colspn.'">'.$langs->trans("NoResults").'</td></tr>';
		}

print '</tbody></table></form><br><br>';

	print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="certifcecv form_ecv"><input type="hidden" name="token" value="'.newToken().'">';
		print '<div class="nouveau" style="display:none">';
			print '<div style="background-color:#3c4664;padding:8px; color:white" width="100%" class="titre_ecv">Détails d\'un certificat';
			print '</div>';
			print '<div>';
				print '<table id="exp" width="100%" cellpadding="5px"; cellspadding="5px">';
					print '<thead>';
						print '<tr>';
							print '<th align="center">'.$langs->trans('ecv_etablissement_certificat').'</th>';
							print '<th align="center">'.$langs->trans('ecv_intitule_certificat').'</th>';
							print '<th align="center">'.$langs->trans('ecv_debut_certificat').'</th>';
							print '<th align="center">'.$langs->trans('ecv_fin_certificat').'</th>';
							print '<th align="center">'.$langs->trans('ecv_description_certificat').'</th>';
							print '<th align="center">'.$langs->trans('ecv_copie').'</th>';
							print '<th align="center" id="action">'.$langs->trans('Action').'</th>';
						print '</tr>';
					print '</thead>';
					print '<tbody id="tr_certificats"><input name="id_ecv" type="hidden" value="'.$id_ecv.'">';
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
    print '<div id="lightbox" style="display:none;"><p>X</p><div id="content"><img src="" /></div></div>';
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
		$( ".datepickerecvmod" ).datepicker({
	    	dateFormat: 'dd/mm/yy'
		});
	    $('#select_projet').select2();
	    $('#select_tache').select2();

		$('#select_onechambre>select').select2();

		$('#nouveau').click(function(){
        	$('#action').html('<?php echo dol_escape_js($langs->trans("Delete")); ?>');
        	$('.titre_ecv').html('<?php echo dol_escape_js(trim(preg_replace('/\s\s+/', '', $langs->trans("ecv_nouveau_certificat")))); ?>');
			$('.nouveau').show();
			$('#valider').show();
			$id=$('#tr_certificats tr').length+1; 
			$('#tr_certificats').append('<tr><td><input name="action" type="hidden" value="create"><input type="text" name="certificats['+$id+'][etablissement]" autocomplete="off" style="width:95%" /></td>  <td ><input type="text"  name="certificats['+$id+'][intitule]" autocomplete="off" style="width:95%" /></td> <td style="width:8%;"><input type="text" name="certificats['+$id+'][debut]"  value="<?php echo date('d/m/Y') ?>" class="datepickerecvmod debut" onchange="MinDate(this);" autocomplete="off" /></td> <td style="width:8%;"><input type="text" name="certificats['+$id+'][fin]" class="datepickerecvmod fin"  value="<?php echo date('d/m/Y') ?>" onchange="MaxDate(this);" autocomplete="off" /></td><td><textarea type="text" name="certificats['+$id+'][description]" autocomplete="off" style="width:95%" ></textarea></td><td><input type="file" accept="image/*" class="copie" id="copie" name="certificats['+$id+']" style="display:none;" autocomplete="off"/><a class="butAction" id="upload" onclick="getcopie(this);" style="background-color:#3c4664; color:white; float: right;" > Upload </a></td><td align="center"><img src="<?php echo dol_escape_js(DOL_MAIN_URL_ROOT.'/theme/md/img/delete.png'); ?>" class="img_delete" onclick="delete_tr(this);"></td></tr>');
			$( ".datepickerecvmod" ).datepicker({
		    	dateFormat: 'dd/mm/yy'
			});
			$(".niveau").select2()
		});

		$('.img_edit').click(function(){
        	$('#action').html('<?php echo dol_escape_js($langs->trans("Modify")); ?>');
        	$('.titre_ecv').html('<?php echo dol_escape_js(trim(preg_replace('/\s\s+/', '', $langs->trans("ecv_detail_certificat")))); ?>');
			$('.nouveau').show();
			$('#nouveau').hide();
			$('#valider').hide();
			$id=$(this).data('id');
			$.ajax({
				data:{'id':$id},
				url:"<?php echo dol_escape_js(dol_buildpath('/sghr/cv/certificates/data_edit.php',2)) ?>",
				type:'POST',
				success:function(data){
					$('#tr_certificats').html(data);
			   	}
			}); 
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
	}

	function MaxDate(max) {
		$max=$(max).val();
		$(max).parent().parent().find('.debut').datepicker( "option", "maxDate", $max );
	}

	function MinDate(min) {
		$min=$(min).val();
		$(min).parent().parent().find('.fin').datepicker( "option", "minDate", $min );
	}

	function getcopie(file) {
		$(file).parent().find('.copie').trigger('click');
		$(file).parent().find('span').text($(file).parent().find('.file').val());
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