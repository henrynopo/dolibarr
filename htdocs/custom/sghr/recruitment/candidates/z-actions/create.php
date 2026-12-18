<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');
// The lib of the recrutement_* helpers used below is included explicitly (never through a class loading it)
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');
// Fragment of candidates/card.php: "create" handler (POST) and "add a candidate" form.
// It is only included by the controller, after its access and CSRF checks: never open it directly.

if ($action == 'create' && $request_method === 'POST') {

	// Dictionary / foreign keys: a positive rowid, or '' (Candidate::create() then keeps the column default)
	$sghrIdOrEmpty = function ($paramname) {
		$value = GETPOST($paramname, 'int');
		return $value > 0 ? $value : '';
	};
	// Amount: digits with a dot (the field is a number input); blanks and thousands separators are ignored,
	// anything else is 0. The result is a plain decimal text, the only form Candidate::create() writes unquoted.
	$sghrAmount = function ($paramname) {
		$raw = str_replace(array(' ', ','), '', GETPOST($paramname, 'alpha'));
		if ($raw === '' || !is_numeric($raw)) return '0';
		return number_format(max(0, (float) $raw), 2, '.', '');
	};
	// Free text of a form field: the request value as a string, or '' when it is not one (an array would break the SQL escaping)
	$sghrRequestText = function ($paramname, $check = 'alphanohtml') {
		$value = GETPOST($paramname, $check);
		return is_string($value) ? trim($value) : '';
	};

	$etape = (int) GETPOST('etape', 'int');
	$nom = $sghrRequestText('nom', 'alphanohtml');
	$prenom = $sghrRequestText('prenom', 'alphanohtml');
	// Tags: an array of dictionary rowids (a scalar "Tag" is ignored: implode() on a string is a fatal error)
	$Tag = GETPOST('Tag', 'array:int');
	$tagIds = array();
	if (is_array($Tag)) {
		foreach ($Tag as $tagId) {
			if ((int) $tagId > 0) $tagIds[] = (int) $tagId;
		}
	}
	$etiq = implode(",", $tagIds);

	$contact = $sghrIdOrEmpty('contact');
	$email = $sghrRequestText('email', 'alphanohtml');
	$tel = $sghrRequestText('tel', 'alphanohtml');
	$mobil = $sghrRequestText('mobile', 'alphanohtml');
	$niveau = $sghrRequestText('niveau', 'alphanohtml');

	$Department = $sghrIdOrEmpty('Department');
	$poste = (int) GETPOST('poste', 'int');

	$responsable = $sghrIdOrEmpty('responsable');
	// Appreciation: 1 to 5 stars
	$appreciation = max(0, min(5, (int) GETPOST('appreciation', 'int')));
	if (empty($appreciation)) $appreciation = '';
	$apport_par = $sghrRequestText('apport_par', 'alphanohtml');
	$origine = $sghrIdOrEmpty('origine');
	$salaire_propose = $sghrAmount('salaire_propose');
	$salaire_demande = $sghrAmount('salaire_demande');
	// Day/month/year dates of the date pickers, null when absent or invalid (a DATE column refuses '' in strict mode;
	// recrutement_sql_date() casts its argument, so the request value is filtered here and only a string reaches it)
	$date_disponible = recrutement_sql_date($sghrRequestText('date_disponible', 'alphanohtml'));
	$date_depot = recrutement_sql_date($sghrRequestText('date_depot', 'alphanohtml'));
	if ($date_disponible === '') $date_disponible = null;
	if ($date_depot === '') $date_depot = null;
	// Rich text: sanitised by the request filter, escaped by Candidate::create() (never addslashes/escape here)
	$resume = GETPOST('resume', 'restricthtml');

	$levels = GETPOST('leveled', 'array');
	$insert = array(
		// 'sujet'             =>  $sujet,
		'nom'               =>  $nom,
		'prenom'            =>  $prenom,
		'Tag'               =>  $etiq,
		'contact'           =>  $contact,
		'email'             =>  $email,
		'tel'               =>  $tel,
		'mobile'            =>  $mobil,
		'niveau'            =>  $niveau,
		'poste'             =>  $poste,
		'Department'        =>  $Department,
		'responsable'       =>  $responsable,
		'appreciation'      =>  $appreciation,
		'apport_par'        =>  $apport_par,
		'origine'           =>  $origine,
		'salaire_demande'   =>  $salaire_demande,
		'salaire_propose'   =>  $salaire_propose,
		'date_disponible'   =>  $date_disponible,
		'date_depot'        =>  $date_depot,
		'resume'            =>  $resume,
		'etape'             =>  $etape,
		// The record is always created in the current entity (never a value coming from the request)
		'entity'            =>  (int) $conf->entity,
	);
	$avance = $candidature->create(1, $insert);
	// If no SQL error we redirect to the request card
	if ($avance > 0) {
		// Levels of the new candidate: ONE multi-row insert (no query inside the loop), every value cast to int
		$levels_values = array();
		if (is_array($levels)) {
			foreach ($levels as $value) {
				if (!is_array($value)) continue;
				// The default row left untouched (no degree and no major) is not a level: nothing is inserted for it.
				$sghrDegreeId = (int) (isset($value['degree']) ? $value['degree'] : 0);
				$sghrMajorId = (int) (isset($value['major']) ? $value['major'] : 0);
				if ($sghrDegreeId <= 0 && $sghrMajorId <= 0) continue;
				$levels_values[] = '('.(int) $avance.','.$sghrMajorId.','.$sghrDegreeId.','.(int) (isset($value['year']) ? $value['year'] : 0).','.(int) $conf->entity.')';
			}
		}
		if (!empty($levels_values)) {
			$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'levels_candid (fk_candidat,fk_major,fk_degree,year,entity) VALUES '.implode(',', $levels_values);
			$resql = $db->query($sql);
			if (!$resql) {
				dol_syslog('sghr recruitment levels_candid insert failed: '.$db->lasterror(), LOG_ERR);
			}
		}
		$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'candid_events (`event`,`fk_candidat`,`date`,`entity`) VALUES ("pass_'.$etape.'",'.(int) $avance.',"'.date('Y-m-d H:i:s').'",'.(int) $conf->entity.')';
		$resql = $db->query($sql);
		if (!$resql) {
			dol_syslog('sghr recruitment candid_events insert failed: '.$db->lasterror(), LOG_ERR);
		}
		header('Location: ./card.php?id='.(int) $avance);
		exit;
	}
	else {
		// The database error stays in the Dolibarr log (Candidate::create() reports it): never in a URL
		dol_syslog('sghr recruitment candidate create failed: '.join(' | ', (array) $candidature->errors), LOG_ERR);
		setEventMessages($langs->trans('ErrorSQL'), null, 'errors');
		header('Location: card.php?action=add');
		exit;
	}
}

