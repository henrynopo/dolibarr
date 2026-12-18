<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../main.inc.php")) $res=@include("../main.inc.php");       // For root directory
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }


// Security gate: module enabled, internal user only, CV read right.
dol_include_once('/sghr/lib/sghr.lib.php');
if (!isModEnabled('sghr')) accessforbidden();
if (empty($user->id) || $user->socid > 0) accessforbidden();
if (!$user->admin && !sghr_user_has_right($user, 'cv->read')) accessforbidden();

dol_include_once('/sghr/cv/class/Cv.class.php');
dol_include_once('/core/class/html.form.class.php');
dol_include_once('/sghr/cv/class/CvEducation.class.php');
dol_include_once('/sghr/cv/class/CvLanguage.class.php');
dol_include_once('/sghr/cv/class/CvLicense.class.php');
dol_include_once('/sghr/cv/class/CvSkill.class.php');

dol_include_once('/sghr/cv/lib/cv.lib.php');
require_once DOL_DOCUMENT_ROOT.'/adherents/class/adherent.class.php';

$langs->load('cv@sghr');

$modname = $langs->trans("ecv_recherche_avancee");
// print_r(picto_from_langcode($langs->defaultlang));die();
// Initial Objects
$cvProfile  = new Cv($db);
$ecv2  = new Cv($db);
$CvEducation   = new CvEducation($db);
$CvSkill   = new CvSkill($db);
$CvLanguage   = new CvLanguage($db);
$CvLicense   = new CvLicense($db);

$form           = new Form($db);

$var 				= true;
$sortfield 			= GETPOST('sortfield', 'aZ09') ? GETPOST('sortfield', 'aZ09') : "rowid";
$sortorder 			= preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : "DESC";
$id 				= (int) GETPOST('id', 'int');
$action   			= GETPOST('action', 'aZ09');
$bc = array(0 => 'class="pair"', 1 => 'class="impair"');
// Sort columns are restricted to an allow-list of real CV columns.
if (!in_array($sortfield, array('rowid', 'ref', 'fk_user', 'datehire', 'module'), true)) $sortfield = 'rowid';

// The read right is already enforced by the security gate at the top of this script.


$srch_date_emb 		= GETPOST('srch_date_emb', 'alpha');
$srch_poste_occup 		= GETPOST('srch_poste_occup', 'alphanohtml');
$srch_societe_exper 		= GETPOST('srch_societe_exper', 'alphanohtml');
$srch_projet_exper 		= GETPOST('srch_projet_exper', 'alphanohtml');
$srch_etab_forma 		= GETPOST('srch_etab_forma', 'alphanohtml');
$srch_niveau 		= GETPOST('srch_niveau', 'alphanohtml');
$srch_etab_certif 		= GETPOST('srch_etab_certif', 'alphanohtml');
$srch_initu_certif 		= GETPOST('srch_initu_certif', 'alphanohtml');
$srch_qualif 		= GETPOST('srch_qualif', 'alphanohtml');
$srch_competance 		= GETPOST('srch_competance', 'int');

$srch_langue = "";
$srch_langue_arr = array();
if (GETPOST('srch_langue', 'array:alphanohtml')) {
	foreach (GETPOST('srch_langue', 'array:alphanohtml') as $selectedOption) {
	    if (!is_scalar($selectedOption)) continue;
		$selectedOption = trim(str_replace(array("'", ','), '', (string) $selectedOption));
		if ($selectedOption !== '') $srch_langue_arr[$selectedOption] = $selectedOption;
	}
	$srch_langue = "'".implode("','", array_keys($srch_langue_arr))."'";
	// $srch_langue is a legacy quoted list, kept only for the emptiness test of the SQL filter.
}
$srch_type_permis = "";
$srch_type_permis_arr = array();
if (GETPOST('srch_type_permis', 'array:alphanohtml')) {
	foreach (GETPOST('srch_type_permis', 'array:alphanohtml') as $selectedOption) {
	    if (!is_scalar($selectedOption)) continue;
		$selectedOption = trim(str_replace(array("'", ','), '', (string) $selectedOption));
		if ($selectedOption !== '') $srch_type_permis_arr[$selectedOption] = $selectedOption;
	}
	$srch_type_permis = "'".implode("','", array_keys($srch_type_permis_arr))."'";
}

