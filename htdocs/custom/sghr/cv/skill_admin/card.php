<?php 

$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }

require_once DOL_DOCUMENT_ROOT.'/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';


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
$langs->load('sghr@sghr'); // InvalidToken

$modname = $langs->trans("ecv_competences");


// Initial Objects
$cvProfile  = new Cv($db);
$Skill  = new Skill($db);
$form        = new Form($db);


// Get parameters
$request_method = $_SERVER['REQUEST_METHOD'];
$action         = GETPOST('action', 'aZ09');
$page           = (int) GETPOST('page', 'int');
$id             = (int) GETPOST('id', 'int');

$error  = false;
// Rights per action: view = cv->read (gate above), add/edit/create/update = cv->write, delete/confirm_delete = cv->delete.
if (in_array($action, array('add', 'edit', 'create', 'update'), true) && !$user->admin && !sghr_user_has_right($user, 'cv->write')) accessforbidden();
if (in_array($action, array('delete', 'confirm_delete'), true) && !$user->admin && !sghr_user_has_right($user, 'cv->delete')) accessforbidden();

// CSRF token on every state-changing action (POST handlers and GET confirmations): on failure report and fall back to the view.
$sghr_is_write = in_array($action, array('create', 'update'), true); // confirm_delete is checked apart: the core confirm box sends it as a GET carrying the token
if (($sghr_is_write && ($request_method !== 'POST' || !verifyToken(GETPOST('token', 'aZ09')))) || ($action == 'confirm_delete' && !verifyToken(GETPOST('token', 'aZ09')))) {
	setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	$action = '';
}



// ------------------------------------------------------------------------- Actions "Create/Update/Delete/Export"


if ($action == 'create' && $request_method === 'POST') {
    require_once 'z-actions/create.php';
}

if ($action == 'update' && $request_method === 'POST') {
    require_once 'z-actions/edit.php';
}



// If delete of request
if ($action == 'confirm_delete' && GETPOST('confirm') == 'yes' ) {
    require_once 'z-actions/show.php';
}

/* ------------------------ View ------------------------------ */

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);

print load_fiche_titre($modname);
$id_ecv = (int) GETPOST('id_ecv', 'int');
// print_r($id_ecv);die();
if(!empty($id_ecv)){
    $head = ecvAdminPrepareHead($id_ecv);
    print dol_get_fiche_head(
        $head,
        'Skill',
        '', 
        0,
        "cv@sghr"
    );
}

// Call JS.php
// require_once 'script/js.php';

print '<link rel="stylesheet" href= "'.dol_buildpath('/sghr/cv/skill_admin/css/rating.css',2).'">';

// ------------------------------------------------------------------------- Views
if($action == "add")
    require_once 'z-actions/create.php';

if($action == "edit")
    require_once 'z-actions/edit.php';

if( empty($action) || $action == "delete" )
    require_once 'z-actions/show.php';

if (!empty($id_ecv)) {
    print dol_get_fiche_end();
}

?>



<script type="text/javascript">

    
    $(document).ready(function(){
        $('.lightbox_trigger').click(function(e) {
            e.preventDefault();
            var image_href = $(this).attr("href");
            $('#lightbox #content').html('<img src="' + image_href + '" />');
            $('#lightbox').show();
        });

        $('#lightbox,#lightbox p').click(function() {
            $('#lightbox').hide();
        });
    });

</script>

<?php

llxFooter();

if (is_object($db)) $db->close();
?>