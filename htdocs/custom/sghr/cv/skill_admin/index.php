<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }


// Entry gate: module enabled, internal user only, cv read right (checked before any other include).
if (!isModEnabled('sghr')) accessforbidden();
if (empty($user->id) || $user->socid > 0) accessforbidden();
dol_include_once('/sghr/lib/sghr.lib.php');
if (!$user->admin && !sghr_user_has_right($user, 'cv->read')) accessforbidden();

dol_include_once('/sghr/cv/class/Cv.class.php');
dol_include_once('/sghr/cv/class/Skill.class.php');
dol_include_once('/core/class/html.form.class.php');
dol_include_once('/sghr/cv/lib/cv.lib.php');


$langs->load('cv@sghr');

$modname = $langs->trans("ecv_competences");

// Initial Objects
$cvProfile  = new Cv($db);
$Skill = new Skill($db);
$form           = new Form($db);

$var 				= true;
$sortfield 			= GETPOST('sortfield', 'aZ09') ? GETPOST('sortfield', 'aZ09') : "rowid";
// Only real columns of llx_Skill can be used to sort
if (!in_array($sortfield, array('rowid', 'name', 'icon'), true)) $sortfield = 'rowid';
$sortorder 			= preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : "DESC";
$id 				= (int) GETPOST('id', 'int');
$action   			= GETPOST('action', 'aZ09');

// The cv read right is checked by the entry gate above.


$srch_name = GETPOST('srch_name');
$srch_value 		= GETPOST('srch_value');


$filter = '';
$param = '';	// extra url parameters for the sort links (none on this list)
if ($srch_name !== '') {
	$filter .= " AND name LIKE '%".$db->escape($db->escapeforlike($srch_name))."%'";	// escaped LIKE pattern
}




$limit 	= $conf->liste_limit+1;

$page 	= GETPOST("page",'int');
$page = (int) $page;
if ($page < 0) $page = 0;	// no "show all" mode on this list
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;

if (GETPOST("button_removefilter_x") || GETPOST("button_removefilter") || $page < 0) {
	$filter = "";
	$offset = 0;
	$filter = "";
	$srch_name = "";
	$srch_title = "";
}

// echo $filter;

$nbrtotal = $Skill->fetchAll($sortorder, $sortfield, $limit, $offset, $filter);

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);


print_barre_liste($modname, $page, dol_escape_htmltag($_SERVER["PHP_SELF"]), "", $sortfield, $sortorder, "", max(0, (int) $nbrtotal), '');
$id_ecv = (int) GETPOST('id_ecv', 'int');
// if(!empty($id_ecv)){
// 	$head = ecvAdminPrepareHead($id_ecv);
//     dol_fiche_head($head,'Skill','',	0,"Skill@Skill");
// }

print '<form method="get" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" class="competcecv">'."\n";
    print '<input name="pagem" type="hidden" value="'.(int) $page.'">';
    print '<input name="offsetm" type="hidden" value="'.(int) $offset.'">';
    print '<input name="limitm" type="hidden" value="'.(int) $limit.'">';
    print '<input name="filterm" type="hidden" value="'.dol_escape_htmltag($filter).'">';

    print '<div style="float: right; margin: 8px;">';
    	if ($user->admin || sghr_user_has_right($user, 'cv->write')) {
    		print '<a href="card.php?action=add" class="butAction" >'.$langs->trans("Add").'</a>';
    	}
    print '</div>';

    print '<table id="table-1" class="noborder" style="width: 100%;" >';
    print '<thead>';

        print '<tr class="liste_titre">';
			print_liste_field_titre($langs->trans("ecv_competence"), dol_escape_htmltag($_SERVER["PHP_SELF"]), "", "", $param, 'align="left"', $sortfield, $sortorder);
			print_liste_field_titre($langs->trans("ecv_icon_competence"), dol_escape_htmltag($_SERVER["PHP_SELF"]), "", "", $param, 'align="left"', $sortfield, $sortorder);
            print '<th align="center">'.$langs->trans("Action").'</th>';
        print '</tr>';

        print '<tr class="liste_titre nc_filtrage_tr">';
            print '<td align="left"><input style="max-width: 129px;" type="text" class="" id="srch_name" name="srch_name" value="'.dol_escape_htmltag($srch_name).'"/></td>';

            print '<td align="left"></td>';
            print '<td align="center">';
    	    print '<input type="image" name="button_search" src="'.img_picto($langs->trans("Search"),'search.png','','',1).'" value="'.dol_escape_htmltag($langs->trans("Search")).'" title="'.dol_escape_htmltag($langs->trans("Search")).'">';
    	    print '&nbsp;<input type="image" name="button_removefilter" src="'.img_picto($langs->trans("Search"),'searchclear.png','','',1).'" value="'.dol_escape_htmltag($langs->trans("RemoveFilter")).'" title="'.dol_escape_htmltag($langs->trans("RemoveFilter")).'"></td>';
        print '</tr>';
    print '</thead>';
    print '<tbody>';
	$colspn = 5;
	$cvProfile->fetch($id_ecv);

