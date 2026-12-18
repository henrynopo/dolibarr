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

// Sort field allow-list (real columns of the Candidate table)
$candidate_sortfields = array('rowid', 'sujet', 'nom', 'prenom', 'email', 'tel', 'mobile', 'poste', 'contact', 'etape', 'employe', 'refuse', 'date_depot', 'responsable', 'Department');

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/sghr/recruitment/class/CandidateStage.class.php');
dol_include_once('/sghr/recruitment/class/Candidate.class.php');
dol_include_once('/sghr/recruitment/class/Department.class.php');
dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
dol_include_once('/core/class/html.form.class.php');

require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');	// batch helpers recrutement_fetch_users() / recrutement_fetch_contacts()


$langs->load('recruitment@sghr');
$langs->load('sghr@sghr');	// Chinese labels of the "Department" title live in sghr.lang (a key already translated keeps its translation)

$modname = $langs->trans("Candidate");
// print_r(picto_from_langcode($langs->defaultlang));die();
// Initial Objects
$Candidate 	= new Candidate($db);
$candidatures2 	= new Candidate($db);
$JobPosition      	= new JobPosition($db);
$etapes      	= new CandidateStage($db);
$form        	= new Form($db);

$var 				= true;
$sortfield 			= in_array(GETPOST('sortfield', 'aZ09'), $candidate_sortfields, true) ? GETPOST('sortfield', 'aZ09') : "rowid";
$sortorder 			= preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : "DESC";
$id 				= GETPOST('id', 'int');
$action   			= GETPOST('action', 'aZ09');
$request_method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';

// (rights are checked by the entry gate at the top of this page)

// Free text of a search field: the request value as a string, or '' when it is not one (an array would break the SQL escaping)
$sghrRequestText = function ($paramname) {
	$value = GETPOST($paramname);
	return is_string($value) ? trim($value) : '';
};


$srch_sujet 		= $sghrRequestText('srch_sujet');
$srch_nom 		    = (int) GETPOST('srch_nom', 'int');
$srch_prenom 		= $sghrRequestText('srch_prenom');
$srch_poste 		= (int) GETPOST('srch_poste', 'int');
$srch_contact 		= (int) GETPOST('srch_contact', 'int');
$srch_etape         = (int) GETPOST('srch_etape', 'int');
$srch_date          = $sghrRequestText('srch_date');
$srch_responsable   = (int) GETPOST('srch_responsable', 'int');
$srch_departement   = (int) GETPOST('srch_departement', 'int');
$selectyear         = (int) GETPOST('selectyear', 'int');
$srch_niveau = $sghrRequestText('srch_niveau');
$filter = '';
// Day/month/year typed in the date picker → SQL date, '' when it is not a valid date
$srch_date_sql = recrutement_sql_date($srch_date);

// Text filters: LIKE with the wildcards typed by the user made inert; id filters: equality on an integer
$filter .= ($srch_sujet !== '') ? " AND sujet LIKE '%".recrutement_sql_like($srch_sujet)."%'" : "";
// if($srch_nom){
// 	$arr_nom = explode(' ', $srch_nom);
// 	if($arr_nom[0] && $arr_nom[1]){
// 	}else
// 		$filter .= " AND ( nom LIKE '%".$srch_nom."%' OR prenom LIKE '%".$srch_nom."%')";
// }
$filter .= (!empty($srch_nom)) ? " AND rowid = ".$srch_nom : "";
// $filter .= (!empty($srch_prenom)) ? " AND prenom LIKE '%".$srch_prenom."%' " : "";

$filter .= (!empty($srch_poste)) ? " AND poste =".$srch_poste."" : "";

$filter .= (!empty($srch_etape)) ? " AND etape =".$srch_etape."" : "";

$filter .= ($srch_niveau !== '') ? " AND niveau LIKE '%".recrutement_sql_like($srch_niveau)."%'" : "";

$filter .= (!empty($srch_contact)) ? " AND contact = ".$srch_contact."" : "";

