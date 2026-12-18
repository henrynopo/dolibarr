<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');

if ($action == 'update' && $request_method === 'POST') {

    $page  = (int) GETPOST('page', 'int');

    // $d1 = GETPOST('debut');
    // $f1 = GETPOST('fin');
    $id = (int) GETPOST('id', 'int');
  
    $label = GETPOST('label', 'alpha');	// free-text field (text input), not an id: must not be cast to int
    $entity = (int) $conf->entity; // never taken from the request (multicompany isolation)
   

    $data = array(
        'label'         =>  $label, // llx_Tag (class Tag) has no "etape" column: the label edited in the form is stored in "label"
    );

    $isvalid = $etiquette->update($id, $data);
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

    print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" ><input type="hidden" name="token" value="'.newToken().'">';

    $etiquette->fetch($id);
    $item = $etiquette;
    print '<input type="hidden" name="action" value="update" />';
    print '<input type="hidden" name="id" value="'.(int) $id.'" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';
    print '<input type="hidden" name="entity" value="'.(int) $item->entity.'" />';
    print '<table class="border nc_table_" width="100%">';
        print '<tbody>';
            print '<tr>';
                print '<td >'.$langs->trans('etape').'</td>';
                print '<td ><input type="text" class="" id="label" value="'.dol_escape_htmltag($item->label).'" style="padding:8px 0px 8px 8px; width:100%" name="label"  autocomplete="off"/>';
                print '</td>';
            print '</tr>';

        print '</tbody>';
    print '</table>';


    // Actions

    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" >';
            print '<br>';
            print '<input type="submit" value="'.$langs->trans('Validate').'" style="" name="bouton" class="butAction" />';
            print '<a href="./index.php?page='.(int) $page.'" class="butAction">'.$langs->trans('Cancel').'</a>';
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