<?php

// Fragment of card.php, loaded after its entry gate (the record of the card $item, the rights and the token are checked there too):
// a direct call is refused.
if (!defined('DOL_URL_ROOT')) {
	die('Forbidden');
}
if ($action == 'confirm_delete' && $request_method === 'POST') {
    // deleting a document needs the delete right and a valid CSRF token (sghr.lib.php is loaded by card.php)
    if (!$docs_delete) accessforbidden();
    if (!is_object($item) || GETPOST('confirm', 'alpha') !== 'yes') {
        header('Location: ./index.php?page='.(int) $page);
        exit;
    }
    if (!verifyToken(GETPOST('token', 'aZ09'))) {
        setEventMessages($langs->trans('InvalidToken'), null, 'errors');
        header('Location: ./card.php?id='.(int) $item->rowid.'&page='.(int) $page);
        exit;
    }

    $deleted = $object->delete();
    if ($deleted > 0) {
        // the files of the record are removed once the row is gone (only files stored for this record)
        EmployeeDocs::deleteAllStoredFiles($item->rowid, sghr_legacy_data_dir('docsemployes', (int) $conf->entity));
        header('Location: index.php?page='.(int) $page);
        exit;
    } else {
        dol_syslog('sghr employeedocs delete failed: '.join(',', $object->errors), LOG_ERR);
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: ./card.php?id='.(int) $item->rowid.'&page='.(int) $page);
        exit;
    }
}


if ($action == 'confirm_delete_all' && $request_method === 'POST') {
    // deleting every file of a document needs the delete right and a valid CSRF token
    if (!$docs_delete) accessforbidden();
    if (!is_object($item) || GETPOST('confirm', 'alpha') !== 'yes') {
        header('Location: ./card.php?id='.(int) $id.'&page='.(int) $page);
        exit;
    }
    if (!verifyToken(GETPOST('token', 'aZ09'))) {
        setEventMessages($langs->trans('InvalidToken'), null, 'errors');
        header('Location: ./card.php?id='.(int) $item->rowid.'&page='.(int) $page);
        exit;
    }

    EmployeeDocs::deleteAllStoredFiles($item->rowid, sghr_legacy_data_dir('docsemployes', (int) $conf->entity));
    header('Location: ./card.php?id='.(int) $item->rowid.'&page='.(int) $page);
    exit;
}

