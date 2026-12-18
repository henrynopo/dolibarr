<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }

require_once DOL_DOCUMENT_ROOT.'/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';


// Entry gate: module enabled, internal user only, cv read right (checked before any data access).
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0) accessforbidden();
if (!$user->admin && !$user->hasRight('sghr', 'cv', 'read')) accessforbidden();

dol_include_once('/sghr/lib/sghr.lib.php');
dol_include_once('/sghr/cv/class/Cv.class.php');
dol_include_once('/sghr/cv/class/CvExperience.class.php');
dol_include_once('/core/class/html.form.class.php');
dol_include_once('/sghr/cv/lib/cv.lib.php');

$langs->load('cv@sghr');
$langs->load('sghr@sghr');	// InvalidToken
$modname = $langs->trans("ecv_experiences");

// Initial Objects
$cvProfile  = new Cv($db);
$CvExperience = new CvExperience($db);
$form           = new Form($db);

$var 				= true;
$sortfield 			= GETPOST('sortfield', 'aZ09') ? GETPOST('sortfield', 'aZ09') : "rowid";
// Only real columns of the table can be used to sort
if (!in_array($sortfield, array('rowid', 'societe', 'debut', 'fin', 'description', 'profile_soc'), true)) $sortfield = 'rowid';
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


$limit 	= $conf->liste_limit+1;

$page 	= (int) GETPOST("page", 'int');
if ($page < 0) $page = 0;
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;
$id_ecv = (int) GETPOST('id_ecv', 'int');
$request_method = $_SERVER['REQUEST_METHOD'];
if (($sghr_is_write && ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyToken(GETPOST('token', 'aZ09')))) || ($sghr_write_action === 'confirm_delete' && !verifyToken(GETPOST('token', 'aZ09')))) {
	setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	$action = '';
}

if ($action == 'edit' && $request_method === 'POST') {
    $experiences = GETPOST('experiences');
    if (!is_array($experiences) || !isset($experiences[$id]) || !is_array($experiences[$id])) {		// the edited row must be present in the posted array
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }
    $experiences = $experiences[$id];
    if ($id <= 0 || $cvProfile->fetch($id_ecv) <= 0) {		// unknown CV or CV of another entity
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }
    $debutpost = (isset($experiences['debut']) && is_string($experiences['debut'])) ? $experiences['debut'] : '';
    $finpost = (isset($experiences['fin']) && is_string($experiences['fin'])) ? $experiences['fin'] : '';
    $debut = cvDateDmyToSql($debutpost);
    $fin = cvDateDmyToSql($finpost);
    if (($debutpost !== '' && $debut === '') || ($finpost !== '' && $fin === '')) {	// a filled date must be a valid dd/mm/YYYY
        setEventMessages($langs->trans('ErrorFieldFormat'), null, 'errors');
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }
    $entity  = (int) $conf->entity;	// never taken from the request: the row stays in the current entity

    $ar='';
    if(!empty($experiences['projets']))
        $ar = json_encode($experiences['projets']);
        if (!is_string($ar)) {	// invalid UTF-8 or too deep: stored as an empty list
            $ar = '';
        }
    	// (the project list is stored as JSON, the class escapes it for SQL; no addslashes())
    // (CV already fetched and checked above)
    // print_r($experiences['no_jours']);die();
    if(!empty($experiences['no_jours'])){
    $nosjours=1;
    }else
    $nosjours=0;
    
    $data =  array( 
        'societe'  	   =>  cvCleanText(isset($experiences['societe']) ? $experiences['societe'] : ''),
        'debut'    	   =>  $debut,
        'fin'      	   =>  $fin,
        'projets'  	   =>  $ar,
        'description'  =>  cvCleanText(isset($experiences['description']) ? $experiences['description'] : ''),	
        'fk_ecv'   	   => (int) $id_ecv,
	    'nosjours'     =>  $nosjours,
        'fk_user'  	   => (int) $cvProfile->fk_user,
        'entity'  	   =>  $entity,
    );
    $isvalid = $CvExperience->update($id, $data);
    if ($isvalid > 0) {
        $CvExperience->fetch($id);
        $upload_dir = DOL_DATA_ROOT.'/ecv/'.(int) $id_ecv.'/experiences/'.(int) $id.'/';
    	if (isset($_FILES['profile']['name']) && is_string($_FILES['profile']['name']) && $_FILES['profile']['name'] !== '') {
	        $file = '';	// old logo, deleted only once the new one is stored
        $oldfile = basename((string) $CvExperience->profile_soc);
        if ($oldfile !== '') {
            $file = $upload_dir.$oldfile;
        }
        /* legacy: the old logo was deleted before the new upload was checked (and through an undefined $item)
        if($CvExperience->profile_soc){
	            $file=$upload_dir."/".$item->profile_soc;
	            unlink($file);
	        }
	        */
		$TFile = $_FILES['profile'];
			$profile_name = cvValidateDocumentUpload($TFile['tmp_name'], $TFile['name']);
            if ($profile_name === '') {
                setEventMessages($langs->trans('ErrorFieldFormat'), null, 'errors');
            }
            if ($profile_name !== '' && dol_mkdir($upload_dir) >= 0)
            {
                $destfull = $upload_dir.$profile_name;
                $info     = pathinfo($destfull); 
                
                $filname    = $profile_name;
                $destfull   = $info['dirname'].'/'.$filname;
                // $destfull   = dol_string_nohtmltag($destfull);
                $resupload  = dol_move_uploaded_file($TFile['tmp_name'], $destfull, 0, 0, (int) $TFile['error'], 0);
                if (is_string($resupload) || $resupload <= 0) {
                    setEventMessages($langs->trans('Error'), null, 'errors');
                } else {
                    if ($file !== '' && is_file($file)) {
                        unlink($file);
                    }
                    $CvExperience->update($id, array('profile_soc' => $profile_name));
                }
            }
	    }
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    } else {
        setEventMessages($langs->trans('Error'), $CvExperience->errors, 'errors');
    }
}

