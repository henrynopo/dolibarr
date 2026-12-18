<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../main.inc.php")) $res=@include("../main.inc.php");       // For root directory
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }


dol_include_once('/sghr/recruitment/class/CandidateStage.class.php');
dol_include_once('/sghr/recruitment/class/Candidate.class.php');
dol_include_once('/sghr/recruitment/class/Department.class.php');
dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
dol_include_once('/core/class/html.form.class.php');
require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';


$langs->load('recruitment@sghr');
$langs->load('sghr@sghr');

$modname = $langs->trans("recru_recherche_avancee_condid");

$etapes         = new CandidateStage($db);
$candidature   = new Candidate($db);
$Candidate   = new Candidate($db);
$candidatures2  = new Candidate($db);
$employe        = new User($db);
$etiquette      = new Tag($db);
$JobPosition         = new JobPosition($db);

$form           = new Form($db);

$var 				= true;
$sortfield 			= GETPOST('sortfield', 'aZ09') ? GETPOST('sortfield', 'aZ09') : "rowid";
if (!in_array($sortfield, array('rowid', 'sujet', 'nom', 'prenom', 'niveau', 'email', 'tel', 'mobile', 'poste', 'Department', 'responsable', 'contact', 'origine', 'etape', 'date_depot', 'date_disponible', 'salaire_demande', 'salaire_propose', 'appreciation', 'apport_par', 'Tag', 'refuse', 'employe'), true)) $sortfield = 'rowid';
$sortorder 			= preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : "DESC";
$id 				= (int) GETPOST('id', 'int');
$action   			= GETPOST('action', 'aZ09');

dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');

if (!isModEnabled('sghr') || (empty($user->id) || $user->socid > 0) || (!$user->admin && !$user->hasRight('sghr', 'rec', 'read'))) {
	accessforbidden();
}


$filter = "";

$limit 	= $conf->liste_limit+1;

$page 	= GETPOST("page",'int');
$page = (int) $page;
$page = $page == -1 ? 0 : $page;
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;

if (GETPOST("button_removefilter_x") || GETPOST("button_removefilter") || $page < 0) {
	header('Location: ./search.php?mainmenu=recrutement');
}



// Filtrage par JobPosition
$srchpost_label 		= (int) GETPOST('srchpost_label', 'int');
$srchpost_departement 	= (int) GETPOST('srchpost_departement', 'int');
$srchpost_lieu 			= (int) GETPOST('srchpost_lieu', 'int');
$srchpost_email 		= GETPOST('srchpost_email', 'alpha');
$srchpost_date 			= recrutement_sql_date(GETPOST('srchpost_date', 'alpha'));
$srchpost_status 		= GETPOST('srchpost_status', 'aZ09');
$srchpost_nb_nouveauemploye = (float) GETPOST('srchpost_nb_nouveauemploye', 'alpha');
$srchpost_responsable_RH 	= (int) GETPOST('srchpost_responsable_RH', 'int');
$srchpost_responsable_recrutement = (int) GETPOST('srchpost_responsable_recrutement', 'int');

// Filtrage par JobPosition (sub-selects limitees a l'entite courante)
$sqlopt = ' AND entity = '.(int) $conf->entity.')';

$filter .= ($srchpost_label > 0) ? " AND poste = ".$srchpost_label."\n" : "";
$filter .= ($srchpost_departement > 0) ? " AND poste in (select rowid from `".MAIN_DB_PREFIX."JobPosition` where Department = ".$srchpost_departement.$sqlopt."\n" : "";
$filter .= ($srchpost_lieu > 0) ? " AND poste in (select rowid from `".MAIN_DB_PREFIX."JobPosition` where lieu = ".$srchpost_lieu.$sqlopt."\n" : "";
$filter .= (!empty($srchpost_email)) ? " AND poste in (select rowid from `".MAIN_DB_PREFIX."JobPosition` where email like '%".recrutement_sql_like($srchpost_email)."%".$sqlopt."\n" : "";
$filter .= ($srchpost_responsable_recrutement > 0) ? " AND poste in (select rowid from `".MAIN_DB_PREFIX."JobPosition` where responsable_recrutement = ".$srchpost_responsable_recrutement.$sqlopt."\n" : "";
$filter .= (!empty($srchpost_nb_nouveauemploye)) ? " AND poste in (select rowid from `".MAIN_DB_PREFIX."JobPosition` where nb_nouveauemploye = ".$srchpost_nb_nouveauemploye.$sqlopt."\n" : "";
$filter .= ($srchpost_responsable_RH > 0) ? " AND poste in (select rowid from `".MAIN_DB_PREFIX."JobPosition` where responsable_RH = ".$srchpost_responsable_RH.$sqlopt."\n" : "";
$filter .= (!empty($srchpost_date)) ? " AND poste in (select rowid from `".MAIN_DB_PREFIX."JobPosition` where CAST(date as date) >= '".$srchpost_date."' AND entity = ".(int) $conf->entity.")\n" : "";
$filter .= (!empty($srchpost_status)) ? " AND poste in (select rowid from `".MAIN_DB_PREFIX."JobPosition` where status = '".$srchpost_status."' AND entity = ".(int) $conf->entity.")\n" : "";