// echo $srch_langue;
$srch_exist_permis = GETPOST('srch_exist_permis', 'aZ09');
$srch_year_permis = GETPOST('srch_year_permis', 'int');


$filter = "";
// echo $srch_date_emb;
$date = '';
$datem = array();
if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/D', $srch_date_emb, $datem) && checkdate((int) $datem[2], (int) $datem[1], (int) $datem[3])) {
	$srch_date_emb = $datem[0];
	$date = $datem[3].'-'.$datem[2].'-'.$datem[1];
} else {
	$srch_date_emb = '';
}
$filter .= (!empty($srch_date_emb)) ? " AND CAST(datehire as date) >= '".$db->escape($date)."'\n" : "";


$filter .= (!empty($srch_poste_occup)) ? " AND poste LIKE '%".$db->escape($db->escapeforlike($srch_poste_occup))."%'\n" : "";

$filter .= (!empty($srch_societe_exper)) ? " AND rowid in (select fk_ecv from `".MAIN_DB_PREFIX."CvExperience` where societe LIKE '%".$db->escape($db->escapeforlike($srch_societe_exper))."%' AND entity = ".(int) $conf->entity.")\n" : "";
$filter .= (!empty($srch_projet_exper)) ? " AND rowid in (select fk_ecv from `".MAIN_DB_PREFIX."CvExperience` where projets LIKE '%".$db->escape($db->escapeforlike($srch_projet_exper))."%' AND entity = ".(int) $conf->entity.")\n" : "";

$filter .= (!empty($srch_etab_forma)) ? " AND rowid in (select fk_ecv from `".MAIN_DB_PREFIX."CvEducation` where etablissement LIKE '%".$db->escape($db->escapeforlike($srch_etab_forma))."%' AND entity = ".(int) $conf->entity.")\n" : "";
$filter .= (!empty($srch_niveau)) ? " AND rowid in (select fk_ecv from `".MAIN_DB_PREFIX."CvEducation` where niveau = '".$db->escape($srch_niveau)."' AND entity = ".(int) $conf->entity.")\n" : "";

$filter .= (!empty($srch_etab_certif)) ? " AND rowid in (select fk_ecv from `".MAIN_DB_PREFIX."CvCertificate` where etablissement LIKE '%".$db->escape($db->escapeforlike($srch_etab_certif))."%' AND entity = ".(int) $conf->entity.")\n" : "";
$filter .= (!empty($srch_initu_certif)) ? " AND rowid in (select fk_ecv from `".MAIN_DB_PREFIX."CvCertificate` where intitule LIKE '%".$db->escape($db->escapeforlike($srch_initu_certif))."%' AND entity = ".(int) $conf->entity.")\n" : "";


$filter .= (!empty($srch_qualif)) ? " AND rowid in (select fk_ecv from `".MAIN_DB_PREFIX."CvQualification` where name LIKE '%".$db->escape($db->escapeforlike($srch_qualif))."%' AND entity = ".(int) $conf->entity.")\n" : "";

$filter .= (!empty($srch_competance)) ? " AND rowid in (select fk_ecv from `".MAIN_DB_PREFIX."CvSkill` where fk_competance = ".(int) $srch_competance." AND entity = ".(int) $conf->entity.")\n" : "";

// $filter .= (!empty($srch_langue)) ? " AND rowid in (select fk_ecv from `".MAIN_DB_PREFIX."CvLanguage` where name IN (".$srch_langue."))\n" : "";
if(!empty($srch_langue)){
	$ecvids = $CvLanguage->getEcvWithSelectdLangues($srch_langue_arr);
	$ecvids = implode(",", array_map('intval', (array) $ecvids));
	$filter .= empty($ecvids) ? " AND 1<0 " : " AND rowid in (".$ecvids.")\n";
}
if(!empty($srch_type_permis)){
	$ecvids = $CvLicense->getEcvWithSelectdPermis($srch_type_permis_arr);
	$ecvids = implode(",", array_map('intval', (array) $ecvids));
	$filter .= empty($ecvids) ? " AND 1<0 " : " AND rowid in (".$ecvids.")\n";
}



