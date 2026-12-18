<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');

if ($action == 'create' && $request_method === 'POST') {

    global $conf;

    $fk_user = (int) GETPOST('fk_user', 'int');
    $date = cvDateDmyToSql(GETPOST('datehire', 'alphanohtml'));
    $module = cvAllowedTemplate(GETPOST('cv', 'aZ09'));	// stored template name, later used to build an include path (cv_1|cv_2|cv_3)
    $poste = GETPOST('poste', 'alphanohtml');	// no addslashes(): Cv::create() escapes the values for the database
    $objectifs = GETPOST('objectifs', 'alphanohtml');
    $ref='';
    if(!empty(GETPOST('ref'))){
        $ref = GETPOST('ref', 'alphanohtml');
    }
    //date
    // The date must be a valid dd/mm/YYYY value and the template one of cv_1|cv_2|cv_3, otherwise nothing is saved.
	if ($date === '' || $module === false) {
		setEventMessages($langs->trans('ErrorFieldFormat'), null, 'errors');
		header('Location: ./card.php?action=add&page='.(int) $page);
		exit;
	}
    // $date is already YYYY-MM-DD (cvDateDmyToSql()).
    $insert = array(
        'ref'  =>  $ref,
        'datehire'  =>  $date,
        'poste'  =>  $poste,
        'module'  =>  $module,
        'entity'  =>  (int) $conf->entity,
        'objectifs'  =>  $objectifs,
    );


    $MenuMembers=$conf->global->ECV_GENERATE_CV_FOR_ADHERENTS;
    if(isset($MenuMembers) && $MenuMembers > 0){
        if(GETPOST('useroradherent', 'aZ09') == 'ADHERENT'){
            $insert['useroradherent'] = 'ADHERENT';
            $fk_user = (int) GETPOST('fk_adherent', 'int');
        }
        else
            $insert['useroradherent'] = 'USER';
    }

    $insert['fk_user'] = $fk_user;

    // The target must sit in the current entity space (a request-supplied id could otherwise point
    // to a user or member of another company: cross-entity attach + name leak on the card).
    // Fails closed: a missing or empty id is refused too. Only checked in USER mode: in ADHERENT mode
    // $fk_user is an llx_adherent id, and select_adherent() already lists members of the current
    // entity only (entity = $conf->entity), so a forged id outside the entity cannot be picked.
    if (!isset($insert['useroradherent']) || $insert['useroradherent'] !== 'ADHERENT') {
        if ($fk_user <= 0 || !sghr_user_is_in_entity_scope($db, $fk_user)) {
            setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
            header('Location: ./card.php?action=add&page='.(int) $page);
            exit;
        }
    }

    $avance = $cvProfile->create($insert, 1);
    $cvProfile->fetch($avance);


   
  

    //If no SQL error we redirect to the request card
    if ($avance > 0) {
        if($cvProfile->ref == ''){
            $data = ['ref' => $avance];
            $avance = $cvProfile->update($avance,$data);
        }
        // $dataprs =  array( 
        //     'exist'      => "no",
        //     'year'      => date('Y'),
        //     'fk_ecv'     =>  $avance,
        //     'fk_user'    =>  $fk_user,
        // );
        // $isvalid = $CvLicense->create($dataprs, 1);

        //header('Location: index.php?id='.$getMarcheID);
        header('Location: ./card.php?id='. (int) $avance);
        exit;
    } 
    else {
        // Otherwise we display the request form with the SQL error message
        // SQL error: reported as an event message, never as a detail in the URL
        setEventMessages($langs->trans('Error'), $cvProfile->errors, 'errors');
        header('Location: ./card.php?action=add&page='.(int) $page);
        exit;
    }
}

