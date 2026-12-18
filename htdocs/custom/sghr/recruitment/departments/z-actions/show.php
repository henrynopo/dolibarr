<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');

if ($action == 'confirm_delete' && GETPOST('confirm', 'aZ09') == 'yes' ) {
    
    if (!$id || $id <= 0) {
        header('Location: ./card.php?action=request&error=dalete_failed&id='.(int) $id);
        exit;
    }

    $page  = (int) GETPOST('page', 'int');

    $Department->fetch($id);

    $error = $Department->delete();

    if ($error == 1) {
        header('Location: index.php?delete='.(int) $id.'&page='.(int) $page);
        exit;
    }
    else {      
        header('Location: card.php?delete=1&page='.(int) $page);
        exit;
    }
}


if( ($id && empty($action)) || $action == "delete" ){
    
    // $h = 0;
    // $head = array();
    // $head[$h][0] = dol_buildpath("/avancementtravaux/card.php?id=".$id, 1);
    // $head[$h][1] = $langs->trans($modname);
    // $head[$h][2] = 'affichage';
    // $h++;
    // dol_fiche_head($head,'affichage',"",0,"logo@avancementtravaux");


    if($action == "delete"){
        // No ajax confirm: the ajax dialog sends the confirmation as GET while the handler requires a POST with the token
        print $form->formconfirm("card.php?id=".(int) $id."&page=".(int) $page, dol_escape_htmltag($langs->trans('Confirmation')), dol_escape_htmltag($langs->trans('msgconfirmdelet')), "confirm_delete", '', 0, 0);
    }

    // if (!$user->rights->avancementtravaux->lire) {
    //     accessforbidden();
    // }
    // $avancementtravaux->fetchAll('','',0,0,' and rowid = '.$id);
    $Department->fetch($id);
    $item = $Department;
    $user_rows = recrutement_fetch_users(array((int) $item->gestionnaire)); // one entity-filtered query
    $user_ = isset($user_rows[(int) $item->gestionnaire]) ? $user_rows[(int) $item->gestionnaire] : new User($db);
    // (manager loaded above: User::fetch() is not entity restricted)
    // $extrafields = new ExtraFields($db);
    // $extralabels=$extrafields->fetch_name_optionals_label($item->table_element);
    print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" class="card_recdepart"><input type="hidden" name="token" value="'.newToken().'">';

    print '<input type="hidden" name="confirm" itemue="no" id="confirm" />';
    print '<input type="hidden" name="id" value="'.(int) $id.'" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';
    print '<table class="border" width="100%">';

        print '<tbody>';
            print '<tr>';
                print '<td style="width:20% !important">'.$langs->trans('label_departement').'</td>';
                print '<td style="width:80% !important">'.dol_escape_htmltag($item->label).'</td>';
            print '</tr>';
            print '<tr>';
                print '<td >'.$langs->trans('gestionnaire').'</td>';
                print '<td>'.$user_->getNomUrl(1).'</td>';
            print '</tr>';
      
        print '</tbody>';
    print '</table>';

   
    // Actions
    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" >';
            print '<br>';
            print '<a href="./card.php?id='.(int) $id.'&action=edit" class="butAction">'.$langs->trans('Modify').'</a>';
            print '<a href="./card.php?id='.(int) $id.'&action=delete" class="butActionBTNC butActionDelete">'.$langs->trans('Delete').'</a>';
            print '<a href="./index.php?page='.(int) $page.'" class="butAction">'.$langs->trans('Cancel').'</a>';
        print '</td>';
    print '</tr>';
    print '</table>';

    print '</form>';
    
    print '<div id="lightbox" style="display:none;"><p>X</p><div id="content"><img src="" /></div></div>';
    
}

?>

<script>
    $(document).ready(function(){

         $('.delete_copie').click(function(e) {
            e.preventDefault();
            var filename = $(this).data("file");
            var file_deleted = $('#copie_deleted').val();
            if( file_deleted == '' )
                $('#copie_deleted').val(filename);            
            else
                $('#copie_deleted').val(file_deleted+','+filename);
            $(this).parent('li').remove();
        });

        $('.lightbox_trigger').click(function(e) {
            e.preventDefault();
            var image_href = $(this).attr("href");
            $('#lightbox #content').html('<img src="' + image_href + '" />');
            $('#lightbox').show();
        });

        $('#lightbox,#lightbox p').click(function() {
            $('#lightbox').hide();
        });
    });
</script>