// A typed date that is not a valid day/month/year matches nothing (as the former comparison with '0000-00-00' did)
if ($srch_date !== '') $filter .= ($srch_date_sql !== '') ? " AND CAST(date_depot AS date) = '".$srch_date_sql."'" : " AND 1 = 0";

$filter .= (!empty($srch_responsable)) ? " AND responsable = ".$srch_responsable."" : "";

$filter .= (!empty($srch_departement)) ? " AND Department = ".$srch_departement."" : "";

// die($filter);

// echo $filter;

$gridorlist = '';
dol_include_once('/sghr/lib/sghr.lib.php');	// provides verifyToken(), which is not a core function
// The view-mode switch changes a constant shared by every user of the entity: only a user allowed to write
// candidatures changes it, through a POST carrying the CSRF token (the two forms of the toolbar); otherwise
// (read-only user, GET, missing or bad token, unexpected value) the stored value is kept.
$canChooseView = ($user->admin || $user->hasRight('sghr', 'rec', 'write'));
$viewAsked = ($canChooseView && $request_method === 'POST' && verifyToken(GETPOST('token', 'aZ09'))) ? GETPOST('gridorlist', 'aZ09', 2) : '';
if ($viewAsked === 'GRID' || $viewAsked === 'LIST') {
  $res = dolibarr_set_const($db, 'RECRUTEMENT_OPTION_CHOOSE_GRIDORLIST', $viewAsked, 'chaine', 0, '', $conf->entity);
  $gridorlist = $viewAsked;
  } 
else{
  $gridorlist = (string) dolibarr_get_const($db, 'RECRUTEMENT_OPTION_CHOOSE_GRIDORLIST', $conf->entity);
}

if ($gridorlist == "GRID"){
    header('Location: '.dol_buildpath('/sghr/recruitment/candidates/kanban.php',2));
    exit;	// the kanban page takes over, the list is not rendered behind the redirect
}




$limit 	= $conf->liste_limit+1;
$page 	= GETPOST("page",'int');
$page = is_numeric($page) ? $page : 0;
$page = $page == -1 ? 0 : $page;
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;
$yearnow = date('Y');


if (GETPOST("button_removefilter_x") || GETPOST("button_removefilter") || $page < 0) {
	$filter = "";
	$offset = 0;
	$filter = "";
	$srch_rowid = "";
	$srch_nom = "";
	$srch_poste = "";
	$srch_sujet = "";
	$srch_etape = 0;
	$srch_niveau = 0;
	$srch_contact = 0;
	$srch_date = "";
	$srch_responsable = 0;
	$srch_departement = 0;
	$selectyear = -1;
}
// Year filter of the list: an integer (the entity filter is added by Candidate::fetchAll())
if (!empty($selectyear) && $selectyear != -1 ) {
	$filter .= " AND YEAR(date_depot) = ".(int) $selectyear;
}


$nbrtotal = $Candidate->fetchAll($sortorder, $sortfield, $limit, $offset, $filter);
$nbrtotalnofiltr = $candidatures2->fetchAll();

// echo $conf->liste_limit;
$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);

// $nbtotalofrecords = '';
// // die($conf->global->MAIN_DISABLE_FULL_SCANLIST);
// if (empty($conf->global->MAIN_DISABLE_FULL_SCANLIST))
// {
// 	$result = $db->query($sql);
// 	$nbtotalofrecords = $db->num_rows($result);
// 	if (($page * $limit) > $nbtotalofrecords)	// if total resultset is smaller then paging size (filtering), goto and load page 0
// 	{
// 		$page = 0;
// 		$offset = 0;
// 	}
// }
// Links of the bar and of the sort titles target this page only (never $_SERVER['PHP_SELF'], the browser can make it point anywhere)
print_barre_liste($modname, (int) $page, 'index.php', "", $sortfield, $sortorder, "", (int) $nbrtotal, (int) $nbrtotalnofiltr);
// print_barre_liste($modname, $page, $_SERVER["PHP_SELF"], "", $sortfield, $sortorder, "", $nbrtotal, $nbrtotalnofiltr,'',0,'','',$limit);
// print_barre_liste($modname, $page, $_SERVER["PHP_SELF"], "", $sortfield, $sortorder, "", $nbrtotal, $nbrtotalnofiltr,'',0,'','',$limit);

