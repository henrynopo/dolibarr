<?php

// CSRF: every POST below is checked with verifyToken() (NOCSRFCHECK removed)

$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }

global $conf;
// Entry gate: module enabled, internal user and recruitment read right, before any data is read
if (!isModEnabled('sghr') || (empty($user->id) || $user->socid > 0) || (!$user->admin && !$user->hasRight('sghr', 'rec', 'read'))) {
    accessforbidden();
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formother.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/html.formproduct.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';

dol_include_once('/sghr/recruitment/class/Candidate.class.php');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');
dol_include_once('/sghr/lib/sghr.lib.php');

$langs->load('recruitment@sghr');
$modname = $langs->trans("degrees");


$form           = new Form($db);

$var                = true;
$sortfield          = GETPOST('sortfield', 'aZ09') ? GETPOST('sortfield', 'aZ09') : "rowid";
$sortorder          = preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : "DESC";
$id                 = (int) GETPOST('id', 'int');
$action             = GETPOST('action', 'aZ09');
$page               = (int) GETPOST('page', 'int');
$backtopage         = sghr_local_url(GETPOST('backtopage', 'alpha'), ''); // redirect target kept on this site
$request_method     = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';


if(!empty($id)){
    $object = new RecruitmentDegree($db);
    $object->fetch($id);
    if (!($object->rowid > 0))
    {
        $langs->load("errors");
        print($langs->trans('ErrorRecordNotFound'));
        exit;
    }
} 

$error  = false;

// Security hardening: write/delete actions need their own right and a valid CSRF token, never the READ right alone.
$sghr_write_action = strtolower((string) GETPOST('action', 'aZ09'));
if ($sghr_write_action === '' && isset($action) && is_string($action)) $sghr_write_action = strtolower(trim($action));
$sghr_is_post = (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST');
if (in_array($sghr_write_action, array('add', 'edit', 'create', 'update'), true) && !$user->admin && !sghr_user_has_right($user, 'rec->write')) accessforbidden();
if (in_array($sghr_write_action, array('delete', 'confirm_delete', 'confirm_deconstruction', 'confirm_rebut'), true) && !$user->admin && !sghr_user_has_right($user, 'rec->delete')) accessforbidden();
if ($sghr_is_post && !verifyToken(GETPOST('token', 'aZ09'))) {
	recrutement_csrf_fail();
	$action = ''; $sghr_write_action = '';
}

if($action == "add") {
    if (!$user->rights->sghr->rec->write) {
        accessforbidden();
    }
}
if($action == "edit") {
    if (!$user->rights->sghr->rec->write) {
        accessforbidden();
    }
}
if($action == "delete") {
    if (!$user->rights->sghr->rec->delete) {
        accessforbidden();
    }
}


if ($action == 'create' && $request_method === 'POST') {
    // $backtopage is sanitised above (sghr_local_url: local redirect targets only)
    
    $object = new RecruitmentDegree($db);
    $data = array(
        'label'       =>  GETPOST('label', 'alpha'),
        'entity'      =>  (int) $conf->entity,
     );
    $insertid = $object->create($data);
    
    // If no SQL error we redirect to the request card
    if ($insertid > 0 ) {
        if($backtopage){
            header('Location:'. $backtopage);
        }else
            header('Location: ./index.php?page='.(int) $page);
        exit;
    } 
    else {
        dol_syslog('recruitment degree create failed: '.implode(',', $object->errors), LOG_ERR);
        header('Location: card.php?action=request&error=SQL_Create&msg='.urlencode($langs->trans('Error')));
        exit;
    }
}

if ($action == 'update' && $request_method === 'POST') {
    $entity = (int) $conf->entity; // never taken from the request (multicompany isolation)
    $object = new RecruitmentDegree($db);
    $object->fetch($id);

    // $backtopage is sanitised above (sghr_local_url: local redirect targets only)
    $data = array(
        'label'       =>  GETPOST('label', 'alpha'),
        'entity'      =>  $entity,

    );
    $avanc = ($object->rowid > 0) ? $object->update($id, $data) : -1; // entity-filtered fetch above: a row of another entity is never updated

    // If no SQL error we redirect to the request card
    if ($avanc > 0 ) {
        if($backtopage){
            header('Location:'. $backtopage);
        }else
            header('Location: ./index.php?page='.(int) $page);
        exit;
    } 
    else {
        dol_syslog('recruitment degree update failed: '.implode(',', $object->errors), LOG_ERR);
        header('Location: card.php?action=request&error=SQL_Create&msg='.urlencode($langs->trans('Error')));
        exit;
    }
}

if ($action == 'confirm_delete' && GETPOST('confirm', 'aZ09') == 'yes' && $request_method === 'POST') {
    
    if (!$id || $id <= 0) {
        header('Location: ./card.php?action=request&error=dalete_failed&id='.(int) $id);
        exit;
    }

    $page  = (int) GETPOST('page', 'int');
    $object = new RecruitmentDegree($db);
    $object->fetch($id);
    $error = ($object->rowid > 0) ? $object->delete() : -1; // entity-filtered fetch above: a row of another entity is never deleted

    if ($error == 1) {
        header('Location: index.php?delete='.(int) $id.'&page='.(int) $page);
        exit;
    }
    else {      
        header('Location: card.php?delete=1&page='.(int) $page);
        exit;
    }
}



$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);
print load_fiche_titre($modname);


if($id){
    $head = menu_degrees($id);
    print dol_get_fiche_head($head, 'general', $langs->trans('major'), -1, 'generic');
    
    $object= new RecruitmentDegree($db);
    $object->fetch($id);

    $linkback = '<a href="./index.php?page='.$page.'">'.$langs->trans("BackToList").'</a>';
    print $object->showNavigations($object, $linkback);
}

// die("Traitement en cour ...");

print '<div id="carddegree">';
    if($action == "add"){
        print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="form_degrees"><input type="hidden" name="token" value="'.newToken().'">';
            print '<input type="hidden" name="action" value="create" />';
            print '<input type="hidden" name="page" value="'.(int) $page.'" />';
            print '<input type="hidden" name="backtopage" value="'.dol_escape_htmltag($backtopage).'" />';

            print '<table class="border nc_table_" width="100%">';

                print '<tr>';
                    print '<td class="titlefieldcreate" >'.$langs->trans('Label').'</td>';
                    print '<td>';
                        print '<input type="text" style="width:100%" name="label">';
                    print '</td>';
                print '</tr>';

            print '</table>';

            print '<div style="clear:both"></div>';

            // Actions
            print '<br>';
            print '<div class="center">';
                    print '<input type="submit" id="submitform" value="'.$langs->trans('Validate').'" name="bouton" class="button" />';
                    print '<input type="button" value="'.$langs->trans('Cancel').'" class="button" onclick="history.go(-1)">';
            print '</div>';

        print '</form>';
    }


        $object = new RecruitmentDegree($db);
        $object->fetch($id);

    if($action == "edit"){

        
        print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="form_degrees"><input type="hidden" name="token" value="'.newToken().'">';
            print '<input type="hidden" name="action" value="update" />';
            print '<input type="hidden" name="id" value="'.(int) $id.'" />';
            print '<input type="hidden" name="page" value="'.(int) $page.'" />';
            print '<input type="hidden" name="entity" value="'.(int) $object->entity.'" />';
            print '<input type="hidden" name="backtopage" value="'.dol_escape_htmltag($backtopage).'" />';

            print '<table class="border nc_table_" width="100%">';

                print '<tr>';
                    print '<td class="titlefieldcreate" >'.$langs->trans('Label').'</td>';
                    print '<td>';
                        print '<input type="text" style="width:100%" value="'.dol_escape_htmltag($object->label).'" name="label">';
                    print '</td>';
                print '</tr>';

            print '</table>';

            print '<div style="clear:both"></div>';

            // Actions
            print '<br>';

            print '<div class="center">';
                print '<input type="submit" id="submitform" value="'.$langs->trans('Validate').'" name="bouton" class="button" />';
                print '<input type="button" value="'.$langs->trans('Cancel').'" class="button" onclick="history.go(-1)">';
            print '</div>';

        print '</form>';
    }

    if( ($id && empty($action)) || $action == "delete"){

        if($action == "delete")
            // No ajax confirm: the ajax dialog sends the confirmation as GET while the handler requires a POST with the token
            print $form->formconfirm("card.php?id=".(int) $id."&page=".(int) $page, dol_escape_htmltag($langs->trans('Confirmation')), dol_escape_htmltag($langs->trans('ConfirmDeleteObject')), "confirm_delete", '', 0, 0);

       

        print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="form_reservsall"><input type="hidden" name="token" value="'.newToken().'">';

            // $linkback = '<a href="./index.php?page='.$page.'">'.$langs->trans("BackToList").'</a>';
            // print $pointcontrol->showNavigations($object, $linkback);

            print '<input type="hidden" name="action" value="update" />';
            print '<input type="hidden" name="id" value="'.(int) $id.'" />';
            print '<input type="hidden" name="page" value="'.(int) $page.'" />';
            print '<input type="hidden" name="confirm" itemue="no" id="confirm" />';

            print '<input type="hidden" name="backtopage" value="'.dol_escape_htmltag($backtopage).'" />';

            print '<table class="border tableforfield" width="100%">';
                
               print '<tr>';
                    print '<td class="titlefieldcreate" >'.$langs->trans('Label').'</td>';
                    print '<td>'.dol_escape_htmltag($object->label).'</td>';
                print '</tr>';
              
            print '</table>';

            print '<div style="clear:both"></div>';
            print '<br>';
            // Actions
            print '<table class="" width="100%">';
                print '<tr>';
                    print '<td colspan="2" align="right">';
                    print '<a href="./card.php?id='.(int) $id.'&action=edit" class="butAction">'.$langs->trans('Modify').'</a>';
                    print '<a href="./index.php?page='.(int) $page.'" class="butAction">'.$langs->trans('Cancel').'</a>';
                    print '<a href="./card.php?id='.(int) $id.'&action=delete" class="butActionBTNC butActionDelete">'.$langs->trans('Delete').'</a></td>';
                print '</tr>';
            print '</table>';

        print '</form>';
    }

print '</div>';

// End of page
llxFooter();
$db->close();