if ($action == 'create' && $request_method === 'POST') {
	$experiences = GETPOST('experiences');
	if (!is_array($experiences)) {
		$experiences = array();
	}
	$id_ecv = (int) GETPOST('id_ecv', 'int');
	if ($cvProfile->fetch($id_ecv) <= 0) {	// the CV must exist in the current entity
		setEventMessages($langs->trans('Error'), null, 'errors');
		header('Location: index.php?id_ecv='.(int) $id_ecv);
		exit;
	}
	foreach ($experiences as $key => $value) {
		if (!is_array($value)) {
			continue;
		}
	    // Dates are posted as dd/mm/YYYY (datepickerecvmod); an empty end date stays NULL
		$debutpost = (isset($value['debut']) && is_string($value['debut'])) ? $value['debut'] : '';
		$finpost = (isset($value['fin']) && is_string($value['fin'])) ? $value['fin'] : '';
		$debut = cvDateDmyToSql($debutpost);
		$fin = ($finpost === '') ? null : cvDateDmyToSql($finpost);
		if (($debutpost !== '' && $debut === '') || ($finpost !== '' && $fin === null)) {	// a filled date must be a valid dd/mm/YYYY
			setEventMessages($langs->trans('ErrorFieldFormat'), null, 'errors');
			header('Location: index.php?id_ecv='.(int) $id_ecv);
			exit;
		}
		$nosjours = !empty($value['no_jours']) ? 1 : 0;

	    $ar='';
	    if (!empty($value['projets']))
	        $ar = json_encode($value['projets']);
			if (!is_string($ar)) {	// invalid UTF-8 or too deep: stored as an empty list
				$ar = '';
			}
    		// (the JSON is escaped for SQL by the class: no addslashes())
		$data =  array( 
	        'societe'  	   =>  cvCleanText(isset($value['societe']) ? $value['societe'] : ''),
	        'debut'    	   =>  $debut,
	        'fin'      	   =>  $fin,
	        'nosjours'     =>  $nosjours,
	        'projets'  	   =>  $ar,
	        'description'  =>  cvCleanText(isset($value['description']) ? $value['description'] : ''),
	        'fk_ecv'   	   => (int) $id_ecv,
	        'fk_user'  	   => (int) $cvProfile->fk_user,
	        'entity'  	   => (int) $conf->entity,	// never taken from the request (multicompany)
	    );
		$newid = $CvExperience->create($data, 1);
		if ($newid > 0) {
			
	        if (isset($_FILES['experiences']) && is_array($_FILES['experiences']) && isset($_FILES['experiences']['name']) && is_array($_FILES['experiences']['name']) && array_key_exists($key, $_FILES['experiences']['name']) && isset($_FILES['experiences']['name'][$key]) && is_string($_FILES['experiences']['name'][$key]) && $_FILES['experiences']['name'][$key] !== '') { 
	            $TFile = $_FILES['experiences'];
				$profile_soc = array('profile_soc' => cvValidateDocumentUpload((isset($TFile['tmp_name'][$key]) && is_string($TFile['tmp_name'][$key])) ? $TFile['tmp_name'][$key] : '', $_FILES['experiences']['name'][$key]));	// validated (extension + real content) stored name
	            $upload_dir = DOL_DATA_ROOT.'/ecv/'.(int) $id_ecv.'/experiences/'.(int) $newid.'/';
	            if ($profile_soc['profile_soc'] === '') {
	                setEventMessages($langs->trans('ErrorFieldFormat'), null, 'errors');	// refused upload: the row is kept without its document
	            } elseif (dol_mkdir($upload_dir) >= 0)
	            {
	                $destfull = $upload_dir.$profile_soc['profile_soc'];
	                $info     = pathinfo($destfull); 
	                
	                $filname    = $profile_soc['profile_soc'];
	                $destfull   = $info['dirname'].'/'.$filname;
	                // $destfull   = dol_string_nohtmltag($destfull);
	                $resupload  = dol_move_uploaded_file($TFile['tmp_name'][$key], $destfull, 0, 0, (int) (isset($TFile['error'][$key]) ? $TFile['error'][$key] : 0), 0);
	                if (is_string($resupload) || $resupload <= 0) {
	                    setEventMessages($langs->trans('Error'), null, 'errors');	// upload failed: the row is kept without its document
	                } else {
	                // update() works on the row id: no fetch needed
                    $CvExperience->update($newid, $profile_soc);
	                }

	            }
	        }

	    } 
	}
    header('Location: index.php?id_ecv='.(int) $id_ecv);
    exit;
}

