<?php
// Fragment of candidates/card.php: a direct call loads nothing, and the lib of the helper used below is included explicitly
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');

if ($action == 'confirm_delete' && GETPOST('confirm', 'aZ09') == 'yes' ) {
    
    if (!$id || $id <= 0) {
        header('Location: ./card.php?action=request&error=dalete_failed&id='.(int) $id);
        exit;
    }

    $page  = GETPOST('page', 'int');
    $id = (int) GETPOST('id', 'int');

    // Unknown id, or candidature of another entity: nothing is deleted (fetch() is limited to the current entity)
    if ($candidature->fetch($id) <= 0) {
        header('Location: ./card.php?action=request&error=dalete_failed&id='.(int) $id);
        exit;
    }
    $cvs = new cv_recrutement($db);
    $cvs->fetchAll('', '', 0, 0, ' AND candidature='.(int) $id);
    $error = $candidature->delete();
    if ($error == 1) {
        // Levels of the candidature, in the current entity only (the table carries the entity column, see edit.php)
        $sql = 'DELETE FROM '.MAIN_DB_PREFIX.'levels_candid WHERE fk_candidat='.(int) $id.' AND entity = '.(int) $conf->entity;
        $resq = $db->query($sql);
        if (!$resq) dol_syslog('sghr recruitment levels_candid delete failed: '.$db->lasterror(), LOG_ERR);
        if (count($cvs->rows) > 0) {
			// CV rows were loaded in one query above: ONE delete for all of them (no query inside the loop),
			// their files are then removed from the loaded array
			$cvIds = array();
			foreach ($cvs->rows as $cvRow) $cvIds[] = (int) $cvRow->rowid;
			$resq = $db->query('DELETE FROM '.MAIN_DB_PREFIX.'cv_recrutement WHERE rowid IN ('.implode(',', $cvIds).') AND candidature = '.(int) $id.' AND entity = '.(int) $conf->entity);
			if (!$resq) {
				dol_syslog('sghr recruitment cv_recrutement delete failed: '.$db->lasterror(), LOG_ERR);
			} else {
				foreach ($cvs->rows as $cvRow) {
					// Path confined to the recruitment data directory by the lib helper ('' for a name that is not a stored document)
					$cv_path = recrutement_cv_path($id, (int) $cvRow->rowid, $cvRow->fichier);
					if ($cv_path !== '' && is_file($cv_path)) {
						unlink($cv_path);
					}
				}
			}
        }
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
        // useajax = 0: the confirmation is a POST form (the ajax dialog answers through a GET, which card.php refuses)
        print $form->formconfirm("card.php?id=".(int) $id."&page=".(int) $page, $langs->trans('Confirmation') , $langs->trans('msgconfirmdelet'), "confirm_delete", 'index.php?page='.(int) $page, 0, 0);
    }

    // if (!$user->rights->avancementtravaux->lire) {
    //     accessforbidden();
    // }
    // $avancementtravaux->fetchAll('','',0,0,' and rowid = '.$id);
    // Unknown id, or candidature of another entity: the card is not rendered (fetch() is limited to the current entity)
    if ($candidature->fetch($id) <= 0) {
        print $langs->trans('ErrorRecordNotFound');
        return;
    }
    $item = $candidature;
    $departements = new departements($db);
    $etiquette    = new Tag($db);
    $origine      = new Source($db);
    $contact      = new Contact($db);
    $user_        = new User($db);
    $etapes       = new CandidateStage($db);

    // Tags of the candidature, loaded in one query (same entity filter as Tag::fetch()): the tag loop below reads this array
    $tagRows = array();
    $etiquette->fetchAll();
    foreach ($etiquette->rows as $tagRow) $tagRows[(int) $tagRow->rowid] = $tagRow;

    // $extrafields = new ExtraFields($db);
    // $extralabels=$extrafields->fetch_name_optionals_label($item->table_element);
    // The form (state change buttons) posts to card.php, never to $_SERVER['PHP_SELF'] (the browser can make it point anywhere)
    print '<form method="post" action="card.php"  class="showcandidature formrecrutements"><input type="hidden" name="token" value="'.newToken().'">';

    print '<input type="hidden" name="confirm" itemue="no" id="confirm" />';
    print '<input type="hidden" name="id" value="'.(int) $id.'" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';


    // print '<div class="createemployrecrutbutt">';
    //      if(empty($candidature->employe)){

    //         print '<a class="butAction" style="background-color:green !important;color:white !important; float: right;" data-id="'.$item->rowid.'" id="cree_employe" >'.$langs->trans('cree_employe').'</a>';
    //     }
    //     if($candidature->employe && $item->refuse==0){
    //         print '<a class="butAction" style="background-color:green !important;color:white !important; float: right; " data-id="'.$item->rowid.'" id="refuse" >'.$langs->trans('refuse').'</a>';
    //     }
    //     if($item->refuse){
    //         print '<a class="butAction" style="background-color:green !important;color:white !important; float: right; " data-id="'.$item->rowid.'" id="relance" >'.$langs->trans('relance').'</a>';
    //     }
    // print '</div>';



    // print '<br>';
    // print '<div style="width:100%;padding:5px;margin-bottom:20px;background-color:rgb(60,70,100);"><strong style="font-size:16px;color:white;">'.$langs->trans('etapes').'</strong></div>';
    // print '<div class="alletapesrecru">';
    //     $etapes->fetchAll();
    //     // print_r($etapes);die();
    //     $nb=count($etapes->rows);
    //     $etapecandid ='';
    //     for ($i=0; $i < $nb; $i++) { 
    //         $etap=$etapes->rows[$i];

    //         $etapecandid .= '<label class="etapes" >';
    //             $etapecandid .= '<input type="radio" id="'.(int) $etap->rowid.'"  style="display:none;" value="'.(int) $etap->rowid.'" name="etape" class="etapes">';
    //             $etapecandid .= ' <span class="radio"></span>';
    //             $etapecandid .= '<span style="font-size:14px"> '.dol_escape_htmltag($langs->trans($etap->label)).'</span>';
    //         $etapecandid .= '</label>';

    //     }  
    //         $etapecandid = str_replace('<input type="radio" id="'.(int) $item->etape.'"', '<input type="radio" id="'.(int) $item->etape.'" checked ', $etapecandid);

    //         print $etapecandid ;
       
    // print '</div>';
    // print '<br>';
    // print '<div style="width:100%; padding:5px; margin:10px 0 10px;background-color:rgb(60,70,100);"><strong style="font-size:16px;color:white;">'.$langs->trans('sujet').'</strong></div>';
    
    // Nom & Tag
    print '<table class="border nc_table_ headertablerecru" width="100%">';
        print '<tbody>';

            print '<tr>';
                // print '<td colspan="" class="sujetrecrutementmod">'.$item->sujet.'</td>';
                print '<td colspan="" class="sujetrecrutementmod">'.dol_escape_htmltag($item->nom.' '.$item->prenom).'</td>';
                print '<td colspan="" class="alletapesrecru">';
                    $etapes->fetchAll(recrutement_entity_predicate('CandidateStage'));
                    // print_r($etapes);die();
                    $nb=count($etapes->rows);
                    $etapecandid ='';
                    for ($i=0; $i < $nb; $i++) { 
                        $etap=$etapes->rows[$i];

                        $etapecandid .= '<label class="etapes" >';
                            $etapecandid .= '<input type="radio" id="'.(int) $etap->rowid.'"  style="display:none;" value="'.(int) $etap->rowid.'" name="etape" class="etapes">';
                            $etapecandid .= ' <span class="radio"></span>';
                            $etapecandid .= '<span style="font-size:14px"> '.dol_escape_htmltag($langs->trans($etap->label)).'</span>';
                        $etapecandid .= '</label>';

                    }  
                    $etapecandid = str_replace('<input type="radio" id="'.(int) $item->etape.'"', '<input type="radio" id="'.(int) $item->etape.'" checked ', $etapecandid);

                    print $etapecandid ;
                print '</td>';
            print '</tr>';

            print '<tr>';
                // print '<td class="firsttd200px">'.$langs->trans('nom_candidat').'</td>';
                print '<td >';
                // print '<span class="nom_complet">'.$item->prenom.' '.$item->nom.'</span>';
                    print '<span class="etiquettesrecru">';
					// Tags of the candidature: a comma separated list of dictionary rowids (empty and unknown entries are skipped).
					// Label and colour come from the array loaded in one query above (no query inside the loop); only the
					// hexadecimal notation of the colour pickers reaches the style attribute, a missing colour is grey.
					if ($item->Tag) {
						foreach (explode(",", $item->Tag) as $tagValue) {
							$tagId = (int) $tagValue;
							if ($tagId <= 0 || !isset($tagRows[$tagId])) continue;
							$tagColor = recrutement_css_color($tagRows[$tagId]->color);
							print '<span style="padding:5px; background-color:'.($tagColor !== '' ? $tagColor : '#808080').'; color:white;border-radius:5px;"> '.dol_escape_htmltag($tagRows[$tagId]->label).'</span>&nbsp;';
						}
					}
                    print '</span>';
                print '</td>';
                // print_r($item);die();
            // print '</tr>';

            // print '<tr>';
                // print '<th style="text-align:left;">'.$langs->trans('Tag').'</th>';
                // print '<td>';
                // if($item->Tag){
                //     $Tag=json_decode($item->Tag);
                //     foreach ($Tag as $key => $value) {
                //         $etiquette->fetch($value);
                //         print '<span style="padding:5px; background-color:'.$etiquette->color.'; color:white;border-radius:5px;"> '.$etiquette->label.'</span>&nbsp;';
                //     }
                // }
                // print '</td>';
            print '</tr>';
        print '</tbody>';
    print '</table>';
    
    print '<div class="clear" style="margin-top: 4px;"></div>';

    // info
    print '<div class="fichecenter" >';
        print '<div class="fichehalfleft">';
            print '<table class="border nc_table_" width="100%">';
                print '<body>';
                    print '<tr>';
                        print '<td style="text-align:left;" class=" firsttd200px">'.$langs->trans('contact').'</td>';
                        print '<td >';
                        // The contact is shown only when it exists in the current entity (fetch() is entity-filtered)
                        if((int) $item->contact > 0 && $contact->fetch((int) $item->contact) > 0){
                            print $contact->getNomUrl(1);
                        }
                        print '</td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('email_contact').'</td>';
                        print '<td >'.dol_escape_htmltag($item->email).'</td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('tel').'</td>';
                        print '<td >'.dol_escape_htmltag($item->tel).'</td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('mobile').'</td>';
                        print '<td >'.dol_escape_htmltag($item->mobile).'</td>';
                    print '</tr>';

                print '</tbody>';
            print '</table>';
            print '<br>';
        print '</div>';

        print '<div class="fichehalfright">';
        print '<div class="ficheaddleft">';
            print '<table class="border nc_table_" width="100%" >';
                print '<tbody>';
                    print '<tr>';
                        print '<td style="text-align:left;" class=" firsttd200px">'.$langs->trans('responsable_candidature').'</td>';
                        print '<td style="">';
                        // The responsible is shown only when the user exists (fetch() is entity-filtered)
                        if((int) $item->responsable > 0 && $user_->fetch((int) $item->responsable) > 0){
                            print $user_->getNomUrl(1);
                        }
                        print '</td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td  style="text-align:left;">'.$langs->trans('appreciation').'</td>';
                        print '<td  style="">';
                            print '<div class="rating">';
                                    $rating ='<input type="radio" id="star5" name="appreciation" class="appreciation" value="5" /><label for="star5" title="'.dol_escape_htmltag($langs->trans('Excellent')).'"></label>';
                                    $rating .='<input type="radio" id="star4" name="appreciation" class="appreciation" value="4"/><label  title="'.dol_escape_htmltag($langs->trans('Très_bien')).'" for="star4"></label>';
                                    $rating .='<input type="radio" id="star3" name="appreciation" class="appreciation" value="3" /><label for="star3" title="'.dol_escape_htmltag($langs->trans('Bon')).'"></label>';
                                    $rating .='<input type="radio" id="star2" name="appreciation" class="appreciation" value="2"/><label  title="'.dol_escape_htmltag($langs->trans('Satisfaisant')).'" for="star2"></label>';
                                    $rating .='<input type="radio" id="star1" name="appreciation" class="appreciation" value="1"/><label  title="'.dol_escape_htmltag($langs->trans('Insuffisant')).'" for="star1"></label>';

                                    $rating = str_replace('value="'.(int) $item->appreciation.'"', 'value="'.(int) $item->appreciation.'" checked', $rating);
                                    print $rating;
                                print '</div>';
                                $status=[1=>$langs->trans('Insuffisant'),2=>$langs->trans('Satisfaisant'),3=>$langs->trans('Bien'),4=>$langs->trans('Très_bien'),5=>$langs->trans('Excellent')];
                                $clscolor = "redbg";
                                if((int) $item->appreciation > 2)
                                    $clscolor = "greenbg";
                                print '<div class="txt appreciationdetail '.$clscolor.'">';
                                    print isset($status[(int) $item->appreciation]) ? $status[(int) $item->appreciation] : '';
                                print '</div>';
                        print '</td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('origine').'</td>';
                        print '<td style="">';
                        // The source is shown only when it exists (fetch() is entity-filtered)
                        if((int) $item->origine > 0 && $origine->fetch((int) $item->origine) > 0){
                            print dol_escape_htmltag($origine->source);
                        }
                        print '</td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('apport_par').'</td>';
                        print '<td style="">'.dol_escape_htmltag($item->apport_par).'</td>';
                    print '</tr>';
                print '</tbody>';
            print '</table>';
        print '</div>';
        print '</div>';
        print '<div class="clear"></div>';
    print '</div>';

     print '<br>';
    print '<div width="100%">';
        print '<div class="topheaderrecrutmenus" style="text-align:left"><span>'.$langs->trans('niveau').'</span></div>';
        print '<br>';
        print '<table class="border nc_table_" style="border:1px solid #e9eaed; width:100%">';
            print '<thead>';
                print '<tr class="liste_titre" style="background-color:#e9eaed!important">';
                    print '<td style="text-align:center;" class="">'.$langs->trans('degrees').'</td>';
                    print '<td style="text-align:center;" class="">'.$langs->trans('majors').'</td>';
                    print '<td style="text-align:center;" class="">'.$langs->trans('Year').'</td>';
                print '</tr>';
            print '</thead>';
            print '<tbody id="tab_level">';
                $sql = 'SELECT * FROM '.MAIN_DB_PREFIX.'levels_candid where fk_candidat='.(int) $id.' AND entity = '.(int) $conf->entity;
                $resql = $db->query($sql);
                // Levels of the candidature, then their degrees and majors: loaded in one query each (no query inside the listing loop)
                $levelRows = array();
                $idsDegree = $idsMajor = array();
                while ($resql && $obj = $db->fetch_object($resql)) {
                    $levelRows[] = $obj;
                    if ((int) $obj->fk_degree > 0) $idsDegree[(int) $obj->fk_degree] = (int) $obj->fk_degree;
                    if ((int) $obj->fk_major > 0) $idsMajor[(int) $obj->fk_major] = (int) $obj->fk_major;
                }
                if ($resql) $db->free($resql);
                $mapDegree = array();
                if (count($idsDegree)) {
                    $resqlDegrees = $db->query("SELECT rowid, label, entity FROM ".MAIN_DB_PREFIX."rect_degrees WHERE entity = ".(int) $conf->entity." AND rowid IN (".implode(',', $idsDegree).")");
                    while ($resqlDegrees && $objDegree = $db->fetch_object($resqlDegrees)) $mapDegree[(int) $objDegree->rowid] = $objDegree;
                    if ($resqlDegrees) $db->free($resqlDegrees);
                }
                $mapMajor = array();
                if (count($idsMajor)) {
                    $resqlMajors = $db->query("SELECT rowid, label, fk_degree, entity FROM ".MAIN_DB_PREFIX."rect_majors WHERE entity = ".(int) $conf->entity." AND rowid IN (".implode(',', $idsMajor).")");
                    while ($resqlMajors && $objMajor = $db->fetch_object($resqlMajors)) $mapMajor[(int) $objMajor->rowid] = $objMajor;
                    if ($resqlMajors) $db->free($resqlMajors);
                }
                foreach ($levelRows as $obj) {
                    $degree = new RecruitmentDegree($db);
                    $major = new rect_majors($db);
                    // same entity filter as RecruitmentDegree::fetch() / rect_majors::fetch(); a missing row leaves the object empty, like fetch() returning 0
                    if (isset($mapDegree[(int) $obj->fk_degree])) { $degree->id = $degree->rowid = (int) $mapDegree[(int) $obj->fk_degree]->rowid; $degree->label = $mapDegree[(int) $obj->fk_degree]->label; $degree->entity = $mapDegree[(int) $obj->fk_degree]->entity; }
                    if (isset($mapMajor[(int) $obj->fk_major])) { $major->id = $major->rowid = (int) $mapMajor[(int) $obj->fk_major]->rowid; $major->label = $mapMajor[(int) $obj->fk_major]->label; $major->fk_degree = $mapMajor[(int) $obj->fk_major]->fk_degree; $major->entity = $mapMajor[(int) $obj->fk_major]->entity; }
                    print '<tr>';
                        print '<td style="text-align:center;" class="">'.$degree->getNomUrl().'</td>';
                        print '<td style="text-align:center;" class="">'.$major->getNomUrl().'</td>';
                        print '<td style="text-align:center;" colspan="2">'.dol_escape_htmltag($obj->year).'</td>';
                    print '</tr>';
                }
                
            print '</tbody>';
        print '</table>';
    print '</div>';
    print '<br>';
    
    // post & contrat
    print '<div class="fichecenter postandcontrat">';
        print '<div class="fichehalfleft">';
            print '<div class="topheaderrecrutmenus"><span>'.$langs->trans('poste').'</span></div>';
            print '<div class="divcontaintable">';
            print '<table class="border nc_table_" width="100%">';
                print '<body>';
                    print '<tr>';
                        print '<td style="text-align:left;" class=" firsttd200px">'.$langs->trans('fonction').'</td>';
                        print '<td >';
                            // The job position is shown only when it exists in the current entity (fetch() is entity-filtered)
                            if((int) $item->poste > 0 && $JobPosition->fetch((int) $item->poste) > 0){
                                print '<a href="'.dol_escape_htmltag(dol_buildpath('/sghr/recruitment/card.php?id='.(int) $item->poste, 2)).'" >'.dol_escape_htmltag($JobPosition->label).'</a>';
                            }
                        print '</td>';
                    print '</tr>';
                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('Department').'</td>';
                        print '<td style="">';
                            // The department is shown only when it exists in the current entity (fetch() is entity-filtered)
                            if((int) $item->Department > 0 && $departements->fetch((int) $item->Department) > 0){
                                print '<a href="'.dol_escape_htmltag(dol_buildpath('/sghr/recruitment/departments/card.php?id='.(int) $item->Department, 2)).'" >'.dol_escape_htmltag($departements->label).'</a>';
                            }
                        print '</td>';
                    print '</tr>';
                    print '<tr>';
                        print '<td >'.$langs->trans('date_depot').'</td>';
                        print '<td>';
                            // A zero date ('0000-00-00') prints nothing: dol_mktime() refuses a null month or day
                            print dol_print_date($db->jdate($item->date_depot), '%d/%m/%Y');
                        print '</td>';
                    print '</tr>';

                    print '</tr>';


                print '</tbody>';
            print '</table>';
            print '</div>';
        print '</div>';

        print '<div class="fichehalfright">';
        print '<div class="ficheaddleft">';    
            print '<div class="bordercontainr">';    
            print '<div class="topheaderrecrutmenus"><span>'.$langs->trans('contrat').'</span></div>';
            print '<div class="divcontaintable">';
            print '<table class="border nc_table_" width="100%">';
                print '<body>';

                    print '<tr>';
                        print '<td style="text-align:left;" class=" firsttd200px" >'.$langs->trans('salaire_demande').'</td>';
                        print '<td>'.number_format((float) $item->salaire_demande, 2, '.', '').' '.$langs->getCurrencySymbol($conf->currency).'</td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('salaire_propose').'</td>';
                        print '<td>'.number_format((float) $item->salaire_propose, 2, '.', '').' '.$langs->getCurrencySymbol($conf->currency).'</td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('date_disponible').'</td>';
                        print '<td>';
                            print dol_print_date($db->jdate($item->date_disponible), '%d/%m/%Y');
                        print '</td>';
                    print '</tr>';


                print '</tbody>';
            print '</table>';
            print '</div>';
            print '</div>';
        print '</div>';
        print '</div>';

        print '<div class="clear"></div>';
    print '</div>';

    // Description
    print '<table class="border nc_table_" width="100%">';
        print '<body>';
            print '<tr>';
                print '<td style="width:180px;text-align:left;vertical-align: top;" >'.$langs->trans('resume').'</td>';
                print '<td >';
                                    // Stored HTML is filtered like the editor input (scripts removed) before the line breaks are converted
                                    print '<div class="textareadescription">'.dol_nl2br(dol_htmlwithnojs((string) $item->resume, 1, 'restricthtml'), 1, true).'</div>';
                print '</td>';
            print '</tr>';
        print '</tbody>';
    print '</table>';



    // Actions
    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" >';
            print '<br>';
            // if($item->refuse)
            print '<a href="./card.php?id='.(int) $id.'&action=edit" class="butAction">'.$langs->trans('Modify').'</a>';
            // Same pattern as recruitment/z-actions/show.php: the link carries the token, the confirmation form it opens is a POST
            print '<a href="./card.php?id='.(int) $id.'&action=delete&token='.newToken().'" class="butActionBTNC butActionDelete">'.$langs->trans('Delete').'</a>';
            print '<a href="./index.php?page='.(int) $page.'" class="butAction">'.$langs->trans('Cancel').'</a>';
            print '<span class="createemployrecrutbutt">';
                // State changes are POSTed by the enclosing form (token + id are already hidden fields of it), never by a GET link.
                if(empty($candidature->employe)){
                    print '<button type="submit" class="butAction" style="float: right;" name="etat" value="cree_employe" id="cree_employe2">'.$langs->trans('cree_employe').'</button>';
                }
                if($item->refuse==0){
                    print '<button type="submit" class="butActionBTNC butActionDelete" style="float: right;" name="etat" value="refuse" id="refuse2">'.$langs->trans('refuse').'</button>';
                }
                if($item->refuse){
                    print '<button type="submit" class="butAction" style="float: right;" name="etat" value="relance" id="relance2">'.$langs->trans('relance').'</button>';
                }
            print '</span>';
        print '</td>';
    print '</tr>';
    print '</table>';

    print '</form>';
    
    print '<div id="lightbox" style="display:none;"><p>X</p><div id="content"><img src="" /></div></div>';
    
}

?>

<script>
    $(function(){
        $('.etapes').attr('disabled','disabled');
        $('.appreciation').attr('disabled','disabled');
    });
</script>