// $filter .= (!empty($srch_exist_permis)) ? " AND rowid in (select fk_ecv from `".MAIN_DB_PREFIX."CvLicense` where exist = '".$srch_exist_permis."')\n" : "";
$filter .= (!empty($srch_year_permis)) ? " AND rowid in (select fk_ecv from `".MAIN_DB_PREFIX."CvLicense` where year = ".(int) $srch_year_permis." AND entity = ".(int) $conf->entity.")\n" : "";
// $filter .= (!empty($srch_type_permis)) ? " AND rowid in (select fk_ecv from `".MAIN_DB_PREFIX."CvLicense` where type like '%".$srch_type_permis."%')\n" : "";

// echo "<br>".$filter;


$limit 	= $conf->liste_limit+1;

$page 	= (int) GETPOST("page",'int');
$page = is_numeric($page) ? $page : 0;
$page = $page == -1 ? 0 : $page;
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;

if (GETPOST("button_removefilter_x") || GETPOST("button_removefilter") || $page < 0) {
	header('Location: ./search.php?mainmenu=ecv');
	exit;
}

if(empty($filter))
	$filter = " AND 1<0 ";

// echo $filter;

$nbrtotal = $cvProfile->fetchAll($sortorder, $sortfield, $limit, $offset, $filter);
$nbrtotalnofiltr = $ecv2->fetchAll("", "", "", "", $filter);

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);


print load_fiche_titre($modname);

print '<form method="POST" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'"><input type="hidden" name="token" value="'.newToken().'">'."\n";
// print_barre_liste($modname, $page, dol_escape_htmltag($_SERVER["PHP_SELF"]), "", $sortfield, $sortorder, "", $num, $nbrtotal);

print '<input type="hidden" value="'.$sortfield.'" id="sortfield_">';
print '<input type="hidden" value="'.$sortorder.'" id="sortorder_">';
print '<input type="hidden" value="'.(int) $limit.'" id="limit_">';
print '<input type="hidden" value="'.(int) $offset.'" id="offset_">';
print '<input type="hidden" value="'.dol_escape_htmltag($filter).'" id="filter_">';



print '<div class="containeroffilter">';
// print '<div class="titleoffilter">'.$langs->trans("e_cv").'</div>';
print '<div class="ecv_srch_filtrage_div">';
print '<table class="border" style="width: 100%;">';
print '<tr>';
print '<td class="titleoffilter">'.$langs->trans("e_cv").'</td>';
print '<td class="fouth_td" style="width:200px;">';
	print '<b class="tofiltre">'.$langs->trans("ecv_date")." ".$langs->trans("ecv_supérieur_a").'</b>';
print '</td>';
print '<td class="fouth_td filter_debut_fin" style="width: 30%;">';
print '<input type="text" class="datepickerecvmod" id="date" style="" name="srch_date_emb" value="'.dol_escape_htmltag($srch_date_emb).'" autocomplete="off"/>';
print '</td>';

print '<td class="fouth_td" style="width: 170px;">';
	print '<b class="tofiltre">'.$langs->trans("ecv_poste").'</b>';
print '</td>';
print '<td class="fouth_td">';
print '<input type="text" style="width:98%; padding:8px 0px 8px 8px;" class="" name="srch_poste_occup" value="'.dol_escape_htmltag($srch_poste_occup).'" autocomplete="off"/>';
print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</div>';



print '<div class="containeroffilter">';
// print '<div class="titleoffilter">'.$langs->trans("ecv_experiences").'</div>';
print '<div class="ecv_srch_filtrage_div">';
print '<table class="border" style="width: 100%;">';
print '<tr>';
print '<td class="titleoffilter">'.$langs->trans("ecv_experiences").'</td>';
print '<td class="fouth_td" style="width:200px;">';
	print  '<b class="tofiltre">'.$langs->trans("ecv_societe_experience").'</b>';
print '</td>';

print '<td class="fouth_td filter_debut_fin" style="width: 30%;">';
print '<input type="text" style="width:96%; padding:8px 0px 8px 8px;" class="" name="srch_societe_exper" value="'.dol_escape_htmltag($srch_societe_exper).'" autocomplete="off"/>';
print '</td>';