$filter = '';
if (!empty($id_ecv)) {
	if ($cvProfile->fetch($id_ecv) > 0) {
		$filter .= " AND fk_ecv = ".(int) $id_ecv." AND fk_user = ".(int) $cvProfile->fk_user;
	} else {
		$filter .= " AND fk_ecv = -1";	// unknown CV or CV of another entity: nothing to list
	}
}

$nbrtotal = $CvExperience->fetchAll($sortorder, $sortfield, $limit, $offset,$filter);

if ($action == 'confirm_delete' && GETPOST('confirm', 'aZ09') === 'yes') { // sent by the core confirm box as a GET carrying the token (checked above)
    
    if (!$id || $id <= 0) {
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }

    $page  = (int) GETPOST('page', 'int');
    if ($page < 0) {
        $page = 0;
    }
    $id_ecv = (int) GETPOST('id_ecv', 'int');
	$error = ($CvExperience->fetch($id) > 0) ? $CvExperience->delete() : -1;	// fetch() is entity scoped: a row of another entity is never deleted
    if ($error > 0) {
    	$dir = DOL_DATA_ROOT.'/ecv'.'/'.$id_ecv.'/experiences/'.$id.'/';
        $files = is_dir($dir) ? scandir($dir) : array();
        foreach (is_array($files) ? $files : array() as $file) {
            if($file != '.' && $file!='..'){
                $dir = DOL_DATA_ROOT.'/ecv'.'/'.$id_ecv.'/experiences/'.$id.'/'.$file;
                if(file_exists($dir)){
                    unlink($dir);
                }
            }
        }
       
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }
    else {      
        setEventMessages($langs->trans('Error'), $CvExperience->errors, 'errors');
        header('Location: index.php?id_ecv='.(int) $id_ecv);
        exit;
    }
}
$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);