// Filtrage par Candidate
$srchcandi_sujet	= 	GETPOST('srchcandi_sujet', 'alpha');
$srchcandi_etape	= 	GETPOST('srchcandi_etape', 'array:int');
$srchcandi_nom		= 	GETPOST('srchcandi_nom', 'alpha');
$srchcandi_niveau	= 	GETPOST('srchcandi_niveau', 'alpha');
$srchcandi_contact	= 	(int) GETPOST('srchcandi_contact', 'int');
$srchcandi_email	= 	GETPOST('srchcandi_email', 'alpha');
$srchcandi_tel		= 	GETPOST('srchcandi_tel', 'alpha');
$srchcandi_mobile	= 	GETPOST('srchcandi_mobile', 'alpha');
$srchcandi_origine	= 	(int) GETPOST('srchcandi_origine', 'int');
$srchcandi_poste	= 	(int) GETPOST('srchcandi_poste', 'int');
$srchcandi_resume	= 	GETPOST('srchcandi_resume', 'alpha');
$srchcandi_date_depot	= 	recrutement_sql_date(GETPOST('srchcandi_date_depot', 'alpha'));
$srchcandi_responsable	= 	(int) GETPOST('srchcandi_responsable', 'int');
$srchcandi_departement	= 	(int) GETPOST('srchcandi_departement', 'int');
$srchcandi_appreciation	= 	(int) GETPOST('srchcandi_appreciation', 'int');
$srchcandi_apport_par	= 	GETPOST('srchcandi_apport_par', 'alpha');
$srchcandi_salaire_demande	= 	(float) GETPOST('srchcandi_salaire_demande', 'alpha');
$srchcandi_salaire_propose	= 	(float) GETPOST('srchcandi_salaire_propose', 'alpha');
$srchcandi_date_disponible	= 	recrutement_sql_date(GETPOST('srchcandi_date_disponible', 'alpha'));
$etiq						= 	GETPOST('srchcandi_etiquettes', 'array:int');

$srchcandi_etiquettes = "";
$etiq = (array) $etiq;
foreach ($etiq as $etiqid) {
    if ((int) $etiqid > 0) $srchcandi_etiquettes .= ((int) $etiqid).",";
}
$srchcandi_etiquettes = rtrim($srchcandi_etiquettes, ",");
$etiq = array();
foreach ($srchcandi_etiquettes === '' ? array() : explode(',', $srchcandi_etiquettes) as $etiqid) $etiq[] = (int) $etiqid;

if (is_array($srchcandi_etape) && !empty($srchcandi_etape)) {
	$a = 0;
	$filter .= " AND (";
	foreach ($srchcandi_etape as $key => $value) {
		if($a > 0)
			$filter .= " OR";
		$filter .= " etape = ".(int) $value."";
		$a++;
	}
	$filter .= " )\n";
}
// print_r($srchcandi_etape);
$filter .= (!empty($srchcandi_sujet)) ? " AND sujet like '%".recrutement_sql_like($srchcandi_sujet)."%'\n" : "";
$filter .= (!empty($srchcandi_nom)) ? " AND nom like '%".recrutement_sql_like($srchcandi_nom)."%'\n" : "";
$filter .= (!empty($srchcandi_niveau)) ? " AND niveau like '%".recrutement_sql_like($srchcandi_niveau)."%'\n" : "";
$filter .= (!empty($srchcandi_contact)) ? " AND contact = ".$srchcandi_contact."\n" : "";
$filter .= (!empty($srchcandi_date_depot)) ? " AND CAST(date_depot as date) =  '".$srchcandi_date_depot."'\n" : "";
$filter .= (!empty($srchcandi_responsable)) ? " AND responsable = ".$srchcandi_responsable."\n" : "";
$filter .= (!empty($srchcandi_departement)) ? " AND Department = ".$srchcandi_departement."\n" : "";
$filter .= (!empty($srchcandi_email)) ? " AND email like '%".recrutement_sql_like($srchcandi_email)."%'\n" : "";
$filter .= (!empty($srchcandi_tel)) ? " AND tel like '%".recrutement_sql_like($srchcandi_tel)."%'\n" : "";
$filter .= (!empty($srchcandi_mobile)) ? " AND mobile like '%".recrutement_sql_like($srchcandi_mobile)."%'\n" : "";
$filter .= (!empty($srchcandi_appreciation)) ? " AND appreciation = ".$srchcandi_appreciation."\n" : "";
$filter .= (!empty($srchcandi_origine)) ? " AND origine = ".$srchcandi_origine."\n" : "";
$filter .= (!empty($srchcandi_apport_par)) ? " AND apport_par like '%".recrutement_sql_like($srchcandi_apport_par)."%'\n" : "";
$filter .= (!empty($srchcandi_poste)) ? " AND poste = ".$srchcandi_poste."\n" : "";
$filter .= (!empty($srchcandi_salaire_demande)) ? " AND salaire_demande = ".$srchcandi_salaire_demande."\n" : "";
$filter .= (!empty($srchcandi_salaire_propose)) ? " AND salaire_propose = ".$srchcandi_salaire_propose."\n" : "";
$filter .= (!empty($srchcandi_resume)) ? " AND resume like '%".recrutement_sql_like($srchcandi_resume)."%'\n" : "";
$filter .= (!empty($srchcandi_date_disponible)) ? " AND CAST(date_disponible as date) =  '".$srchcandi_date_disponible."'\n" : "";
$filter .= (!empty($srchcandi_etiquettes)) ? " AND Tag IN (".$srchcandi_etiquettes.")" : "";


