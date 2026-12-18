<?php
// Fragment of card.php, loaded after its entry gate (the rights and the token are checked there too): a direct call is refused.
if (!defined('DOL_URL_ROOT')) {
	die('Forbidden');
}
if ($action == 'update' && $request_method === 'POST') {

    // card.php already checked the write right and the CSRF token of this POST; the row stays in its entity
    $value = trim(GETPOST('name', 'alpha'));
    if ($value === '') {
        setEventMessages($langs->trans('ErrorFieldFormat', $langs->transnoentities('Name')), null, 'errors');
        header('Location: ./card.php?id='.(int) $id.'&action=edit&page='.(int) $page);
        exit;
    }
    $data =  array(
        'name'   =>  $value,
    );

    $isvalid = $type_document->update($id, $data);

    if ($isvalid > 0) {
        header('Location: ./card.php?id='.(int) $id.'&page='.(int) $page);
        exit;
    } else {
        dol_syslog('sghr employeedocs type_document update failed id='.(int) $id.': '.join(',', $type_document->errors), LOG_ERR);
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: ./card.php?id='.(int) $id.'&action=edit&page='.(int) $page);
        exit;
    }
}

if($action == "edit"){

    // $h = 0;
    // $head = array();
    // $head[$h][0] = dol_buildpath("/type_document/card.php?id=".$id."&action=edit", 1);
    // $head[$h][1] = $langs->trans($modname);
    // $head[$h][2] = 'affichage';
    // $h++;
    // dol_fiche_head($head,'affichage',"",0,"logo@type_document");


    // the type of the card was fetched by card.php (limited to the current entity)
    if (!($type_document->rowid > 0)) {
        header('Location: ./index.php?page='.(int) $page);
        exit;
    }
    $item = $type_document;

    print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" >';

    print '<input type="hidden" name="token" value="'.newToken().'" />';
    print '<input type="hidden" name="action" value="update" />';
    print '<input type="hidden" name="id" value="'.(int) $id.'" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';


    print '<table class="border" width="100%">';
    print '<tbody>';
    print '<tr>';
        print '<td >'.$langs->trans('Name').'</td>';
        print '<td ><input type="text" class="minwidth300" id="name" name="name" value="'.dol_escape_htmltag($item->name).'" required="required" autocomplete="off"/>';
    print '</td>';
    print '</tr>';
    print '</tbody>';
    print '</table>';

    // Actions
    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" >';
        print '<br>';
        print '<input type="submit" value="'.$langs->trans('Validate').'" name="bouton" class="butAction" />';
        print '<a href="./card.php?id='.(int) $id.'&page='.(int) $page.'" class="butAction">'.$langs->trans('Cancel').'</a>';
        print '</td>';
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
?>