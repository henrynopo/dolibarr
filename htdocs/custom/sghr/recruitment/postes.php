<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../main.inc.php")) $res=@include("../main.inc.php");       // For root directory
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }
dol_include_once('/sghr/lib/sghr.lib.php');
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0 || (!$user->admin && !sghr_user_has_right($user, 'rec->read'))) accessforbidden();

// Sort field allow-list (real columns of the JobPosition table)
$jobposition_sortfields = array('rowid', 'label', 'status', 'lieu', 'email', 'date', 'Department', 'nb_nouveauemploye', 'responsable_RH', 'responsable_recrutement');

dol_include_once('/core/class/html.form.class.php');

dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
dol_include_once('/sghr/recruitment/class/Candidate.class.php');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');


// print '<script src="https://cdnjs.cloudflare.com/ajax/libs/hammer.js/2.0.8/hammer.min.js"></script>';
// print '<script src="https://cdnjs.cloudflare.com/ajax/libs/web-animations/2.3.1/web-animations.min.js"></script>';
// print '<script src="https://unpkg.com/muuri@0.6.3/dist/muuri.min.js"></script>';

$langs->load('recruitment@sghr');

$modname = $langs->trans("JobPosition");


$form         = new Form($db);
$JobPosition       = new JobPosition($db);
$Candidate = new Candidate($db);


$var 				= true;
$sortfield 			= in_array(GETPOST('sortfield', 'aZ09'), $jobposition_sortfields, true) ? GETPOST('sortfield', 'aZ09') : "rowid";
$sortorder 			= preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : "DESC";
$id 				= GETPOST('id', 'int');
$action   			= GETPOST('action', 'aZ09');

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);

print load_fiche_titre($modname);
// $head = recrutementAdminPrepareHead($id);

// dol_fiche_head(
//         $head,
//         'JobPosition',
//         '', 
//         0,
//         "recruitment@sghr"
//     );

$limit 	= $conf->liste_limit+1;

$page 	= GETPOST("page",'int');
$page = is_numeric($page) ? $page : 0;
$page = $page == -1 ? 0 : $page;
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;



print '<div style="float: right; margin: 8px;">';
	print '<a href="card.php?action=add" class="butAction" >'.$langs->trans("Add").'</a><br>';
	print '<div align="center" style="margin-top:10px;">';
		print '<a class="icon_list" data-type="list"> <img  src="'.dol_buildpath('/sghr/recruitment/img/list.png',2).'" style="height:30px" ></a>';
		print '<a class="icon_list" data-type="grid"> <img src="'.dol_buildpath('/sghr/recruitment/img/grip.png',2).'" style="height:30px"></a> ';
	print '</div>';
print '</div>';

$JobPosition->fetchAll($sortorder, $sortfield, $limit, $offset);

$nb=count($JobPosition->rows);

// Candidate count per listed job, loaded in one query (no query inside the loop)
$candidateCounts = array();
$boardJobIds = array();
for ($i = 0; $i < $nb; $i++) $boardJobIds[(int) $JobPosition->rows[$i]->rowid] = (int) $JobPosition->rows[$i]->rowid;
if (count($boardJobIds)) {
	$resqlCandidateCounts = $db->query("SELECT poste, COUNT(*) AS nb FROM ".MAIN_DB_PREFIX."Candidate WHERE entity = ".(int) $conf->entity." AND refuse = 0 AND poste IN (".implode(',', $boardJobIds).") GROUP BY poste");
	while ($resqlCandidateCounts && $objCandidateCount = $db->fetch_object($resqlCandidateCounts)) $candidateCounts[(int) $objCandidateCount->poste] = (int) $objCandidateCount->nb;
	if ($resqlCandidateCounts) $db->free($resqlCandidateCounts);
}

