<?php

// Fragment of card.php: a direct call loads nothing, and the lib of the helper used below is included explicitly
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');

// Deletion only for a POST carrying the CSRF token (card.php already checked the right, the method and the token)
if ($action == 'confirm_delete' && GETPOST('confirm', 'aZ09') == 'yes' ) {

    if (!$id || $id <= 0) {
        header('Location: ./card.php?action=request&error=dalete_failed&id='.(int) $id);
        exit;
    }

    $page  = GETPOST('page', 'int');

    // Only a job position of the current entity can be deleted: fetch() and delete() are entity-filtered
    $error = ($request_method === 'POST' && verifyToken(GETPOST('token', 'aZ09')) && $poste->fetch((int) $id) > 0) ? $poste->delete() : -1;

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
        // Last parameter 0 (no ajax dialog): the confirmation of Form::formconfirm() is then a POST form carrying the
        // token, as the delete handler of this page only accepts a POST with a valid token (the ajax dialog confirms by GET).
        print $form->formconfirm("card.php?id=".(int) $id."&page=".(int) $page, $langs->trans('Confirmation') , $langs->trans('msgconfirmdelet'), "confirm_delete", '', 0, 0);
    }

    // if (!$user->rights->avancementtravaux->lire) {
    //     accessforbidden();
    // }
    // $avancementtravaux->fetchAll('','',0,0,' and rowid = '.$id);

    // $extrafields = new ExtraFields($db);
    // $extralabels=$extrafields->fetch_name_optionals_label($item->table_element);
    print '<form method="post" action="card.php" class="posterecrutement recrutmodule"><input type="hidden" name="token" value="'.newToken().'">';

    print '<input type="hidden" name="confirm" itemue="no" id="confirm" />';
    print '<input type="hidden" name="id" value="'.(int) $id.'" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';

    $poste_id = (int) $id;
    $item = null;
    // The record must exist in the current entity (fetchAll() is entity-filtered) before its card is shown
    if ($poste_id > 0 && $poste->fetchAll('', '', 0, 0, ' and rowid = '.$poste_id) > 0 && !empty($poste->rows[0])) {
        $item = $poste->rows[0];
    }
    if (!isset($item)) {
        $langs->load('errors');
        print $langs->trans('ErrorRecordNotFound');
        exit;
    }

    // Users (responsible recruiter, HR responsible) are shown only when they belong to the entities of the current user
    $userEntities = array_map('intval', explode(',', getEntity('user')));
    $isUserInScope = function ($userId) use ($db, $userEntities) {
        $tmpuser = new User($db);
        return ((int) $userId > 0 && $tmpuser->fetch((int) $userId) > 0 && in_array((int) $tmpuser->entity, $userEntities, true)) ? $tmpuser : null;
    };

    // print '<div style="display: inline-block;width:100%" >';
    //     if($item->status == "Recrutementencours"){
    //         print '<a class="butActionBTNC butActionDelete" style=" float: right;" data-id="'.$item->rowid.'" id="arret" >'.$langs->trans('arrete').'</a>';
    //     }
    //     else
    //         print '<a class="butAction" style="background-color:#00A09D !important;color:white !important; float: right; " data-id="'.$item->rowid.'" id="lancer" >'.$langs->trans('lancer').'</a>';
    // print '</div>';
    // print '<div class="clear"></div>';
    print '<div class="fichecenter">';
    print '<div class="fichehalfleft">';
        print '<div class="titesformsrecru" style=""><b>'.$langs->trans('recrutement').'</b></div>';
        print '<table class="noborder" width="100%">';
            // print '<thead>';
            //     print '<tr class="liste_titre">';
            //     print '<th colspan="2">'.$langs->trans('recrutement').'</th>';
            //     print '</tr>';
            // print '</thead>';
            print '<tbody>';
            // The department is shown only when it exists in the current entity (fetch() is entity-filtered): nothing otherwise
            $departmentLoaded = ((int) $item->Department > 0 && $Department->fetch((int) $item->Department) > 0);
            print '<tr>';
                print '<td class="firsttd200px">'.$langs->trans('PosteOccupe').'</td>';
                print '<td >'.dol_escape_htmltag($item->label).'</td>';
            print '</tr>';

            print '<tr>';
                print '<td >'.$langs->trans('Department').'</td>';
                print '<td>'.dol_escape_htmltag($departmentLoaded ? $Department->label : '').'</td>';
            print '</tr>';

            print '<tr>';
                print '<td>'.$langs->trans('lieu').'</td>';
                // The third party is shown only when it exists in the entities of the user (fetch() is entity-filtered)
                $societeLoaded = ((int) $item->lieu > 0 && $societe->fetch((int) $item->lieu) > 0);
                // print '<td>'.$form->select_company($item->lieu,'lieu','','SelectThirdParty').'</td>';
                print '<td>'.($societeLoaded ? $societe->getNomUrl(1) : '').'</td>';
            print '</tr>';

            print '<tr>';
                print '<td >'.$langs->trans('email').'</td>';
                print '<td >'.dol_escape_htmltag($item->email).'</td>';
            print '</tr>';

            print '<tr>';
                print '<td >'.$langs->trans('responsable_recrutement').'</td>';
                $responsable_recrutement = $isUserInScope($item->responsable_recrutement);
                // print '<td >'.$responsable_recrutement->firstname.' '.$responsable_recrutement->lastname.'</td>';
                print '<td >'.($responsable_recrutement ? $responsable_recrutement->getNomUrl(1) : '').'</td>';
            print '</tr>';

            print '<tr>';
                print '<td >'.$langs->trans('nb_nouveauemploye').'</td>';
                print '<td >'.(int) $item->nb_nouveauemploye.'</td>';
            print '</tr>';

            // print '<tr>';
            //     print '<td >'.$langs->trans('description_p').'</td>';
            //     print '<td >'.$item->description.'</td>';
            // print '</tr>';

        print '</tbody>';
        print '</table>';
    print '</div>';

    print '<div class="fichehalfright">';
    print '<div class="ficheaddleft">';
        print '<div class="titesformsrecru" style=""><b>'.$langs->trans('offre').'</b></div>';
            print '<table  class="noborder nc_table_" width="100%" >';
                // print '<thead>';
                //     print '<tr class="liste_titre">';
                //     print '<th colspan="2">'.$langs->trans('offre').'</th>';
                //     print '</tr>';
                // print '</thead>';
                print '<tbody>';
                    print '<tr>';
                        print '<td class=" firsttd200px" >'.$langs->trans('responsable_RH').'</td>';
                        $responsable_RH = $isUserInScope($item->responsable_RH);
                        // print '<td >'.$responsable_RH->firstname.' '.$responsable_recrutement->lastname.'</td>';
                        print '<td >'.($responsable_RH ? $responsable_RH->getNomUrl(1) : '').'</td>';
                    print '</tr>';
                    print '<tr>';
                        $date = '';
                        // Stored SQL date shown in the day/month/year format of the date picker
                        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $item->date, $dateParts)) {
                            $date = $dateParts[3].'/'.$dateParts[2].'/'.$dateParts[1];
                        }
                        print '<td >'.$langs->trans('date_pr_empbouche').'</td>';
                        print '<td >'.dol_escape_htmltag($date).'</td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td >'.$langs->trans('Status').'</td>';
                        print '<td>';
                        $cl = '';
                        $arr_count = array(0, 0, 0);
                        if($item->status == 'Recrutementencours'){
                            $cl='en-cours';
                            $arr_count[0]++;
                        }
                        else if($item->status=='Recrutementfinalise'){
                            $cl='finalis';
                            $arr_count[1]++;
                        }
                        else if($item->status=='Recrutementarrete'){
                            $cl='arret';
                            $arr_count[2]++;
                        }
                            print'<span class="color_etat '.$cl.'" ><b>';
                            print '</span>&nbsp;&nbsp;';
                            print '<b>'.dol_escape_htmltag($langs->trans($item->status)).'</b>';
                        print '</td>';
                    print '</tr>';
                print '</tbody>';
            print '</table>';
            print '<div class="clear"></div>';
            print '<div class="divrectrubuttonaction">';
                // Status changes are POSTed by the enclosing form (token + id are already hidden fields of it), never by a GET link.
                if($item->status == "Recrutementencours"){
                    print '<button type="submit" class="butActionBTNC butActionDelete" style="background: #eae4e1;color:#633 !important;font-weight:bold;" name="etat" value="arreter" id="arret2">'.$langs->trans('arrete').'</button>';
                    print '<button type="submit" class="butActionBTNC butActionDelete" style="background: #eae4e1;color:#633 !important;font-weight:bold;" name="etat" value="finaliser" id="finaliser">'.$langs->trans('finaliserrecru').'</button>';

                }
                else
                    print '<button type="submit" class="butAction" style="background-color:#00A09D !important;color:white !important;" name="etat" value="lancer" id="lancer2">'.$langs->trans('lancer').'</button>';
            print '</div>';
            
    print '</div>';
    print '</div>';

    print '<div class="clear"></div>';
        
    print '<br>';

    print '<table class="noborder" width="100%">';
    print '<tr>';
        print '<td class="firsttd200px" >'.$langs->trans('description_p').'</td>';
        print '<td >'.nl2br(dol_escape_htmltag($item->description)).'</td>';
    print '</tr>';
    print '</table>';

    print '</div>';
    // Actions
    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" >';
            print '<br>';
            print '<a href="./card.php?id='.(int) $id.'&action=edit" class="butAction">'.$langs->trans('Modify').'</a>';
            // The delete link carries the token as the core cards do: with MAIN_SECURITY_CSRF_WITH_TOKEN >= 2 the loader itself
            // refuses a GET "action=delete" without a valid token.
            print '<a href="./card.php?id='.(int) $id.'&action=delete&token='.newToken().'" class="butActionBTNC butActionDelete">'.$langs->trans('Delete').'</a>';
            print '<a href="./index.php?page='.(int) $page.'" class="butAction">'.$langs->trans('Cancel').'</a>';
            print '<a style="float:right;"  href="./card.php?id='.(int) $id.'&action=pdf" target="_blank" class="butAction">'.$langs->trans('Export_pdf').'</a>';
            
        print '</td>';
    print '</tr>';
    print '</table>';

    print '</form>';
    
    print '<div id="lightbox" style="display:none;"><p>X</p><div id="content"><img src="" /></div></div>';
    
}