// echo $filter;


$noneorblock = "hidecollapse";
if(empty($filter)){
	$noneorblock = "";
	$filter = " AND 1<0 ";
}

$nbrtotal = $Candidate->fetchAll($sortorder, $sortfield, $limit, $offset, $filter);
$nbrtotalnofiltr = $candidatures2->fetchAll("", "", "", "", $filter);
// $nbrtotalnofiltr = $nbrtotal;

// print_r($Candidate->rows);
$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);


print load_fiche_titre($modname);
// print_barre_liste($modname, $page, $_SERVER["PHP_SELF"], "", $sortfield, $sortorder, "", $nbrtotal, $nbrtotalnofiltr);

print '<form method="POST" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'"><input type="hidden" name="token" value="'.newToken().'">'."\n";
// print_barre_liste($modname, $page, $_SERVER["PHP_SELF"], "", $sortfield, $sortorder, "", $num, $nbrtotal);

print '<input type="hidden" name="sortfield" value="'.$sortfield.'" id="sortfield_">';
print '<input type="hidden" name="sortorder" value="'.$sortorder.'" id="sortorder_">';
print '<input type="hidden" name="limit" value="'.$limit.'" id="limit_">';
print '<input type="hidden" name="offset" value="'.$offset.'" id="offset_">';
print '<input type="hidden" name="filter" value="'.dol_escape_htmltag($filter).'" id="filter_">';



print '<div class="search_filter_avancer modulerecrutement">';


print '<span class="choosefilterwith">';
    print '<a class="greenbutton" id="srch_with_postes" >';
    print '<img src="'.dol_buildpath('/sghr/recruitment/img/collapse.png',2).'" >';
    print '<span class="text">'.$langs->trans('recru_postes').'</span>';
    print '</a>';
print '</span>';

print '<div class="srch_with_postes '.$noneorblock.'">';

