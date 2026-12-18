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

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/sghr/lib/sghr.lib.php');
dol_include_once('/sghr/recruitment/class/CandidateStage.class.php');
dol_include_once('/sghr/recruitment/class/Candidate.class.php');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');
dol_include_once('/sghr/recruitment/class/Department.class.php');
dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
dol_include_once('/core/class/html.form.class.php');



$langs->load('recruitment@sghr');
$langs->load('sghr@sghr');

$modname = $langs->trans("Candidate");
// print_r(picto_from_langcode($langs->defaultlang));die();
// Initial Objects
$Candidate 	= new Candidate($db);
$candidatures2 	= new Candidate($db);
$JobPosition      	= new JobPosition($db);
$etapes      	= new CandidateStage($db);
$form        	= new Form($db);

$var 				= true;
$sortfield 			= GETPOST('sortfield', 'aZ09') ? GETPOST('sortfield', 'aZ09') : "rowid";
$sortorder 			= preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : "DESC";
$id 				= GETPOST('id', 'int');
$action   			= GETPOST('action', 'aZ09');    // read for compatibility only: this page has no state-changing action

// (rights are checked by the entry gate at the top of this page)


$id_candid = (int) GETPOST('id_candid', 'int');
$limit = GETPOST('limit', 'int') ?GETPOST('limit', 'int') : $conf->liste_limit;
$param = '';    // legacy list parameters (no filter on this page)
$filter = '';
$id_recrutement = 0;


$page 	= GETPOST("page",'int');
$page = is_numeric($page) ? $page : 0;
$page = $page == -1 ? 0 : $page;
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;

// Multicompany: the events are reached only through their parent candidature, which must belong to the current
// entity (llx_Candidate.entity, the same predicate as Candidate::fetch()). The entity column of the event row is
// deliberately not tested, so that no historical event is hidden by a wrong value on the event row itself.
$sql = "SELECT e.* FROM ".MAIN_DB_PREFIX."candid_events AS e";
$sql .= " WHERE e.fk_candidat = ".(int) $id_candid;
$sql .= " AND EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."Candidate AS c WHERE c.rowid = e.fk_candidat AND c.entity = ".(int) $conf->entity.")";

$result = $db->query($sql);
if ($result) {
	$nbtotalofrecords = $db->num_rows($result);
	$db->free($result);
} else {
	dol_syslog('events.php: '.$db->lasterror(), LOG_ERR);
	$nbtotalofrecords = 0;
}
if (($page * $limit) > $nbtotalofrecords)	// if total resultset is smaller then paging size (filtering), goto and load page 0
{
	$page = 0;
	$offset = 0;
}


$sql .= $db->order('e.date', 'DESC');
$sql .= $db->plimit($limit + 1, $offset);
$resql = $db->query($sql);

$num = 0;
$event_lines = array();
$stage_ids = array();
if ($resql)
{
	$num = $db->num_rows($resql);
	// Batch load: read the page of events first, then load their stages in ONE query (no fetch() inside a loop)
	while ($obj = $db->fetch_object($resql))
	{
		$event = explode('_', (string) $obj->event);
		$obj->typ_event = isset($event[0]) ? (string) $event[0] : '';
		$obj->id_event = isset($event[1]) ? (int) $event[1] : 0;
		if ($obj->id_event > 0) $stage_ids[$obj->id_event] = $obj->id_event;
		$event_lines[] = $obj;
	}
	$db->free($resql);
	if (count($event_lines) > $limit) array_splice($event_lines, (int) $limit);    // the query fetches one row more than the page size
}
$stages = array();
if (!empty($stage_ids) && $etapes->fetchAll('', '', 0, 0, ' AND rowid IN ('.implode(',', $stage_ids).')') > 0)
{
	foreach ($etapes->rows as $line) $stages[(int) $line->rowid] = $line->label;
}



$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);

print_barre_liste($modname, $page, dol_escape_htmltag($_SERVER["PHP_SELF"]), $param, '', '', '', $num, $nbtotalofrecords, 'generic', 0, '', '', $limit, 0, 0, 1);

$head = menu_candidature($id_candid);
print dol_get_fiche_head(
    $head,
    'events',
    '',
    0,
    "recruitment@sghr"
);

