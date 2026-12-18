<?php

// Fragment of card.php, loaded after its entry gate (the rights and the token are checked there too): a direct call is refused.
if (!defined('DOL_URL_ROOT')) {
	die('Forbidden');
}
if ($action == 'update' && $request_method === 'POST') {

    // updating a document requires the write right and a valid CSRF token (sghr.lib.php is loaded by card.php)
    if (!$docs_write) accessforbidden();
    if (!is_object($item)) {
        header('Location: ./index.php?page='.(int) $page);
        exit;
    }
    if (!verifyToken(GETPOST('token', 'aZ09'))) {
        setEventMessages($langs->trans('InvalidToken'), null, 'errors');
        header('Location: ./card.php?id='.(int) $id.'&action=edit&page='.(int) $page);
        exit;
    }

    // dates are posted as dd/mm/yyyy (an invalid or empty expiry date is stored as NULL)
    $issuedate = EmployeeDocs::dateToSql(GETPOST('issuedate', 'alpha'));
    $expirydate = EmployeeDocs::dateToSql(GETPOST('expirydate', 'alpha'));

    $sendmail = (GETPOST('sendmail', 'int') ? 1 : 0);
    $number = trim(GETPOST('number', 'alpha'));
    $fk_user = GETPOST('fk_user', 'int');
    $fk_type_document = GETPOST('fk_type_document', 'int');
    $destinataire = trim(GETPOST('destinataire', 'alpha'));
    $description = trim(GETPOST('description', 'alphanohtml'));

    // the employee must exist and belong to an entity visible from the current one, the type (optional) must belong to the current entity
    $employee = EmployeeDocs::fetchVisibleUser($fk_user);
    if ($fk_user > 0 && !is_object($employee)) {
        setEventMessages($langs->trans('ErrorBadParameters'), null, 'errors');
        header('Location: ./card.php?id='.(int) $id.'&action=edit&page='.(int) $page);
        exit;
    }
    if ($fk_type_document > 0 && !EmployeeDocs::typeDocumentExists($fk_type_document)) {
        setEventMessages($langs->trans('ErrorBadParameters'), null, 'errors');
        header('Location: ./card.php?id='.(int) $id.'&action=edit&page='.(int) $page);
        exit;
    }

    // A payslip / an IR8A is payroll data (see card.php): the record must not BECOME payroll-named (posted
    // number, type or uploaded file names) without the payroll edit scope over the employee it is filed
    // for, nor be moved to another employee without that scope when it already is payroll-named.
    $updateCurrentNames = EmployeeDocs::storedFileNames($item->rowid, sghr_legacy_data_dir('docsemployes', (int) $conf->entity));
    $updateUploadedNames = array();
    if (isset($_FILES['file']['name']) && is_array($_FILES['file']['name'])) {
        foreach ($_FILES['file']['name'] as $updateUploadedName) $updateUploadedNames[] = (string) $updateUploadedName;
    }
    $updatePayroll = sghr_is_legacy_payroll_document($item->number, EmployeeDocs::fetchTypeName($item->fk_type_document), implode(',', $updateCurrentNames))
        || sghr_is_legacy_payroll_document($number, EmployeeDocs::fetchTypeName($fk_type_document), implode(',', $updateUploadedNames));
    if ($updatePayroll && !sghr_can_access_legacy_payroll_document($db, $user, (int) $fk_user, 'edit')) {
        accessforbidden();
    }

    // the record stays in the current entity (never the posted one)
    $data =  array(
        'fk_user'      =>  $fk_user,
        'file'         =>  '',
        'number'       =>  $number,
        'issuedate'    =>  $issuedate,
        'expirydate'   =>  $expirydate,
        'description'  =>  $description,
        'destinataire' =>  $destinataire,
        'fk_type_document'     =>  $fk_type_document,
        'sendmail'   =>  $sendmail,

    );
    $isvalid = $employeeDocs->update($item->rowid, $data);

    $basedir = sghr_legacy_data_dir('docsemployes', (int) $conf->entity);
    // files removed from the form are deleted, new ones are stored by extension (pictures/ or files/)
    EmployeeDocs::deleteStoredFiles($item->rowid, $basedir, 'pictures', GETPOST('photo_deleted', 'alpha'));
    EmployeeDocs::deleteStoredFiles($item->rowid, $basedir, 'files', GETPOST('file_deleted', 'alpha'));
    $uploaderrors = array();
    EmployeeDocs::storeUploadedFiles($item->rowid, $basedir, 'file', $uploaderrors);

    if ($isvalid > 0) {
        foreach ($uploaderrors as $uploaderror) {
            setEventMessages($uploaderror, null, 'errors');
        }
        header('Location: ./card.php?id='.((int) $item->rowid).'&page='.(int) $page);
        exit;
    } else {
        dol_syslog('sghr employeedocs update failed: '.join(',', $employeeDocs->errors), LOG_ERR);
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: ./card.php?id='.((int) $item->rowid).'&action=edit&page='.(int) $page);
        exit;
    }
}
?>