print '<div class="div-table-responsive">';
print '<div class="fichecenter">';
	print '<div class="fichehalfleft">';
	    // print '<div class="titesformsrecru" style=""><b>'.$langs->trans('recrutement').'</b></div>';
	    print '<table class="border nc_table_" width="100%">';
	        // print '<thead>';
	        //     print '<tr class="liste_titre">';
	        //     print '<th colspan="2">'.$langs->trans('recrutement').'</th>';
	        //     print '</tr>';
	        // print '</thead>';
	        print '<tbody>';
	        print '<tr>';
	            print '<td class=" firsttd200px" >'.$langs->trans('PosteOccupe').'</td>';
	            print '<td>'.$JobPosition->select_postes($srchpost_label,'srchpost_label').'</td>';
	            // print '<td ><input type="text" class="" id="label" value="'.$srchpost_label.'"  style="padding:8px 0px 8px 8px; width:97%" name="srchpost_label" autocomplete="off"/>';
	            print '</td>';
	        print '</tr>';

	        print '<tr>';
	            print '<td >'.$langs->trans('Department').'</td>';
	            print '<td>'.$JobPosition->select_departement($srchpost_departement,'srchpost_departement').'</td>';
	        print '</tr>';

	        print '<tr>';
	            print '<td>'.$langs->trans('lieu').'</td>';
	            print '<td>'.$form->select_company($srchpost_lieu,'srchpost_lieu','','SelectThirdParty').'</td>';
	        print '</tr>';

	        print '<tr>';
	            print '<td >'.$langs->trans('email').'</td>';
	            print '<td ><input type="text" class="" value="'.dol_escape_htmltag($srchpost_email).'" style="width:97%; padding:8px 0px 8px 8px;" name="srchpost_email" autocomplete="off"/>';
	            print '</td>';
	        print '</tr>';

	        print '<tr>';
	            print '<td >'.$langs->trans('responsable_recrutement').'</td>';
	            print '<td >'.$JobPosition->select_user($srchpost_responsable_recrutement,'srchpost_responsable_recrutement',1,"rowid","login").'</td>';
	        print '</tr>';

	        print '<tr>';
	            print '<td >'.$langs->trans('nb_nouveauemploye').'</td>';
	            print '<td ><input type="number" id="nb_nouveauemploye" name="srchpost_nb_nouveauemploye" value="'.$srchpost_nb_nouveauemploye.'" min="0"  autocomplete="off"/>';
	            print '</td>';
	        print '</tr>';

	        // print '<tr>';
	        //     print '<td >'.$langs->trans('description_p').'</td>';
	        //     print '<td >';
	        //         print '<textarea name="description" style="width:97%;">'.$srchpost_description.'</textarea>';
	        //     print '</td>';
	        // print '</tr>';

	        print '</tbody>';
	    print '</table>';
	print '</div>';
	print '<div class="fichehalfright">';
	print '<div class="ficheaddleft">';
	    // print '<div class="titesformsrecru" style=""><b>'.$langs->trans('offre').'</b></div>';
	    print '<table  class="border nc_table_" width="100%" >';
	        // print '<thead>';
	        //     print '<tr class="liste_titre">';
	        //     print '<th colspan="2">'.$langs->trans('offre').'</th>';
	        //     print '</tr>';
	        // print '</thead>';
	        print '<tbody>';
	            print '<tr>';
	                print '<td class=" firsttd200px" >'.$langs->trans('responsable_RH').'</td>';
	                print '<td >'.$JobPosition->select_user($srchpost_responsable_RH,'srchpost_responsable_RH',1,"rowid","login").'</td>';
	            print '</tr>';
	            $date="";
	            if($srchpost_date){
	                $date=explode('-', $srchpost_date);
	                $date=$date[2].'/'.$date[1].'/'.$date[0];
	            }
	            print '<tr>';
	                print '<td >'.$langs->trans('date_pr_empbouche').'</td>';
	            	print '<td ><input type="text" name="srchpost_date" value="'.dol_escape_htmltag($date).'" class="datepickerncon" id="date" ></td>';
	            print '</tr>';
	            print '<tr>';
	                print '<td >'.$langs->trans('Status').'</td>';
	            	$select = '<select id="srchpost_status" name="srchpost_status">';
					$select .= '<option value=""></option>';
					$select .= '<option value="Recrutementencours">'.$langs->trans('recrutement_cours').'</option>';
					$select .= '<option value="Recrutementfinalise">'.$langs->trans('recrutement_finalise').'</option>';
					$select .= '<option value="Recrutementarrete">'.$langs->trans('recrutement_arrete').'</option>';
					$select .= '</select>';
					$select=str_replace('value="'.$srchpost_status.'"', 'value="'.$srchpost_status.'" selected', $select);
					print '<td >';
					print $select;
					print '</td >';
	            print '</tr>';
	        print '</tbody>';
	    print '</table>';
	print '</div>';
	print '</div>';
print '</div>';
print '</div>';

print '<div style="clear:both;"></div>';
print '</div>'; // end srch_with_postes



















print '<span class="choosefilterwith">';
    print '<a class="greenbutton" id="srch_with_candidatures" >';
    print '<img src="'.dol_buildpath('/sghr/recruitment/img/collapse.png',2).'" >';
    print '<span class="text">'.$langs->trans('recru_candidatures').'</span>';
    print '</a>';
print '</span>';

print '<div class="srch_with_candidatures '.$noneorblock.'" style="display:block;">';



// Nom & Tag
print '<div class="div-table-responsive">';
print '<table class="border nc_table_" width="100%">';
        print '<tr>';
            print '<td colspan="2" class="alletapesrecru">';
                $etapes->fetchAll();
                $nb=count($etapes->rows);
                $etapecandid ='';
                for ($i=0; $i < $nb; $i++) { 
                    $etap=$etapes->rows[$i];

                    $etapecandid .= '<label class="etapes" >';
                		$chkd = "";
                		if($srchcandi_etape){
	                    	if(in_array($etap->rowid, $srchcandi_etape))
	                    		$chkd = "checked";
                		}
                        $etapecandid .= '<input type="checkbox" id="'.(int) $etap->rowid.'" '.$chkd.' style="display:none;" value="'.(int) $etap->rowid.'" name="srchcandi_etape[]" class="etapes">';
                        $etapecandid .= ' <span class="radio"></span>';
                        $etapecandid .= '<span style="font-size:14px"> '.dol_escape_htmltag($langs->trans($etap->label)).'</span>';
                    $etapecandid .= '</label>';


                }
                // print_r($item->etapes);die();
                // $etapecandid = str_replace('<input type="checkbox" id="'.$srchcandi_etape.'"', '<input type="radio" id="'.$srchcandi_etape.'" checked ', $etapecandid);
                print $etapecandid;
            print '</td>';
        print '</tr>';