// View switch: the two POST forms (token and asked view inside) stand outside the filter form below, the icon
// buttons of the toolbar submit them through their form attribute. They are not printed for a user who may not
// change the shared constant (the switch is then hidden).
if ($canChooseView) {
	print '<form id="sghrviewlist" method="post" action="index.php" style="display:none;"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="gridorlist" value="LIST"></form>';
	print '<form id="sghrviewgrid" method="post" action="kanban.php" style="display:none;"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="gridorlist" value="GRID"></form>';
}
print '<form method="get" action="index.php" class="kanban_recrut">'."\n";
	print '<div class="div_h">';
		print '<div style="float: left; width:10%; margin-bottom: 8px;">';
			print '<div>';
				if ($canChooseView) {
					print '<button type="submit" form="sghrviewlist" class="icon_list" data-type="list" style="border:0; background:none; padding:0;"><img src="'.dol_buildpath('/sghr/recruitment/img/list.png',2).'" style="height:30px" id="list" alt=""></button>';
				print '<button type="submit" form="sghrviewgrid" class="icon_list" data-type="grid" style="border:0; background:none; padding:0;"><img src="'.dol_buildpath('/sghr/recruitment/img/grip.png',2).'" style="height:30px" alt=""></button>';
				}
			print '</div>';
		print '</div>';
		
		print '<div class="statusdetailcolorsback" style="display: block;">';
			$etapes->fetchAll();
			$arr_etapes=[];
			for ($i=0; $i <count($etapes->rows); $i++) { 
				$etape=$etapes->rows[$i];
				$arr_etapes[(int) $etape->rowid]=0;
				for ($j=0; $j < count($candidatures2->rows) ; $j++) { 
					$candidat=$candidatures2->rows[$j];
					if((int) $candidat->etape == (int) $etape->rowid){ $arr_etapes[(int) $etape->rowid]++; };
				}
					$etapeColor = recrutement_css_color($etape->color);	// legend colour: hexadecimal notation only, grey otherwise
					print '<span class="statusname STATUSPROPAL_0">';
						print '<span class="colorstatus" style="background:'.($etapeColor !== '' ? $etapeColor : '#808080').';"></span>';
						print '<span class="labelstatus"><span class="counteleme">'.$arr_etapes[(int) $etape->rowid].'</span></span>&nbsp';
						print dol_escape_htmltag($langs->trans($etape->label));
					print '</span>';
			}
			// print_r($arr_etapes);die();
		print '</div>';

		print '<div style="float: left; margin-bottom: 8px; width:20%">';
			print '<a href="card.php?action=add" class="butAction" style="float:right">'.$langs->trans("Add").'</a>';
		print '</div>';
	print '</div>';

	print '<div style="width:100%; float:left" >';
		print'<select style="float:left;" id="selectyear" name="selectyear">';
			$years = $Candidate->getYears("date_depot");
			// die($selectyear);
			print'<option value="-1" >'.$langs->trans("Toutes").'</option>';
			krsort($years);
			foreach ($years as $key => $value) {
				$slctd2="";
				if((int) $key == $selectyear){
					$slctd2="selected";
				}
				print'<option value="'.(int) $key.'" '.$slctd2.'>'.(int) $key.'</option>';
			}
		print'</select>';
		print '<input type="image" name="button_search" src="'.img_picto($langs->trans("Search"),'search.png','','',1).'" value="'.dol_escape_htmltag($langs->trans("Search")).'" title="'.dol_escape_htmltag($langs->trans("Search")).'">';
	print '</div>';
	
	print '<div class="list">';
			print '<input name="pagem" type="hidden" value="'.(int) $page.'">';
			print '<input name="offsetm" type="hidden" value="'.(int) $offset.'">';
			print '<input name="limitm" type="hidden" value="'.(int) $limit.'">';
			print '<input name="filterm" type="hidden" value="'.dol_escape_htmltag($filter).'">';


			print '<table id="table-1" class="noborder tablerecrutement" style="width: 100%;" >';
				print '<thead>';
					print '<tr class="liste_titre">';

						// print_liste_field_titre($langs->trans("sujet"),'index.php', "sujet", '', '', 'align="left"', $sortfield, $sortorder);
						print_liste_field_titre($langs->trans("nom_candidat"),'index.php', "nom", '', '', 'align="left"', $sortfield, $sortorder);
						print_liste_field_titre($langs->trans("poste"),'index.php', "poste", '', '', 'align="left"', $sortfield, $sortorder);
						print_liste_field_titre($langs->trans("contact"),'index.php', "contact", '', '', 'align="left"', $sortfield, $sortorder);
						print_liste_field_titre($langs->trans("situation"),'index.php', "etape", '', '', 'align="left"', $sortfield, $sortorder);
						print_liste_field_titre($langs->trans("date_depot"),'index.php', "date_depot", '', '', 'align="left"', $sortfield, $sortorder);
						print_liste_field_titre($langs->trans("responsable"),'index.php', "responsable", '', '', 'align="left"', $sortfield, $sortorder);
						print_liste_field_titre($langs->trans("Department"),'index.php', "Department", '', '', 'align="left"', $sortfield, $sortorder);
						print '<th align="left"></th>';


					print '</tr>';

					print '<tr class="liste_titre nc_filtrage_tr">';
						print '<td align="left">'.$Candidate->select_with_filter($srch_nom,'srch_nom').'</td>';
						// print '<td align="left"><input placeholder="'.$langs->trans("Lastname").'" class="maxwidth100" type="text" id="srch_nom" name="srch_nom" value="'.$srch_nom.'"/> <input placeholder="'.$langs->trans("Firstname").'" class="maxwidth100" type="text" id="srch_prenom" name="srch_prenom" value="'.$srch_prenom.'"/></td>';
						print '<td align="left">'.$JobPosition->select_with_filter($srch_poste,"srch_poste").'</td>';
						print '<td align="left">'.$Candidate->select_contact($srch_contact,'srch_contact').'</td>';
						print '<td align="left">'.$Candidate->select_etapes($srch_etape,'srch_etape').'</td>';
						print '<td align="left">';
							print '<input style="max-width: 129px;" type="text" class="datepickerncon" id="srch_date" name="srch_date" value="'.dol_escape_htmltag($srch_date).'" autocomplete="off" />';
						print '</td>';
						print '<td align="left">'.$JobPosition->select_user($srch_responsable,'srch_responsable').'</td>';
						print '<td align="left">'.$JobPosition->select_departement($srch_departement,'srch_departement').'</td>';
						print '<td align="left">';
							print '<input type="image" name="button_search"  src="'.img_picto($langs->trans("Search"),'search.png','','',1).'" value="'.dol_escape_htmltag($langs->trans("Search")).'" title="'.dol_escape_htmltag($langs->trans("Search")).'">';
							print '&nbsp;<input type="image" name="button_removefilter"  src="'.img_picto($langs->trans("Search"),'searchclear.png','','',1).'" value="'.dol_escape_htmltag($langs->trans("RemoveFilter")).'" title="'.dol_escape_htmltag($langs->trans("RemoveFilter")).'">';
						print '</td>';
					print '</tr>';
				print '</thead>';

				print '<tbody>';
			$colspn = 9;

			// Related rows of the listed candidates, loaded in one query each (no query inside the listing loop)
			$ids_poste = $ids_department = $ids_user = $ids_contact = array();
			for ($i = 0; $i < count($Candidate->rows); $i++) {
				$candrow = $Candidate->rows[$i];
				if ((int) $candrow->poste > 0) $ids_poste[(int) $candrow->poste] = (int) $candrow->poste;
				if ((int) $candrow->Department > 0) $ids_department[(int) $candrow->Department] = (int) $candrow->Department;
				if ((int) $candrow->responsable > 0) $ids_user[(int) $candrow->responsable] = (int) $candrow->responsable;
				if ((int) $candrow->contact > 0) $ids_contact[(int) $candrow->contact] = (int) $candrow->contact;
			}
			// Job positions: rowid => label (same entity filter as JobPosition::fetch())
			$map_poste = array();
			if (count($ids_poste)) {
				$resqlPostes = $db->query("SELECT rowid, label FROM ".MAIN_DB_PREFIX."JobPosition WHERE entity = ".(int) $conf->entity." AND rowid IN (".implode(',', $ids_poste).")");
				while ($resqlPostes && $objPoste = $db->fetch_object($resqlPostes)) $map_poste[(int) $objPoste->rowid] = $objPoste->label;
				if ($resqlPostes) $db->free($resqlPostes);
			}
			// Departments: rowid => label (same entity filter as departements::fetch())
			$map_department = array();
			if (count($ids_department)) {
				$resqlDepartments = $db->query("SELECT rowid, label FROM ".MAIN_DB_PREFIX."departements WHERE entity = ".(int) $conf->entity." AND rowid IN (".implode(',', $ids_department).")");
				while ($resqlDepartments && $objDepartment = $db->fetch_object($resqlDepartments)) $map_department[(int) $objDepartment->rowid] = $objDepartment->label;
				if ($resqlDepartments) $db->free($resqlDepartments);
			}
			// Stages: rowid => row, from the rows already loaded by fetchAll() above (no query here)
			$map_etape = array();
			for ($i = 0; $i < count($etapes->rows); $i++) $map_etape[(int) $etapes->rows[$i]->rowid] = $etapes->rows[$i];
			// Users and contacts: one entity-filtered query each
			$map_user = recrutement_fetch_users($ids_user);
			foreach ($map_user as $responsableUser) $responsableUser->status = $responsableUser->statut; // same as User::fetch(): getNomUrl() strikes out disabled users on ->status
			$map_contact = recrutement_fetch_contacts($ids_contact);

			if (count($Candidate->rows) > 0) {
				for ($i=0; $i < count($Candidate->rows) ; $i++) {
					$var = !$var;
					$item = $Candidate->rows[$i];

			    	$responsable = new User($db);
		   			$etapes = new CandidateStage($db);

					print '<tr '.$bc[$var].' >';
			    		// print '<td align="center" style=""><a href="'.dol_buildpath('/sghr/recruitment/candidates/card.php?id='.(int) $item->rowid,2).'" >';
			    		// 	print $item->sujet;
			    		// print '</a></td>';
			    		
			    		print '<td align="left" style=""><a href="'.dol_buildpath('/sghr/recruitment/candidates/card.php?id='.(int) $item->rowid,2).'" >';
			    			print dol_escape_htmltag($item->nom.' '.$item->prenom);
			    		print '</a></td>';
			    		
			    		// print '<td align="left">'.$item->prenom.' '.$item->nom.'</td>';
			    		print '<td align="left" style="">';
			    			if($item->poste){
			    				$poste = new JobPosition($db);
				    			// rowid/label taken from the array loaded before the loop (no query inside the listing loop)
			    		if (isset($map_poste[(int) $item->poste])) {
			    			$poste->id = $poste->rowid = (int) $item->poste;
			    			$poste->label = $map_poste[(int) $item->poste];
			    		}
				    			print $poste->getNomUrl(0);
			    			}else{ 
			    				print '<b>__</b>';
			    			}
		    			PRINT '</td>';
			    		// print '<td align="left">'.$langs->trans($item->niveau).'</td>';

			    		print '<td align="left">';
			    			if($item->contact){
		   						$contact = new Contact($db);
			    				// loaded in one query before the loop (no query inside the listing loop)
	    				$contact = isset($map_contact[(int) $item->contact]) ? $map_contact[(int) $item->contact] : $contact;
			    				// print $contact->firstname.' '.$contact->lastname;
			    				print $contact->getNomUrl(1);
			    			}else{
			    				print '<b>__</b>';
			    			}
			    		print '</td>';

			    		print '<td align="left" class="etat">';
			    				// taken from the rows loaded before the loop (no query inside the listing loop)
	    				if (isset($map_etape[(int) $item->etape])) {
	    					$etapes->id = $etapes->rowid = (int) $map_etape[(int) $item->etape]->rowid;
	    					$etapes->label = $map_etape[(int) $item->etape]->label;
	    					$etapes->color = $map_etape[(int) $item->etape]->color;
	    				}
			    				$etapeColor = recrutement_css_color($etapes->color);	// stage colour: hexadecimal notation only, grey otherwise
						print'<span class="colorstatus" style="background-color:'.($etapeColor !== '' ? $etapeColor : '#808080').';"></span>&nbsp;&nbsp;';
			    				print dol_escape_htmltag($langs->trans($etapes->label));
				    			if($item->refuse ==1){
				    				print '&nbsp;<span class="refuse"><b>(Refuser)</b></span>';
				    				// print'<span style="background-color:white;color:white;padding:0 15px;"></span>&nbsp;&nbsp;';
				    			}
			    		print '</td>';

			    		print '<td align="left">';
							if($item->date_depot){
								print dol_print_date($db->jdate($item->date_depot), '%d/%m/%Y');	// day/month/year (an empty or zero date prints nothing)
								// (the deposit date is printed on the line above)
							}
						print '</td>';

			    		print '<td align="left" style="">';
			    			if($item->responsable){
				    			// loaded in one query before the loop (no query inside the listing loop)
	    				$responsable = isset($map_user[(int) $item->responsable]) ? $map_user[(int) $item->responsable] : $responsable;
				    			print $responsable->getNomUrl(0);
			    			}else{ 
			    				print '<b>__</b>';
			    			}
		    			PRINT '</td>';

			    		print '<td align="left" style="">';
				    		if($item->Department){
		   						$Department = new departements($db);
				    			// rowid/label taken from the array loaded before the loop (no query inside the listing loop)
			    			if (isset($map_department[(int) $item->Department])) {
			    				$Department->rowid = $Department->id = (int) $item->Department;
			    				$Department->label = $map_department[(int) $item->Department];
			    			}
				    			print '<a href="'.dol_buildpath('/sghr/recruitment/departments/card.php?id='.(int) $item->Department,2).'" >'.dol_escape_htmltag($Department->label).'</a>';
				    		}
			    		print '</td>';
			    		
						print '<td align="left"></td>';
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
	global $langs;
	print '<th class="" style="padding:5px; 0 5px 5px; text-align:center;">'.$langs->trans($titre).'<br>';
		print '<a href="?sortfield='.dol_escape_htmltag($champ).'&amp;sortorder=desc">';
		print '<span class="nowrap"><img src="'.dol_buildpath('/sghr/recruitment/img/1uparrow.png',2).'" alt="" title="Z-A" class="imgup" border="0"></span>';
		print '</a>';
		print '<a href="?sortfield='.dol_escape_htmltag($champ).'&amp;sortorder=asc">';
		print '<span class="nowrap"><img src="'.dol_buildpath('/sghr/recruitment/img/1downarrow.png',2).'" alt="" title="A-Z" class="imgup" border="0"></span>';
		print '</a>';
	print '</th>';
}
llxFooter();
$db->close();
?>
<script>
	$(function(){
        $('#list').css('background-color','rgba(0, 0, 0, 0.15)');
		$( ".datepicker" ).datepicker({
	    	dateFormat: 'dd/mm/yy'
		});
		$('select#niveau').select2();

		// $('.icon_list').click(function(){
  //       	$type=$(this).data('type');
  //       	if($type == 'list'){
  //       		$('#grid').css('background-color','white');
  //       		$('#list').css('background-color','rgba(0, 0, 0, 0.15)');
  //       		$('.board').hide();
  //       		$('.list').show();
  //       	}
  //       	if($type == 'grid'){
  //       		$('#list').css('background-color','white');
  //       		$('#grid').css('background-color','rgba(0, 0, 0, 0.15)');
  //               window.location.href="<?php echo dol_buildpath('/sghr/recruitment/candidates/candidature-v2.php',2);?>";
  //       		$('.board').show();
  //       		$('.list').hide();
  //       	}
  //       });

	});
</script>


<style type="text/css">
	
<?php

