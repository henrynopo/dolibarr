<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');

    if ($action == 'create' && $request_method === 'POST') {


        $source = GETPOST('source', 'alpha');
        $backtopage = sghr_local_url(GETPOST('backtopage', 'alpha'), ''); // redirect target kept on this site

        $insert = array(
            'source'         =>  $source,
            'entity'         =>  (int) $conf->entity,
        );
        $avance = $origine->create(1,$insert);
        $origine->fetch($avance);
        // If no SQL error we redirect to the request card
        if ($avance > 0 ) {
           if($backtopage){
            header('Location: '. $backtopage.(strpos($backtopage, '?') === false ? '?' : '&').'id_origine='.(int) $avance);
            }else
                header('Location: ./card.php?id='. (int) $avance.'&action=');
            // header('Location: ./card.php?id='. $avance.'&action=edit');
            exit;
        } 
        else {
            dol_syslog('recruitment source create failed: '.implode(',', $origine->errors), LOG_ERR);
            header('Location: card.php?action=request&error=SQL_Create&msg='.urlencode($langs->trans('Error')));
            exit;
        }
    }

    if($action == "add"){
        $backtopage = sghr_local_url(GETPOST('backtopage', 'alpha'), ''); // redirect target kept on this site
        // die($backtopage);
        $id_poste = (int) GETPOST('poste', 'int');
        print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" ><input type="hidden" name="token" value="'.newToken().'">';

        print '<input type="hidden" name="action" value="create" />';
        print '<input type="hidden" name="page" value="'.(int) $page.'" />';
        print '<input type="hidden" name="poste" value="'.$id_poste.'" />';
        print '<input type="hidden" name="backtopage" value="'.dol_escape_htmltag($backtopage).'" />';
        print '<table class="border nc_table_" width="100%">';
            print '<tbody>';

                print '<tr>';
                    print '<td class="fieldrequired firsttd200px" >'.$langs->trans('source').'</td>';
                    print '<td ><input type="text" class="" required id="source"  style="padding:8px 0px 8px 8px; width:100%" name="source"  autocomplete="off"/>';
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
                print '<a href="./index.php?page='.(int) $page.'" class="butAction" onClick="javascript:history.go(-1)" >'.$langs->trans('Cancel').'</a>';
            print '</tr>';
            print '</table>';

        print '</form>';
    }

?>

