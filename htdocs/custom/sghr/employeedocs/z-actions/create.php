<?php
// Fragment of card.php, loaded after its entry gate (the rights and the token are checked there too): a direct call is refused.
if (!defined('DOL_URL_ROOT')) {
	die('Forbidden');
}
if ($action == 'create' && $request_method === 'POST') {
    global $dolibarr_main_data_root;

    // creating a document requires the write right and a valid CSRF token (sghr.lib.php is loaded by card.php)
    if (!$docs_write) accessforbidden();
    if (!verifyToken(GETPOST('token', 'aZ09'))) {
        setEventMessages($langs->trans('InvalidToken'), null, 'errors');
        header('Location: ./card.php?action=add&page='.(int) $page);
        exit;
    }

    // dates are posted as dd/mm/yyyy (an invalid or empty date is stored as NULL)
    $issuedate = EmployeeDocs::dateToSql(GETPOST('issuedate', 'alpha'));
    $expirydate = EmployeeDocs::dateToSql(GETPOST('expirydate', 'alpha'));

    $sendmail = (GETPOST('sendmail', 'int') ? 1 : 0);
    $num = trim(GETPOST('number', 'alpha'));
    $description = trim(GETPOST('description', 'alphanohtml'));
    $fk_user = GETPOST('fk_user', 'int');
    $document = GETPOST('fk_type_document', 'int');
    $destinataire = trim(GETPOST('destinataire', 'alpha'));

    // the employee must exist and belong to an entity visible from the current one, the type (optional) must belong to the current entity
    $employee = EmployeeDocs::fetchVisibleUser($fk_user);
    if (!is_object($employee) || ($document > 0 && !EmployeeDocs::typeDocumentExists($document))) {
        setEventMessages($langs->trans('ErrorBadParameters'), null, 'errors');
        header('Location: ./card.php?action=add&page='.(int) $page);
        exit;
    }

    // A payslip / an IR8A filed by hand is payroll data (see card.php): filing one needs the payroll edit
    // scope over its employee, like the upload of a PAYSLIP / IR8A in documents_list.php. The document
    // rights alone never cover it (a record created here is payroll-named as soon as its number, its
    // type or one of the uploaded file names names a payslip / an IR8A).
    $createTypeName = EmployeeDocs::fetchTypeName($document);
    $createFileNames = array();
    if (isset($_FILES['file']['name']) && is_array($_FILES['file']['name'])) {
        foreach ($_FILES['file']['name'] as $createUploadedName) $createFileNames[] = (string) $createUploadedName;
    }
    if (sghr_is_legacy_payroll_document($num, $createTypeName, implode(',', $createFileNames))
        && !sghr_can_access_legacy_payroll_document($db, $user, (int) $fk_user, 'edit')) {
        accessforbidden();
    }

    
   
    
    $insert = array(
        'file'  =>  '',
        'number'  =>  $num,
        'fk_user'  =>  $fk_user,
        'issuedate'  =>  $issuedate,
        'sendmail'   =>  $sendmail,
        'expirydate'  =>  $expirydate,
        'description'  =>  $description,
        'destinataire'  =>  $destinataire,
        'fk_type_document' =>  $document,
        'entity'           => $conf->entity,
    );
    $avance = $employeeDocs->create(1,$insert);

    if($avance > 0){
        // files are stored by extension (pictures/ or files/) under the data directory of the current entity
        $uploaderrors = array();
        EmployeeDocs::storeUploadedFiles($avance, sghr_legacy_data_dir('docsemployes', (int) $conf->entity), 'file', $uploaderrors);
    }


    //If no SQL error we redirect to the request card
    if ($avance > 0) {
        foreach ($uploaderrors as $uploaderror) {
            setEventMessages($uploaderror, null, 'errors');
        }
        header('Location: ./card.php?id='.((int) $avance));
        exit;
    } else {
        // Otherwise we display the request form with the SQL error message
        dol_syslog('sghr employeedocs create failed: '.join(',', $employeeDocs->errors), LOG_ERR);
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: ./card.php?action=add&page='.(int) $page);
        exit;
    }
}