print '<td class="fouth_td" style="width: 170px;">';
	print  '<b class="tofiltre">'.$langs->trans("ecv_projets").'</b>';
print '</td>';
print '<td class="fouth_td" style="">';
print '<input type="text" style="width:96%; padding:8px 0px 8px 8px;" class="" name="srch_projet_exper" value="'.dol_escape_htmltag($srch_projet_exper).'" autocomplete="off"/>';
print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</div>';



print '<div class="containeroffilter">';
// print '<div class="titleoffilter">'.$langs->trans("ecv_formations").'</div>';
print '<div class="ecv_srch_filtrage_div">';
print '<table class="border" style="width: 100%;">';
print '<tr>';
print '<td class="titleoffilter">'.$langs->trans("ecv_formations").'</td>';
print '<td class="fouth_td" style="width:200px;">';
	print  '<b class="tofiltre">'.$langs->trans("ecv_etablissement_formation").'</b>';
print '</td>';

print '<td class="fouth_td filter_debut_fin" style="width: 30%;">';
print '<input type="text" style="width:96%; padding:8px 0px 8px 8px;" class="" name="srch_etab_forma" value="'.dol_escape_htmltag($srch_etab_forma).'" autocomplete="off"/>';
print '</td>';

print '<td class="fouth_td" style="width: 170px;">';
	print  '<b class="tofiltre">'.$langs->trans("ecv_niveau").'</b>';
print '</td>';
print '<td class="fouth_td" style="">';
print $CvEducation->select_niveau($srch_niveau,"srch_niveau");
print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</div>';



print '<div class="containeroffilter">';
// print '<div class="titleoffilter">'.$langs->trans("ecv_certificats").'</div>';
print '<div class="ecv_srch_filtrage_div">';
print '<table class="border" style="width: 100%;">';
print '<tr>';
print '<td class="titleoffilter">'.$langs->trans("ecv_certificats").'</td>';
print '<td class="fouth_td" style="width:200px;">';
	print  '<b class="tofiltre">'.$langs->trans("ecv_etablissement_certificat").'</b>';
print '</td>';

print '<td class="fouth_td filter_debut_fin" style="width: 30%;">';
print '<input type="text" style="width:96%; padding:8px 0px 8px 8px;" class="" name="srch_etab_certif" value="'.dol_escape_htmltag($srch_etab_certif).'" autocomplete="off"/>';
print '</td>';

print '<td class="fouth_td" style="width: 170px;">';
	print  '<b class="tofiltre">'.$langs->trans("ecv_intitule_certificat").'</b>';
print '</td>';
print '<td class="fouth_td" style="">';
print '<input type="text" style="width:96%; padding:8px 0px 8px 8px;" class="" name="srch_initu_certif" value="'.dol_escape_htmltag($srch_initu_certif).'" autocomplete="off"/>';
print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</div>';



print '<div class="containeroffilter">';
// print '<div class="titleoffilter">'.$langs->trans("ecv_qualifications").'</div>';
print '<div class="ecv_srch_filtrage_div">';
print '<table class="border" style="width: 100%;">';
print '<tr>';
print '<td class="titleoffilter">'.$langs->trans("ecv_qualifications").'</td>';
print '<td class="fouth_td" style="width:200px;">';
	print  '<b class="tofiltre">'.$langs->trans("ecv_name_qualification").'</b>';
print '</td>';

print '<td class="fouth_td filter_debut_fin" style="" colspan="3">';
print '<input type="text" style="width:98%; padding:8px 0px 8px 8px;" class="" name="srch_qualif" value="'.dol_escape_htmltag($srch_qualif).'" autocomplete="off"/>';
print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</div>';


print '<div class="containeroffilter">';
// print '<div class="titleoffilter">'.$langs->trans("ecv_competences").'</div>';
print '<div class="ecv_srch_filtrage_div">';
print '<table class="border" style="width: 100%;">';
print '<tr>';
print '<td class="titleoffilter">'.$langs->trans("ecv_competences").'</td>';
print '<td class="fouth_td" style="width:200px;">';
	print  '<b class="tofiltre">'.$langs->trans("ecv_titre_competence").'</b>';