print_barre_liste($modname, $page, dol_escape_htmltag($_SERVER["PHP_SELF"]), "", $sortfield, $sortorder, "", max(0, (int) $nbrtotal), '');
if( ($id && empty($action)) || $action == "delete" ){

    if($action == "delete"){
        print $form->formconfirm("index.php?id=".(int) $id."&amp;id_ecv=".(int) $id_ecv, $langs->trans('Confirmation'), $langs->trans('msgconfirmdelet'), "confirm_delete", 'index.php?id_ecv='.(int) $id_ecv.'&amp;page='.(int) $page, 0, 1);
    }
}
if(!empty($id_ecv)){
	$head = ecvAdminPrepareHead($id_ecv);
    print dol_get_fiche_head($head,'experiences','',	0,"cv@sghr");
}

print '<script src="'.dol_buildpath('/sghr/cv/js/ecv.js', 2).'"></script>';

print '<form method="get" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" class="form_ecv">'."\n";
print '<input style="width:95%" name="pagem" type="hidden" value="'.(int) $page.'">';
print '<input style="width:95%" name="offsetm" type="hidden" value="'.(int) $offset.'">';
print '<input style="width:95%" name="limitm" type="hidden" value="'.(int) $limit.'">';
print '<input style="width:95%" name="filterm" type="hidden" value="'.dol_escape_htmltag($filter).'">';
print '<input style="width:95%" name="id_ecv" type="hidden" value="'.(int) $id_ecv.'">';

// print '<div style="float: right; margin: 8px;">';

// 	print '<a href="card.php?action=add&id_ecv='.$id_ecv.'" class="butAction" >'.$langs->trans("Add").'</a>';
// print '</div>';

print '<table id="table-1" class="noborder" style="width: 100%;" >';
print '<thead>';

print '<tr class="liste_titre">';
	field($langs->trans("ecv_societe_experience"),'societe');
	field($langs->trans("ecv_debut_experience"),'debut');
	field($langs->trans("ecv_fin_experience"),'fin');
	field($langs->trans("ecv_description_experience"),'description');
	field($langs->trans("ecv_projets"),'projets');
	print '<th align="center">'.$langs->trans("Action").'</th>';
print '</tr>';


print '</thead><tbody>';
	$colspn = 6;
	
		if (count($CvExperience->rows) > 0) {
		$bc = array(0 => 'class="pair"', 1 => 'class="impair"');	// line styles (the legacy code relied on an undefined $bc)
		$canwrite = ($user->admin || $user->hasRight('sghr', 'cv', 'write'));
		$candelete = ($user->admin || $user->hasRight('sghr', 'cv', 'delete'));
			for ($i=0; $i < count($CvExperience->rows) ; $i++) {
				$var = !$var;
				$item = $CvExperience->rows[$i];

				// dates are stored as YYYY-MM-DD (maybe with a time part) and shown as dd/mm/YYYY
		    	$debut = cvFormatDmy($item->debut);

		    	// (the end date is formatted the same way)
		    	$fin = cvFormatDmy($item->fin);
		    	// (no query in the row loop: the per row fetch() of the CV that was here is not needed, nothing of it is used)
				print '<tr '.$bc[$var].' >';
		    		print '<td  style="width:20%"> ';
		    		if(!empty($item->profile_soc)){
                    	$minifile = getImageFileNameForSize(basename((string) $item->profile_soc), '');  
                        $dt_files = getAdvancedPreviewUrl('ecv', (int) $item->fk_ecv.'/experiences/'.(int) $item->rowid.'/'.$minifile, 1, '&entity='.(int) $conf->entity);	// ($object was never defined in this page)

                        print ' <div style="width:10%; float:left">';
	                        // getAdvancedPreviewUrl() returns an empty array when the file type is not allowed for preview
	                        if (is_array($dt_files) && !empty($dt_files['url'])) {
		                        print '<a href="'.dol_escape_htmltag($dt_files['url']).'" class="'.dol_escape_htmltag($dt_files['css']).'" target="'.dol_escape_htmltag($dt_files['target']).'" mime="'.dol_escape_htmltag($dt_files['mime']).'">';
	                            print '<img class="photo" height="20" title="'.dol_escape_htmltag($minifile).'" alt="Fichier binaire" src="'.DOL_URL_ROOT.'/viewimage.php?modulepart=ecv&amp;entity='.(int) $conf->entity.'&amp;file='.urlencode((int) $item->fk_ecv.'/experiences/'.(int) $item->rowid.'/'.$minifile).'&amp;perm=download" border="0" name="image" >';
	                        print '</a>';
	                        }
                        print '</div>';
		    		}
		    		print  '<div style="width:90%;margin-left:32px;" align="left">'.dol_escape_htmltag($item->societe).'</div>';
		    		print '</td>';
		    		print '<td align="center" style="width:10%">'.$debut.'</td>';
		    		print '<td align="center" style="width:10%">';
		    		if($item->nosjours == 1){
		    			print 'Nos jours';
		    		}elseif($item->nosjours == 0)
		    			print $fin;
		    		print '</td>';
		    		print '<td align="center" style="width:30%;  text-align: justify; ">'.nl2br(dol_escape_htmltag($item->description)).'</td>';
		    		print '<td style="width:20%;">';
		            $projets=json_decode($item->projets);
		            if (is_array($projets) && count($projets) > 0) {
		                print '<ul>';
		                foreach ($projets as $key => $value) {
		                    print '<li>'.(is_scalar($value) ? dol_escape_htmltag((string) $value) : '').'</li>';
		                }
		                print '</ul>';
		            }
		            print '</td>';
					print '<td align="center" style="width:10%; ">';
					if ($canwrite) {
						print '<img src="'.dol_buildpath('/sghr/cv/images/edit.png',2).'" class="img_edit" data-id="'.(int) $item->rowid.'">';
					}
					if ($candelete) {
						print ' <a href="./index.php?id='.(int) $item->rowid.'&amp;action=delete&amp;id_ecv='.(int) $id_ecv.'" ><img src="'.DOL_MAIN_URL_ROOT.'/theme/md/img/delete.png" class="img_delete"></a>';
					}
					print '</td>';
				print '</tr>';
			}
		}else{
			print '<tr><td align="center" colspan="'.$colspn.'">'.$langs->trans("NoResults").'</td></tr>';
		}