if($action == "add"){

    // $h = 0;
    // $head = array();
    // $head[$h][0] = dol_buildpath("/sghr/employeedocs/card.php?action=add", 1);
    // $head[$h][1] = $langs->trans($modname);
    // $head[$h][2] = 'affichage';
    // $h++;
    // dol_fiche_head($head,'affichage',"",0,"logo@docsemployes");

    

    print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="card_docsemploys">';

    print '<input type="hidden" name="token" value="'.newToken().'" />';
    print '<input type="hidden" name="action" value="create" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';
    print '<table class="noborder nc_table_" width="100%">';
        print '<tbody>';
            print '<tr>';

                print '<td style="width:50%">';
                    if(!empty($conf->global->DOCSEMPLOYES_SEND_EMAIL)){
                        print '<div class="test_sendmail"><label for="cb1"><input id="cb1" class="flat checkforselect" type="checkbox" name="sendmail" value="1"> <span class="title_sendmail">'.$langs->trans("test_sendmail_docs").'</span></label> </div>';
                    }
                print '</td>';

               
            print '</tr>';
        print '</tbody>';
    print '</table>';


    print '<table class="noborder nc_table_" width="100%">';
    print '<tbody>';

    print '<tr>';
        print '<td>'.$langs->trans('Employe').' </td>';
        print '<td colspan="3">'.$employeeDocs->select_user(0,'fk_user',1,"rowid","login").'</td>';
    print '</tr>';

    print '<tr>';
        print '<td>'.$langs->trans('Email').' </td>';
        print '<td colspan="3" class="destinataire" > <input type="text" value="" class="minwidth300" name="destinataire"></td>';
    print '</tr>';

    print '<tr>';
        print '<td >'.$langs->trans('numberdoc').'</td>';
        print '<td ><input type="text" id="number" name="number" value="" class="minwidth300" required="required" autocomplete="off"/>';
        print '</td>';
        print '<td >'.$langs->trans('issuedate').'</td>';
        print '<td ><input type="text" class="datepickerdatefrformat" id="issuedate" name="issuedate" value="'.date('d/m/Y').'" required="required" autocomplete="off"/>';
        print '</td>';
    print '</tr>';
// '.docsemployes->select_documents_type(0,'document_type_id',1,"rowid","name").'
    
    print '<tr>';
        print '<td >'.$langs->trans('fk_type_document').'</td>';
        print '<td >'.$employeeDocs->select_documents_type(0,'fk_type_document',1,"rowid","name").'</td>';
        print '<td >'.$langs->trans('expirydate').'</td>';
        print '<td ><input type="text" class="datepickerdatefrformat" id="expirydate" name="expirydate" value="'.date('d/m/Y', strtotime(date('Y-m-d'). ' + 1 days')).'"  autocomplete="off"/>';
        print '</td>';
    print '</tr>';

    print '<tr>';
        print '<td >'.$langs->trans('fichier').'</td>';
        print '<td colspan="3"><input type="file" class="" id="file" name="file[]" multiple  required="required" autocomplete="off"/>';
    print '</tr>';

    print '<tr>';
        print '<td >'.$langs->trans('description').'</td>';
        print '<td  colspan="3"> <textarea name="description" style="width:100%"> </textarea> </td>';
    print '</tr>';

    print '</tbody>';
    print '</table>';

    // Actions
    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" >';
        print '<br>';
        print '<input type="submit" style="display:none" value="'.$langs->trans('Validate').'" name="bouton" class="butAction inpt_valid" />';
        print '<a class="butAction bt_valid">'.$langs->trans('Validate').'</a>';
        print '<a href="./index.php?page='.(int) $page.'" class="butAction">'.$langs->trans('Cancel').'</a>';
    print '</tr>';
    print '</table>';

    print '</form>';
    ?>
    <script type="text/javascript">
        jQuery(document).ready(function() {
            $("input.datepicker").datepicker({
                dateFormat: "dd/mm/yy"
            });
        });
    </script>
    <?php
}