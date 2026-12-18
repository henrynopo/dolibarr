<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');

if ($action == 'update' && $request_method === 'POST') {

    $page = (int) GETPOST('page', 'int');

    // $d1 = GETPOST('debut');
    // $f1 = GETPOST('fin');
   
   
    $fk_user = (int) GETPOST('fk_user', 'int');
    $date = cvDateDmyToSql(GETPOST('datehire', 'alphanohtml'));
    $poste = GETPOST('poste', 'alphanohtml');	// no addslashes(): Cv::update() escapes the values for the database
    $objectifs = GETPOST('objectifs', 'alphanohtml');
    $ref = $id;
    if(!empty(GETPOST('ref'))){
        $ref = GETPOST('ref', 'alphanohtml');
    }
    $cv = cvAllowedTemplate(GETPOST('cv', 'aZ09'));	// stored template name, later used to build an include path (cv_1|cv_2|cv_3)
    // $extrafields = new ExtraFields($db);

    //date
    // The date must be a valid dd/mm/YYYY value and the template one of cv_1|cv_2|cv_3, otherwise nothing is saved.
	if ($date === '' || $cv === false) {
		setEventMessages($langs->trans('ErrorFieldFormat'), null, 'errors');
		header('Location: ./card.php?id='.(int) $id.'&action=edit&page='.(int) $page);
		exit;
	}
    // $date is already YYYY-MM-DD (cvDateDmyToSql()).
    $entity = (int) $conf->entity;	// never taken from the request: the CV can not be moved to another entity from this form
    
        // 'fk_user'  =>  $fk_user,
    $data =  array( 
        'ref'  =>  $ref,
        'datehire'  =>  $date,
        'poste'  =>  $poste,
        'module'  =>  $cv,
        'objectifs'  =>  $objectifs,
        'entity'  =>  $entity,
    );
    // print_r($data);die();
    $isvalid = $cvProfile->update($id, $data);
    
    if ($isvalid > 0) {
        header('Location: ./card.php?id='.(int) $id);
        exit;
    } 
    else {
        header('Location: ./card.php?id='. (int) $id .'&update=0');
        exit;
    }
}
if($action == "edit"){

    // $h = 0;
    // $head = array();
    // $head[$h][0] = dol_buildpath("/sghr/cv/card.php?id=".$id."&action=edit", 1);
    // $head[$h][1] = $langs->trans($modname);
    // $head[$h][2] = 'affichage';
    // $h++;
    // dol_file_head($head,'affichage',"",0,"logo@ecv");


    print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="competcecv card_ecv"><input type="hidden" name="token" value="'.newToken().'">';

    $cvProfile->fetchAll('','',0,0,' and rowid = '.(int) $id);
if (!is_object($cvProfile->rows[0])) {	// unknown id (or row of another entity): no form
	print '<div class="error">'.$langs->trans('Error').'</div>';
	return;
}
    $item = $cvProfile->rows[0];

    print '<input type="hidden" name="action" value="update" />';
    print '<input type="hidden" name="id" value="'.$id.'" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';
    print '<input type="hidden" name="entity" value="'.(int) $item->entity.'" />';

    $date = cvFormatDmy($item->datehire);	// dd/mm/YYYY, empty when the stored value is malformed
    // (replaces the former explode(' ', ...) / explode('-', ...) on the raw value)

    
    // $user_cv->fetch($item->fk_user);
    if($item->useroradherent == 'ADHERENT'){
        $resfetch = ($adherent_cv->fetch((int) $item->fk_user) > 0);
        $nameusr = $resfetch ? $adherent_cv->getNomUrl(1) : '';
    }else{
        $resfetch = ($user_cv->fetch((int) $item->fk_user) > 0);
        $nameusr = $resfetch ? $user_cv->getNomUrl(1) : '';
    }

    print '<table class="border nc_table_" width="100%">';
    print '<tbody>';
    print '<tr>';
        print '<td >'.$langs->trans('ecv_ref').'</td>';
        print '<td ><input type="text" class="" id="ref" style=" padding:8px 0px 8px 8px;" name="ref" value="'.dol_escape_htmltag($item->ref).'"  autocomplete="off"/>';
        print '</td>';
    print '</tr>';
    
    print '<tr>';
        if($item->useroradherent == 'ADHERENT')
            print '<td >'.$langs->trans('ecv_Member').'</td>';
        else
            print '<td >'.$langs->trans('ecv_employe').'</td>';
        print '<td >'.$nameusr.'</td>';
        // print '<td>'.$cvProfile->select_user($item->fk_user,'fk_user',1,"rowid","login").'</td>';
    print '</tr>';

    print '<tr>';
        print '<td >'.$langs->trans('ecv_date').'</td>';
        print '<td ><input type="text" class="datepickerecvmod" id="date" style="width:15%; padding:8px 0px 8px 8px;" name="datehire" value="'.dol_escape_htmltag($date).'" required="required" autocomplete="off"/>';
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

                $cvs.= '<li> <a href="'.$cv_2.'" class="lightbox_trigger"> <img   alt="Photo" src="'.$cv_2.'" ></a> <br> <div align="center" ><label class="modele_cv"><input type="radio" name="cv" id="cv_2" class="modele_cv" value="cv_2"><br><b align="center">'.$name_cv['cv_2'].'</b></label></div></li>';

                $cvs.= '<li> <a href="'.$cv_3.'" class="lightbox_trigger"> <img   alt="Photo" src="'.$cv_3.'" ></a> <br> <div align="center" ><label class="modele_cv"><input type="radio" name="cv" id="cv_3" class="modele_cv" value="cv_3" ><br><b align="center">'.$name_cv['cv_3'].'</b></label></div></li>';
            $cvtemplate = (string) cvAllowedTemplate($item->module);	// '' when the stored template is unknown
            if($cvtemplate !== ''){
                $cvs = str_replace('value="'.$cvtemplate.'"', 'value="'.$cvtemplate.'" checked', $cvs);
            }
                print $cvs;
        }
        print '</ul></div></td>';
    print '</tr>';

    print '<tr>';
        print '<td >'.$langs->trans('ecv_poste').'</td>';
        print '<td ><input type="text" style="width:100%; padding:8px 0px 8px 8px;" class="" id="poste" name="poste" value="'.dol_escape_htmltag($item->poste).'"  autocomplete="off"/>';
    print '</td>';
    print '</tr>';

    print '<tr>';
        print '<td >'.$langs->trans('ecv_objectifs').'</td>';
        print '<td ><textarea style="width:100%; padding:8px 0px 8px 8px;" class="" id="objectifs" name="objectifs" >'.dol_escape_htmltag($item->objectifs, 0, 1).'</textarea>';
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
        print '<a href="./card.php?id='.(int) $id.'" class="butAction">'.$langs->trans('Cancel').'</a>';
        print '</td>';
    print '</tr>';
    print '</table>';
    print '<div id="lightbox" style="display:none;"><p>X</p><div id="content"><img src="" /></div></div>';

    print '</form>';
        

    ?>
    <script type="text/javascript">
        jQuery(document).ready(function() {
            $('#fk_user').select2();
        });
    </script>
    <?php
}

?>