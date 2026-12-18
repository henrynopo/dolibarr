<?php

// CSRF: every state-changing action below is checked with verifyToken() (NOCSRFCHECK removed)

$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../main.inc.php")) $res=@include("../main.inc.php");       // For root directory
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php"); // For "custom"
if (! $res) { die('Include of main fails'); }

// Entry gate: module enabled, internal user and recruitment read right, before any data is read
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0) accessforbidden();
if (!$user->admin && !$user->hasRight('sghr', 'rec', 'read')) accessforbidden();

dol_include_once('/sghr/lib/sghr.lib.php');        // verifyToken(), sghr_user_has_right()
dol_include_once('/sghr/recruitment/class/Candidate.class.php');
dol_include_once('/sghr/recruitment/class/Department.class.php');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');
dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
dol_include_once('/sghr/recruitment/class/RecruitCv.class.php');
dol_include_once('/core/class/html.form.class.php');

require_once DOL_DOCUMENT_ROOT.'/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/html.formproduct.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';

$langs->load('recruitment@sghr');
$langs->load('sghr@sghr');    // InvalidToken

$modname = $langs->trans("poste");
// Initial Objects
$poste  = new JobPosition($db);
$formproduct = new FormProduct($db);
// $composante = new composantes($db);
$Department      = new departements($db);
$form        = new Form($db);
$cv        = new cv_recrutement($db);

$Candidate = new Candidate($db);
$societe        = new Societe($db);
// $produitrebut = new produitrebut($db);
// Get parameters
$request_method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
$action         = GETPOST('action', 'aZ09');
$etat           = GETPOST('etat', 'aZ09');
$page           = GETPOST('page', 'int');
$id             = GETPOST('id', 'int');



if(!empty($id)){
    $object = new JobPosition($db);
    $object->fetch($id);
    if (!($object->rowid > 0))
    {
        $langs->load("errors");
        print($langs->trans('ErrorRecordNotFound'));
        exit;
    }
} 


global $conf;
    // print_r($user->rights);die;
$error  = false;

// Security hardening: every state-changing action needs its own right, the POST method and a valid CSRF token.
$isWrite  = in_array($action, array('add', 'edit', 'create', 'update'), true) || in_array($etat, array('finaliser', 'arreter', 'lancer'), true);
$isDelete = in_array($action, array('delete', 'confirm_delete'), true);
if ($isDelete && !$user->admin && !$user->hasRight('sghr', 'rec', 'delete')) accessforbidden();
if ($isWrite && !$user->admin && !$user->hasRight('sghr', 'rec', 'write')) accessforbidden();
// add/edit/delete only display a form or ask a confirmation: the data is changed by their POST counterpart.
$isWrite = $isWrite && !in_array($action, array('add', 'edit', 'delete'), true);
$isDelete = $isDelete && $action !== 'delete';
if (($isWrite || $isDelete) && ($request_method !== 'POST' || !verifyToken(GETPOST('token', 'aZ09')))) {
	setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	$action = '';
	$etat = '';
}

if($etat == 'finaliser'){
    // The job position was already loaded (current entity only) at the top of this page
    $poste_id = (int) $id;
    if ($poste_id > 0) {
        $Candidate->fetchAll('','',0,0,' AND poste = '.$poste_id.' AND etape = 5');
        $nb=count($Candidate->rows);

        if($nb>0){
            $poste->update($poste_id,['status'=>'Recrutementfinalise']);
            setEventMessages('Le recrutement est finalisé pour ce poste', null);
        }
        else{
            setEventMessages('Aucun candidat signé une contrat pour ce poste', null, 'warnings');
        }
    }

    header('Location: ./card.php?id='.$poste_id);
    exit();

}

if($etat == 'arreter'){
    $poste_id = (int) GETPOST('id', 'int');
    // fetch() is limited to the current entity: a job position of another entity is never changed
    if($poste->fetch($poste_id) > 0 && $poste->update($poste_id,['status'=>'Recrutementarrete']) > 0){
        setEventMessages('Le recrutement est arrêté pour ce poste', null);
        $data='ok';
    }
    else{
        setEventMessages('Erreur', null, 'errors');
        $data='Erreur';
    }

    header('Location: ./card.php?id='.$poste_id);
    exit();

}