print '</td>';

print '<td class="fouth_td srch_competance filter_debut_fin" style="" colspan="3">';
print '<select name="srch_competance" id="srch_competance">';
print $CvSkill->select_competances($srch_competance,'srch_competance');
print '</select>';
print '</td>';

print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</div>';



print '<div class="containeroffilter">';
// print '<div class="titleoffilter">'.$langs->trans("ecv_langues").'</div>';
print '<div class="ecv_srch_filtrage_div">';
print '<table class="border" style="width: 100%;">';
print '<tr>';
print '<td class="titleoffilter">'.$langs->trans("ecv_langues").'</td>';
print '<td class="fouth_td" style="width:200px;">';
	print  '<b class="tofiltre">'.$langs->trans("ecv_titre_langue").'</b>';
print '</td>';

$srchlangsarr = $srch_langue_arr;
// print_r($srchlangsarr); 
print '<td class="fouth_td filter_debut_fin selectlangu" style="" colspan="3">';
print $CvLanguage->select_language($srchlangsarr,'srch_langue',0,null,1,"multiple");
print '</td>';

print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</div>';

$chekdyes = $chekdno = "";
if($srch_exist_permis == "yes"){
	$chekdyes = "checked";
}
elseif($srch_exist_permis == "no"){
	$chekdno = "checked";
}

print '<div class="containeroffilter">';
// print '<div class="titleoffilter">'.$langs->trans("ecv_permis_circulations").'</div>';
print '<div class="ecv_srch_filtrage_div">';
print '<table class="border" style="width: 100%;">';
print '<tr>';
print '<td class="titleoffilter">'.$langs->trans("ecv_permis_circulations").'</td>';
// print '<td class="fouth_td" style="width:200px;">';
// print '<label style="padding-right:14px;"><input style="min-width: initial;" type="radio" name="srch_exist_permis" id="no" value="no" '.$chekdno.'>'.$langs->trans('No').'</label>';
// print '<label><input style="min-width: initial;" type="radio" name="srch_exist_permis" id="yes" value="yes" '.$chekdyes.'>'.$langs->trans('Yes').'</label>';
// print '</td>';


print '<td class="fouth_td" style="width:200px;">';
	print  '<b class="tofiltre">'.$langs->trans("ecv_permis_type").'</b>';
print '</td>';

print '<td class="fouth_td selectperms" style="width: 30%;">';
$srchpermsarr = $srch_type_permis_arr;
print $CvLicense->select_permis($srchpermsarr,'srch_type_permis',0,null,1,"multiple");
// print '<input type="text" style="" name="srch_type_permis" value="'.$srch_type_permis.'" autocomplete="off"/>';

print '</td>';

print '<td class="fouth_td" style="width: 170px;">';
	print  '<b class="tofiltre">'.$langs->trans("ecv_annee_acquisition").'</b>';
print '</td>';
print '<td class="fouth_td" style="">';
print '<input type="number" style="min-width: 53px;width: 70px;" name="srch_year_permis" value="'.(int) $srch_year_permis.'" autocomplete="off"/>';
// print '<input type="text" style="width:96%; padding:8px 0px 8px 8px;" class="" name="srch_initu_certif" value="'.dol_escape_htmltag($srch_initu_certif).'" autocomplete="off"/>';
print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</div>';






print '<div style="text-align:center;margin: 27px 0 6px;">';
print '<input type="submit" value="'.$langs->trans('Search').'" name="bouton" class="butAction" />';
print '<input type="submit" value="'.$langs->trans('Reset').'" name="button_removefilter" class="butAction" />';
print '</div>';


print '</form>';


$options = '&'.http_build_query(array(
	'srch_date_emb' => $srch_date_emb, 'srch_poste_occup' => $srch_poste_occup, 'srch_societe_exper' => $srch_societe_exper,
	'srch_projet_exper' => $srch_projet_exper, 'srch_etab_forma' => $srch_etab_forma, 'srch_niveau' => $srch_niveau,
	'srch_etab_certif' => $srch_etab_certif, 'srch_initu_certif' => $srch_initu_certif, 'srch_qualif' => $srch_qualif,
	'srch_competance' => $srch_competance, 'srch_langue' => $srch_langue_arr, 'srch_type_permis' => $srch_type_permis_arr,
	'srch_exist_permis' => $srch_exist_permis, 'srch_year_permis' => $srch_year_permis));