print ' <div class="board" style="width:100% !important">';
for ($i=0; $i < $nb; $i++) { 
	$item=$JobPosition->rows[$i];
   	print ' <div class="board-column todo" style="width:100% !important">';
	    // print ' <div class="board-column-header">;To do</div>';
	    print ' <div class="board-column-content-wrapper"  style="width:100% !important">';
	       	print ' <div class="board-column-content" style="width:100% !important">';
		       	print ' <div class="board-item" >';

		       		print ' <div class="board-item-content" style="margin:0 20px 20px">';
		       			print '<div class="item-content">';
			       			print '<div > <span>'.dol_escape_htmltag($item->label).'</span> <a href="./card.php?id='.(int) $item->id.'&action=edit"><img align="right" src="'.DOL_MAIN_URL_ROOT.'/theme/md/img/edit.png"></a> <br><br></div>';
			       			
			       			if($item->status == "Recrutement en cours"){
			       				print '<div > <a href="'.dol_buildpath('/sghr/recruitment/candidates/candidature.php?id_poste='.(int) $item->id,2).'" class="button" ><b>'.$langs->trans("Candidate").'</b></a> </div>';
			       			}
			       			if($item->status == "Recrutement arrêté"){
			       				print '<a class="button js-lancer" style="background-color:green !important;color:white !important;  " data-id="'.(int) $item->rowid.'" >'.$langs->trans('lancer').'</a>';
			       			}
		       			print '</div>';

		       			print '<div class="bottom">';
		       				print '<div style="float:left"> <a href="./cv/index.php?poste='.(int) $item->id.'"> <img src="'.DOL_MAIN_URL_ROOT.'/theme/eldy/img/object_dir.png"></a></div>';

		       				// count per job taken from $candidateCounts, loaded in one query before the loop (no query inside the loop)
							$nb_candidature = isset($candidateCounts[(int) $item->rowid]) ? $candidateCounts[(int) $item->rowid] : 0;
		       				print '<div style="text-align:right;"><span style="font-size:14px;">'.$nb_candidature.' '.$langs->trans("employe_recrute").'</span></div>';
		       			print '</div>';
		       		print '</div>';

		       	print'</div>';
	   		print ' </div>';
	    print ' </div>';
  	print '</div>';
}
print '</div>';



?>
<style>
	.candidature{
		color: rgb(255, 255, 255);
	    background-color: rgb(0, 109, 107);
	    border-color: rgb(0, 96, 94);
	}
	.board {
	  position: relative;
	  margin-left: 1%;
	}
	.board-column {
	  width: 30%;
	  border-radius: 3px;
	}
	
	.board-column.todo .board-column-header {
	  background: #4A9FF9;
	}
	.board-column.working .board-column-header {
	  background: #f9944a;
	}
	.board-column.done .board-column-header {
	  background: #2ac06d;
	}
	
	.board-item-content {
	  background: #fff;
	  border-radius: 4px;
	  font-size: 15px;
	  border: 1px solid rgba(0,0,0,0.2);
	 /* -webkit-box-shadow: 0px 1px 3px 0 rgba(0,0,0,0.2);
	  box-shadow: 0px 1px 3px 0 rgba(0,0,0,0.2);*/
	}
	.board-item{
		width:24%; 
		float:left;
	}

	.item-content{
	  padding: 10px 20px 20px 20px;
	}
	.button{
		/*background: rgb(60,70,100); */
	    text-decoration: none;
	    /*font-weight: bold;*/
	    background: rgb(60,70,100);
	    margin: 0em 0.9em !important;
	    padding: 0.4em 0.5em;
	    font-family: roboto,arial,tahoma,verdana,helvetica;
	    display: inline-block;
	    text-align: center;
	    cursor: pointer;
	    color: white !important;
	    border-radius: 5px;
	     /*border-color: rgba(0, 0, 0, 0.15) rgba(0, 0, 0, 0.15) rgba(0, 0, 0, 0.25); */
	}
	.bottom{
		background: rgba(0,0,0,0.2);
	  	padding: 5px;
	}
	@media (max-width: 600px) {
	  .board-item-content {
	    text-align: center;
	  }
	  .board-item-content span {
	    display: none;
	  }
	}
	.icon_list{
		cursor: pointer;
		text-decoration: none;
	}
	.icon_list:hover{
		text-decoration: none;
		padding: 5px;

	}

	.icon_list:hover img{
		background-color: rgba(0, 0, 0, 0.15);
	}
</style>

<script>
	$(function(){
		// One link per stopped job: the job id comes from the link that was clicked (a repeated id would only bind the first link)
		$('.js-lancer').click(function(){
            var $id=$(this).data('id');
            var $link=$(this);
            $.ajax({
                data:{token:'<?php echo currentToken(); ?>','poste':$id,},
                url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=lancer',2) ?>",
                type:'POST',
                success:function($data){
                    if($data == 'Ok'){
                        $link.css('display','none');
                        $('#arret').css('display','block');
                    }
                        location.reload();
                }
            });
        });
        $('.icon_list').click(function(){
        	$type=$(this).data('type');
        	console.log($type)
        });
	});
</script>