print '</table>';
print '</div>';
print '<div class="div-table-responsive">';
print '<table class="border nc_table_" width="100%">';
        print '<tr>';
            print '<td colspan="" class="" style="width: 125px;">';
            print $langs->trans('sujet')."<br>";
            print '</td >';
            print '<td colspan="3" class="">';
            print '<input type="text" class="" id="sujet" value="'.dol_escape_htmltag($srchcandi_sujet).'" style="padding:8px 0px 8px 8px; width:calc(100% - 15px)" name="srchcandi_sujet"  autocomplete="off"/>';
            print '</td >';
        print '</tr>';
        print '<tr>';
            print '<td colspan="" class="" style="width: 125px;">';
            print $langs->trans('nom_candidat')."<br>";
            print '</td >';
            print '<td colspan="" class="">';
            print '<input type="text" class="" id="nom_candidat" value="'.dol_escape_htmltag($srchcandi_nom).'" style="padding:8px 0px 8px 8px; width:80%" name="srchcandi_nom"  autocomplete="off"/>';
            print '</td>';
            print '<td colspan="" class="" style="width: 125px;">';
            print $langs->trans('Tag');
            print '</td >';
            print '<td >';
            print '<span class="etiquettesrecru">';
            print $candidature->select_etiquette($srchcandi_etiquettes,'srchcandi_etiquettes[]');
            print '</span>';
            print '</td>';
        print '</tr>';
print '</table>';
print '</div>';

print '<div class="clear" style="margin-top: 4px;"></div>';

// info
print '<div class="fichecenter" >';
    print '<div class="fichehalfleft">';
        print '<table class="border nc_table_" width="100%">';
            print '<body>';
                print '<tr>';
                    print '<td class=" firsttd200px" style="text-align:left;">'.$langs->trans('contact').'</td>';
                    print '<td>';
                    print $candidature->select_contact($srchcandi_contact,'srchcandi_contact');
                    print '</td>';
                print '</tr>';

                print '<tr>';
                    print '<td style="text-align:left;">'.$langs->trans('email_contact').'</td>';
                    print '<td ><input type="text" class="" id="email" style="width:60%;min-width:150px; padding:8px 0px 8px 8px;" name="srchcandi_email" value="'.dol_escape_htmltag($srchcandi_email).'" autocomplete="off"/></td>';
                print '</tr>';

                print '<tr>';
                    print '<td style="text-align:left;">'.$langs->trans('tel').'</td>';
                    print '<td ><input type="text" class="" id="tel" style="width:60%;min-width:150px; padding:8px 0px 8px 8px;" name="srchcandi_tel" value="'.dol_escape_htmltag($srchcandi_tel).'" autocomplete="off"/></td>';
                print '</tr>';

                print '<tr>';
                    print '<td style="text-align:left;">'.$langs->trans('mobile').'</td>';
                    print '<td ><input type="text" class="" id="mobile" style="width:60%;min-width:150px; padding:8px 0px 8px 8px;" name="srchcandi_mobile" value="'.dol_escape_htmltag($srchcandi_mobile).'" autocomplete="off"/></td>';
                print '</tr>';

                print '<tr>';
                    print '<td style="text-align:left;">'.$langs->trans('niveau').'</td>';
                    print '<td >'.$candidature->select_niveau($srchcandi_niveau,"srchcandi_niveau").'</td>';
                print '</tr>';

            print '</tbody>';
        print '</table>';
        print '<br>';
    print '</div>';

    print '<div class="fichehalfright">';
    print '<div class="ficheaddleft">';
        print '<table class="border nc_table_" width="100%" >';
            print '<tbody>';
                print '<tr>';
                    print '<td style="text-align:left;" class=" firsttd200px">'.$langs->trans('responsable_candidature').'</td>';
                    print '<td style="">';
                    print $JobPosition->select_user($srchcandi_responsable,'srchcandi_responsable');
                    print '</td>';
                print '</tr>';

                print '<tr>';
                    print '<td  style="text-align:left;">'.$langs->trans('appreciation').'</td>';
                    print '<td  style="">';
                        print '<div>';
                            print '<div class="rating">';
                                $rating  ='<input type="radio" id="star5" name="srchcandi_appreciation" value="5" data-status="'.$langs->trans('Excellent').'" onchange="get_status_appreciation(this)" /><label  title="'.$langs->trans('Excellent').'" for="star5"></label>';
                                $rating .='<input type="radio" id="star4" name="srchcandi_appreciation" value="4" data-status="'.$langs->trans('Très_bien').'" onchange="get_status_appreciation(this)" /><label  title="'.$langs->trans('Très_bien').'" for="star4"></label>';
                                $rating .='<input type="radio" id="star3" name="srchcandi_appreciation" value="3" data-status="'.$langs->trans('Bien').'" onchange="get_status_appreciation(this)" /><label  title="'.$langs->trans('Bien').'" for="star3"></label>';
                                $rating .='<input type="radio" id="star2" name="srchcandi_appreciation" value="2" data-status="'.$langs->trans('Satisfaisant').'" onchange="get_status_appreciation(this)" /><label title="'.$langs->trans('Satisfaisant').'" for="star2"></label>';
                                $rating .='<input type="radio" id="star1" name="srchcandi_appreciation" value="1" data-status="'.$langs->trans('Insuffisant').'" onchange="get_status_appreciation(this)" /><label title="'.$langs->trans('Insuffisant').'" for="star1"></label>';

                                $rating = str_replace('value="'.$srchcandi_appreciation.'"', 'value="'.$srchcandi_appreciation.'" checked', $rating);
                                print $rating;
                            print '</div>';
                            $status=[1=>$langs->trans('Insuffisant'),2=>$langs->trans('Satisfaisant'),3=>$langs->trans('Bien'),4=>$langs->trans('Très_bien'),5=>$langs->trans('Excellent')];
                            $clscolor = "";
                            if(!empty($srchcandi_appreciation)){
                                if($srchcandi_appreciation > 2)
                                    $clscolor = "greenbg";
                                else
                                    $clscolor = "redbg";
                            }
                            print '<div class="txt appreciationdetail '.$clscolor.'">';
                                print isset($status[$srchcandi_appreciation]) ? $status[$srchcandi_appreciation] : '';
                            print '</div>';
                        print '</div>';
                    print '</td>';
                print '</tr>';

        
                print '<tr>';
                    print '<td style="text-align:left;">'.$langs->trans('origine').'</td>';
                    print '<td style="">';
                    print $candidature->select_origine($srchcandi_origine,'srchcandi_origine');
                    print '</td>';
                print '</tr>';

                print '<tr>';
                    print '<td style="text-align:left;">'.$langs->trans('apport_par').'</td>';
                    print '<td style=""><input type="text" name="srchcandi_apport_par" value="'.dol_escape_htmltag($srchcandi_apport_par).'" style="width:100%;" ></td>';
                print '</tr>';
            print '</tbody>';
        print '</table>';
    print '</div>';
    print '</div>';
    print '<div class="clear"></div>';
