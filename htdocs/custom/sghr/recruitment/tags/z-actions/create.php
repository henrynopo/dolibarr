<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');

    if ($action == 'create' && $request_method === 'POST') {


        $label = GETPOST('label', 'alpha');
        $color = recrutement_css_color(GETPOST('color', 'alpha')); // only "#rgb"/"#rrggbb" (it ends in a style attribute)
       

        $insert = array(
            'label'         =>  $label,
            'entity'          =>  (int) $conf->entity,
            'color'          =>  $color,
            'entity'          =>  (int) $conf->entity,
        );
        $avance = $etiquette->create(1,$insert);
        $etiquette->fetch($avance);
        // If no SQL error we redirect to the request card
        if ($avance > 0 ) {
           
            header('Location: ./card.php?id='. (int) $avance.'&action=edit');
            exit;
        } 
        else {
            dol_syslog('recruitment tag create failed: '.implode(',', $etiquette->errors), LOG_ERR);
            header('Location: card.php?action=request&error=SQL_Create&msg='.urlencode($langs->trans('Error')));
            exit;
        }
    }

    if($action == "add"){
        $id_poste = (int) GETPOST('poste', 'int');
        print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" ><input type="hidden" name="token" value="'.newToken().'">';

        print '<input type="hidden" name="action" value="create" />';
        print '<input type="hidden" name="page" value="'.(int) $page.'" />';
        print '<input type="hidden" name="poste" value="'.$id_poste.'" />';
        print '<table class="border nc_table_" width="100%">';
            print '<tbody>';

            print '<tr>';
                print '<td >'.$langs->trans('label_etiquette').'</td>';
                print '<td ><input type="text" class="" id="label"  style="padding:8px 0px 8px 8px; width:100%" name="label"  autocomplete="off"/>';
                print '</td>';
            print '</tr>';

            print '<tr>';
                print '<td >'.$langs->trans('color').'</td>';
                print '<td><input type="color" name="color" value="" ></td>';
            print '</tr>';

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
    }

?>

<script>
    $(function(){
        $('#importer').click(function(){
            $('#fichier').trigger('click');
        });
        $('#type').select2();
        $('#type').change(function(){
            if($('#type').val()=="url"){
                $('#url').show();
                $('#importer').hide();
            }
            else{
                $('#url').hide();
                $('#importer').show();
            }
        });

    });
</script>