if($etat == 'lancer'){
    $poste_id = (int) GETPOST('id', 'int');
    if($poste->fetch($poste_id) > 0 && $poste->update($poste_id,['status'=>'Recrutementencours']) > 0){
        setEventMessages('Le recrutement est relancé pour ce poste', null, 'mesgs');
        $data='ok';
    }
    else{
        setEventMessages('Erreur', null, 'errors');
        $data='Erreur';
    }

    header('Location: ./card.php?id='.$poste_id);
    exit();

}

if (!empty($id) && $action == "pdf") {
    global $langs,$mysoc;

    require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
    require_once dol_buildpath('/sghr/recruitment/pdf/pdf.lib.php');

    $object = new JobPosition($db);
    // fetch() is limited to the current entity: nothing is generated for a job position of another entity
    if ($object->fetch((int) $id) <= 0) {
        $langs->load("errors");
        print $langs->trans('ErrorRecordNotFound');
        exit;
    }

    $pdf->SetFont('times', '', 9, '', true);
    $pdf->AddPage('P');
    $array_format = pdf_getFormat();

    $marge_haute =isset($conf->global->MAIN_PDF_MARGIN_TOP)?$conf->global->MAIN_PDF_MARGIN_TOP:10;
    $marge_basse =isset($conf->global->MAIN_PDF_MARGIN_BOTTOM)?$conf->global->MAIN_PDF_MARGIN_BOTTOM:10;
    $margin = $marge_haute+$marge_basse+45;

    $page_largeur = $array_format['width'];
    $page_hauteur = $array_format['height'];
    $format = array($page_largeur,$page_hauteur);
    $top_shift = 0;    // vertical shift of the sender frame below the page head (nothing to shift here)

    $marge_gauche=isset($conf->global->MAIN_PDF_MARGIN_LEFT)?$conf->global->MAIN_PDF_MARGIN_LEFT:10;
    $marge_droite=isset($conf->global->MAIN_PDF_MARGIN_RIGHT)?$conf->global->MAIN_PDF_MARGIN_RIGHT:10;
    $marge_haute =isset($conf->global->MAIN_PDF_MARGIN_TOP)?$conf->global->MAIN_PDF_MARGIN_TOP:10;
    $marge_basse =isset($conf->global->MAIN_PDF_MARGIN_BOTTOM)?$conf->global->MAIN_PDF_MARGIN_BOTTOM:10;
    $emetteur = $mysoc;



    $default_font_size = pdf_getPDFFontSize($langs);

    pdf_pagehead($pdf,$langs,$page_hauteur);

    // // Show Draft Watermark
    // if($object->statut==0 && (! empty($conf->global->COMMANDE_DRAFT_WATERMARK)) )
    // {
    //     pdf_watermark($pdf,$langs,$page_hauteur,$page_largeur,'mm',$conf->global->COMMANDE_DRAFT_WATERMARK);
    // }

    $pdf->SetTextColor(0,0,0);
    $pdf->SetFont('helvetica','B', $default_font_size + 2);

    $posy=$marge_haute;
    $posx=$page_largeur-$marge_droite-100;

    $pdf->SetXY($marge_gauche,$posy);

    // Logo
    $logo=$conf->mycompany->dir_output.'/logos/'.$emetteur->logo;

    if ($emetteur->logo)
    {
        if (is_readable($logo))
        {
            $height=pdf_getHeightForLogo($logo);
            $pdf->Image($logo, $marge_gauche, $posy, 0, $height); // width=0 (auto)
        }
        else
        {
            $pdf->SetTextColor(200,0,0);
            $pdf->SetFont('helvetica','B', $default_font_size -2);
            $pdf->MultiCell(100, 3, $langs->transnoentities("ErrorLogoFileNotFound",$logo), 0, 'L');
            $pdf->MultiCell(100, 3, $langs->transnoentities("ErrorGoToGlobalSetup"), 0, 'L');
        }
    }
    else
    {
        $text=$emetteur->name;
        $pdf->MultiCell(40, 2, $langs->convToOutputCharset($text), 0, 'L');
    }


    $pdf->SetFont('helvetica','B', $default_font_size );
    $pdf->SetXY($posx,$posy);
    $pdf->SetTextColor(0,0,0);
    $pdf->MultiCell(100, 3, date("d/m/Y"), '', 'R');

    // $pdf->SetFont('helvetica','B',$default_font_size);
    // $posy+=5;
    // $pdf->SetXY($posx,$posy);
    // $pdf->SetTextColor(0,0,60);
    // $pdf->MultiCell(100, 4, $langs->transnoentities("Objet")." : " . $langs->convToOutputCharset($object->objet), '', 'R');

    //info vehicule
    $pdf->SetFont('helvetica', '', 9, '', true);
    // Sender properties
    $carac_emetteur='';
    // Add internal contact of proposal if defined
    $arrayidcontact=$object->getIdContact('internal','SALESREPFOLL');
  
    // Show sender
    $posy=42+$top_shift;
    $posx=$marge_gauche+5;
    if (! empty($conf->global->MAIN_INVERT_SENDER_RECIPIENT)) $posx=$page_largeur-$marge_droite;
    $hautcadre=10;

    // Show sender frame
    $pdf->SetFont('helvetica','', $default_font_size - 2);
    $pdf->SetXY($posx,$posy);
    
    $pdf->SetXY($posx,$posy);
    $pdf->SetFillColor(230,230,230);
    $pdf->SetTextColor(0,0,60);

    
    

    $pdf->setPrintFooter(true);
    // require template
    require_once dol_buildpath('/sghr/recruitment/export/show.php');
    // echo $html;
    // die();
    $posy=$pdf->getY();
    $pdf->SetXY($posx,$posy);
    $pdf->writeHTML($html, true, false, true, false, '');
    ob_start();
    $pdf->Output('poste-'.(int) $id.'.pdf', 'I');
    // ob_end_clean();
    die();
}

