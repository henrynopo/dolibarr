<?php 

$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../main.inc.php")) $res=@include("../main.inc.php");       // For root directory
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }

// Entry gate: module enabled, internal user only, cv read right (checked before any other include).
if (!isModEnabled('sghr')) accessforbidden();
if (empty($user->id) || $user->socid > 0) accessforbidden();
dol_include_once('/sghr/lib/sghr.lib.php');
if (!$user->admin && !sghr_user_has_right($user, 'cv->read')) accessforbidden();

dol_include_once('/sghr/cv/class/Cv.class.php');
dol_include_once('/sghr/cv/class/CvSkill.class.php');
dol_include_once('/sghr/cv/class/CvLanguage.class.php');
dol_include_once('/sghr/cv/class/CvExperience.class.php');
dol_include_once('/sghr/cv/class/CvEducation.class.php');
dol_include_once('/sghr/cv/class/CvCertificate.class.php');
dol_include_once('/sghr/cv/class/CvQualification.class.php');
dol_include_once('/sghr/cv/class/CvLicense.class.php');
dol_include_once('/core/class/html.form.class.php');
dol_include_once('/sghr/cv/lib/cv.lib.php');


// dol_include_once('/projet/class/project.class.php');
require_once DOL_DOCUMENT_ROOT.'/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';

//
require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';

$langs->load('cv@sghr');
$langs->load('sghr@sghr'); // InvalidToken

$modname = $langs->trans("ecv2");

// Initial Objects
$cvProfile  = new Cv($db);
$CvLanguage  = new CvLanguage($db);
$CvSkill  = new CvSkill($db);
$Skill  = new Skill($db);
$CvCertificate  = new CvCertificate($db);
$CvEducation  = new CvEducation($db);
$CvExperience  = new CvExperience($db);
$CvQualification  = new CvQualification($db);
$CvLicense  = new CvLicense($db);
$form        = new Form($db);
$user_cv = new User($db);
require_once DOL_DOCUMENT_ROOT.'/adherents/class/adherent.class.php';
$adherent_cv = new Adherent($db);

// Get parameters
$request_method = $_SERVER['REQUEST_METHOD'];
$action         = GETPOST('action', 'aZ09');
$page           = (int) GETPOST('page', 'int');
$id             = (int) GETPOST('id', 'int');

$error  = false;
// Rights per action: view = cv->read (gate above), add/edit/create/update = cv->write, delete/confirm_* = cv->delete.
if (in_array($action, array('add', 'edit', 'create', 'update'), true) && !$user->admin && !sghr_user_has_right($user, 'cv->write')) accessforbidden();
if (in_array($action, array('delete', 'confirm_delete', 'confirm_deconstruction', 'confirm_rebut'), true) && !$user->admin && !sghr_user_has_right($user, 'cv->delete')) accessforbidden();

// CSRF token on every state-changing action: create/update must be POST + token; the confirm box (core Form::formconfirm) and the PDF export link are sent by GET carrying the token. On failure report and fall back to the view.
$action_export = GETPOST('action_export', 'aZ09');
$id_cv = cvAllowedTemplate(GETPOST('id_cv', 'aZ09'));	// CV template name (cv_1|cv_2|cv_3) from an allow-list, never a raw include path
$sghr_is_write = in_array($action, array('create', 'update', 'confirm_deconstruction', 'confirm_rebut'), true);
$sghr_needs_token = $sghr_is_write || $action == 'confirm_delete' || $action_export == 'pdf';
if (($sghr_is_write && $request_method !== 'POST') || ($sghr_needs_token && !verifyToken(GETPOST('token', 'aZ09')))) {
	setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	$action = '';
	$action_export = '';
}
if ($action_export == 'pdf' && $id_cv === false) {
	setEventMessages($langs->trans('ErrorBadParameters'), null, 'errors');
	$action_export = '';
}

// ------------------------------------------------------------------------- Actions "Create/Update/Delete"
if ($action == 'create' && $request_method === 'POST') {
    require_once 'z-actions/create.php';
}

