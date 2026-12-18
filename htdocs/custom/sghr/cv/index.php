<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../main.inc.php")) $res=@include("../main.inc.php");       // For root directory
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }
// Security gate: module enabled, internal user only, CV read right. Must run before any side effect of this page.
dol_include_once('/sghr/lib/sghr.lib.php');
if (!isModEnabled('sghr')) accessforbidden();
if (empty($user->id) || $user->socid > 0) accessforbidden();
if (!$user->admin && !sghr_user_has_right($user, 'cv->read')) accessforbidden();

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';


dol_include_once('/sghr/cv/class/Cv.class.php');
dol_include_once('/sghr/cv/lib/cv.lib.php');
dol_include_once('/core/class/html.form.class.php');
require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT.'/projet/class/task.class.php';
require_once DOL_DOCUMENT_ROOT.'/adherents/class/adherent.class.php';

$langs->load('cv@sghr');

$modname = $langs->trans("ecv");
// print_r(picto_from_langcode($langs->defaultlang));die();
// Initial Objects
$cvProfile  = new Cv($db);
$ecv2  = new Cv($db);

$projet        = new Project($db);
$tache          = new Task($db);
$form           = new Form($db);

$var 				= true;
$sortfield 			= GETPOST('sortfield', 'aZ09') ? GETPOST('sortfield', 'aZ09') : "rowid";
$sortorder 			= preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : "DESC";
$id 				= (int) GETPOST('id', 'int');
$action   			= GETPOST('action', 'aZ09');
$bc = array(0 => 'class="pair"', 1 => 'class="impair"');
// Sort columns are restricted to an allow-list of real CV columns.
if (!in_array($sortfield, array('rowid', 'ref', 'fk_user', 'datehire', 'module'), true)) $sortfield = 'rowid';

$cvProfile->upgradeModuleEcv();

$objdocs  = new Cv($db);
global $dolibarr_main_data_root;
// Legacy document migration (directory copy, chmod and a global constant): administrators only.
if ($user->admin && !dolibarr_get_const($db,'ECV_CHANGEPATHDOCS',0)){
	$source = dol_buildpath('/uploads/ecv');
	if(@is_dir($source)){
		$docdir = $dolibarr_main_data_root.'/ecv';
		$dmkdir = dol_mkdir($docdir, '', 0755);
		if($dmkdir >= 0){
			@chmod($docdir, 0775);
			$dcopy = dolCopyDir($source, $docdir, 0775, 1);
			// if($dcopy >= 0){
				dolibarr_set_const($db,'ECV_CHANGEPATHDOCS',1,'chaine',0,'',0);
				$objdocs->ecvpermissionto($docdir);
			// }
		}
	}
}


// The read right is already enforced by the security gate at the top of this script.


$srch_rowid 		= GETPOST('srch_rowid', 'alphanohtml');
$srch_fk_user 		= GETPOST('srch_fk_user', 'int');
$srch_date 		= GETPOST('srch_date', 'alpha');
$srch_module 		= GETPOST('srch_module', 'alpha');

$date = '';
$datem = array();
if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/D', $srch_date, $datem) && checkdate((int) $datem[2], (int) $datem[1], (int) $datem[3])) {
	$srch_date = $datem[0];
	$date = $datem[3].'-'.$datem[2].'-'.$datem[1];
} else {
	$srch_date = '';
}

$filter = (!empty($srch_rowid)) ? " AND ref LIKE '%".$db->escape($db->escapeforlike($srch_rowid))."%'" : "";

$filter .= (!empty($srch_fk_user)) ? " AND fk_user = ".(int) $srch_fk_user : "";


$filter .= (!empty($srch_date)) ? " AND CAST(datehire as date) = '".$db->escape($date)."' " : "";

$filter .= (!empty($srch_module)) ? " AND module LIKE '%".$db->escape($db->escapeforlike($srch_module))."%'" : "";




$limit 	= $conf->liste_limit+1;

$page 	= (int) GETPOST("page",'int');
$page = is_numeric($page) ? $page : 0;
$page = $page == -1 ? 0 : $page;
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;

