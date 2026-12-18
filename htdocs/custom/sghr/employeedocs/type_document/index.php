<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom"
if (! $res) {
    die("Include of main fails");
}

// Entry gate (first statement after the loader): module enabled, authenticated internal user, sghr documents read right
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0 || (!$user->admin && !$user->hasRight('sghr', 'docs', 'read'))) {
    accessforbidden();
}


dol_include_once('/sghr/employeedocs/class/type_document.class.php');
dol_include_once('/core/class/html.form.class.php');

$langs->load('employeedocs@sghr');

$modname = $langs->trans("Liste_des_type_document");

// Initial Objects
$type_document  = new type_document($db);
$form           = new Form($db);

$var 				= true;
$sortfield 			= GETPOST('sortfield', 'aZ09');
if (!in_array($sortfield, array('rowid', 'name'), true)) $sortfield = 'rowid';
$sortorder 			= GETPOST('sortorder', 'aZ09');
if (!in_array($sortorder, array('ASC', 'DESC'), true)) $sortorder = 'DESC';

$docs_write = ($user->admin || $user->hasRight('sghr', 'docs', 'write'));

$srch_name = GETPOST('srch_name', 'alpha');

$filter = '';
if ($srch_name !== '') $filter .= " AND name LIKE '%".$db->escape($srch_name)."%'";

$limit 	= $conf->liste_limit+1;

$page 	= max(0, GETPOST("page", 'int'));
$offset = $limit * $page;

if (GETPOST("button_removefilter_x") || GETPOST("button_removefilter")) {
	$filter = "";
	$offset = 0;
	$srch_name = "";
}

// echo $filter;

$nbrtotal = $type_document->fetchAll($sortorder, $sortfield, $limit, $offset, $filter);

llxHeader(array(), $modname, '', '', 0, 0, array(), array());

print_barre_liste($modname, $page, dol_escape_htmltag($_SERVER["PHP_SELF"]), "", $sortfield, $sortorder, "", $nbrtotal, '', 'generic', 0, '', '', $limit);

print '<form method="get" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'">'."\n";

	print '<div style="float: right; margin: 8px;">';
		if ($docs_write) print '<a href="card.php?action=add" class="butAction" >'.$langs->trans("Add").'</a>';
	print '</div>';

	print '<table id="table-1" class="noborder" style="width: 100%;" >';
		print '<thead>';
		
			print '<tr class="liste_titre">';
				print_liste_field_titre($langs->trans("Name"),dol_escape_htmltag($_SERVER["PHP_SELF"]), "rowid", '', '', 'align="center"', $sortfield, $sortorder);
				print '<th align="center">'.$langs->trans("Action").'</th>';
			print '</tr>';

			print '<tr class="liste_titre nc_filtrage_tr">';
				print '<td align="center"><input style="max-width: 129px;" type="text" class="" id="srch_name" name="srch_name" value="'.dol_escape_htmltag($srch_name).'"/></td>';
				print '<td align="center">';
					print '<input type="image" name="button_search" src="'.img_picto($langs->trans("Search"),'search.png','','',1).'" value="'.dol_escape_htmltag($langs->trans("Search")).'" title="'.dol_escape_htmltag($langs->trans("Search")).'">';
					print '&nbsp;<input type="image" name="button_removefilter" src="'.img_picto($langs->trans("Search"),'searchclear.png','','',1).'" value="'.dol_escape_htmltag($langs->trans("RemoveFilter")).'" title="'.dol_escape_htmltag($langs->trans("RemoveFilter")).'">';
				print '</td>';
			print '</tr>';

		print '</thead>';

		print '<tbody>';
			$colspn = 2;
			if (count($type_document->rows) > 0) {
				for ($i=0; $i < count($type_document->rows) ; $i++) {
					$var = !$var;
					$item = $type_document->rows[$i];
					print '<tr '.$bc[$var].' >';
			    		print '<td align="center" style="">'; 
			    			print '<a href="'.dol_buildpath('/sghr/employeedocs/type_document/card.php?id='.(int) $item->rowid,2).'" >'.dol_escape_htmltag($item->name).'</a>';
			    		print '</td>';
			    		print '<td></td>';
					print '</tr>';
				}
			}else{
				print '<tr><td align="center" colspan="'.$colspn.'">'.$langs->trans("NoResults").'</td></tr>';
			}
		print '</tbody>';

	print '</table>';
print '</form>';


?>
<script>
	$( function() {
	$( ".datepicker" ).datepicker({
    	dateFormat: 'dd/mm/yy'
	});
	} );
</script>
<style type="text/css">
	
</style>
<?php

llxFooter();