if ($action == 'update' && $request_method === 'POST') {
    require_once 'z-actions/edit.php';
}

// If delete of request: POST only (the confirm dialog posts; a GET link must never delete)
if ($action == 'confirm_delete' && $request_method === 'POST' && GETPOST('confirm') == 'yes' ) {
    require_once 'z-actions/show.php';
}

// $action_export / $id_cv (validated) are set in the action/CSRF block above.
$id_cv_allowlist = $id_cv; //	// CV template name (cv_1|cv_2|cv_3), not an id: an int cast would break the PDF export (export_<template>.php)

// $id_cv='cv_4';
if (!empty($id) && $action_export == "pdf" && $id_cv !== false) {
    global $langs,$mysoc;
    require_once dol_buildpath('/sghr/cv/pdf/pdf.lib.php');
    // print '<link rel="stylesheet" href= "'.dol_buildpath('/sghr/cv/skills/css/rating.css',1).'">';
    global $conf;
    if($id_cv=='cv_1'){
        $pdf->SetAutoPageBreak(TRUE,20);
        $pdf->setPrintFooter(true);
        $pdf->SetFooterMargin(18);
        $pdf->SetMargins(12, 12, 12, false);
    }

    if($id_cv=='cv_3'){
        $pdf->SetFooterMargin(18);
        $pdf->SetAutoPageBreak(TRUE,20);
        $pdf->SetMargins(0, 0, 0, true);
    }

    if($id_cv=='cv_2'){
        $pdf->SetMargins(0, 5, 0, false);
        $pdf->SetFooterMargin(18);
        $pdf->setPrintFooter(true);
        $pdf->SetAutoPageBreak(TRUE,20);

    }

    $height=$pdf->getPageHeight();
    $pdf->SetFont('helvetica', '', 9, '', true);
    $pdf->AddPage('P');
    $margint=$pdf->getMargins()['top'];
    $marginb=$pdf->getMargins()['bottom'];
    $array_format = pdf_getFormat();
    $fetchresult = $cvProfile->fetch($id);
    if ($fetchresult <= 0) {	// unknown id (or row of another entity): report and show the page without the PDF
        setEventMessages($langs->trans('Error'), null, 'errors');
        $action_export = '';
    }
    $item = $cvProfile;
    $object=$cvProfile;
    
    if ($action_export == 'pdf') {
    require_once dol_buildpath('/sghr/cv/export/export_'.$id_cv.'.php');
    $html.='<style> table.info_user{height:'.$height.'mm;} .td-2{height:35mm;} .td-4{height:'.($height-76).'mm;} .td-1{height:35mm;} #photo_user{border-radius: 50%; border: 1px solid red;}</style>';
    $html.='<style>  </style>';
    $html.='<style> </style>';
    
    $pdf->writeHTML($html, true, false, true, false, '');
    ob_start();
    if (!headers_sent()) {
        header('Content-Type: application/pdf');
        header('X-Content-Type-Options: nosniff');
    }
    $pdf->Output('E-cv.pdf', 'I');
    // ob_end_clean();
    die();
    }

}


/* ------------------------ View ------------------------------ */

$morejs  = array();
// llxHeader(array(), $modname,'','','','',$morejs,0,0);

// print_fiche_titre($modname);


// Call JS.php
// require_once 'script/js.php';

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);

$head = ecvAdminPrepareHead($id);
print load_fiche_titre($modname);
// if($action != 'add'){
    print dol_get_fiche_head(
        $head,
        'ecv',
        '', 
        0,
        "cv@sghr"
    );
// }


// ------------------------------------------------------------------------- Views
if($action == "add")
    require_once 'z-actions/create.php';

if($action == "edit")
    require_once 'z-actions/edit.php';

if( ($id && empty($action)) || $action == "delete" )
    require_once 'z-actions/show.php';

print dol_get_fiche_end();

?>


<script>
    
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