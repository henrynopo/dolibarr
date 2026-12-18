<?php

// Fragment of card.php: a direct call loads nothing, and the lib of the helper used below is included explicitly
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');

// card.php already checked the right, the POST method and the CSRF token: the method and token are checked again here
if ($action == 'update' && $request_method === 'POST' && verifyToken(GETPOST('token', 'aZ09'))) {

    $page  = GETPOST('page', 'int');

    // $d1 = GETPOST('debut');
    // $f1 = GETPOST('fin');
    $id = (int) GETPOST('id', 'int');

    // Free text of a form field: the request value as a string, or '' when it is not one (an array would break the SQL escaping)
    $sghrRequestText = function ($paramname, $check = 'alphanohtml') {
        $value = GETPOST($paramname, $check);
        return is_string($value) ? trim($value) : '';
    };

    $label = $sghrRequestText('label', 'alphanohtml');
    $email = $sghrRequestText('email', 'alphanohtml');
    $lieu = (int) GETPOST('lieu', 'int');
    $Department = (int) GETPOST('Department', 'int');
    $nb_nouveauemploye = (int) GETPOST('nb_nouveauemploye', 'int');
    $responsable_recrutement = (int) GETPOST('responsable_recrutement', 'int');
    $description = $sghrRequestText('description', 'alphanohtml');
    $responsable_RH = (int) GETPOST('responsable_RH', 'int');
    // Date of the date picker (day/month/year) as SQL date, '' when absent or invalid
    $date = recrutement_sql_date($sghrRequestText('date', 'alphanohtml'));
    // An absent or invalid date is SQL NULL (a DATE column refuses '' when the server runs in strict mode,
    // recrutement_sql_value() writes null as the SQL keyword NULL)
    if ($date === '') $date = null;

    // A record keeps the entity it was created in: the entity is never part of the data of an update
    $data = array(
        'label'         =>  $label,
        'lieu'          =>  $lieu,
        'email'         =>  $email,
        'date'          =>  $date,
        'Department'   =>  $Department,
        'nb_nouveauemploye'        => $nb_nouveauemploye,
        'responsable_recrutement'  =>  $responsable_recrutement,
        'responsable_RH' =>  $responsable_RH,
        'description'    =>  $description,
    );
    // The record must exist in the current entity (fetch() is entity-filtered) before it is updated
    $isvalid = ($id > 0 && $poste->fetch($id) > 0) ? $poste->update($id, $data) : false;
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
$etat = GETPOST('etat', 'aZ09');



if($action == "edit"){

    $poste_id = (int) $id;
    $item = null;
    // The record must exist in the current entity (fetchAll() is entity-filtered) before its form is shown
    if ($poste_id > 0 && $poste->fetchAll('', '', 0, 0, ' and rowid = '.$poste_id) > 0 && !empty($poste->rows[0])) {
        $item = $poste->rows[0];
    }
    if (!isset($item)) {
        $langs->load('errors');
        print $langs->trans('ErrorRecordNotFound');
        exit;
    }

    print '<form method="post" action="card.php" enctype="multipart/form-data" class="posterecrutement recrutmodule"><input type="hidden" name="token" value="'.newToken().'">';

    print '<input type="hidden" name="action" value="update" />';
    print '<input type="hidden" name="id" value="'.$poste_id.'" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';
    print '<div style="display: inline-block;width:100%" >';
    //     if($item->status == "Recrutement en cours"){
    //         print '<a class="butActionBTNC butActionDelete" style="background: #eae4e1; float: right;" data-id="'.$item->rowid.'" id="arret" >'.$langs->trans('arrete').'</a>';
    //     }
    //     else
    //         print '<a class="butAction" style="background-color:#00A09D !important;color:white !important; float: right; " data-id="'.$item->rowid.'" id="lancer" >'.$langs->trans('lancer').'</a>';
    // print '</div>';
    // print '<div class="clear"></div>';
    print '<div class="fichecenter">';
    print '<div class="fichehalfleft">';
        print '<div class="titesformsrecru" style=""><b>'.$langs->trans('recrutement').'</b></div>';
        print '<table class="border nc_table_ ncrecrutementtab" width="100%">';
            // print '<thead>';
            //     print '<tr class="liste_titre">';
            //     print '<th colspan="2">'.$langs->trans('recrutement').'</th>';
            //     print '</tr>';
            // print '</thead>';
            print '<tbody>';
            print '<tr>';
                print '<td class="fieldrequired firsttd200px" >'.$langs->trans('PosteOccupe').'</td>';
                print '<td ><input type="text" class="" id="label" value="'.dol_escape_htmltag($item->label).'"  style="padding:8px 0px 8px 8px; width:97%" name="label" required autocomplete="off"/>';
                print '</td>';
            print '</tr>';

            print '<tr>';
                print '<td >'.$langs->trans('Department').'</td>';
                print '<td>'.$poste->select_departement((int) $item->Department,'Department').'</td>';
            print '</tr>';

            print '<tr>';
                print '<td>'.$langs->trans('lieu').'</td>';
                print '<td>'.$form->select_company((int) $item->lieu,'lieu','','SelectThirdParty').'</td>';
            print '</tr>';

            print '<tr>';
                print '<td >'.$langs->trans('email').'</td>';
                print '<td ><input type="text" class="" value="'.dol_escape_htmltag($item->email).'" style="width:97%; padding:8px 0px 8px 8px;" name="email" required="required" autocomplete="off"/>';
                print '</td>';
            print '</tr>';

            print '<tr>';
                print '<td >'.$langs->trans('responsable_recrutement').'</td>';
                print '<td >'.$poste->select_user((int) $item->responsable_recrutement,'responsable_recrutement',1,"rowid","login").'</td>';
            print '</tr>';

            print '<tr>';
                print '<td >'.$langs->trans('nb_nouveauemploye').'</td>';
                print '<td ><input type="number" id="nb_nouveauemploye" name="nb_nouveauemploye" value="'.(int) $item->nb_nouveauemploye.'" min="0"  autocomplete="off"/>';
                print '</td>';
            print '</tr>';

            // print '<tr>';
            //     print '<td >'.$langs->trans('description_p').'</td>';
            //     print '<td >';
            //         print '<textarea name="description" style="width:97%;">'.$item->description.'</textarea>';
            //     print '</td>';
            // print '</tr>';

            print '</tbody>';
        print '</table>';
    print '</div>';
    print '<div class="fichehalfright">';
    print '<div class="ficheaddleft">';
        print '<div class="titesformsrecru" style=""><b>'.$langs->trans('offre').'</b></div>';
        print '<table  class="border nc_table_" width="100%" >';
            // print '<thead>';
            //     print '<tr class="liste_titre">';
            //     print '<th colspan="2">'.$langs->trans('offre').'</th>';
            //     print '</tr>';
            // print '</thead>';
            print '<tbody>';
                print '<tr>';
                    print '<td class=" firsttd200px" >'.$langs->trans('responsable_RH').'</td>';
                    print '<td >'.$poste->select_user((int) $item->responsable_RH,'responsable_RH',1,"rowid","login").'</td>';
                print '</tr>';
                $date=date('d/m/Y');
                // Stored SQL date shown in the day/month/year format of the date picker
                if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $item->date, $dateParts)) {
                    $date = $dateParts[3].'/'.$dateParts[2].'/'.$dateParts[1];
                }
                print '<tr>';
                        print '<td >'.$langs->trans('date_pr_empbouche').'</td>';
                    print '<td ><input type="text" name="date" value="'.dol_escape_htmltag($date).'" class="datepickerncon" id="date" ></td>';
                print '</tr>';
            print '</tbody>';
        print '</table>';
        print '<div class="clear"></div>';
        print '<div class="divrectrubuttonaction">';
            // Status changes are POSTed by the enclosing form (token + id are already hidden fields of it), never by a GET link.
            if($item->status == "Recrutementencours"){
                print '<button type="submit" class="butActionBTNC butActionDelete" style="background: #eae4e1;color:#633 !important;font-weight:bold;" name="etat" value="arreter" id="arret2">'.$langs->trans('arrete').'</button>';
                print '<button type="submit" class="butActionBTNC butActionDelete" style="background: #eae4e1;color:#633 !important;font-weight:bold;" name="etat" value="finaliser" id="finaliser2">'.$langs->trans('finaliserrecru').'</button>';
            }
            else
                print '<button type="submit" class="butAction" style="background-color:#00A09D !important;color:white !important;" name="etat" value="lancer" id="lancer2">'.$langs->trans('lancer').'</button>';
        print '</div>';

       
    print '</div>';
    print '</div>';

    print '<div class="clear"></div>';
        
    print '<br>';

    print '<table class="border" width="100%">';
    print '<tr>';
        print '<td class="firsttd200px" >'.$langs->trans('description_p').'</td>';
        print '<td >';
            print '<textarea name="description" style="width:97%;">'.dol_escape_htmltag($item->description, 0, 1).'</textarea>';
        print '</td>';
    print '</tr>';
    print '</table>';

    print '</div>';

    // Actions

    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" >';
            print '<br>';
            print '<a class="butAction" id="validatesumitbutton">'.$langs->trans('Validate').'</a>';
            print '<a href="./card.php?id='.(int) $id.'" class="butAction">'.$langs->trans('Cancel').'</a>';
            print '<input type="submit" value="'.$langs->trans('Validate').'" style="display: none;" name="bouton" class="butAction" />';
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
        $("#date").datepicker({
            dateFormat: "dd/mm/yy"
        });
        $('#arret').click(function(){
            $id=$('#arret').data('id');
            console.log($id);
            $.ajax({
                data:{token:'<?php echo currentToken(); ?>','poste':$id,},
                url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=arreter',2); ?>",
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

        $('#finaliser').click(function(){
            $id=$('#finaliser').data('id');
            console.log($id);
            $.ajax({
                data:{token:'<?php echo currentToken(); ?>','poste':$id,},
                url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=finaliser',2); ?>",
                type:'POST',
                success:function($data){
                    if($data == 'Ok'){
                        $('#finaliser').css('display','none');
                        // $('#lancer').css('display','block');
                    }
                        location.reload();
                }
            });
        });


        $('#lancer').click(function(){
            $id=$('#lancer').data('id');
            $.ajax({
                data:{token:'<?php echo currentToken(); ?>','poste':$id,},
                url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=lancer',2); ?>",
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