print '<form method="get" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" class="Event_cnadid">'."\n";
	
	print '<input name="pagem" type="hidden" value="'.$page.'">';
	print '<input name="offsetm" type="hidden" value="'.$offset.'">';
	print '<input name="limitm" type="hidden" value="'.$limit.'">';
	print '<input name="filterm" type="hidden" value="'.$filter.'">';
	print '<input name="id_cv" type="hidden" value="'.$id_recrutement.'">';


	print '<table id="table-1" class="border tableforfield" style="width: 100%;" >';

		print '<tbody>';
			$colspn = 9;

			$i = 0;
			$totalarray = array();
			foreach ($event_lines as $obj)
			{
				$stage_label = isset($stages[$obj->id_event]) ? $stages[$obj->id_event] : '';

				print '<tr>';
					print '<td class="width150">'.dol_print_date($db->jdate($obj->date),'dayhoursec').'</td>';
					print '<td>'.$langs->trans('event_'.dol_escape_htmltag($obj->typ_event)).' '.dol_escape_htmltag($langs->trans((string) $stage_label)).'</td>';
				print '</tr>';
				$i++;
			}
			// if (count($Candidate->rows) > 0) {
			// 	for ($i=0; $i < count($Candidate->rows) ; $i++) {
			// 		$var = !$var;
			// 		$item = $Candidate->rows[$i];

			//     	$responsable = new User($db);
		 //   			$etapes = new CandidateStage($db);

			// 		print '<tr '.$bc[$var].' >';
			//     		// print '<td align="center" style=""><a href="'.dol_buildpath('/sghr/recruitment/candidates/card.php?id='.$item->rowid,2).'" >';
			//     		// 	print $item->sujet;
			//     		// print '</a></td>';
			    		
			//     		print '<td align="center" style=""><a href="'.dol_buildpath('/sghr/recruitment/candidates/card.php?id='.$item->rowid,2).'" >';
			//     			print $item->nom.' '.$item->prenom;
			//     		print '</a></td>';
			    		
			//     		// print '<td align="center">'.$item->prenom.' '.$item->nom.'</td>';
			//     		print '<td align="center">'.$langs->trans($item->niveau).'</td>';

			//     		print '<td align="center">';
			//     			if($item->contact){
		 //   						$contact = new Contact($db);
			//     				$contact->fetch($item->contact);
			//     				// print $contact->firstname.' '.$contact->lastname;
			//     				print $contact->getNomUrl(1);
			//     			}else{
			//     				print '<b>__</b>';
			//     			}
			//     		print '</td>';

			//     		print '<td align="left" class="etat">';
			//     				$etapes->fetch($item->etape);
			//     				print'<span class="colorstatus" style="background-color:'.$etapes->color.';"></span>&nbsp;&nbsp;';
			//     				print $langs->trans($etapes->label);
			// 	    			if($item->refuse ==1){
			// 	    				print '&nbsp;<span class="refuse"><b>(Refuser)</b></span>';
			// 	    				// print'<span style="background-color:white;color:white;padding:0 15px;"></span>&nbsp;&nbsp;';
			// 	    			}
			//     		print '</td>';

			//     		print '<td align="center">';
			// 				if($item->date_depot){
			// 					$date=explode('-', $item->date_depot);
			// 					print $date[2].'/'.$date[1].'/'.$date[0];
			// 				}
			// 			print '</td>';

			//     		print '<td align="center" style="">';
			//     			if($item->responsable){
			// 	    			$responsable->fetch($item->responsable);
			// 	    			print $responsable->getNomUrl(0);
			//     			}else{ 
			//     				print '<b>__</b>';
			//     			}
		 //    			PRINT '</td>';

			//     		print '<td align="center" style="">';
			// 	    		if($item->Department){
		 //   						$Department = new departements($db);
			// 	    			$Department->fetch($item->Department);
			// 	    			print '<a href="'.dol_buildpath('/sghr/recruitment/departments/card.php?id='.$item->Department,2).'" >'.$Department->label.'</a>';
			// 	    		}
			//     		print '</td>';
			    		
			// 			print '<td align="center"></td>';
			// 		print '</tr>';
			// 	}
			// }else{
			// 	print '<tr><td align="center" colspan="'.$colspn.'">'.$langs->trans("NoResults").'</td></tr>';
			// }
		print '</tbody>';
	print '</table>';
print '</form>';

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