$modname = $langs->trans("ecv_result_of_search");
print_barre_liste($modname, $page, dol_escape_htmltag($_SERVER["PHP_SELF"]), $options, $sortfield, $sortorder, "", $nbrtotal, $nbrtotalnofiltr);

print '<form method="get" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'">'."\n";
print '<input name="pagem" type="hidden" value="'.(int) $page.'">';
print '<input name="offsetm" type="hidden" value="'.(int) $offset.'">';
print '<input name="limitm" type="hidden" value="'.(int) $limit.'">';
print '<input name="filterm" type="hidden" value="'.dol_escape_htmltag($filter).'">';
print '<input name="id_cv" type="hidden" value="'.(int) $id.'">';

// print '<div style="float: right; margin: 8px;">';
// print '<a href="card.php?action=add" class="butAction" >'.$langs->trans("Add").'</a>';
// print '</div>';

print '<table id="table-1" class="noborder" style="width: 100%;" >';
print '<thead>';

print '<tr class="liste_titre">';


field($langs->trans("ecv_ref"),'ref');
field($langs->trans("ecv_fk_user"),'fk_user');
field($langs->trans("ecv_date"),'datehire');
field($langs->trans("ecv_modele"),'module');
field($langs->trans("Export_pdf"),'');
// print '<th align="center">'.$langs->trans("Export_pdf").'</th>';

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

    	$date = (!empty($item->datehire) && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $item->datehire, $dm)) ? $dm[3].'/'.$dm[2].'/'.$dm[1] : '';
		// (the display date is rebuilt from digits only, the raw DB value is never echoed)
    	// (end of date rebuild)
    	$user_cv=new User($db);
    	// $user_cv->fetch($item->fk_user);

    	$adherent_cv = new Adherent($db);
    	if($item->useroradherent == 'ADHERENT'){
	        $resfetch = isset($cvmembers[(int) $item->fk_user]);
	        $nameusr = $resfetch ? $cvmembers[(int) $item->fk_user]->getNomUrl(1) : '';
	    }else{
	        $resfetch = isset($cvusers[(int) $item->fk_user]);
	        $nameusr = $resfetch ? $cvusers[(int) $item->fk_user]->getNomUrl(1) : '';
	    }

		print '<tr '.$bc[$var].' >';
    		print '<td align="center" style="">'; 
    		print '<a href="'.dol_escape_htmltag(dol_buildpath('/sghr/cv/card.php?id='.(int) $item->rowid,2)).'" >';
    		print dol_escape_htmltag($item->ref);
    		print '</a>';
    		print '</td>';
    		// $user->fetch($item->fk_user);
    		print '<td align="center" style="">'.$nameusr.'</td>';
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


function field($titre,$champ){
	global $langs,$filter;
	print '<th class="" style="padding:5px; 0 5px 5px; text-align:center;">'.$langs->trans($titre).'<br>';
		// print '<a href="?sortfield='.$champ.'&amp;sortorder=desc&filter=".'.$filter.'>';
		// print '<span class="nowrap"><img src="'.dol_buildpath('/sghr/cv/img/1uparrow.png',2).'" alt="" title="Z-A" class="imgup" border="0"></span>';
		// print '</a>';
		// print '<a href="?sortfield='.$champ.'&amp;sortorder=asc&filter=".'.$filter.'>';
		// print '<span class="nowrap"><img src="'.dol_buildpath('/sghr/cv/img/1downarrow.png',2).'" alt="" title="A-Z" class="imgup" border="0"></span>';
		// print '</a>';
	print '</th>';
}

?>
<script>
	$( function() {
	$("#datepicker1").datepicker({ dateFormat: 'yy' });
	$( ".datepickerecvmod" ).datepicker({
    	dateFormat: 'dd/mm/yy'
	});
	$('#srch_fk_user').select2();
	$('#srch_competance').select2();
	} );
</script>


<style type="text/css">
	.select2{
		width: 71% !important;
	}
</style>
<?php

llxFooter();