print '</div>';

// post & contrat
print '<div class="fichecenter postandcontrat">';
    print '<div class="fichehalfleft">';
        print '<div class="topheaderrecrutmenus"><span>'.$langs->trans('poste').'</span></div>';
        print '<div class="divcontaintable">';
        print '<table class="border nc_table_" width="100%">';
            print '<body>';
                print '<tr>';
                    print '<td style="text-align:left;" class=" firsttd200px">'.$langs->trans('fonction').'</td>';
                    print '<td >';
                        print $JobPosition->select_postes($srchcandi_poste,'srchcandi_poste');
                    print '</td>';
                print '</tr>';

                print '<tr>';
                    print '<td style="text-align:left;">'.$langs->trans('Department').'</td>';
                    print '<td style="">';
                        print $JobPosition->select_departement($srchcandi_departement,'srchcandi_departement');
                    print '</td>';
                print '</tr>';
                $date_depot = "";
                if($srchcandi_date_depot){
                    $date=explode('-', $srchcandi_date_depot);
                    $date_depot=$date[2].'/'.$date[1].'/'.$date[0];
                }
                print '<tr>';
                    print '<td >'.$langs->trans('date_depot').'</td>';
                    print '<td ><input type="text" name="srchcandi_date_depot" value="'.dol_escape_htmltag($date_depot).'" class="datepickerncon" ></td>';
                print '</tr>';


            print '</tbody>';
        print '</table>';
        print '</div>';
    print '</div>';

    print '<div class="fichehalfright">';
    print '<div class="ficheaddleft">';    
        print '<div class="bordercontainr">';    
        print '<div class="topheaderrecrutmenus"><span>'.$langs->trans('contrat').'</span></div>';
        print '<div class="divcontaintable">';
        print '<table class="border nc_table_" width="100%">';
            print '<body>';

                print '<tr>';
                    print '<td style="text-align:left;" class=" firsttd200px">'.$langs->trans('salaire_demande').'</td>';
                    print '<td ><input type="number" min="0" value="'.$srchcandi_salaire_demande.'" name="srchcandi_salaire_demande" > </td>';
                print '</tr>';

                print '<tr>';
                    print '<td style="text-align:left;">'.$langs->trans('salaire_propose').'</td>';
                    print '<td ><input type="number" min="0" value="'.$srchcandi_salaire_propose.'" name="srchcandi_salaire_propose" > </td>';
                print '</tr>';

                $date_disponible = "";
                if(!empty($srchcandi_date_disponible)){
	                $date=explode('-', $srchcandi_date_disponible);
	                $date_disponible=$date[2].'/'.$date[1].'/'.$date[0];
                }
                print '<tr>';
                    print '<td style="text-align:left;">'.$langs->trans('date_disponible').'</td>';
                    print '<td>';
                        print '<input type="text" class="datepickerncon" value="'.dol_escape_htmltag($date_disponible).'" name="srchcandi_date_disponible" autocomplete="off" >';
                    print '</td>';
                print '</tr>';


            print '</tbody>';
        print '</table>';
        print '</div>';
        print '</div>';
    print '</div>';
    print '</div>';

    print '<div class="clear"></div>';
