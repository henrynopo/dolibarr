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

dol_include_once('/sghr/recruitment/class/CandidateStage.class.php');
dol_include_once('/sghr/recruitment/class/Candidate.class.php');
dol_include_once('/sghr/recruitment/class/Department.class.php');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');
dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
dol_include_once('/core/class/html.form.class.php');

require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';


$langs->load('recruitment@sghr');
$langs->load('sghr@sghr');

$modname = $langs->trans("Candidate");
// print_r(picto_from_langcode($langs->defaultlang));die();
// Initial Objects
$candidature  = new Candidate($db);
$candidature_2  = new Candidate($db);

$etape  = new CandidateStage($db);
$poste      = new JobPosition($db);
$employe      = new User($db);
$form         = new Form($db);


$var                = true;
// Sort field allow-listed against the real columns of the Candidate table
$candidate_sortfields = array('rowid', 'nom', 'prenom', 'email', 'tel', 'mobile', 'etape', 'employe', 'refuse', 'date_depot');
$sortfield          = GETPOST('sortfield', 'aZ09');
$sortfield          = in_array($sortfield, $candidate_sortfields, true) ? $sortfield : "rowid";
$sortorder          = preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : "DESC";
$id                 = GETPOST('id', 'int');
$action             = GETPOST('action', 'aZ09');    // only compared with 'add' below


// (rights are checked by the entry gate at the top of this page)


$id = (int) GETPOST('poste', 'int');
// The job position must exist in the current entity (fetch() is entity-filtered), before any list is built
if ($id > 0 && $poste->fetch($id) <= 0) {
	$langs->load('errors');
	print $langs->trans('ErrorRecordNotFound');
	exit;
}
// echo $filter;
$filter = '';
$id_recrutement = 0;

$limit  = $conf->liste_limit+1;
$page   = GETPOST("page",'int');
$page = is_numeric($page) ? (int) $page : 0;
$page = $page == -1 ? 0 : $page;
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;
// $filter.='AND poste = '.$id;
$nbrtotal = $candidature->fetchAll($sortorder, $sortfield, $limit, $offset, 'AND poste ='.$id);
$nbrtotalnofiltr = $candidature_2->fetchAll();

// Batch load everything the list needs BEFORE the loop (no fetch() inside a loop):
// the job position (shared by every row of this list), the recruitment stages and the employees (Dolibarr users)
$stage_ids = array();
$employe_ids = array();
foreach ($candidature->rows as $item) {
	if ((int) $item->etape > 0) $stage_ids[(int) $item->etape] = (int) $item->etape;
	if ((int) $item->employe > 0) $employe_ids[(int) $item->employe] = (int) $item->employe;
}
$stages = array();
if (!empty($stage_ids) && $etape->fetchAll('', '', 0, 0, ' AND rowid IN ('.implode(',', $stage_ids).')') > 0) {
	foreach ($etape->rows as $line) $stages[(int) $line->rowid] = $line->label;
}
$employes = array();
if (!empty($employe_ids)) {
	$sqlu = "SELECT u.rowid, u.lastname, u.firstname, u.admin, u.fk_soc, u.login, u.office_phone, u.user_mobile, u.email, u.gender, u.employee, u.photo, u.job, u.statut, u.entity";
	$sqlu .= " FROM ".MAIN_DB_PREFIX."user u WHERE u.rowid IN (".implode(',', $employe_ids).") AND u.entity IN (".getEntity('user').")";
	$resqlu = $db->query($sqlu);
	if ($resqlu) {
		while ($obju = $db->fetch_object($resqlu)) {
			// Fill a User object from the list query (same field set as core user/list.php), enough for getNomUrl()
			$tmp = new User($db);
			$tmp->id = $obju->rowid;
			$tmp->admin = $obju->admin;
			$tmp->login = $obju->login;
			$tmp->statut = (int) $obju->statut;
			$tmp->status = (int) $obju->statut;
			$tmp->office_phone = $obju->office_phone;
			$tmp->user_mobile = $obju->user_mobile;
			$tmp->job = $obju->job;
			$tmp->email = $obju->email;
			$tmp->gender = $obju->gender;
			$tmp->socid = $obju->fk_soc;
			$tmp->firstname = $obju->firstname;
			$tmp->lastname = $obju->lastname;
			$tmp->employee = $obju->employee;
			$tmp->photo = $obju->photo;
			$tmp->entity = $obju->entity;
			$employes[(int) $obju->rowid] = $tmp;
		}
		$db->free($resqlu);
	} else {
		dol_print_error($db);
	}
}

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);

print_barre_liste($modname, $page, 'employe.php', "&poste=".$id, $sortfield, $sortorder, "", $nbrtotal, $nbrtotalnofiltr);

// print_fiche_titre($modname);


$head = menu_poste($id);
if($action != 'add'){
    print dol_get_fiche_head(
        $head,
        'employes',
        '', 
        0,
        "recruitment@sghr"
    );
}
// print_barre_liste($modname, $page, $_SERVER["PHP_SELF"], "", $sortfield, $sortorder, "", $nbrtotal, $nbrtotalnofiltr);