if ($action == "add") {

	// This page (never $_SERVER['PHP_SELF'], which the browser can make point anywhere) and the URL the
	// "create contact / source / department" forms come back to
	$sghrCardUrl = dol_buildpath('/sghr/recruitment/candidates/card.php', 1);
	$sghrBackToAdd = urlencode($sghrCardUrl.'?action=add');
	// Degree dictionary loaded once (the <select> of the level rows is built in memory)
	$sghrDegrees = recrutement_degree_list();

	print '<form method="post" action="card.php" enctype="multipart/form-data" class="formrecrutements"><input type="hidden" name="token" value="'.newToken().'">';

	$etapes = new CandidateStage($db);

	print '<input type="hidden" name="action" value="create" />';
	print '<input type="hidden" name="page" value="'.(int) $page.'" />';

	// Nom & Tag
	print '<table class="border nc_table_" width="100%">';
		print '<tbody>';

		print '<tr>';
		print '<td colspan="2" class="alletapesrecru">';
	$etapes->fetchAll();
	$nb = count($etapes->rows);
	$etapecandid = '';
	for ($i = 0; $i < $nb; $i++) {
		$etap = $etapes->rows[$i];
		$etapecandid .= '<label class="etapes" >';
		$etapecandid .= '<input type="radio" id="sghrstage'.(int) $etap->rowid.'"'.($i === 0 ? ' checked' : '').' style="display:none;" value="'.(int) $etap->rowid.'" name="etape" class="etapes">';
		$etapecandid .= ' <span class="radio"></span>';
		$etapecandid .= '<span style="font-size:14px"> '.dol_escape_htmltag($langs->trans($etap->label)).'</span>';
		$etapecandid .= '</label>';
	}
	// (The first stage is the one proposed)
	print $etapecandid;
		print '</td>';
		print '</tr>';

print '</table>';
print '<table class="border nc_table_" width="100%">';

		print '<tr>';
			print '<td colspan="" class="fieldrequired" style="width: 125px;">';
			print $langs->trans('nom_candidat')."<br>";
			print '</td >';
			print '<td colspan="" class="" style="max-width: 600px;width: 40%;">';
				print '<span>';
				print '<span class="span_placeholder">'.$langs->trans("LastName").':</span>';
				print ' <input type="text" required id="nom_candidat" style="padding:8px 0px 8px 8px; width:35%" name="nom"  autocomplete="off"/>';
			print ' </span>';

			print '<b class="border_b"></b>';

			print '<span>';
				print '<span class="span_placeholder">'.$langs->trans("FirstName").':</span>';
			print '<input type="text" required id="prenom_candidat" style="padding:8px 0px 8px 8px; width:35%" name="prenom"  autocomplete="off"/>';
			print '</span>';
		print '</td>';
		print '<td colspan="" class="" style="width: 125px;">';
		print $langs->trans('Tag');
		print '</td >';
		print '<td >';
		print '<span class="etiquettesrecru">';
		print $candidature->select_etiquette(0, 'Tag[]');
		print '</span>';
		print '</td>';
	print '</tr>';
print '</table>';

print '<div class="clear" style="margin-top: 4px;"></div>';

// info
print '<div class="fichecenter" >';
	print '<div class="fichehalfleft">';
		print '<table class="border nc_table_" width="100%">';
			print '<tbody>';
				print '<tr>';
				print '<td class="fieldrequired firsttd200px" style="text-align:left;">'.$langs->trans('contact').'</td>';
				print '<td>';
				print $candidature->select_contact(0, 'contact');
				print '  <a href="'.dol_escape_htmltag(dol_buildpath('/contact/card.php', 1).'?action=create&backtopage='.$sghrBackToAdd).'">'.$langs->trans('cree_contact').'</a>';
				print '</td>';
			print '</tr>';

			print '<tr>';
			print '<td style="text-align:left;">'.$langs->trans('email_contact').'</td>';
			print '<td ><input type="text" class="" id="email" style="width:60%;min-width:150px; padding:8px 0px 8px 8px;" name="email"  autocomplete="off"/></td>';
			print '</tr>';

			print '<tr>';
			print '<td style="text-align:left;">'.$langs->trans('tel').'</td>';
			print '<td ><input type="text" class="" id="tel" style="width:60%;min-width:150px; padding:8px 0px 8px 8px;" name="tel"  autocomplete="off"/></td>';
			print '</tr>';

			print '<tr>';
			print '<td style="text-align:left;">'.$langs->trans('mobile').'</td>';
			print '<td ><input type="text" class="" id="mobile" style="width:60%;min-width:150px; padding:8px 0px 8px 8px;" name="mobile" autocomplete="off"/></td>';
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
				print '<td style="">'.$JobPosition->select_user(0, 'responsable').'</td>';
			print '</tr>';

				print '<tr>';
				print '<td  style="text-align:left;">'.$langs->trans('appreciation').'</td>';
				print '<td  style="text-align:left;">';
					print '<div>';
						print '<div class="rating">';
						print '<input type="radio" id="star5" name="appreciation" value="5" data-status="'.$langs->trans('Excellent').'" onchange="get_status_appreciation(this)" /><label  title="Excellent" for="star5"></label>';

							print '<input type="radio" id="star4" name="appreciation" value="4" data-status="'.$langs->trans('Très_bien').'" onchange="get_status_appreciation(this)" /><label  title="'.$langs->trans('Très_bien').'" for="star4"></label>';

							print '<input type="radio" id="star3" name="appreciation" value="3" data-status="'.$langs->trans('Bien').'" checked onchange="get_status_appreciation(this)" /><label for="star3" title="'.$langs->trans('Bien').'"></label>';

							print '<input type="radio" id="star2" name="appreciation" value="2" data-status="'.$langs->trans('Satisfaisant').'"  onchange="get_status_appreciation(this)" /><label for="star2" title="'.$langs->trans('Satisfaisant').'"></label>';

							print '<input type="radio" id="star1" name="appreciation" value="1" data-status="'.$langs->trans('Insuffisant').'" onchange="get_status_appreciation(this)" /><label title="'.$langs->trans('Insuffisant').'" for="star1"></label>';
						print '</div>';
						$status = array(1 => $langs->trans('Insuffisant'), 2 => $langs->trans('Satisfaisant'), 3 => $langs->trans('Bien'), 4 => $langs->trans('Très_bien'), 5 => $langs->trans('Excellent'));
						print '<div class="txt appreciationdetail greenbg">';
							print dol_escape_htmltag($status[3]);
						print '</div>';

					print '</div>';
				print '</td>';
			print '</tr>';

				print '<tr>';
				print '<td style="text-align:left;">'.$langs->trans('origine').'</td>';
				print '<td style="">';
				$id_org = (int) GETPOST('id_origine', 'int');
				print $candidature->select_origine($id_org, 'origine');
				print '  <a href="'.dol_escape_htmltag(dol_buildpath('/sghr/recruitment/sources/card.php?action=add&backtopage='.$sghrBackToAdd, 1)).'">'.$langs->trans('cree_origine').'</a>';
				print '</td>';
			print '</tr>';

				print '<tr>';
				print '<td style="text-align:left;">'.$langs->trans('apport_par').'</td>';
				print '<td style=""><input type="text" name="apport_par" style="width:100%;" ></td>';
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
				print '<td style="text-align:center;" class="width100"><a  id="add_major"><span class="fa fa-plus-circle valignmiddle btnTitle-icon"></span> '.$langs->trans('New').' </a></td>';
			print '</tr>';
		print '</thead>';
		print '<tbody id="tab_level">';
			print '<tr>';
				print '<td style="text-align:center;" class=""><select class="maxwidth75imp select_degrees" onchange="GetMajors(this)" name="leveled[0][degree]">'.recrutement_degree_options(0, $sghrDegrees).'</select></td>';
				print '<td style="text-align:center;" class=""><select class="maxwidth75imp select_majors" name="leveled[0][major]"></select></td>';
				print '<td style="text-align:center;" ><input type="number" name="leveled[0][year]" min="0" class="select_years maxwidth75imp" value="'.date('Y').'"></td>';
				print '<td style="text-align:center;" class="width50"><a class="deletelevel" onclick="DeleteLevel(this)">'.img_delete().'</a></td>';
			print '</tr>';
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
			print '<tbody>';
				print '<tr>';
				print '<td style="text-align:left;" class="fieldrequired firsttd200px">'.$langs->trans('fonction').'</td>';
				print '<td >';
					print $JobPosition->select_postes(0, 'poste');
				print '</td>';
			print '</tr>';
			print '<tr>';
			print '<td style="text-align:left;">'.$langs->trans('Department').'</td>';
			print '<td style="text-align:left;">';
			$id_dep = (int) GETPOST('id_departement', 'int');
			print $JobPosition->select_departement($id_dep, 'Department');
			print '<a href="'.dol_escape_htmltag(dol_buildpath('/sghr/recruitment/departments/card.php?action=add&backtopage='.$sghrBackToAdd, 1)).'">'.$langs->trans('cree_departement').'</a>';
			print '</td>';
		print '</tr>';
		print '<tr>';
			print '<td >'.$langs->trans('date_depot').'</td>';
			print '<td ><input type="text" name="date_depot" value="'.date('d/m/Y').'" class="datepickerncon" ></td>';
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
		print '<tbody>';

			print '<tr>';
			print '<td style="text-align:left;" class=" firsttd200px">'.$langs->trans('salaire_demande').'</td>';
			print '<td ><input type="number" min="0" step="0.01" value="0" name="salaire_demande" > </td>';
			print '</tr>';

			print '<tr>';
			print '<td style="text-align:left;">'.$langs->trans('salaire_propose').'</td>';
			print '<td ><input type="number" min="0" step="0.01" name="salaire_propose" > </td>';
			print '</tr>';

			print '<tr>';
			print '<td style="text-align:left;">'.$langs->trans('date_disponible').'</td>';
			print '<td>';
				print '<input type="text" class="datepickerncon" value="'.date('d/m/Y').'" name="date_disponible" autocomplete="off" >';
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

print '<br>';
// Description
print '<table class="border nc_table_" width="100%">';
	print '<tbody>';
		print '<tr>';
		print '<td style="width:180px;text-align:left;vertical-align: top;" >'.$langs->trans('resume').'</td>';
		print '<td >';
			$doleditor = new DolEditor('resume', '', '', 140, 'dolibarr_notes', '', false, true, $conf->global->FCKEDITOR_ENABLE_PRODUCTDESC, ROWS_4, '90%');
			print $doleditor->Create();
		print '</td>';
		print '</tr>';
	print '</tbody>';
print '</table>';

// Actions
	print '<table class="" width="100%">';
		print '<tr>';
			print '<td colspan="2" align="center">';
			print '<br>';
			print '<input type="submit" value="'.$langs->trans('Validate').'" name="bouton" class="butAction"/>';
			print '<a href="./index.php?page='.(int) $page.'" class="butAction">'.$langs->trans('Cancel').'</a>';
			print '<input type="submit" value="'.$langs->trans('Validate').'" name="bouton" class="butAction" style="display: none;;"/>';
		print '</tr>';
	print '</table>';

print '</form>';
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
		console.log($('li').attr('title')=='Manager');
		console.log($color);
		console.log($name);
	}
	function get_status(input) {
		$status=$(input).data('status');
		$id=$(input).val();
		console.log($id);
		$('.txt').css('display','block');
		$('.txt').css('background-color','red');
		if($id > 2){
			$('.txt').css('background-color','green');
		}
		$('.txt').html($status);
	}
</script>