?>

<script>
    $(function(){
        $('#arret').click(function(){
            $id=$('#arret').data('id');
            console.log($id);
            $.ajax({
                data:{token:'<?php echo currentToken(); ?>','poste':$id,},
                url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=arreter',2) ?>",
                type:'POST',
                success:function($data){
                    if($data == 'Ok'){
                        $('#arret').css('display','none');
                        $('#lancer').css('display','block');
                    }
                        location.reload();
                }
            });
        });

        // $('#finaliser').click(function(){
        //     $id=$('#finaliser').data('id');
        //     console.log($id);
        //     $.ajax({
        //         data:{'poste':$id,},
        //         url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=finaliser',2) ?>",
        //         type:'POST',
        //         success:function($data){
        //             if($data == 'Ok'){
        //                 $('#finaliser').css('display','none');
        //                 // $('#lancer').css('display','block');
        //             }
        //                 // location.reload();
        //         }
        //     });
        // });


        $('#lancer').click(function(){
            $id=$('#lancer').data('id');
            $.ajax({
                data:{token:'<?php echo currentToken(); ?>','poste':$id,},
                url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=lancer',2) ?>",
                type:'POST',
                success:function($data){
                    if($data == 'Ok'){
                        $('#lancer').css('display','none');
                        $('#arret').css('display','block');
                    }
                        location.reload();
                }
            });
        });
        
    });
</script>