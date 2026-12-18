<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }


dol_include_once('/core/class/html.form.class.php');
// Entry gate: module enabled, internal user and recruitment read right, before any data is read
if (!isModEnabled('sghr') || (empty($user->id) || $user->socid > 0) || (!$user->admin && !$user->hasRight('sghr', 'rec', 'read'))) accessforbidden();
dol_include_once('/sghr/recruitment/class/Candidate.class.php');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');


$langs->load('recruitment@sghr');

$modname = $langs->trans("majors");

$majors   = new rect_majors($db);
$form           = new Form($db);

$var 				= true;
$sortfield 			= GETPOST('sortfield', 'aZ09') ? GETPOST('sortfield', 'aZ09') : "rowid";
$sortorder 			= preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : "DESC";
$sortfield = in_array($sortfield, array('rowid', 'label'), true) ? $sortfield : 'rowid'; // allow-list of real columns
$id 				= (int) GETPOST('id', 'int');
$action   			= GETPOST('action', 'aZ09');

// (the read right is enforced by the entry gate above)
$id_degree = (int) GETPOST('id_degree', 'int');

$srch_label 		= GETPOST('srch_label', 'alpha');

// (the old $date filter lines used an undefined variable and fed no query: removed)
$bc = array(0 => 'class="impair"', 1 => 'class="pair"');

$filter = (!empty($srch_label)) ? " AND label like '%".recrutement_sql_like($srch_label)."%'" : "";


$limit 	= $conf->liste_limit+1;

$page 	= GETPOST("page",'int');
$page = is_numeric($page) ? $page : 0;
$page = $page == -1 ? 0 : $page;
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;

if (GETPOST("button_removefilter_x") || GETPOST("button_removefilter") || $page < 0) {
	$filter = "";
	$offset = 0;
	$filter = "";
	$srch_label = "";
	$srch_color = "";
	$srch_module = "";
	$srch_date = "";
}

if($id_degree){
	$filter .= ' AND fk_degree='.$id_degree;
}

$nbrtotal = $majors->fetchAll($sortorder, $sortfield, $limit, $offset, $filter);
$nbtotalofrecords = $majors->fetchAll('', '', 0, 0, $filter);

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);

// print_barre_liste($modname, $page, dol_escape_htmltag($_SERVER["PHP_SELF"]), "", $sortfield, $sortorder, "", $nbrtotal, $nbrtotalnofiltr);

$param = '&id_degree='.(int) $id_degree; // kept in the pagination links (was undefined)
$newcardbutton = dolGetButtonTitle($langs->trans("Add"), '', 'fa fa-plus-circle', 'cardmajor.php?id_degree='.$id_degree.'&action=add', '', 1, $params);
print_barre_liste($modname, $page, dol_escape_htmltag($_SERVER["PHP_SELF"]), $param, $sortfield, $sortorder, '', $nbrtotal, $nbtotalofrecords, '', 0, $newcardbutton, '', $limit, 1, 0, 1);


$head = menu_degrees($id_degree);
print dol_get_fiche_head($head, 'majors', $langs->trans('major'), -1, 'generic');

print '<form method="get" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" class="list_majors">'."\n";
	print '<input name="pagem" type="hidden" value="'.(int) $page.'">';
	print '<input name="offsetm" type="hidden" value="'.(int) $offset.'">';
	print '<input name="limitm" type="hidden" value="'.(int) $limit.'">';
	print '<input name="filterm" type="hidden" value="'.dol_escape_htmltag($filter).'">';
	print '<input name="id_degree" type="hidden" value="'.$id_degree.'">';

	print '<table id="table-1" class="noborder" style="width: 100%;" >';
		
		print '<thead>';
			print '<tr class="liste_titre">';
				print_liste_field_titre($langs->trans("Label"),dol_escape_htmltag($_SERVER["PHP_SELF"]), "label", '', '', 'align="center"', $sortfield, $sortorder);
				print '<th align="center"></th>';
			print '</tr>';

			print '<tr class="liste_titre nc_filtrage_tr">';
				print '<td align="center"><input style="max-width: 129px;" class="" type="text" class="" id="srch_label" name="srch_label" value="'.dol_escape_htmltag($srch_label).'"/></td>';
				print '<td align="center">';
					$searchpicto = $form->showFilterButtons();
					print $searchpicto;
				print '</td>';
			print '</tr>';
		print '</thead>';

		print '<tbody>';
			$colspn = 7;
			if (count($majors->rows) > 0) {
				for ($i=0; $i < count($majors->rows) ; $i++) {
					$var = !$var;
					$item = $majors->rows[$i];

					print '<tr '.$bc[$var].' >';
			    		print '<td align="center" style="">'; 
				    		print '<a href="'.dol_buildpath('/sghr/recruitment/candidates/degrees/cardmajor.php?id='.(int) $item->rowid.'&id_degree='.$id_degree,2).'" >';
				    			print dol_escape_htmltag($item->label);
				    		print '</a>';
			    		print '</td>';
			    		
						print '<td align="center"></td>';
					print '</tr>';
				}
			}else{
				print '<tr><td align="center" colspan="'.$colspn.'">'.$langs->trans("NoResults").'</td></tr>';
			}
		print '</tbody>';

	print '</table>';
print '</form>';

?>

<?php

llxFooter();