$bc = array(0 => 'class="pair"', 1 => 'class="impair"');
		if (count($Skill->rows) > 0) {
			for ($i=0; $i < count($Skill->rows) ; $i++) {


				$var = !$var;
				$item = $Skill->rows[$i];

				print '<tr '.$bc[$var].' >';
		    		print '<td align="left" style=""> ';
		    		print '<a href="'.dol_buildpath('/sghr/cv/skill_admin/card.php?id='.(int) $item->rowid, 2).'" >';
		    		print dol_escape_htmltag($item->name);
		    		print '</a></td>';
		    		print '<td align="left" style="">';
		    		print '<div> <ul style="padding: 0;list-style: none;">';
				        if($item->icon){
		                    print '<li>';
		                        $minifile = basename((string) $item->icon);
		                        // $dt_files = getAdvancedPreviewUrl('ecv', 'Skill/'.$item->rowid.'/'.$minifile, 1, '&entity='.(!empty($object->entity)?$object->entity:$conf->entity));
		                        $dt_files = getAdvancedPreviewUrl('ecv', 'Skill/'.$minifile, 1, '&entity='.(int) $conf->entity);
	                        // getAdvancedPreviewUrl() returns an empty array when the file type is not allowed for preview
	                        if (is_array($dt_files) && !empty($dt_files['url'])) {

		                        print ' <a href="'.dol_escape_htmltag($dt_files['url']).'" class="'.dol_escape_htmltag($dt_files['css']).'" target="'.dol_escape_htmltag($dt_files['target']).'" mime="'.dol_escape_htmltag($dt_files['mime']).'">' ;
		                            print '<img class="photo" title="'.dol_escape_htmltag($minifile).'" height="20px" alt="Fichier binaire" src="'.dol_escape_htmltag($dt_files['url']).'" border="0" name="image" >';
		                        print '</a> ';
	                        }
		                    print '</li>';
				        }
				        print '</ul></div>';
		    		print '</td>';
		    		print '<td></td>';
				print '</tr>';
			}
		}else{
			print '<tr><td align="center" colspan="'.$colspn.'">'.$langs->trans("NoResults").'</td></tr>';
		}

print '</tbody></table>';
    print '<div id="lightbox" style="display:none;"><p>X</p><div id="content"><img src="" /></div></div>';
print '</form>';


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
    $('#select_projet').select2();
    $('#select_tache').select2();

	$('#select_onechambre>select').select2();
	} );

	$('.lightbox_trigger').click(function(e) {
            e.preventDefault();
            var image_href = $(this).attr("href");
            $('#lightbox #content').html('<img src="' + image_href + '" />');
            $('#lightbox').show();
        });

        $('#lightbox,#lightbox p').click(function() {
            $('#lightbox').hide();
        });
</script>
<style type="text/css">
	
</style>
<?php

llxFooter();