<script type="text/javascript">
    $(document).ready(function() {
        $("input.datepicker").datepicker({
            dateFormat: "dd/mm/yy"
        });
        $('.delete_file').click(function(e) {
            e.preventDefault();
            var filename = $(this).data("file");
            var file_deleted = $('#file_deleted').val();
            if( file_deleted == '' )
                $('#file_deleted').val(filename);            
            else
                $('#file_deleted').val(file_deleted+','+filename);
            $(this).parent('li').remove();
        });
         $('.delete_photo').click(function(e) {
            e.preventDefault();
            var image_href = $(this).data("photo");
            var photo_deleted = $('#photo_deleted').val();
            if(photo_deleted == '')
                $('#photo_deleted').val(image_href);            
            else
                $('#photo_deleted').val(photo_deleted+','+image_href);
            $(this).parent('li').remove();
        });
    });
</script>
<?php
$dir_icon=dol_buildpath("/sghr/employeedocs/img",2);


if($action == "edit" || $action == "deleteall"){

    if (!is_object($item)) {
        // unknown record: nothing to show (card.php already refused the id)
        exit;
    }
    $recordid = (int) $item->rowid;
    $basedir = sghr_legacy_data_dir('docsemployes', (int) $conf->entity);

    // files already stored for the record, in the two allowed subdirectories (hidden and unsafe names are ignored)
    $documents = array('pictures' => array(), 'files' => array());
    foreach (array('pictures', 'files') as $subdir) {
        $listdir = $basedir.'/'.$recordid.'/'.$subdir;
        if (is_dir($listdir)) {
            foreach (scandir($listdir) as $stored) {
                if (substr($stored, 0, 1) !== '.' && EmployeeDocs::getStoredFile($recordid, $basedir, $subdir, $stored) !== '') {
                    $documents[$subdir][] = $stored;
                }
            }
        }
    }
    $hasfiles = (count($documents['pictures']) + count($documents['files'])) > 0;

    if($action == "deleteall"){
        // deleting every file needs the delete right; the answer is a POST to the card, with the token
        if (!$docs_delete) accessforbidden();
        print $form->formconfirm("./card.php?id=".$recordid."&page=".(int) $page, $langs->trans('Confirm'), $langs->trans('msgconfirmdelet'), "confirm_delete_all", array(array('type' => 'hidden', 'name' => 'id', 'value' => $recordid), array('type' => 'hidden', 'name' => 'page', 'value' => (int) $page)), 0, 0);
    }

    print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="card_docsemploys">';

    print '<input type="hidden" name="token" value="'.newToken().'" />';
    print '<input type="hidden" name="action" value="update" />';
    print '<input type="hidden" name="id" value="'.$recordid.'" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';


    $issuedate = dol_escape_htmltag(EmployeeDocs::sqlDateToDmy($item->issuedate));
    $expirydate = dol_escape_htmltag(EmployeeDocs::sqlDateToDmy($item->expirydate));

    if(!empty($conf->global->DOCSEMPLOYES_SEND_EMAIL)){
        $checked = $item->sendmail ? 'checked' : '';
        print '<div class="test_sendmail"><input id="cb1" class="flat checkforselect" type="checkbox" '.$checked.' name="sendmail" value="1"> <span class="title_sendmail">'.$langs->trans("test_sendmail_docs").'</span></div>';
    }
    print '<table class="border nc_table_" width="100%">';
    print '<tbody>';

    print '<tr>';
        print '<td >'.$langs->trans('Employe').'</td>';
        print '<td colspan="3"> '.$employeeDocs->select_user($item->fk_user,'fk_user',1,'rowid','login').'</td>';
    print '</tr>';

    print '<tr>';
        print '<td>'.$langs->trans('Email').' </td>';
        print '<td class="destinataire" > <input value="'.dol_escape_htmltag($item->destinataire).'" class="minwidth300" name="destinataire"> </td>';
    print '</tr>';

    print '<tr>';
        print '<td >'.$langs->trans('numberdoc').'</td>';
        print '<td ><input type="text" class="minwidth300" id="number" name="number" value="'.dol_escape_htmltag($item->number).'" required="required" autocomplete="off"/>';

        print '<td >'.$langs->trans('issuedate').'</td>';
        print '<td ><input type="text" class="datepickerdatefrformat" id="issuedate" name="issuedate" value="'.$issuedate.'" required="required" autocomplete="off"/>';
    print '</td>';

    print '<tr>';
        print '<td >'.$langs->trans('fk_type_document').'</td>';
        print '<td > '.$employeeDocs->select_documents_type($item->fk_type_document,'fk_type_document',1,'rowid','name').'</td>';

        print '<td >'.$langs->trans('expirydate').'</td>';
        print '<td ><input type="text" class="datepickerdatefrformat" id="expirydate" name="expirydate" value="'.$expirydate.'"  autocomplete="off"/>';
    print '</td>';
    print '</tr>';

    print '<tr class="hideonsmartphone">';
        print '<td >'.$langs->trans('photo').'</td>';
        
        print '<td colspan="3" id="documents">';
            print '<div id="wrapper_doc">';
                print '<ul>';
                    // pictures are shown by the card itself (card.php?id=..&type=pictures&viewimage=..)
                    $cardurl = './card.php?id='.$recordid;
                    foreach ($documents['pictures'] as $minifile) {
                        $safename = dol_escape_htmltag($minifile);
                        print '<li>';
                            print ' <a data-file="'.$safename.'">' ;
                            print '<span class="remove_picture">'.$langs->trans('Delete').'</span>';
                            print '<img class="photo" title="'.$safename.'" alt="Fichier binaire" src="'.dol_escape_htmltag($cardurl.'&type=pictures&viewimage='.rawurlencode($minifile)).'" border="0" name="image" >';
                            print '</a> ';
                            print '<br>';
                        print '</li>';
                    }
                print '</ul>';
            print '</div>';
        print '</td>';
    print '</tr>';

    print '<tr class="hideonsmartphone">';
        print '<td >'.$langs->trans('file').'</td>';
       
        print '<td colspan="2" id="documents">';
            print '<div id="wrapper_doc">';
                print '<ul>';
                    $array_img=[
                        'pdf'   => dol_buildpath('/sghr/employeedocs/images/pdf.png',2),
                        'doc'   => dol_buildpath('/sghr/employeedocs/images/doc.png',2),
                        'RTF'   => dol_buildpath('/sghr/employeedocs/images/doc.png',2),
                        'docx'  => dol_buildpath('/sghr/employeedocs/images/doc.png',2),
                        'ppt'   => dol_buildpath('/sghr/employeedocs/images/ppt.png',2),
                        'pptx'  => dol_buildpath('/sghr/employeedocs/images/ppt.png',2),
                        'xls'   => dol_buildpath('/sghr/employeedocs/images/xls.png',2),
                        'xlsx'  => dol_buildpath('/sghr/employeedocs/images/xls.png',2),
                        'txt'   => dol_buildpath('/sghr/employeedocs/images/text.png',2),
                        'sans'  => dol_buildpath('/sghr/recruitment/images/sans.png',2),	// generic icon (no copy in employeedocs/images)
                    ];

                    // files are listed with their icon; the download is served by the card (card.php?id=..&type=files&download=..)
                    foreach ($documents['files'] as $minifile) {
                        $safename = dol_escape_htmltag($minifile);
                        $fileinfo = pathinfo($minifile);
                        $ext = isset($fileinfo['extension']) ? strtolower($fileinfo['extension']) : '';
                        $src = isset($array_img[$ext]) ? $array_img[$ext] : $array_img['sans'];
                        print '<li>';
                            print '<span data-file="'.$safename.'" class="remove_file">'.$langs->trans('Delete').'</span>';
                            print '<img class="photo" title="'.$safename.'" alt="Fichier binaire" src="'.dol_escape_htmltag($src).'" border="0" name="image" >';
                            print '<a href="'.dol_escape_htmltag('./card.php?id='.$recordid.'&type=files&download='.rawurlencode($minifile)).'" target="_blank">'.$safename.'</a>';
                            print '<br>';
                        print '</li>';
                    }
                print '</ul>';
            print '</div>';
            print '<input type="file" class="flat" multiple name="file[]" multiple id="photoinput" >';
        print '</td>';
        print '<td style="vertical-align:bottom;">';
            // "delete everything" submits the form printed after this one (POST with the token, on the card)
            if($hasfiles && $docs_delete){
                print '<button type="submit" form="deleteallform" class="deleteallfils" style="border:none;">'.$langs->trans("deleteAll").'</button>';
            }
            print '<input type="hidden" name="file_deleted" id="file_deleted" >';
            print '<input type="hidden" name="photo_deleted" id="photo_deleted" >';
        print '</td>';
    print '</tr>';

    print '<tr>';
        print '<td >'.$langs->trans('description').'</td>';
        print '<td  colspan="3"> <textarea name="description" style="width:100%"> '.dol_escape_htmltag($item->description).' </textarea> </td>';
    print '</tr>';

    print '</tbody>';
    print '</table>';
    print '<br> <br>';

    // Actions
    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" align="center">';
        print '<br>';
        print '<input type="submit" class="inpt_valid butAction" style="display:none;" value="'.$langs->trans('Validate').'" name="bouton" />';
        print '<a class="butAction bt_valid">'.$langs->trans('Validate').'</a>';
        print '<a href="./card.php?id='.$recordid.'" class="butAction">'.$langs->trans('Cancel').'</a>';
        print '</td>';
    print '</tr>';
    print '</table>';

    print '</form>';

    if($hasfiles && $docs_delete){
        // form of the "delete everything" button of the files row (kept outside the edit form: forms can not be nested)
        print '<form id="deleteallform" method="post" action="./card.php?id='.$recordid.'">';
        print '<input type="hidden" name="token" value="'.newToken().'" />';
        print '<input type="hidden" name="action" value="deleteall" />';
        print '<input type="hidden" name="id" value="'.$recordid.'" />';
        print '<input type="hidden" name="page" value="'.(int) $page.'" />';
        print '</form>';
    }
}
?>