// ------------------------------------------------------------------------- Actions "Create/Update/Delete"
// A confirmation answered "no" (or left unanswered) only brings the user back to the card
if (strpos($action, 'confirm_') === 0 && GETPOST('confirm', 'aZ09') !== 'yes') {
	$action = '';
}
if ($action == 'create' && $request_method === 'POST') {
    require_once 'z-actions/create.php';
}

if ($action == 'update' && $request_method === 'POST') {
    require_once 'z-actions/edit.php';
}

// If delete of request
if ($action == 'confirm_delete' && GETPOST('confirm', 'aZ09') == 'yes' ) {
    require_once 'z-actions/show.php';
}

$action_export  = GETPOST('action_export', 'aZ09');
$id_cv          = GETPOST('id_cv', 'int');


$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);
print load_fiche_titre($modname);

$head = menu_poste($id);
if($action != 'add'){
    print dol_get_fiche_head(
        $head,
        'general',
        '', 
        0,
        "recruitment@sghr"
    );
}

// die($action);
// ------------------------------------------------------------------------- Views
if($action == "add")
    require_once 'z-actions/create.php';

if($action == "edit")
    require_once 'z-actions/edit.php';

if( ($id && empty($action)) || $action == "delete" )
    require_once 'z-actions/show.php';

llxFooter();
$db->close();
?>
<style type="text/css">
    div.tabBarWithBottom{
            border-bottom: 0px ;
    }
</style>

<script>
    $(document).ready(function(){
        
        textarea_autosize();
        $('#fk_user').select2();
        
        $('.select_product').select2();
        $('.select2').css('width','100%');
        // $('.quantite').css('width','30%');
                       

        $('#arret').click(function(){
            console.log('ddd');
            $id=$('#arret').data('id');
            $.ajax({
                data:{token:'<?php echo currentToken(); ?>','poste':$id,},
                url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=arreter',2); ?>",
                type:'POST',
                success:function($data){
                    if($data == 'Ok'){
                        $('#arret').css('display','none');
                        $('#lancer').css('display','block');
                    }
                        location.reload();
                }
            });
        });


        $('#lancer').click(function(){
            $id=$('#lancer').data('id');
            $.ajax({
                data:{token:'<?php echo currentToken(); ?>','poste':$id,},
                url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=lancer',2); ?>",
                type:'POST',
                success:function($data){
                    if($data == 'Ok'){
                        $('#lancer').css('display','none');
                        $('#arret').css('display','block');
                    }
                        location.reload();
                }
            });
        });

        
        
    });
    
    function delete_tr(tr){
        $(tr).parent().parent().remove();
        if($(tr).data('id')){
            $id=$(tr).data('id')
            $data=$('#composants_deleted').val();
            if ($data =='') {
                $('#composants_deleted').val($id);
            }else
                $('#composants_deleted').val($data+","+$id);
        }
    }
    function change_qt(x) {
        $('#qtt').val($(x).val());
    }
    function change_qt_rebut(x) {
        $('#qtt_rebut').val($(x).val());
    }
    function show_composante(x){
        // if($(x).val()=='Valider'){
        //     $('#listcomposante').show();
        // }
        // else{
        //     $('#listcomposante').hide();
        // }
    }
</script>
<?php

// llxFooter();

// if (is_object($db)) $db->close();
?>