<?php
// Fragment of candidates/card.php: "update" handler (POST), then the "edit a candidature" form.
// It is only included by the controller, after its access, rights and CSRF checks: never open it directly.
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');

if ($action == 'update' && $request_method === 'POST') {

	$id = (int) GETPOST('id', 'int');
	// Unknown id, or candidature of another entity: nothing is updated (fetch() is limited to the current entity)
	$candid = new Candidate($db);
	if ($id <= 0 || $candid->fetch($id) <= 0) {
		header('Location: ./index.php');
		exit;
	}
	$old_etape = (int) $candid->etape;

	// Free text of a form field: the request value as a string, or '' when it is not one (an array would break the SQL escaping)
	$sghrRequestText = function ($paramname, $check = 'alphanohtml') {
		$value = GETPOST($paramname, $check);
		return is_string($value) ? trim($value) : '';
	};

	$nom = $sghrRequestText('nom');
	$prenom = $sghrRequestText('prenom');
	// Tags: an array of dictionary rowids
	$Tag = GETPOST('Tag', 'array:int');
	$tagIds = array();
	if (is_array($Tag)) {
		foreach ($Tag as $tagId) {
			if ((int) $tagId > 0) $tagIds[] = (int) $tagId;
		}
	}
	$etiq = implode(",", $tagIds);

	// Dictionary and foreign keys: a positive rowid, or null when nothing is selected (INT columns: '' is refused by a
	// server in strict mode, recrutement_sql_value() writes null as SQL NULL)
	$sghrIdOrEmpty = function ($paramname) {
		$value = GETPOST($paramname, 'int');
		return $value > 0 ? $value : null;
	};
	// Amount: separators (space, comma) ignored, anything that is not a number is 0, never negative.
	// The result is a plain decimal text, the only form Candidate::update() writes unquoted.
	$sghrAmount = function ($paramname) {
		$raw = str_replace(array(' ', ','), '', GETPOST($paramname, 'alpha'));
		if ($raw === '' || !is_numeric($raw)) return '0';
		return number_format(max(0, (float) $raw), 2, '.', '');
	};

	$contact = $sghrIdOrEmpty('contact');
	$email = $sghrRequestText('email');
	$tel = $sghrRequestText('tel');
	$mobil = $sghrRequestText('mobile');
	$niveau = $sghrRequestText('niveau');

	$Department = $sghrIdOrEmpty('Department');
	$poste = (int) GETPOST('poste', 'int');

	$responsable = $sghrIdOrEmpty('responsable');
	// Appreciation: from 1 to 5 stars, null when none (INT column: same rule as the ids above)
	$appreciation = max(0, min(5, (int) GETPOST('appreciation', 'int')));
	if (empty($appreciation)) $appreciation = null;
	$apport_par = $sghrRequestText('apport_par');
	$origine = $sghrIdOrEmpty('origine');
	$salaire_propose = $sghrAmount('salaire_propose');
	$salaire_demande = $sghrAmount('salaire_demande');
	// Day/month/year dates of the date pickers: null when absent or invalid (DATE columns: '' is refused in strict mode)
	$date_disponible = recrutement_sql_date($sghrRequestText('date_disponible'));
	$date_depot = recrutement_sql_date($sghrRequestText('date_depot'));
	if ($date_disponible === '') $date_disponible = null;
	if ($date_depot === '') $date_depot = null;
	// Rich text: sanitised by the request filter, escaped by Candidate::update() (never addslashes/escape here)
	$resume = $sghrRequestText('resume', 'restricthtml');
	$etape = (int) GETPOST('etape', 'int');
	// No stage submitted (the stored one is no longer in the list): the stored stage is kept, never reset to 0
	if ($etape <= 0) $etape = $old_etape;
	$data = array(
		'Tag' => $etiq,
		'contact' => $contact,
		'email' => $email,
		'tel' => $tel,
		'mobile' => $mobil,
		'niveau' => $niveau,
		'poste' => $poste,
		'Department' => $Department,
		'responsable' => $responsable,
		'appreciation' => $appreciation,
		'apport_par' => $apport_par,
		'origine' => $origine,
		'salaire_demande' => $salaire_demande,
		'salaire_propose' => $salaire_propose,
		'date_disponible' => $date_disponible,
		'date_depot' => $date_depot,
		'resume' => $resume,
		'etape' => $etape,
		// No 'entity': an update must never move the record to another entity
	);
	if (!empty($nom)) $data['nom'] = $nom;
	if (!empty($prenom)) $data['prenom'] = $prenom;
	$isvalid = $candidature->update($id, $data);

	if ($isvalid > 0) {
		// Edited levels: ONE update with CASE (no query inside the loop), every value cast to int, and only the
		// level rows of this candidature in the current entity can change
		$levels_edit = GETPOST('levelededit', 'array');
		if (is_array($levels_edit) && !empty($levels_edit)) {
			$cases_major = array(); $cases_degree = array(); $cases_year = array(); $rowids = array();
			foreach ($levels_edit as $key => $value) {
				$rowid = (int) $key;
				if ($rowid <= 0) continue;
				$rowids[] = $rowid;
				$value = is_array($value) ? $value : array();
				$cases_major[]  = 'WHEN '.$rowid.' THEN '.(int) (isset($value['major']) ? $value['major'] : 0);
				$cases_degree[] = 'WHEN '.$rowid.' THEN '.(int) (isset($value['degree']) ? $value['degree'] : 0);
				$cases_year[]   = 'WHEN '.$rowid.' THEN '.(int) (isset($value['year']) ? $value['year'] : 0);
			}
			if (!empty($rowids)) {
				$sql = "UPDATE ".MAIN_DB_PREFIX."levels_candid";
				$sql .= " SET fk_major = CASE rowid ".implode(' ', $cases_major)." END";
				$sql .= ", fk_degree = CASE rowid ".implode(' ', $cases_degree)." END";
				$sql .= ", year = CASE rowid ".implode(' ', $cases_year)." END";
				$sql .= " WHERE rowid IN (".implode(',', $rowids).") AND fk_candidat = ".(int) $id." AND entity = ".(int) $conf->entity;
				$resql = $db->query($sql);
				if (!$resql) dol_syslog('sghr recruitment levels_candid update failed: '.$db->lasterror(), LOG_ERR);
			}
		}

		// New levels: ONE multi-row insert (no query inside the loop), every value cast to int
		$levels = GETPOST('leveled', 'array');
		$levels_values = array();
		if (is_array($levels)) {
			foreach ($levels as $value) {
				if (!is_array($value)) continue;
				// The default row left untouched (no degree and no major) is not a level: nothing is inserted for it.
				// Every "leveled" row is a new row (the stored ones come in "levelededit[rowid]").
				$sghrDegreeId = (int) (isset($value['degree']) ? $value['degree'] : 0);
				$sghrMajorId = (int) (isset($value['major']) ? $value['major'] : 0);
				if ($sghrDegreeId <= 0 && $sghrMajorId <= 0) continue;
				$levels_values[] = '('.(int) $id.','.$sghrMajorId.','.$sghrDegreeId.','.(int) (isset($value['year']) ? $value['year'] : 0).','.(int) $conf->entity.')';
			}
		}
		if (!empty($levels_values)) {
			$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'levels_candid (fk_candidat,fk_major,fk_degree,year,entity) VALUES '.implode(',', $levels_values);
			$resql = $db->query($sql);
			if (!$resql) dol_syslog('sghr recruitment levels_candid insert failed: '.$db->lasterror(), LOG_ERR);
		}

		// Removed levels: ONE delete (no query inside the loop), every rowid cast to int, and only the level rows
		// of this candidature in the current entity can be removed
		$dataremove = GETPOST('dataremove', 'intcomma');
		if (is_string($dataremove) && $dataremove !== '') {
			$rowids = array();
			foreach (explode(',', $dataremove) as $value) {
				$value = (int) $value;
				if ($value > 0) $rowids[] = $value;
			}
			if (!empty($rowids)) {
				$sql = 'DELETE FROM '.MAIN_DB_PREFIX.'levels_candid WHERE rowid IN ('.implode(',', $rowids).') AND fk_candidat = '.(int) $id.' AND entity = '.(int) $conf->entity;
				$resql = $db->query($sql);
				if (!$resql) dol_syslog('sghr recruitment levels_candid delete failed: '.$db->lasterror(), LOG_ERR);
			}
		}

		// Stage really changed: ONE event (a plain save logs nothing)
		if ($old_etape != $etape) {
			$typevent = ($etape > $old_etape) ? 'pass' : 'return';
			$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'candid_events (`event`,`fk_candidat`,`date`,`entity`) VALUES ("'.$typevent.'_'.$etape.'",'.(int) $id.',"'.date('Y-m-d H:i:s').'",'.(int) $conf->entity.')';
			$resql = $db->query($sql);
			if (!$resql) dol_syslog('sghr recruitment candid_events insert failed: '.$db->lasterror(), LOG_ERR);
		}
		header('Location: ./card.php?id='.(int) $id);
		exit;
	} else {
		// The SQL error is in the Dolibarr log (Candidate::update() reports it)
		dol_syslog('sghr recruitment candidate update failed: '.join(' | ', (array) $candidature->errors), LOG_ERR);
		header('Location: ./card.php?id='.(int) $id.'&update=0');
		exit;
	}
}



