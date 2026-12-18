<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');

if ($action == 'update' && $request_method === 'POST') {

    $page  = (int) GETPOST('page', 'int');

    // $d1 = GETPOST('debut');
    // $f1 = GETPOST('fin');
    $id = (int) GETPOST('id', 'int');
  
    $label = GETPOST('label', 'alpha');
    $gestionnaire = (int) GETPOST('gestionnaire', 'int');
    $entity = (int) $conf->entity; // never taken from the request (multicompany isolation)
   

    $data = array(
        'label'         =>  $label,
        'gestionnaire'  =>  $gestionnaire,
        'entity'  =>  $entity,
    );

    $isvalid = $Department->update($id, $data);
    // $composantes_new = (GETPOST('composantes_new'));
    // $composantes = (GETPOST('composantes'));
    // $composants_deleted = explode(',', GETPOST('composants_deleted'));
   
    if ($isvalid > 0) {
        header('Location: ./card.php?id='.$id);
        exit;
    } 
    else {
        header('Location: ./card.php?id='. $id .'&update=0');
        exit;
    }
}


if($action == "edit"){

    print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" entity="multipart/form-data" class="card_recdepart"><input type="hidden" name="token" value="'.newToken().'">';

    $Department->fetch($id);
    $item = $Department;
    print '<input type="hidden" name="action" value="update" />';
    print '<input type="hidden" name="id" value="'.(int) $id.'" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';
    print '<input type="hidden" name="entity" value="'.(int) $item->entity.'" />';
    print '<table class="border nc_table_" width="100%">';
        print '<tbody>';
            print '<tr>';
                print '<td >'.$langs->trans('label_departement').'</td>';
                print '<td ><input type="text" class="" id="label" value="'.dol_escape_htmltag($item->label).'" style="padding:8px 0px 8px 8px; width:100%" name="label"  autocomplete="off"/>';
                print '</td>';
            print '</tr>';

            print '<tr>';
                print '<td >'.$langs->trans('gestionnaire').'</td>';
                print '<td>'.$poste->select_user((int) $item->gestionnaire,'gestionnaire',1,"rowid","login").'</td>';
            print '</tr>';

        print '</tbody>';
    print '</table>';


    // Actions

    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" >';
            print '<br>';
            print '<input type="submit" value="'.$langs->trans('Validate').'" style="" name="bouton" class="butAction" />';
            print '<a href="./card.php?id='.(int) $id.'" class="butAction">'.$langs->trans('Cancel').'</a>';
        print '</td>';
    print '</tr>';
    print '</table>';

    print '</form>';
    print '<div id="lightbox" style="display:none;"><p>X</p><div id="content"><img src="" /></div></div>';

    ?>
    <?php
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