print '</div>';

// Description
print '<table class="border nc_table_" width="100%">';
    print '<body>';
        print '<tr>';
            print '<td style="width:180px;text-align:left;" >'.$langs->trans('resume').'</td>';
            print '<td >';
                print '<textarea name="srchcandi_resume" style="width:calc(100% - 8px);">'.dol_escape_htmltag($srchcandi_resume, 0, 1).'</textarea>';
            print '</td>';
        print '</tr>';
    print '</tbody>';
print '</table>';



print '<div style="clear:both;"></div>';

print '</div>'; // end srch_with_candidatures

print '</div>';





















print '<div style="text-align:center;margin: 27px 0 6px;">';
print '<input type="submit" value="'.$langs->trans('Search').'" name="bouton" class="butAction" />';
print '<input type="submit" value="'.$langs->trans('Reset').'" name="button_removefilter" class="butAction" />';
print '</div>';


print '</form>';

$options = http_build_query(array(
	'srchpost_label' => $srchpost_label, 'srchpost_departement' => $srchpost_departement, 'srchpost_lieu' => $srchpost_lieu,
	'srchpost_email' => $srchpost_email, 'srchpost_date' => $date, 'srchpost_status' => $srchpost_status,
	'srchpost_nb_nouveauemploye' => $srchpost_nb_nouveauemploye, 'srchpost_responsable_RH' => $srchpost_responsable_RH,
	'srchpost_responsable_recrutement' => $srchpost_responsable_recrutement,
	'srchcandi_sujet' => $srchcandi_sujet, 'srchcandi_nom' => $srchcandi_nom, 'srchcandi_niveau' => $srchcandi_niveau,
	'srchcandi_contact' => $srchcandi_contact, 'srchcandi_email' => $srchcandi_email, 'srchcandi_tel' => $srchcandi_tel,
	'srchcandi_mobile' => $srchcandi_mobile, 'srchcandi_origine' => $srchcandi_origine, 'srchcandi_poste' => $srchcandi_poste,
	'srchcandi_resume' => $srchcandi_resume, 'srchcandi_date_depot' => $date_depot, 'srchcandi_responsable' => $srchcandi_responsable,
	'srchcandi_departement' => $srchcandi_departement, 'srchcandi_appreciation' => $srchcandi_appreciation,
	'srchcandi_apport_par' => $srchcandi_apport_par, 'srchcandi_salaire_demande' => $srchcandi_salaire_demande,
	'srchcandi_salaire_propose' => $srchcandi_salaire_propose, 'srchcandi_date_disponible' => $date_disponible,
));
foreach ((array) $srchcandi_etape as $etapeid) $options .= '&srchcandi_etape%5B%5D='.(int) $etapeid;
foreach ((array) $etiq as $etiqid) $options .= '&srchcandi_etiquettes%5B%5D='.(int) $etiqid;


$modname = $langs->trans("recru_result_of_search");
print_barre_liste($modname, $page, dol_escape_htmltag($_SERVER["PHP_SELF"]), $options, $sortfield, $sortorder, "", $nbrtotal, $nbrtotalnofiltr);

print '<form method="get" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'">'."\n";
print '<input name="pagem" type="hidden" value="'.$page.'">';
print '<input name="offsetm" type="hidden" value="'.$offset.'">';
print '<input name="limitm" type="hidden" value="'.$limit.'">';
print '<input name="filterm" type="hidden" value="'.dol_escape_htmltag($filter).'">';
// print '<input name="id_cv" type="hidden" value="'.$id_ecv.'">';

// print '<div style="float: right; margin: 8px;">';
// print '<a href="card.php?action=add" class="butAction" >'.$langs->trans("Add").'</a>';
// print '</div>';

print '<div class="div-table-responsive">';
print '<table id="table-1" class="noborder" style="width: 100%;" >';
print '<thead>';
	print '<tr class="liste_titre">';

	field($langs->trans("sujet"),'sujet');
	field($langs->trans("nom_candidat"),'nom_candidat');
	field($langs->trans("contact"),'contact');
	field($langs->trans("niveau"),'niveau');
	field($langs->trans("situation"),'situation');
	field($langs->trans("responsable"),'responsable');
	field($langs->trans("Department"),'Department');
	// print '<th align="center"></th>';

	print '</tr>';
print '</thead>';

