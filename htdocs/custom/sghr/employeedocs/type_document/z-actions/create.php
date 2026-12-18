<?php
// Fragment of card.php, loaded after its entry gate (the rights and the token are checked there too): a direct call is refused.
if (!defined('DOL_URL_ROOT')) {
	die('Forbidden');
}
if ($action == 'create' && $request_method === 'POST') {

    // card.php already checked the write right and the CSRF token of this POST
    $value = trim(GETPOST('name', 'alpha'));
    if ($value === '') {
        setEventMessages($langs->trans('ErrorFieldFormat', $langs->transnoentities('Name')), null, 'errors');
        header('Location: ./card.php?action=add&page='.(int) $page);
        exit;
    }

    $insert = array(
        'name'  =>  $value,
        'entity'  =>  $conf->entity,
    );
    $avance = $type_document->create(1,$insert);

    //If no SQL error we redirect to the request card
    if ($avance > 0) {
        header('Location: ./card.php?id='.((int) $avance).'&page='.(int) $page);
        exit;
    } else {
        // Otherwise we display the request form with the SQL error message
        dol_syslog('sghr employeedocs type_document create failed: '.join(',', $type_document->errors), LOG_ERR);
        setEventMessages($langs->trans('Error'), null, 'errors');
        header('Location: ./card.php?action=add&page='.(int) $page);
        exit;
    }
}

if($action == "add"){

    // $h = 0;
    // $head = array();
    // $head[$h][0] = dol_buildpath("/type_document/card.php?action=add", 1);
    // $head[$h][1] = $langs->trans($modname);
    // $head[$h][2] = 'affichage';
    // $h++;
    // dol_fiche_head($head,'affichage',"",0,"logo@type_document");


    print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" >';

    print '<input type="hidden" name="token" value="'.newToken().'" />';
    print '<input type="hidden" name="action" value="create" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';
    print '<table class="border" width="100%">';
    print '<tbody>';
    print '<tr>';
        print '<td >'.$langs->trans('Name').'</td>';
        print '<td ><input type="text" class="minwidth300" id="name" name="name" value="" required="required" autocomplete="off"/>';
    print '</td>';
    print '</tr>';

    // print '<tr>';
    //     print '<td >'.$langs->trans('Début').'</td>';
    //     print '<td ><input type="text" class="datepicker" id="debut" name="debut" value="'.date('d/m/Y').'" required="required" autocomplete="off"/>';
    // print '</td>';
    // print '</tr>';
    // print '<tr>';
    //     print '<td >'.$langs->trans('Fin').'</td>';
    //     print '<td ><input type="text" class="datepicker" id="fin" name="fin" value="'.date('d/m/Y', strtotime(date('Y-m-d'). ' + 1 days')).'" required="required" autocomplete="off"/>';
    // print '</td>';
    // print '</tr>';

    print '</tbody>';
    print '</table>';

    // Actions
    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" >';
        print '<br>';
        print '<input type="submit" value="'.$langs->trans('Validate').'" name="bouton" class="butAction" />';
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