print '</tbody></table><br><br>';
print '</form>';

    print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="form_ecv"><input type="hidden" name="token" value="'.newToken().'">';
		print '<div class="nouveau" style="display:none">';
			print '<div style="background-color:#3c4664;padding:8px; color:white" width="100%" class="titre_ecv">'.$langs->trans('ecv_nouveau_experience');
			print '</div>';
			print '<div>';
				print '<table id="exp" width="100%" cellpadding="5px"; cellspadding="5px">';
					print '<thead>';
						print '<tr>';
							print '<th align="center">'.$langs->trans('ecv_societe_experience').'</th>';
							print '<th align="center">'.$langs->trans('ecv_debut_experience').'</th>';
							print '<th align="center">'.$langs->trans('ecv_fin_experience').'</th>';
							print '<th align="center">'.$langs->trans('ecv_description_experience').'</th>';
							print '<th align="center">'.$langs->trans('ecv_profile_soc').'</th>';
							print '<th align="center">'.$langs->trans('ecv_projets').'</th>';
							print '<th align="center" id="action">'.$langs->trans('Action').'</th>';
						print '</tr>';
					print '</thead>';
					print '<tbody id="tr_exp"><input name="id_ecv" type="hidden" value="'.(int) $id_ecv.'">';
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
	global $langs, $id_ecv;
	print '<th class="" style="padding:5px; 0 5px 5px; text-align:center;">'.$langs->trans($titre).'<br>';
		
	print '</th>';
}