// $employe->fetch($candidature->employe);
// print_r($employe);die();

print '<form method="get" action="employe.php">'."\n";
print '<input name="pagem" type="hidden" value="'.(int) $page.'">';
print '<input name="offsetm" type="hidden" value="'.(int) $offset.'">';
print '<input name="limitm" type="hidden" value="'.(int) $limit.'">';
print '<input name="filterm" type="hidden" value="'.dol_escape_htmltag($filter).'">';
print '<input name="id_cv" type="hidden" value="'.(int) $id_recrutement.'">';

print '<table id="table-1" class="noborder" style="width: 100%;" >';
print '<thead>';

print '<tr class="liste_titre">';


// field($langs->trans("ref"),'ref');
field($langs->trans("nom_employe"),'nom_employe');
field($langs->trans("email"),'email');
field($langs->trans("tel"),'tel');
field($langs->trans("mobile"),'mobile');
field($langs->trans("fonction"),'fonction');
field($langs->trans("responsable_RH"),'responsable_RH');
field($langs->trans("etape"),'situation');


print '</thead><tbody>';

    // $candidature->fetchAll('','',0,0,' );
    // $candidature->fetchAll('','',0,0,' AND (employe IS NOT NULL OR employe != 0) AND poste = '.$id);
    $colspn = 7;
    if (count($candidature->rows) > 0) {
        for ($i=0; $i < count($candidature->rows) ; $i++) {
            $var = !$var;
            $item = $candidature->rows[$i];

            print '<tr '.$bc[$var].' >';
                print '<td align="left" style="">';
                print '<a href="'.dol_buildpath('/sghr/recruitment/candidates/card.php?id='.(int) $item->rowid,2).'" >';
                print dol_escape_htmltag($item->prenom.' '.$item->nom);
                print '</a>';
                print '</td>';
                // print '<td align="left" style="">'.$item->nom.'</td>';
                // $user->fetch($item->color);
                print '<td align="left" style="">'.dol_escape_htmltag($item->email).'</td>';
                print '<td align="left" style="">'.dol_escape_htmltag($item->tel).'</td>';
                print '<td align="left" style="">'.dol_escape_htmltag($item->mobile).'</td>';
                print '<td align="left" style="">'.dol_escape_htmltag($poste->label).'</td>';
                // print '<td align="left">'.$employe->lastname.' '.$employe->firstname.'</td>';
                $item_employe = isset($employes[(int) $item->employe]) ? $employes[(int) $item->employe] : $employe;
                print '<td align="left">'.$item_employe->getNomUrl(1).'</td>';
                print '<td align="left">';
                    if($item->refuse == 1){
                        print 'Refusé';
                    }else{
                        $stage_label = isset($stages[(int) $item->etape]) ? $stages[(int) $item->etape] : '';
                        print dol_escape_htmltag($langs->trans((string) $stage_label));
                    }
                print '</td>';

            print '</tr>';
        }
    }else{
        print '<tr><td align="center" colspan="'.$colspn.'">'.$langs->trans("NoResults").'</td></tr>';
    }

print '</tbody></table></form>';

function field($titre,$champ){
    // The job-position filter ($id) must survive a click on a sort link
    global $langs, $id;
    print '<th class="" style="padding:5px; 0 5px 5px; text-align:center;">'.dol_escape_htmltag($langs->trans($titre)).'<br>';
        print '<a href="?poste='.(int) $id.'&amp;sortfield='.$champ.'&amp;sortorder=desc">';
        print '<span class="nowrap"><img src="'.dol_buildpath('/sghr/recruitment/img/1uparrow.png',2).'" alt="" title="Z-A" class="imgup" border="0"></span>';
        print '</a>';
        print '<a href="?poste='.(int) $id.'&amp;sortfield='.$champ.'&amp;sortorder=asc">';
        print '<span class="nowrap"><img src="'.dol_buildpath('/sghr/recruitment/img/1downarrow.png',2).'" alt="" title="A-Z" class="imgup" border="0"></span>';
        print '</a>';
    print '</th>';
}

?>
<script>
	$(function(){
        $('.fiche').find('.tabBar').removeClass('tabBarWithBottom');
        $('#list').css('background-color','rgba(0, 0, 0, 0.15)');
		$( ".datepicker" ).datepicker({
	    	dateFormat: 'dd/mm/yy'
		});
		$('#srch_fk_user').select2();
		$('#srch_fk_product').select2();

		$('.icon_list').click(function(){
        	$type=$(this).data('type');
        	if($type == 'list'){
        		$('#grid').css('background-color','white');
        		$('#list').css('background-color','rgba(0, 0, 0, 0.15)');
        		$('.board').hide();
        		$('.list').show();
        	}
        	if($type == 'grid'){
        		$('#list').css('background-color','white');
        		$('#grid').css('background-color','rgba(0, 0, 0, 0.15)');
        		$('.board').show();
        		$('.list').hide();
        	}
        });

	});
</script>

<?php

llxFooter();