if($action == "add"){

    global $conf;
    print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="competcecv card_ecv"><input type="hidden" name="token" value="'.newToken().'">';

    print '<input type="hidden" name="action" value="create" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';
    print '<table class="border nc_table_" width="100%">';
    print '<tbody>';

    $MenuMembers=$conf->global->ECV_GENERATE_CV_FOR_ADHERENTS;
    if(isset($MenuMembers) && $MenuMembers > 0){
        print '<tr>';
            print '<td colspan="2" class="generatecvforcheck" align="center">';
            print '<label>';
            print '<input type="radio" name="useroradherent" checked value="USER"> '.$langs->trans("Users");
            print '</label>';
            print '<label>';
            print '<input type="radio" name="useroradherent" value="ADHERENT"> '.$langs->trans("MenuMembers");
            print '</label>';
            print '</td>';
        print '</tr>';
    }

    print '<tr>';
        print '<td >'.$langs->trans('ecv_ref').'</td>';
        print '<td ><input type="text" class="" id="ref" style="padding:8px 0px 8px 8px;" name="ref" autocomplete="off" required/>';
        print '</td>';
    print '</tr>';

    print '<tr>';
        print '<td id="titletdecv">'.$langs->trans('ecv_employe').'</td>';
        print '<td id="useroradherent">';
        print '<span id="users">';
        print $cvProfile->select_user(0,'fk_user',1,"rowid","login");
        print '</span>';
        print '<span id="adherents" style="display:none;">';
        print $cvProfile->select_adherent(0,'fk_adherent',1,"rowid","login");
        print '</span>';
        print '</td>';
    print '</tr>';

    print '<tr>';
        print '<td >'.$langs->trans('ecv_date').'</td>';
        print '<td ><input type="text" class="datepickerecvmod" id="date" style="width:15%; padding:8px 0px 8px 8px;" name="datehire" value="'.date('d/m/Y').'" required="required" autocomplete="off"/>';
        print '</td>';
    print '</tr>';

    print '<tr class="hideonsmartphone">';
        print '<td >'.$langs->trans('ecv_modele').'</td>';
       
        print '<td colspan="3" id="files">';
        print '<div id="wrapper"><ul>';
        {
            $cv_1 = dol_buildpath("/sghr/cv/images/cv_1.png",2);
            $cv_2 = dol_buildpath("/sghr/cv/images/cv_2.png",2);
            $cv_3 = dol_buildpath("/sghr/cv/images/cv_3.png",2);
            $name_cv=['cv_1'=>$langs->trans('Modéle').' 1','cv_2'=>$langs->trans('Modéle').' 2','cv_3'=>$langs->trans('Modéle').' 3'];
            $cvs= '<li> <a href="'.$cv_1.'" class="lightbox_trigger"> <img   alt="Photo" src="'.$cv_1.'" ></a> <br> <div align="center" ><label class="modele_cv"><input type="radio" name="cv" id="cv_1" class="modele_cv" value="cv_1" ><br><b align="center">'.$name_cv['cv_1'].'</b></label></div></li>';

            $cvs.= '<li> <a href="'.$cv_2.'" class="lightbox_trigger"> <img   alt="Photo" src="'.$cv_2.'" ></a> <br> <div align="center" ><label class="modele_cv"><input type="radio" name="cv" checked id="cv_2" class="modele_cv" value="cv_2"><br><b align="center">'.$name_cv['cv_2'].'</b></label></div></li>';

            $cvs.= '<li> <a href="'.$cv_3.'" class="lightbox_trigger"> <img   alt="Photo" src="'.$cv_3.'" ></a> <br> <div align="center" ><label class="modele_cv"><input type="radio" name="cv" id="cv_3" class="modele_cv" value="cv_3" ><br><b align="center">'.$name_cv['cv_3'].'</b></label></div></li>';
            print $cvs;
        }
        print '</ul></div></td>';
    print '</tr>';

    print '<tr>';
        print '<td >'.$langs->trans('ecv_poste').'</td>';
        print '<td ><input type="text" style="width:100%; padding:8px 0px 8px 8px;" class="" id="poste" name="poste" value=""  autocomplete="off"/>';
        print '</td>';
    print '</tr>';

    print '<tr>';
        print '<td >'.$langs->trans('ecv_objectifs').'</td>';
        print '<td ><textarea style="width:100%; padding:8px 0px 8px 8px;" class="" id="objectifs" name="objectifs" ></textarea>';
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
        print '<a href="./index.php?page='.(int) $page.'" class="butAction">'.$langs->trans('Cancel').'</a>';
    print '</tr>';
    print '</table>';

    print '<div id="lightbox" style="display:none;"><p>X</p><div id="content"><img src="" /></div></div>';
    print '</form>';

    ?>
    <script type="text/javascript">
        jQuery(document).ready(function() {
            // $('#fk_user').select2();
            $('#useroradherent>span select').select2();

            $('input[type=radio][name=useroradherent]').change(function() {
                $('#useroradherent>span').hide();
                if (this.value == 'ADHERENT') {
                    // $element = 'ADHERENT';
                    $('#useroradherent #adherents').show();
                    $('#titletdecv').text("<?php echo dol_escape_js($langs->transnoentities('ecv_Member')); ?>");
                }
                else {
                    $('#useroradherent #users').show();
                    $('#titletdecv').text("<?php echo dol_escape_js($langs->transnoentities('ecv_employe')); ?>");
                    // $element = 'USER';
                }
                // $.ajax({
                //     data:{'element':$element},
                //     url:"<?php echo dol_buildpath('/sghr/cv/z-actions/check.php',2)?>",
                //     type:'POST',
                //     success:function(data){
                //         console.log(data);
                //         $('#useroradherent').html(data);
                //     }
                // });
            });

        });
    </script>
    <?php
}