if($action == "edit"){

	// The form posts to card.php, never to $_SERVER['PHP_SELF'] (the browser can make it point anywhere); the
	// "create a contact / source / department" forms come back to this edit page
	$sghrCardUrl = dol_buildpath('/sghr/recruitment/candidates/card.php', 1);
	$sghrBackToEdit = urlencode($sghrCardUrl.'?action=edit&id='.(int) $id);
	// Degree and major dictionaries of the current entity, loaded once: the <select> of the level rows are built in memory
	$sghrDegrees = recrutement_degree_list();
	$sghrMajorsByDegree = recrutement_majors_by_degree();
	// Day/month/year value of a date picker for a stored date ('' when the date is empty)
	$sghrPickerDate = function ($value) use ($db) {
		$value = (string) $value;
		if ($value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') return '';
		return dol_print_date($db->jdate($value), '%d/%m/%Y');
	};

    print '<form method="post" action="card.php" enctype="multipart/form-data" class="formrecrutements" ><input type="hidden" name="token" value="'.newToken().'">';

    $candidature->fetch($id);
    $item = $candidature;
    // $departements = new departements($db);
    // $etiquette    = new Tag($db);
    // $origine      = new Source($db);
    // $contact      = new Contact($db);
    // $etapes       = new CandidateStage($db);
    // $user_        = new User($db);
    print '<input type="hidden" name="action" value="update" />';
    print '<input type="hidden" name="id" value="'.(int) $id.'" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';

    // if(empty($candidature->employe)){

    //     print '<a class="butAction" style="background-color:green !important;color:white !important; float: right;" data-id="'.(int) $item->rowid.'" id="cree_employe" >'.$langs->trans('cree_employe').'</a>';
    // }
    // if($candidature->employe && $item->refuse==0){
    //     print '<a class="butAction" style="background-color:green !important;color:white !important; float: right; " data-id="'.(int) $item->rowid.'" id="refuse" >'.$langs->trans('refuse').'</a>';
    // }
    // if($item->refuse){
    //     print '<a class="butAction" style="background-color:green !important;color:white !important; float: right; " data-id="'.(int) $item->rowid.'" id="relance" >'.$langs->trans('relance').'</a>';
    // }
    // print '<br><br>';
        
    $status=[1=>'Insuffisant',2=>'Satisfaisant',3=>'Bien',4=>$langs->trans('Très_bien'),5=>'Excellent'];
    // Nom & Tag
    print '<table class="border nc_table_" width="100%">';
            print '<tr>';
                print '<td colspan="2" class="alletapesrecru">';
                    $etapes->fetchAll(recrutement_entity_predicate('CandidateStage'));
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
                    // print_r($item->etapes);die();
                    $etapecandid = str_replace('<input type="radio" id="'.(int) $item->etape.'"', '<input type="radio" id="'.(int) $item->etape.'" checked ', $etapecandid);
                    print $etapecandid;
                print '</td>';
            print '</tr>';
    print '</table>';
    print '<table class="border nc_table_" width="100%">';
            // print '<tr>';
            //     print '<td colspan="" class="fieldrequired" style="width: 125px;">';
            //     print $langs->trans('sujet')."<br>";
            //     print '</td >';
            //     print '<td colspan="3" class="">';
            //     print '<input type="text" class="" required id="sujet" value="'.$item->sujet.'" style="padding:8px 0px 8px 8px; width:calc(100% - 15px)" name="sujet"  autocomplete="off"/>';
            //     print '</td >';
            // print '</tr>';
            print '<tr>';
                print '<td colspan="" class="fieldrequired" style="width: 125px;">';
                print $langs->trans('nom_candidat')."<br>";
                print '</td >';
                print '<td colspan="" class="" style="width:40%;">';
                if(empty($item->employe)){
                    print '<span>';
                        print '<span class="span_placeholder">'.$langs->trans("LastName").':</span>';
                        print ' <input type="text" class="" placeholder="'.$langs->trans("LastName").'" required id="nom_candidat" value="'.dol_escape_htmltag($item->nom).'" style="padding:8px 0px 8px 8px; width:35%" name="nom"  autocomplete="off"/>';
                    print ' </span>';

                    print '<b class="border_b"></b>';

                    print '<span>';
                        print '<span class="span_placeholder">'.$langs->trans("FirstName").':</span>';
                        print '<input type="text" class="" placeholder="'.$langs->trans("FirstName").'" required id="prenom_candidat" value="'.dol_escape_htmltag($item->prenom).'" style="padding:8px 0px 8px 8px; width:35%" name="prenom"  autocomplete="off"/>';
                    print '</span>';
                }else 
                    print '<span class="nom_complet">'.dol_escape_htmltag($item->prenom.' '.$item->nom).'</span>';
                print '</td>';
                print '<td colspan="" class="" style="width: 125px;">';
                print $langs->trans('Tag');
                print '</td >';
                print '<td >';
                print '<span class="etiquettesrecru">';
                print $candidature->select_etiquette($item->Tag,'Tag[]');
                print '</span>';
                print '</td>';
            print '</tr>';
    print '</table>';
    
    print '<div class="clear" style="margin-top: 4px;"></div>';

    // info
    print '<div class="fichecenter" >';
        print '<div class="fichehalfleft">';
            print '<table class="border nc_table_" width="100%">';
                print '<body>';
                    print '<tr>';
                        print '<td class="fieldrequired firsttd200px" style="text-align:left;">'.$langs->trans('contact').'</td>';
                        print '<td>';
                        print $candidature->select_contact($item->contact,'contact');
                        print '  <a href="'.dol_escape_htmltag(dol_buildpath('/contact/card.php', 1).'?action=create&backtopage='.$sghrBackToEdit).'">'.$langs->trans('cree_contact').'</a>';
                        print '</td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('email_contact').'</td>';
                        print '<td ><input type="text" class="" id="email" style="width:60%;min-width:150px; padding:8px 0px 8px 8px;" name="email" value="'.dol_escape_htmltag($candidature->email).'" autocomplete="off"/></td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('tel').'</td>';
                        print '<td ><input type="text" class="" id="tel" style="width:60%;min-width:150px; padding:8px 0px 8px 8px;" name="tel" value="'.dol_escape_htmltag($item->tel).'" autocomplete="off"/></td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('mobile').'</td>';
                        print '<td ><input type="text" class="" id="mobile" style="width:60%;min-width:150px; padding:8px 0px 8px 8px;" name="mobile" value="'.dol_escape_htmltag($item->mobile).'" autocomplete="off"/></td>';
                    print '</tr>';

                    // print '<tr>';
                    //     print '<td style="text-align:left;">'.$langs->trans('niveau').'</td>';
                    //     print '<td >'.$candidature->select_niveau($item->niveau).'</td>';
                    // print '</tr>';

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
                        // select_user(): first parameter is the SELECTED user (the legacy code sent the department id, so
                        // every save replaced the recruitment manager with the department id)
                        print $JobPosition->select_user((int) $item->responsable, 'responsable');
                        print '</td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td  style="text-align:left;">'.$langs->trans('appreciation').'</td>';
                        print '<td  style="">';
                            print '<div>';
                                print '<div class="rating">';

                                    $rating  ='<input type="radio" id="star5" name="appreciation" value="5" data-status="'.$langs->trans('Excellent').'" onchange="get_status_appreciation(this)" /><label  title="'.$langs->trans('Excellent').'" for="star5"></label>';
                                    $rating .='<input type="radio" id="star4" name="appreciation" value="4" data-status="'.$langs->trans('Très_bien').'" onchange="get_status_appreciation(this)" /><label  title="'.$langs->trans('Très_bien').'" for="star4"></label>';
                                    $rating .='<input type="radio" id="star3" name="appreciation" value="3" data-status="'.$langs->trans('Bien').'" onchange="get_status_appreciation(this)" /><label  title="'.$langs->trans('Bien').'" for="star3"></label>';
                                    $rating .='<input type="radio" id="star2" name="appreciation" value="2" data-status="'.$langs->trans('Satisfaisant').'" onchange="get_status_appreciation(this)" /><label title="'.$langs->trans('Satisfaisant').'" for="star2"></label>';
                                    $rating .='<input type="radio" id="star1" name="appreciation" value="1" data-status="'.$langs->trans('Insuffisant').'" onchange="get_status_appreciation(this)" /><label title="'.$langs->trans('Insuffisant').'" for="star1"></label>';

                                    $rating = str_replace('value="'.(int) $item->appreciation.'"', 'value="'.(int) $item->appreciation.'" checked', $rating);
                                    print $rating;
                                print '</div>';
                                // $color='red';
                                // if($item->appreciation>2){
                                //     $color='green';
                                // }
                                $status=[1=>$langs->trans('Insuffisant'),2=>$langs->trans('Satisfaisant'),3=>$langs->trans('Bien'),4=>$langs->trans('Très_bien'),5=>$langs->trans('Excellent')];
                                $clscolor = "redbg";
                                if((int) $item->appreciation > 2)
                                    $clscolor = "greenbg";
                                print '<div class="txt appreciationdetail '.$clscolor.'">';
                                    print isset($status[(int) $item->appreciation]) ? $status[(int) $item->appreciation] : '';
                                print '</div>';
                            print '</div>';
                        print '</td>';
                    print '</tr>';

                    if(GETPOST('id_origine', 'int')){
                        $id_origine = (int) GETPOST('id_origine', 'int');
                    }else
                        $id_origine=(int) $item->origine;

                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('origine').'</td>';
                        print '<td style="">';
                        print $candidature->select_origine($id_origine,'origine');
                        print '  <a href="'.dol_escape_htmltag(dol_buildpath('/sghr/recruitment/sources/card.php?action=add&backtopage='.$sghrBackToEdit, 1)).'">'.$langs->trans('cree_origine').'</a>';
                        print '</td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('apport_par').'</td>';
                        print '<td style=""><input type="text" name="apport_par" value="'.dol_escape_htmltag($item->apport_par).'" style="width:100%;" ></td>';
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
        print '<input type="hidden" name="dataremove" class="dataremove">';
            print '<thead>';
                print '<tr class="liste_titre" style="background-color:#e9eaed!important">';
                    print '<td style="text-align:center;" class="">'.$langs->trans('degrees').'</td>';
                    print '<td style="text-align:center;" class="">'.$langs->trans('majors').'</td>';
                    print '<td style="text-align:center;" class="">'.$langs->trans('Year').'</td>';
                    print '<td style="text-align:center;" class="width100"><a  id="add_major"><span class="fa fa-plus-circle valignmiddle btnTitle-icon"></span> '.$langs->trans('New').' </a></td>';
                print '</tr>';
            print '</thead>';
            print '<tbody id="tab_level">';
				// Levels of the candidature (current entity) listed in memory: no query inside the loop, the <select>
				// come from the dictionaries loaded once above
				$sql = 'SELECT * FROM '.MAIN_DB_PREFIX.'levels_candid where fk_candidat='.(int) $id.' AND entity = '.(int) $conf->entity;
				$resql = $db->query($sql);
				$sghrLevelRows = array();
				while ($resql && ($obj = $db->fetch_object($resql))) {
					$sghrLevelRows[] = $obj;
				}
				if ($resql) $db->free($resql);
				foreach ($sghrLevelRows as $obj) {
					$sghrLevelId = (int) $obj->rowid;
					print '<tr>';
						print '<td style="text-align:center;" class=""><select class="select_degrees" onchange="GetMajors(this)" name="levelededit['.$sghrLevelId.'][degree]">'.recrutement_degree_options((int) $obj->fk_degree, $sghrDegrees).'</select></td>';
						print '<td style="text-align:center;" class=""><select class="select_majors" name="levelededit['.$sghrLevelId.'][major]">'.recrutement_major_options((int) $obj->fk_major, (int) $obj->fk_degree, $sghrMajorsByDegree).'</select></td>';
						print '<td style="text-align:center;" ><input type="number" name="levelededit['.$sghrLevelId.'][year]" min="0" class="select_years maxwidth75imp" value="'.(int) $obj->year.'"></td>';
						print '<td style="text-align:center;" class="width50"><a class="deletelevel" data-id="'.$sghrLevelId.'" onclick="RemoveLevel(this)">'.img_delete().'</a></td>';
					print '</tr>';
				}
				if (empty($sghrLevelRows)) {
					print '<tr>';
						print '<td style="text-align:center;" class=""><select class="select_degrees" onchange="GetMajors(this)" name="leveled[0][degree]">'.recrutement_degree_options(0, $sghrDegrees).'</select></td>';
						print '<td style="text-align:center;" class=""><select class="select_majors" name="leveled[0][major]"></select></td>';
						print '<td style="text-align:center;"><input type="number" name="leveled[0][year]" min="0" class="select_years maxwidth75imp" value="'.date('Y').'"></td>';
						print '<td style="text-align:center;" class="width50"><a class="deletelevel"  onclick="DeleteLevel(this)">'.img_delete().'</a></td>';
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
                        print '<td style="text-align:left;" class="fieldrequired firsttd200px">'.$langs->trans('fonction').'</td>';
                        print '<td >';
                            print $JobPosition->select_postes((int) $item->poste, 'poste');
                        print '</td>';
                    print '</tr>';
                    if(GETPOST('id_departement', 'int')){
                        $id_departement = (int) GETPOST('id_departement', 'int');
                    }else
                        $id_departement=(int) $item->Department;
                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('Department').'</td>';
                        print '<td style="">';
                            print $JobPosition->select_departement($id_departement,'Department');
                            print '<a href="'.dol_escape_htmltag(dol_buildpath('/sghr/recruitment/departments/card.php?action=add&backtopage='.$sghrBackToEdit, 1)).'">'.$langs->trans('cree_departement').'</a>';
                        print '</td>';
                    print '</tr>';
					// Day/month/year value of the date picker (today when the stored date is empty, as before)
					$date_depot = $sghrPickerDate($item->date_depot);
					if ($date_depot === '') $date_depot = date('d/m/Y');
                    print '<tr>';
                        print '<td width="34%;" >'.$langs->trans('date_depot').'</td>';
                        print '<td ><input type="text" name="date_depot" value="'.$date_depot.'" class="datepickerncon" ></td>';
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
                        print '<td style="text-align:left;" class=" firsttd200px">'.$langs->trans('salaire_demande').'</td>';
                        print '<td ><input type="number" min="0" value="'.(float) $item->salaire_demande.'" name="salaire_demande" > </td>';
                    print '</tr>';

                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('salaire_propose').'</td>';
                        print '<td ><input type="number" min="0" value="'.(float) $item->salaire_propose.'" name="salaire_propose" > </td>';
                    print '</tr>';

					// Day/month/year value of the date picker ('' when the stored date is empty)
					$date_disponible = $sghrPickerDate($item->date_disponible);
                    print '<tr>';
                        print '<td style="text-align:left;">'.$langs->trans('date_disponible').'</td>';
                        print '<td>';
                            print '<input type="text" class="datepickerncon" value="'.$date_disponible.'" name="date_disponible" autocomplete="off" >';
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
                    // print '<textarea name="resume" style="width:calc(100% - 8px);">'.$item->resume.'</textarea>';
                    $doleditor = new DolEditor('resume', dol_htmlwithnojs((string) $item->resume, 1, 'restricthtml'), '', 140, 'dolibarr_notes', '', false, true, $conf->global->FCKEDITOR_ENABLE_PRODUCTDESC, ROWS_4, '90%');
                    print $doleditor->Create();
                print '</td>';
            print '</tr>';
        print '</tbody>';
    print '</table>';





    // Actions

    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" >';
            print '<br>';
            print '<a class="butAction" id="validatesumitbutton">'.$langs->trans('Validate').'</a>';
            print '<a href="./card.php?id='.(int) $id.'" class="butAction">'.$langs->trans('Cancel').'</a>';
            print '<input type="submit" value="'.$langs->trans('Validate').'" name="bouton" class="butAction" style="display:none;"/>';

            print '<span class="createemployrecrutbutt">';
                
                // if(empty($candidature->employe)){
                // print '<a class="butAction" style="" data-id="'.(int) $item->rowid.'" id="cree_employe" >'.$langs->trans('cree_employe').'</a>';
                // }
                if($item->refuse==0){
                print '<a class="butActionBTNC butActionDelete" style="float: right;" data-id="'.(int) $item->rowid.'" id="refuse" >'.$langs->trans('refuse').'</a>';
                }
                if($item->refuse){
                print '<a class="butAction" style="; " data-id="'.(int) $item->rowid.'" id="relance" >'.$langs->trans('relance').'</a>';
                }
            print '</span>';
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
        $( ".datepicker" ).datepicker({
            dateFormat: 'dd/mm/yy'
        });
        
    });
    function get_etiquette(opt) {
        $color=$(opt).data('color');
        $name=$(opt).data('name');
    }
    // function get_status(input) {
    //     $status=$(input).data('status');
    //     $id=$(input).val();
    //     console.log($id);
    //     $('.txt').css('background-color','red');
    //     if($id > 2){
    //         $('.txt').css('background-color','green');
    //     }
    //     $('.txt').html($status);
    // }

</script>