?>
<script>
	$(document).ready(function() {
		$('.nouveau').hide();
		$('.file').hide();
		$('#valider').hide();
		$('#select_onechambre>select').select2();

		$('.fiche').find('.tabBar').removeClass('tabBarWithBottom');
		// $(".valider").trigger("click"
		$('#nouveau').click(function(){
        	$('.titre_ecv').html('<?php echo dol_escape_js(trim(preg_replace('/\s\s+/', '', $langs->trans("ecv_nouveau_experience")))); ?>');
        	$('#action').html('<?php echo dol_escape_js($langs->trans("Delete")); ?>');
			$('.nouveau').show();
			$('#valider').show();
			$id=$('#tr_exp tr').length+1; 
			$('#tr_exp').append('<tr><td style="width:14px;"><input name="action"  type="hidden" value="create"><input type="text" name="experiences['+$id+'][societe]" autocomplete="off" /></td> <td style="width:8%;"><input type="text" name="experiences['+$id+'][debut]" class="datepickerecvmod debut" value="<?php echo date('d/m/Y') ?>"  onchange="MinDate(this);" autocomplete="off" /></td> <td style="width:8%;"><input type="text" name="experiences['+$id+'][fin]" class="datepickerecvmod fin" value="<?php echo date('d/m/Y') ?>"  onchange="MaxDate(this);" autocomplete="off" /><div align="center"><label><input type="checkbox" name="experiences['+$id+'][no_jours]" onchange="no_jours(this);"> <b class="nos_jour"><?php echo trim(preg_replace('/\s\s+/', '', $langs->trans("ecv_no_jours") )); ?></b></label></div></td><td  style="width:30%;"><textarea style="width:95%"  name="experiences['+$id+'][description]" autocomplete="off" ></textarea></td><td><a  class="butAction" id="upload" onclick="getprofile(this);"  style="background-color:#3c4664; color:white; float: right;" > Upload </a><input type="file"  accept="image/*" class="file" id="profile" name="experiences['+$id+']"  autocomplete="off"/></td><td class="projets"><table style="width:100%"><tbody class="projet" ></tbody></table><div align="right"><img src="<?php echo dol_escape_js(dol_buildpath('/sghr/cv/images/add_.png',2))  ?>" height="25px" onclick="add_projet(this);" data-id="'+$id+'"; class="img_add"></div></td><td align="center"><img src="<?php echo dol_escape_js(DOL_MAIN_URL_ROOT.'/theme/md/img/delete.png') ?>" class="img_delete" onclick="delete_tr(this);"></td></tr>');
			textarea_autosize();
			// $('html, body').animate({
		 //      scrollTop: $('.titre_ecv').offset().top
		 //    }, 1000);
			$( ".datepickerecvmod" ).datepicker({
		    	dateFormat: 'dd/mm/yy'
			});
			$('.file').hide();

		});

		$('.img_edit').click(function(){
        	$('.titre_ecv').html('<?php echo dol_escape_js($langs->trans("ecv_detail_experience")); ?>');
        	$('#action').html('<?php echo dol_escape_js($langs->trans("Modify")); ?>');
			$('.nouveau').show();
			$('#nouveau').hide();
			$('#valider').hide();
			$id=$(this).data('id');
			$.ajax({
				data:{'id':$id},
				url:"<?php echo dol_escape_js(dol_buildpath('/sghr/cv/experience/data_edit.php', 1)); ?>",
				type:'POST',
				success:function(data){
					$('#tr_exp').html(data);
					textarea_autosize();
            		no_jours('#no_jours');
				}
			});

			// $('html, body').animate({
		 //      scrollTop: $('.titre_ecv').offset().top
		 //    }, 1000);
		});
		$( ".datepickerecvmod" ).datepicker({
	    	dateFormat: 'dd/mm/yy'
		});
		$('.form_ecv textarea').change(function(){
			textarea_autosize();
		});
		
	});

	function add_projet(x){
		$id_projet=$('tbody.projet tr').length+1;
		$id=$(x).data('id');
		$(x).parent().parent().find('tbody.projet').append('<tr><td style="border:none !important"><input style="width:95%" type="text" name="experiences['+$id+'][projets][]"></td><td style="border:none !important"><img src="<?php echo dol_escape_js(DOL_MAIN_URL_ROOT.'/theme/md/img/delete.png'); ?>" class="delete_projet" onclick="delete_tr(this);"></td></tr>');
	}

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

	function getprofile(file) {
		console.log('fgvdfgfdg');
		$(file).parent().find('.file').trigger('click');
		
		$(file).parent().find('span').text($(file).parent().find('.file').val());
	}

	function no_jours(check){
		$checked_=$(check).prop('checked');
		if($checked_ == true){
			$(check).parent().parent().parent().find('.fin').hide();
		}else
			$(check).parent().parent().parent().find('.fin').show();
	}

	function textarea_autosize(){
	  	$(".form_ecv textarea").each(function(textarea) {
		    $(this).height($(this)[0].scrollHeight);
		    $(this).css('resize', 'none');
		});
	}

</script>
		
<?php

// close the tab box opened by dol_get_fiche_head()
if (!empty($id_ecv)) {
	print dol_get_fiche_end();
}

llxFooter();