if (GETPOST("button_removefilter_x") || GETPOST("button_removefilter") || $page < 0) {
	$filter = "";
	$offset = 0;
	$filter = "";
	$srch_rowid = "";
	$srch_fk_user = "";
	$srch_module = "";
	$srch_date = "";
}


// echo $filter;

$nbrtotal = $cvProfile->fetchAll($sortorder, $sortfield, $limit, $offset, $filter);
$nbrtotalnofiltr = $ecv2->fetchAll("", "", "", "", $filter);
$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);


print_barre_liste($modname, $page, dol_escape_htmltag($_SERVER["PHP_SELF"]), "", $sortfield, $sortorder, "", $nbrtotal, $nbrtotalnofiltr);

print '<form method="get" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'">'."\n";
print '<input name="pagem" type="hidden" value="'.(int) $page.'">';
print '<input name="offsetm" type="hidden" value="'.(int) $offset.'">';
print '<input name="limitm" type="hidden" value="'.(int) $limit.'">';
print '<input name="filterm" type="hidden" value="'.dol_escape_htmltag($filter).'">';
print '<input name="id_cv" type="hidden" value="'.(int) $id.'">';

print '<div style="float: right; margin: 8px;">';
if ($user->admin || sghr_user_has_right($user, 'cv->write')) {
	print '<a href="card.php?action=add" class="butAction" >'.$langs->trans("Add").'</a>';
}
print '</div>';

print '<table id="table-1" class="noborder" style="width: 100%;" >';
print '<thead>';

print '<tr class="liste_titre">';

	$files_fk_user = (isset($MenuMembers) && $MenuMembers >0) ? $langs->trans('ecv_employe').' | '.$langs->trans('ecv_Member') : $langs->trans("ecv_employe");
	print_liste_field_titre($langs->trans("ecv_ref"),dol_escape_htmltag($_SERVER["PHP_SELF"]), "rowid", '', '', 'align="center"', $sortfield, $sortorder);
	print_liste_field_titre($files_fk_user,dol_escape_htmltag($_SERVER["PHP_SELF"]), "fk_user", '', '', 'align="left"', $sortfield, $sortorder);
	print_liste_field_titre($langs->trans("ecv_date"),dol_escape_htmltag($_SERVER["PHP_SELF"]), "datehire", '', '', 'align="center"', $sortfield, $sortorder);
	print_liste_field_titre($langs->trans("ecv_modele"),dol_escape_htmltag($_SERVER["PHP_SELF"]), "module", '', '', 'align="center"', $sortfield, $sortorder);

print '<th align="center">'.$langs->trans("Action").'</th>';


print '</tr>';

print '<tr class="liste_titre nc_filtrage_tr">';

print '<td align="center"><input style="max-width: 129px;" class="" type="text" class="" id="srch_rowid" name="srch_rowid" value="'.dol_escape_htmltag($srch_rowid).'"/></td>';

print '<td align="left">'.$cvProfile->select_user($srch_fk_user,'srch_fk_user',1,"rowid","login").'</td>';

print '<td align="center"><input style="max-width: 129px;" class="datepickerecvmod" type="text" class="" id="srch_date" name="srch_date" value="'.dol_escape_htmltag($srch_date).'"/></td>';

print '<td align="center"><input style="max-width: 129px;" class="" type="number" min="1" max="3" step="1" class="" id="srch_module" name="srch_module" value="'.dol_escape_htmltag($srch_module).'"/></td>';

print '<td align="center">';
	print '<input type="image" name="button_search" src="'.img_picto($langs->trans("Search"),'search.png','','',1).'" value="'.dol_escape_htmltag($langs->trans("Search")).'" title="'.dol_escape_htmltag($langs->trans("Search")).'">';
	print '&nbsp;<input type="image" name="button_removefilter" src="'.img_picto($langs->trans("Search"),'searchclear.png','','',1).'" value="'.dol_escape_htmltag($langs->trans("RemoveFilter")).'" title="'.dol_escape_htmltag($langs->trans("RemoveFilter")).'"></td>';
print '</tr>';


