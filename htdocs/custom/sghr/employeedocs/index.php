<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../main.inc.php")) $res=@include("../main.inc.php");       // For root directory
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php"); // For "custom"
if (! $res) {
	die("Include of main fails");
}

// Entry gate (first statement after the loader): sghr->docs->read is a company-wide HR right
// (never granted by default); external users are refused. Nothing is built, no hook and no upgrade code
// runs for a refused visitor.
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0 || (!$user->admin && !$user->hasRight('sghr', 'docs', 'read'))) {
	accessforbidden();
}

// Rights helpers of the module (payroll scope over an employee, see the list query below)
dol_include_once('/sghr/lib/sghr.lib.php');

include_once(DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php');
include_once(DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php');
require_once DOL_DOCUMENT_ROOT.'/core/lib/usergroups.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php'; // dolibarr_get_const/set_const live in admin.lib.php, which main.inc.php does not load.


dol_include_once('/sghr/employeedocs/class/EmployeeDocs.class.php');
dol_include_once('/core/class/html.form.class.php');

$langs->load('employeedocs@sghr');

$modname = $langs->trans("Liste_des_docsemployes");

// Initial Objects

$employeeDocs  = new EmployeeDocs($db);
$employeeDocs2  = new EmployeeDocs($db);
$object  = new EmployeeDocs($db);
$form           = new Form($db);
$objectuser           = new User($db);

$object->upgradeModuleDocsEmpl();

$hookmanager=new HookManager($db);
$hookmanager->initHooks(array('employeedocsindex'));

// $object->fetch($id);
$parameters=array();
$reshook=$hookmanager->executeHooks('doActions',$parameters,$object,$action); // See description below
if ($reshook < 0) setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');

$var 				= true;
$sortfield 			= GETPOST('sortfield', 'aZ09') ?: "number";
$sortorder 			= GETPOST('sortorder', 'aZ09') ?: "DESC";
$id 				= GETPOST('id', 'int');
$action   			= GETPOST('action', 'aZ09');

// Security hardening: the reminder-mail run acts on every employee's documents (admin only) and is a write action
// (valid CSRF token required): it can no longer be triggered by a plain GET link nor by a self-service user.
// A refused run is reported like every other action (no bare die()): the page stays usable.
if (GETPOST('testmail', 'int') > 0) {
	if (empty($user->admin)) accessforbidden();
	if (!verifyToken(GETPOST('token', 'aZ09'))) {
		setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	} else {
		$employeeDocs->checkDocsMails();
	}
}
$objdocs  = new EmployeeDocs($db);
$modtxt = 'docsemployes';
global $dolibarr_main_data_root;
// One-time legacy migration: copies the old web-root upload folder into the data directory, then rewrites
// file permissions and a constant. It touches the documents of every employee: admin only, never a plain reader.
if (!empty($user->admin) && !dolibarr_get_const($db, strtoupper($modtxt).'_CHANGEPATHDOCS',0)){
	$source = dol_buildpath('/uploads/'.$modtxt);
	if(@is_dir($source)){
		$docdir = $dolibarr_main_data_root.'/'.$modtxt;
		$dmkdir = dol_mkdir($docdir, '', 0755);
		if($dmkdir >= 0){
			@chmod($docdir, 0775);
			$dcopy = dolCopyDir($source, $docdir, 0775, 1);
			// if($dcopy >= 0){
				dolibarr_set_const($db, strtoupper($modtxt).'_CHANGEPATHDOCS',1,'chaine',0,'',0);
				$objdocs->docsemployespermissionto($docdir);
			// }
		}
	}
}






$id = (int) GETPOST('id', 'int');
// No "own employee" pin here: the entry gate already requires the company-wide right sghr->docs->read,
// so an HR user may open the documents of any employee of the current entity (checked below).
$srch_number = GETPOST('srch_number');
$srch_fk_user = (int) GETPOST('srch_fk_user', 'int');
$srch_issuedate  = GETPOST('srch_issuedate');
$srch_expirydate  = GETPOST('srch_expirydate');
$srch_fk_type_document  = (int) GETPOST('srch_fk_type_document', 'int');

// Scope: sghr->docs->read is company-wide (HR), so the employee filter is free within the current entity.
// User::fetch() has no entity filter of its own: refuse an employee of another entity, otherwise
// ?id=<rowid> would display that user's banner under multicompany.
$docUserId = $id > 0 ? $id : $srch_fk_user;
if ($docUserId > 0) {
	$docTargetUser = new User($db);
	if ($docTargetUser->fetch($docUserId) <= 0 || !in_array((int) $docTargetUser->entity, array_map('intval', explode(',', getEntity('user'))), true)) {
		accessforbidden();
	}
}


$filter = '';
$issuedate = '';
if (!empty($srch_issuedate)) {
	$date = explode('/', $srch_issuedate);
	$issuedate = (isset($date[2]) && isset($date[1]) && isset($date[0])) ? $date[2]."-".$date[1]."-".$date[0] : '';
}

$filter .= (!empty($srch_number)) ? " AND number like '%".$db->escape($srch_number)."%'" : "";
$filter .= (!empty($srch_issuedate) && $issuedate !== '') ? " AND CAST(issuedate as date) = '".$db->escape($issuedate)."'" : "";

$expirydate = '';
if (!empty($srch_expirydate)) {
	$date = explode('/', $srch_expirydate);
	$expirydate = (isset($date[2]) && isset($date[1]) && isset($date[0])) ? $date[2]."-".$date[1]."-".$date[0] : '';
}

$filter .= (!empty($srch_expirydate) && $expirydate !== '') ? " AND CAST(expirydate as date) = '".$db->escape($expirydate)."'" : "";

if($srch_fk_user != 0 && $srch_fk_user != ""){
	$filter .= (!empty($srch_fk_user)) ? " AND fk_user = ".$srch_fk_user."" : "";
}

if($id != 0 && $id != ""){
	$filter .= (!empty($id)) ? " AND fk_user = ".$id."" : "";
}

if($srch_fk_type_document != 0 && $srch_fk_type_document != ""){
	$filter .= (!empty($srch_fk_type_document)) ? " AND fk_type_document =".$srch_fk_type_document."" : "";
}
// debut

$limit = GETPOST('limit', 'int') ?GETPOST('limit', 'int') : $conf->liste_limit;


$page 	= GETPOST("page",'int');
$page = is_numeric($page) ? $page : 0;
$page = $page == -1 ? 0 : $page;
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;

$param = '';
$my_limit = isset($conf->liste_limit) ? $conf->liste_limit : 0;
if ($limit > 0 && $limit != $my_limit) $param.='&limit='.$limit;
if($id) $param .= '&id='.$id;


$param .= '&srch_number='.urlencode($srch_number);
$param .= '&srch_expirydate='.urlencode($srch_expirydate);
$param .= '&srch_issuedate='.urlencode($srch_issuedate);
$param .= '&srch_fk_user='.(int) $srch_fk_user;
$param .= '&srch_fk_type_document='.(int) $srch_fk_type_document;


if (GETPOST("button_removefilter_x") || GETPOST("button_removefilter") || $page < 0) {
	$filter = "";
	$offset = 0;
	$filter = "";
	$srch_name = "";
	$srch_debut = "";

	$srch_number = "";
	$srch_fk_user = "";
	$srch_issuedate = "";
	$srch_expirydate = "";
	$srch_fk_type_document = "";
}

// A payslip / an IR8A filed by hand in this vault is payroll data (the payroll archive itself stores
// into the document vault served by documents_list.php). Without the payroll scope over an employee,
// these records are removed by the query and checked again on every row, like there. The fragment
// is kept apart from $filter: that one is echoed into the page.
$payrollViewIds = sghr_payroll_allowed_userids($db, $user, 'view'); // null = every employee
$payrollFilter = sghr_legacy_payroll_document_hide_sql($db, $user);

$nbrtotal = $employeeDocs->fetchAll($sortorder, $sortfield, $limit+1, $offset, $filter.$payrollFilter);

// Batch-load what the rows display (employee names, document types): no query inside the listing loop.
$docUsers = array();
$docTypes = array();
$docTypeNames = array(); // raw type names: payroll document check of the rows
$docUserIds = array();
$docTypeIds = array();
$nbToShow = max(0, min((int) $nbrtotal, (int) $limit));
for ($i = 0; $i < count($employeeDocs->rows) && $i < $nbToShow; $i++) {
	if (empty($id)) $docUserIds[(int) $employeeDocs->rows[$i]->fk_user] = (int) $employeeDocs->rows[$i]->fk_user;
	$docTypeIds[(int) $employeeDocs->rows[$i]->fk_type_document] = (int) $employeeDocs->rows[$i]->fk_type_document;
}
if (count($docUserIds)) {
	// entity: a row of the current entity never names an employee of another entity; such a row shows no name.
	$resqlDocUsers = $db->query("SELECT * FROM ".MAIN_DB_PREFIX."user WHERE rowid IN (".implode(',', $docUserIds).") AND entity IN (".getEntity('user').")");
	if ($resqlDocUsers) {
		while ($objDocUser = $db->fetch_object($resqlDocUsers)) {
			$docUsersTmp = new User($db);
			foreach (get_object_vars($objDocUser) as $kDocUser => $vDocUser) $docUsersTmp->$kDocUser = $vDocUser;
			$docUsersTmp->id = (int) $objDocUser->rowid;
			$docUsers[(int) $objDocUser->rowid] = $docUsersTmp;
		}
		$db->free($resqlDocUsers);
	}
}
if (count($docTypeIds)) {
	$resqlDocTypes = $db->query("SELECT rowid, name FROM ".MAIN_DB_PREFIX."type_document WHERE entity = ".(int) $conf->entity." AND rowid IN (".implode(',', $docTypeIds).")");
	if ($resqlDocTypes) {
		while ($objDocType = $db->fetch_object($resqlDocTypes)) {
			$docTypeNames[(int) $objDocType->rowid] = (string) $objDocType->name;
			$docTypes[(int) $objDocType->rowid] = '<a href="'.dol_buildpath('/sghr/employeedocs/type_document/card.php?id='.(int) $objDocType->rowid, 2).'">'.dol_escape_htmltag($objDocType->name).'</a>';
		}
		$db->free($resqlDocTypes);
	}
}


$nbtotalofrecords = '';
if (empty($conf->global->MAIN_DISABLE_FULL_SCANLIST))
{
	$nbtotalofrecords = $employeeDocs2->fetchAll($sortorder, $sortfield, "", "", $filter.$payrollFilter);
	if (($page * $limit) > $nbtotalofrecords)	// if total resultset is smaller then paging size (filtering), goto and load page 0
	{
		$page = 0;
		$offset = 0;
	}
}

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);

$objectuser->fetch($id);

$modnamebar = $modname;
if ($objectuser->id)
{
	/*
	 * Affichage onglets
	 */
	if (!empty($conf->notification->enabled)) $langs->load("mails");
	$head = user_prepare_head($objectuser);

	$form = new Form($db);

	print dol_get_fiche_head($head, 'tab_docsemploye', '', -1, 'user');

	$linkback = '';
	if ($user->hasRight('user', 'user', 'read')) {
		$linkback = '<a href="'.DOL_URL_ROOT.'/user/list.php?restore_lastsearch_values=1">'.$langs->trans("BackToList").'</a>';
	}

    dol_banner_tab($objectuser, 'id', $linkback, $user->hasRight('user', 'user', 'read'));

    $modnamebar = '';
}
// print_barre_liste($modname, $page, $pageUrl, "", $sortfield, $sortorder, "", $nbrtotal, $nbtotalofrecords);
// URL of this page, HTML escaped once: it is used in the form action, in the sorting links and in the pagination.
$pageUrl = dol_escape_htmltag($_SERVER['PHP_SELF']);
print '<form method="get" action="'.$pageUrl.'">'."\n";
	print '<input name="pagem" type="hidden" value="'.$page.'">';
	print '<input name="offsetm" type="hidden" value="'.$offset.'">';
	print '<input name="limitm" type="hidden" value="'.$limit.'">';
	print '<input name="filterm" type="hidden" value="'.dol_escape_htmltag($filter).'">';
	if($id){
		print '<input name="id" type="hidden" value="'.$id.'">';
	}

	print_barre_liste($modnamebar, $page, $pageUrl, $param, $sortfield, $sortorder, '', $nbrtotal, $nbtotalofrecords, '', 0, '', '', $limit);
	// card.php refuses "add" without sghr->docs->write: the button is only shown to users allowed to follow it
	if (empty($objectuser->id) && ($user->admin || $user->hasRight('sghr', 'docs', 'write'))){
		print '<div style="float: right; margin: 8px;">';
		print '<a href="card.php?action=add" class="butAction" >'.$langs->trans("Add").'</a>';
		print '</div>';
	}

	print '<table id="table-1" class="noborder" style="width: 100%;" >';
		print '<thead>';

			print '<tr class="liste_titre">';

				print_liste_field_titre($langs->trans("numberdoc"),$pageUrl, "number", '', '', 'align="center"', $sortfield, $sortorder);
				if(empty($id)){
					print_liste_field_titre($langs->trans("Employe"),$pageUrl, "fk_user", '', '', 'align="center"', $sortfield, $sortorder);
				}
				print_liste_field_titre($langs->trans("issuedate"),$pageUrl, "issuedate", '', '', 'align="center"', $sortfield, $sortorder);
				print_liste_field_titre($langs->trans("expirydate"),$pageUrl, "expirydate", '', '', 'align="center"', $sortfield, $sortorder);
				print_liste_field_titre($langs->trans("fk_type_document"),$pageUrl, "fk_type_document", '', '', 'align="center"', $sortfield, $sortorder);
				print '<th align="center">'.$langs->trans("Action").'</th>';

			print '</tr>';

			print '<tr class="liste_titre nc_filtrage_tr">';

				print '<td align="center"><input style="max-width: 129px;" type="text" class="" id="srch_number" name="srch_number" value="'.dol_escape_htmltag($srch_number).'"/></td>';
				if(empty($id)){
					print '<td align="center">'.$employeeDocs->select_user($srch_fk_user,'srch_fk_user',1,"rowid","login").'</td>';
				}
				print '<td align="center"><input style="max-width: 129px;" type="text" class="datepickerdatefrformat" id="srch_issuedate" name="srch_issuedate" value="'.dol_escape_htmltag($srch_issuedate).'"/></td>';
				print '<td align="center"><input style="max-width: 129px;" type="text" class="datepickerdatefrformat" id="srch_expirydate" name="srch_expirydate" value="'.dol_escape_htmltag($srch_expirydate).'"/></td>';
				print '<td align="center">'.$employeeDocs->select_documents_type($srch_fk_type_document,'srch_fk_type_document',1,"rowid","name").'</td>';

				print '<td align="center">';
					print '<input type="image" name="button_search" src="'.img_picto($langs->trans("Search"),'search.png','','',1).'" value="'.dol_escape_htmltag($langs->trans("Search")).'" title="'.dol_escape_htmltag($langs->trans("Search")).'">';
					print '&nbsp;<input type="image" name="button_removefilter" src="'.img_picto($langs->trans("Search"),'searchclear.png','','',1).'" value="'.dol_escape_htmltag($langs->trans("RemoveFilter")).'" title="'.dol_escape_htmltag($langs->trans("RemoveFilter")).'">';
				print '</td>';
			print '</tr>';


		print '</thead>';
		print '<tbody>';
			$colspn = 6;
			if (count($employeeDocs->rows) > 0) {
				for ($i=0; $i < count($employeeDocs->rows) ; $i++) {
					if ($i < min($nbrtotal, $limit)){
						// Second check of the query filter: a payslip / an IR8A stays hidden without the payroll scope over its employee
						$hiddenPayrollDoc = $payrollViewIds !== null
							&& sghr_is_legacy_payroll_document($employeeDocs->rows[$i]->number, isset($docTypeNames[(int) $employeeDocs->rows[$i]->fk_type_document]) ? $docTypeNames[(int) $employeeDocs->rows[$i]->fk_type_document] : '')
							&& !in_array((int) $employeeDocs->rows[$i]->fk_user, $payrollViewIds, true);
						if ($hiddenPayrollDoc) continue;
						$var = !$var;
						$item = $employeeDocs->rows[$i];
						$d=explode(' ', $item->issuedate);
						$date_d = explode('-', $d[0]);
				    	$issue = EmployeeDocs::sqlDateToDmy(isset($d[0]) ? $d[0] : '');
				    	$expiry= '';
				    	if(EmployeeDocs::sqlDateToDmy(isset($item->expirydate) ? $item->expirydate : '') !== ''){
					    	$f=explode(' ', $item->expirydate);
							$date_f = explode('-', $f[0]);
					    	$expiry = EmployeeDocs::sqlDateToDmy(isset($f[0]) ? $f[0] : '');
				    	}else{
				    		$expiry = $langs->trans("nodertermin");
				    	}

						print '<tr '.$bc[$var].' >';
				    		print '<td align="center" style="">'; 
				    		print '<a href="'.dol_buildpath('/sghr/employeedocs/card.php?id='.(int) $item->rowid,2).'" >';
				    		print dol_escape_htmltag($item->number).' </a>';
				    		print '</td>';
				    		if(empty($id)){
					    		print '<td align="center">';
						    		print isset($docUsers[(int) $item->fk_user]) ? $docUsers[(int) $item->fk_user]->getNomUrl(1) : '&#45;';
					    		print '</td>';
				    		}
				    		print '<td align="center"> '.$issue.' </td>';
				    		print '<td align="center"> '.$expiry.' </td>';
				    		print '<td align="center">';
				    		print isset($docTypes[(int) $item->fk_type_document]) ? $docTypes[(int) $item->fk_type_document] : '&#45;';
				    		print '</td>';
				    		

				    		print '<td></td>';
						print '</tr>';
					}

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