print '<tbody>';
$colspn = 7;
if (count($Candidate->rows) > 0) {
	// Prechargement hors boucle (aucune requete SQL dans la boucle d'affichage)
	$map_etape = array();
	foreach ((array) $etapes->rows as $stagerow) $map_etape[(int) $stagerow->rowid] = $stagerow;
	$ids_user = array(); $ids_contact = array(); $ids_dep = array();
	foreach ((array) $Candidate->rows as $candrow) {
		if ((int) $candrow->responsable > 0) $ids_user[(int) $candrow->responsable] = (int) $candrow->responsable;
		if ((int) $candrow->contact > 0) $ids_contact[(int) $candrow->contact] = (int) $candrow->contact;
		if ((int) $candrow->Department > 0) $ids_dep[(int) $candrow->Department] = (int) $candrow->Department;
	}
	$map_user = recrutement_fetch_users($ids_user);
	$map_contact = recrutement_fetch_contacts($ids_contact);
	$map_dep = array();
	if (!empty($ids_dep)) {
		$DepartmentPreload = new departements($db);
		$DepartmentPreload->fetchAll('', '', 0, 0, ' AND rowid IN ('.implode(',', $ids_dep).')');
		foreach ((array) $DepartmentPreload->rows as $deprow) $map_dep[(int) $deprow->rowid] = $deprow;
	}
	$bc = array(0 => 'class="impair"', 1 => 'class="pair"');
	for ($i=0; $i < count($Candidate->rows) ; $i++) {
		$var = !$var;
		$item = $Candidate->rows[$i];

    	$responsable = isset($map_user[(int) $item->responsable]) ? $map_user[(int) $item->responsable] : null;
		$contact = isset($map_contact[(int) $item->contact]) ? $map_contact[(int) $item->contact] : null;
		$etap = isset($map_etape[(int) $item->etape]) ? $map_etape[(int) $item->etape] : null;
		$dep = isset($map_dep[(int) $item->Department]) ? $map_dep[(int) $item->Department] : null;
    	
		print '<tr '.$bc[$var].' >';
    		print '<td align="center" style=""><a href="'.dol_buildpath('/sghr/recruitment/candidates/card.php?id='.(int) $item->rowid,2).'" >';
    			print dol_escape_htmltag($item->sujet);
    		print '</a></td>';
    		print '<td align="center">'.dol_escape_htmltag($item->nom).'</td>';
    		print '<td align="center">';
    			if($item->contact){
    				    				// print $contact->firstname.' '.$contact->lastname;
    				print $contact ? $contact->getNomUrl(1) : '';
    			}
    		print '</td>';
    		print '<td align="center">'.dol_escape_htmltag($langs->trans($item->niveau)).'</td>';
    		print '<td align="left" class="etat">';
    			// if($item->etape && $item->refuse ==0){
    				if ($etap) {
    				print'<span style="background-color:'.dol_escape_htmltag($etap->color).';color:white;padding:0 15px;"></span>&nbsp;&nbsp;';
    				print dol_escape_htmltag($langs->trans($etap->label));
			}
    			// }
    			// if($item->refuse ==1){
    			// 	print'<span style="background-color:#ff5858;color:white;padding:0 15px;"></span>&nbsp;&nbsp;';
    			// 	print 'Refuser';
    			// }
    			if($item->refuse ==1){
    				print '&nbsp;<span class="refuse"><b>(Refuser)</b></span>';
    				// print'<span style="background-color:white;color:white;padding:0 15px;"></span>&nbsp;&nbsp;';
    			}
    		print '</td>';
    		print '<td align="center" style="">'.($responsable ? $responsable->getNomUrl(0) : '').'</td>';
    		

    		print '<td align="center" style="">';
	    		if($dep){
	    				    			print '<a href="'.dol_buildpath('/sghr/recruitment/departments/card.php?id='.(int) $item->Department,2).'" >'.dol_escape_htmltag($dep->label).'</a>';
	    		}
    		print '</td>';
    		
			// print '<td align="center"></td>';
		print '</tr>';
	}
}else{
	print '<tr><td align="center" colspan="'.$colspn.'">'.$langs->trans("NoResults").'</td></tr>';
}
print '</tbody>';
print '</table>';
print '</div>';
print '</form>';


function field($titre,$champ){
	global $langs,$filter;
	print '<th class="" style="padding:5px; 0 5px 5px; text-align:center;">'.$langs->trans($titre).'<br>';
	print '</th>';
}

?>
<script>
	$(function() {
        $('.hidecollapse').stop().slideToggle(100);
	    $('#srch_with_candidatures').click(function(){
	        $('.srch_with_candidatures').stop().slideToggle(100);
	        return false;
	    });
	    $('#srch_with_postes').click(function(){
	        $('.srch_with_postes').stop().slideToggle(100);
	        return false;
	    });
		$("#datepicker1").datepicker({ dateFormat: 'yy' });
		$( ".datepicker" ).datepicker({
	    	dateFormat: 'dd/mm/yy'
		});
		$('#srch_fk_user').select2();
		$('#srch_competance').select2();
		$('select#srchpost_status').select2();
		$('#niveau').select2();
		$('#srchpost_lieu').select2();
	});
</script>


<style type="text/css">
	table.border th {
	    padding: 7px 8px 7px 8px;
	}
	@media only screen and (max-width: 570px){
		td,th {
		    white-space: nowrap;
		}
	}
	.refuse{
		color:#e01212f2;
		font-size: 11px;
	}
</style>
<?php

llxFooter();