print '</thead><tbody>';
	$colspn = 5;
    //$name_cv=['cv_1'=>'Modéle 1','cv_2'=>'Modéle 2','cv_3'=>'Modéle 3'];
    $name_cv=['cv_1'=>$langs->trans('Modéle').' 1','cv_2'=>$langs->trans('Modéle').' 2','cv_3'=>$langs->trans('Modéle').' 3'];
	if (count($cvProfile->rows) > 0) {
		// Batch load of linked users / members: one query each, then a hash lookup per row (no query inside the loop).
	$cvuserids = array(); $cvmemberids = array();
	foreach ($cvProfile->rows as $r) {
		if (isset($r->useroradherent) && $r->useroradherent == 'ADHERENT') $cvmemberids[(int) $r->fk_user] = (int) $r->fk_user;
		else $cvuserids[(int) $r->fk_user] = (int) $r->fk_user;
	}
	$cvusers = cvBatchLoadLinkedObjects($db, 'user', $cvuserids);
	$cvmembers = cvBatchLoadLinkedObjects($db, 'member', $cvmemberids);

	for ($i=0; $i < count($cvProfile->rows) ; $i++) {


		$var = !$var;
		$item = $cvProfile->rows[$i];

    	$f=explode(' ', $item->datehire);
		$date_f = explode('-', $f[0]);
    	$date = $date_f[2]."/".$date_f[1]."/".$date_f[0];
    	$user_cv=new User($db);
    	// $user_cv->fetch($item->fk_user);

    	$nameusr = '';

    	if($item->useroradherent == 'ADHERENT'){
    		$adherent_cv = new Adherent($db);
	        $resfetch = isset($cvmembers[(int) $item->fk_user]);
	        if($resfetch) $nameusr = $cvmembers[(int) $item->fk_user]->getNomUrl(1);
	    }else{
	        $resfetch = isset($cvusers[(int) $item->fk_user]);
	        if($resfetch) $nameusr = $cvusers[(int) $item->fk_user]->getNomUrl(1);
	    }

		print '<tr '.$bc[$var].' >';
    		print '<td align="center" style="">'; 
    		print '<a href="'.dol_escape_htmltag(dol_buildpath('/sghr/cv/card.php?id='.(int) $item->rowid,2)).'" >';
    		print dol_escape_htmltag($item->ref);
    		print '</a>';
    		print '</td>';
    		// $user->fetch($item->fk_user);
    		print '<td align="left" style="">'.$nameusr.'</td>';
    		print '<td align="center" style="">'.$date.'</td>';
    		print '<td align="center" style="">'.dol_escape_htmltag(isset($name_cv[$item->module]) ? $name_cv[$item->module] : $item->module).'</td>';
			$cvsuffix = (isset($name_cv[$item->module]) && preg_match('/^cv_[123]$/', $item->module)) ? $item->module : 'cv_1';
			print '<td align="center"><a  href="./card.php?id='.(int) $item->rowid.'&amp;action_export=pdf&amp;id_cv='.$cvsuffix.'&amp;token='.dol_escape_htmltag(newToken()).'" target="_blank" >'.img_mime('test.pdf').'</a></td>';
		print '</tr>';
	}
	}else{
		print '<tr><td align="center" colspan="'.$colspn.'">'.$langs->trans("NoResults").'</td></tr>';
	}

print '</tbody></table></form>';


// cvBatchLoadLinkedObjects() (batch load of users / members) lives in lib/cv.lib.php.

function field($titre,$champ){
	global $langs;
	print '<th class="" style="padding:5px; 0 5px 5px; text-align:center;">'.$langs->trans($titre).'<br>';
		print '<a href="?sortfield='.$champ.'&amp;sortorder=desc">';
		print '<span class="nowrap"><img src="'.dol_buildpath('/sghr/cv/img/1uparrow.png',2).'" alt="" title="Z-A" class="imgup" border="0"></span>';
		print '</a>';
		print '<a href="?sortfield='.$champ.'&amp;sortorder=asc">';
		print '<span class="nowrap"><img src="'.dol_buildpath('/sghr/cv/img/1downarrow.png',2).'" alt="" title="A-Z" class="imgup" border="0"></span>';
		print '</a>';
	print '</th>';
}

?>
<script>
	$( function() {
	$( ".datepickerecvmod" ).datepicker({
    	dateFormat: 'dd/mm/yy'
	});
	$('#srch_fk_user').select2();
	$('#select_onechambre>select').select2();
	} );
</script>

<?php

llxFooter();