if( ($id && empty($action)) || $action == "delete" ){

    if (!is_object($item)) {
        // unknown record: nothing to show (card.php already refused the id)
        exit;
    }
    $recordid = (int) $item->rowid;
    $basedir = sghr_legacy_data_dir('docsemployes', (int) $conf->entity);

    // files stored for the record, in the two allowed subdirectories (same rule as the edit form)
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

    if($action == "delete"){
        // deleting the document needs the delete right; the answer is a POST to the card, with the token
        if (!$docs_delete) accessforbidden();
        print $form->formconfirm("./card.php?id=".$recordid."&page=".(int) $page, $langs->trans('Confirm'), $langs->trans('msgconfirmdelet'), "confirm_delete", array(array('type' => 'hidden', 'name' => 'id', 'value' => $recordid), array('type' => 'hidden', 'name' => 'page', 'value' => (int) $page)), 0, 0);
    }


    $issue = dol_escape_htmltag(EmployeeDocs::sqlDateToDmy($item->issuedate));
    $expiry = EmployeeDocs::sqlDateToDmy($item->expirydate);
    if ($expiry === '') {
        $expiry = $langs->trans("nodertermin");
    }
    $expiry = dol_escape_htmltag($expiry);

    print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" class="card_docsemploys">';

    print '<input type="hidden" name="token" value="'.newToken().'" />';
    print '<input type="hidden" name="confirm" value="no" id="confirm" />';
    print '<input type="hidden" name="id" value="'.$recordid.'" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';

    if(!empty($conf->global->PARCAUTOMOBILE_INTERVENTION_SEND_EMAIL)){
        $checked = $item->sendmail ? 'checked' : '';
        print '<div class="test_sendmail"><input id="cb1" disabled class="flat checkforselect" type="checkbox" '.$checked.' name="sendmail" value="1"> <span class="title_sendmail">'.$langs->trans("test_sendmail_docs").'</span></div>';
    }
    print '<table class="noborder nc_table_" width="100%">';
    print '<tbody>';

    // the employee is shown only when visible from the current entity
    $user22->fetch((int) $item->fk_user);
    $employeename = EmployeeDocs::isUserVisible($user22) ? $user22->getNomUrl(1) : dol_escape_htmltag($employeeDocs->get_employe($item->fk_user));
    print '<tr>';
        print '<td >'.$langs->trans('Employe');
        print '<td colspan="3">'.$employeename.'</td >';
    print '</tr>';


    print '<tr>';
        print '<td>'.$langs->trans('Email').' </td>';
        print '<td class="destinataire" > '.dol_escape_htmltag($item->destinataire).' </td>';
    print '</tr>';

    print '<tr>';
        print '<td >'.$langs->trans('numberdoc');
        print '<td>'.dol_escape_htmltag($item->number).'</td>';

        print '<td >'.$langs->trans('issuedate');
        print '<td>'.$issue.'</td>';
    print '</tr>';

    $type_document->fetch((int) $item->fk_type_document);
    print '<tr>';
        print '<td >'.$langs->trans('fk_type_document').'.';
        print '<td >'.$type_document->getNomUrl(0).'</td>';

        print '<td >'.$langs->trans('expirydate').'.';
        print '<td>'.$expiry.'</td>';
    print '</tr>';

    print '<tr class="hideonsmartphone">';
        print '<td >'.$langs->trans('Photos').'</td>';

        print '<td colspan="3" id="files">';
        print '<div id="wrapper_doc"><ul>';
        // pictures are shown by the card itself (card.php?id=..&type=pictures&viewimage=..)
        $cardurl = './card.php?id='.$recordid;
        foreach ($documents['pictures'] as $minifile) {
            $safename = dol_escape_htmltag($minifile);
            $imageurl = dol_escape_htmltag($cardurl.'&type=pictures&viewimage='.rawurlencode($minifile));
            print '<li>';
                print ' <a href="'.$imageurl.'" class="lightbox_trigger" title="'.$safename.'">' ;
                    print '<img class="photo" title="'.$safename.'" alt="Fichier binaire" src="'.$imageurl.'" border="0" name="image" >';
                print '</a> ';
            print '</li>';
        }
        print '</ul></div></td>';
    print '</tr>';

    print '<tr class="hideonsmartphone">';
        print '<td >'.$langs->trans('files').'</td>';
       
        print '<td colspan="3" id="files">';
        print '<div id="wrapper_doc"><ul>';
        $array_img=[
            'RTF'   => dol_buildpath('/sghr/employeedocs/images/doc.png',2),
            'doc'   => dol_buildpath('/sghr/employeedocs/images/doc.png',2),
            'docx'  => dol_buildpath('/sghr/employeedocs/images/doc.png',2),
            'ppt'   => dol_buildpath('/sghr/employeedocs/images/ppt.png',2),
            'pptx'  => dol_buildpath('/sghr/employeedocs/images/ppt.png',2),
            'xls'   => dol_buildpath('/sghr/employeedocs/images/xls.png',2),
            'xlsx'  => dol_buildpath('/sghr/employeedocs/images/xls.png',2),
            'txt'   => dol_buildpath('/sghr/employeedocs/images/text.png',2),
            'sans'  => dol_buildpath('/sghr/recruitment/images/sans.png',2),	// generic icon (no copy in employeedocs/images)
        ];

        // files are downloaded through the card (card.php?id=..&type=files&download=..)
        $array_img['pdf'] = dol_buildpath('/sghr/employeedocs/images/pdf.png',2);
        foreach ($documents['files'] as $minifile) {
            $safename = dol_escape_htmltag($minifile);
            $fileurl = dol_escape_htmltag($cardurl.'&type=files&download='.rawurlencode($minifile));
            $fileinfo = pathinfo($minifile);
            $ext = isset($fileinfo['extension']) ? strtolower($fileinfo['extension']) : '';
            $src = isset($array_img[$ext]) ? $array_img[$ext] : $array_img['sans'];
            print '<li>';
                print ' <a href="'.$fileurl.'" target="_blank" title="'.$safename.'">' ;
                    print '<img class="photo" alt="Fichier binaire" src="'.dol_escape_htmltag($src).'" border="0" name="image" >';
                    print '<br>'.$safename;
                print '</a> ';
            print '</li>';
        }
        print '</ul></div></td>';
    print '</tr>';

    print '<tr>';
        print '<td >'.$langs->trans('description').'</td>';
        print '<td  colspan="3">  '.nl2br(dol_escape_htmltag($item->description)).'  </td>';
    print '</tr>';

    print '</tbody>';
    print '</table>';
    $date = date('Y-m-d H:i:s');
    // if($item->date_notification){
    //     $d=explode(' ', $item->issuedate);
    //     $date_d = explode('-', $d[0]);
    //     $notification = $date_d[2]."/".$date_d[1]."/".$date_d[0];
    //     print '<br> <br><div >';
    //         // print '<div style="background-color:#efe9e9 !important; padding:8px;"> Document-'.$item->number.' Expirer à '.$expiry.' <br> </div>';
    //         print '<div class="info"> ';
    //         print '<div>Dernière notification par email envoyée à '.$user22->getNomUrl(0).' le '.$notification.'</div>';
    //         print '</div> ';
    //         // print '<div style="padding-left:20px; background-color:white;"> ';
    //         // print '<div>La notification est envoyé à '.$user22->getNomUrl(0).' '.$user22->email.' le  '.$notification.'</div><br>';
    //         // print '</div> ';
    //         print '<br> ';
    //     print '</div>';
    
    // }
    


    // Actions
    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" >';
            print '<br>';
            // "edit" only changes the page, a deletion asks first for a confirmation (POST with the token)
            if ($docs_write) {
                print '<a href="./card.php?id='.$recordid.'&action=edit" class="butAction">'.$langs->trans('Modify').'</a>';
            }
            if ($docs_delete) {
                print '<a href="./card.php?id='.$recordid.'&action=delete&page='.(int) $page.'" class="butActionBTNC butActionDelete">'.$langs->trans('Delete').'</a>';
            }
            print '<a href="./index.php?page='.(int) $page.'" class="butAction">'.$langs->trans('Cancel').'</a>';
        print '</td>';
    print '</tr>';
    print '</table>';

    print '</form>';
    print '<div id="lightbox" style="display:none; "><p>X</p><div id="content"><img src="" /></div></div>';
}

?>

<script>
    $(document).ready(function(){

        $('.lightbox_trigger').click(function(e) {
            e.preventDefault();
            // the picture url is set as a property, never pasted into an HTML string
            $('#lightbox #content').empty().append($('<img />', {src: $(this).attr("href")}));
            $('#lightbox').show();
        });
        $('#lightbox,#lightbox p').click(function() {
            $('#lightbox').hide();
        });
    });
</script>
