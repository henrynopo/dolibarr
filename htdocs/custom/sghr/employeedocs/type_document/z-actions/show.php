<?php
// Fragment of card.php, loaded after its entry gate (the rights and the token are checked there too): a direct call is refused.
if (!defined('DOL_URL_ROOT')) {
	die('Forbidden');
}
if ($action == 'confirm_delete' && $request_method === 'POST' && GETPOST('confirm', 'alpha') == 'yes' ) {

    // card.php already checked the delete right and the CSRF token of this POST; the type of the card was fetched by card.php
    if (!($type_document->rowid > 0)) {
        header('Location: ./index.php?page='.(int) $page);
        exit;
    }

    $error = $type_document->delete();

    if ($error == 1) {
        header('Location: index.php?page='.(int) $page);
        exit;
    }
    else {      
        dol_syslog('sghr employeedocs type_document delete failed id='.(int) $id.': '.join(',', $type_document->errors), LOG_ERR);
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: card.php?id='.(int) $id.'&page='.(int) $page);
        exit;
    }
}


if( ($id && empty($action)) || $action == "delete" ){
    
    // $h = 0;
    // $head = array();
    // $head[$h][0] = dol_buildpath("/type_document/card.php?id=".$id, 1);
    // $head[$h][1] = $langs->trans($modname);
    // $head[$h][2] = 'affichage';
    // $h++;
    // dol_fiche_head($head,'affichage',"",0,"logo@type_document");


    if($action == "delete"){
        // deletion confirmation: a POST form carrying the CSRF token (no ajax, so the answer is not a GET)
        print $form->formconfirm("./card.php?id=".(int) $id."&page=".(int) $page, $langs->trans('Delete'), $langs->trans('msgconfirmdelet'), "confirm_delete", array(array('type' => 'hidden', 'name' => 'id', 'value' => (int) $id), array('type' => 'hidden', 'name' => 'page', 'value' => (int) $page)), 0, 0);
    }

    // if (!$user->rights->type_document->lire) {
    //     accessforbidden();
    // }

    // the type of the card was fetched by card.php (limited to the current entity)
    $item = $type_document;

    print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" >';

    print '<input type="hidden" name="id" value="'.(int) $id.'" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';
    print '<table class="border" width="100%">';
    print '<tbody>';
    print '<tr>';
        print '<td >'.$langs->trans('Name').'.';
        print '<td>'.dol_escape_htmltag($item->name).'</td>';
    print '</tr>';
    print '</tbody>';
    print '</table>';

    // Actions
    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" >';
            print '<br>';
            if ($docs_write) print '<a href="./card.php?id='.(int) $id.'&action=edit&page='.(int) $page.'" class="butAction">'.$langs->trans('Modify').'</a>';
            if ($docs_delete) print '<a href="./card.php?id='.(int) $id.'&action=delete&page='.(int) $page.'" class="butActionBTNC butActionDelete">'.$langs->trans('Delete').'</a>';
            print '<a href="./index.php?page='.(int) $page.'" class="butAction">'.$langs->trans('Cancel').'</a>';
        print '</td>';
    print '</tr>';
    print '</table>';

    print '</form>';
    
}

?>