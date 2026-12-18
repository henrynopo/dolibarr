<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }


dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
dol_include_once('/sghr/recruitment/class/Tag.class.php');
dol_include_once('/core/class/html.form.class.php');
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';

$langs->load('recruitment@sghr');
$langs->load('sghr@sghr');

$modname = $langs->trans("Tag");
// print_r(picto_from_langcode($langs->defaultlang));die();
// Initial Objects
$poste  = new JobPosition($db);
$Tag        = new Tag($db);
$form           = new Form($db);

$var 				= true;
$sortfield 			= GETPOST('sortfield', 'aZ09') ? GETPOST('sortfield', 'aZ09') : "rowid";
if (!in_array($sortfield, array('rowid', 'label', 'color'), true)) $sortfield = 'rowid'; // allow-list: real columns only
$sortorder 			= preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : "DESC";
$id 				= (int) GETPOST('id', 'int');
$action   			= GETPOST('action', 'aZ09');

if (!isModEnabled('sghr') || (empty($user->id) || $user->socid > 0) || (!$user->admin && !$user->hasRight('sghr', 'rec', 'read'))) {
	accessforbidden();
}


$srch_label 		= GETPOST('srch_label', 'alpha');
$srch_color    = GETPOST('srch_color', 'alpha');

// (removed dead code: an undefined $srch_date was exploded into $date, which was never used)
$bc = array(0 => 'class="impair"', 1 => 'class="pair"');

$filter = (!empty($srch_label)) ? " AND label like '%".recrutement_sql_like($srch_label)."%'" : "";

$filter .= (!empty($srch_color)) ? " AND color like '%".recrutement_sql_like($srch_color)."%'" : "";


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

// echo $filter;

$nbrtotal = $Tag->fetchAll($sortorder, $sortfield, $limit, $offset, $filter);

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);

print_barre_liste($modname, $page, dol_escape_htmltag($_SERVER["PHP_SELF"]), "", $sortfield, $sortorder, "", $nbrtotal, $nbrtotalnofiltr);


print '<form method="get" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" class="ettiq_recrut">'."\n";
	print '<input name="pagem" type="hidden" value="'.$page.'">';
	print '<input name="offsetm" type="hidden" value="'.$offset.'">';
	print '<input name="limitm" type="hidden" value="'.$limit.'">';
	print '<input name="filterm" type="hidden" value="'.dol_escape_htmltag($filter).'">';
	print '<input name="id_recrutement" type="hidden" value="">';

	print '<div style="float: right; margin: 8px;">';
		print '<a href="card.php?action=add" class="butAction" >'.$langs->trans("Add").'</a>';
	print '</div>';

	print '<table id="table-1" class="noborder" style="width: 100%;" >';
		
		print '<thead>';
			print '<tr class="liste_titre">';
				print_liste_field_titre($langs->trans("label_etiquette"),dol_escape_htmltag($_SERVER["PHP_SELF"]), "label", '', '', 'align="center"', $sortfield, $sortorder);
				print_liste_field_titre($langs->trans("color"),dol_escape_htmltag($_SERVER["PHP_SELF"]), "color", '', '', 'align="center"', $sortfield, $sortorder);
				print '<th align="center"></th>';
			print '</tr>';

			print '<tr class="liste_titre nc_filtrage_tr">';
				print '<td align="center"><input style="max-width: 129px;" class="" type="text" class="" id="srch_label" name="srch_label" value="'.dol_escape_htmltag($srch_label).'"/></td>';
				print '<td align="center"><input style="max-width: 129px;" class="" type="text" class="" id="srch_color" name="srch_color" value="'.dol_escape_htmltag($srch_color).'"/></td>';
				print '<td align="center">';
					print '<input type="image" name="button_search"  src="'.img_picto($langs->trans("Search"),'search.png','','',1).'" value="'.dol_escape_htmltag($langs->trans("Search")).'" title="'.dol_escape_htmltag($langs->trans("Search")).'">';
					print '&nbsp;<input type="image" name="button_removefilter"  src="'.img_picto($langs->trans("Search"),'searchclear.png','','',1).'" value="'.dol_escape_htmltag($langs->trans("RemoveFilter")).'" title="'.dol_escape_htmltag($langs->trans("RemoveFilter")).'">';
				print '</td>';
			print '</tr>';
		print '</thead>';

		print '<tbody>';
			$colspn = 7;
			if (count($Tag->rows) > 0) {
				for ($i=0; $i < count($Tag->rows) ; $i++) {
					$var = !$var;
					$item = $Tag->rows[$i];

					print '<tr '.$bc[$var].' >';
			    		print '<td align="center" style="">'; 
				    		print '<a href="'.dol_buildpath('/sghr/recruitment/tags/card.php?id='.(int) $item->rowid,2).'" >';
				    			print dol_escape_htmltag($item->label);
				    		print '</a>';
			    		print '</td>';
			    		// $user->fetch($item->color);
			    		print '<td align="center" style=""><span class="ettiq" style="background-color:'.recrutement_css_color($item->color).';">'.dol_escape_htmltag($item->color).'</span></td>';
			    		
						print '<td align="center"></td>';
					print '</tr>';
				}
			}else{
				print '<tr><td align="center" colspan="'.$colspn.'">'.$langs->trans("NoResults").'</td></tr>';
			}
		print '</tbody>';

	print '</table>';
print '</form>';

function field($titre,$champ){
	global $langs;
	print '<th class="" style="padding:5px; 0 5px 5px; text-align:center;">'.$langs->trans($titre).'<br>';
		print '<a href="?sortfield='.$champ.'&amp;sortorder=desc">';
		print '<span class="nowrap"><img src="'.dol_buildpath('/sghr/recruitment/img/1uparrow.png',2).'" alt="" title="Z-A" class="imgup" border="0"></span>';
		print '</a>';
		print '<a href="?sortfield='.$champ.'&amp;sortorder=asc">';
		print '<span class="nowrap"><img src="'.dol_buildpath('/sghr/recruitment/img/1downarrow.png',2).'" alt="" title="A-Z" class="imgup" border="0"></span>';
		print '</a>';
	print '</th>';
}

?>

<?php

llxFooter();