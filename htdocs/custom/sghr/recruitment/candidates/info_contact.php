<?php

// Ajax target: keeps the session token of the calling page stable (callers send currentToken()).
if (!defined('NOTOKENRENEWAL'))  define('NOTOKENRENEWAL', 1);

	$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
	if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
	if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom"
if (! $res) { die('Include of main fails'); }

// Security hardening: a bare login is never enough. Every call needs the recruitment read right, a POST and a valid
// CSRF token (the read action included, and before anything is read or written), every state-changing action also
// needs the write right (plus the core user management right for the two user actions), and every id is cast to int.
dol_include_once('/sghr/lib/sghr.lib.php');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');    // recrutement_csrf_fail(), needed by the CSRF check below
if (!isModEnabled('sghr') || (empty($user->id) || $user->socid > 0) || (!$user->admin && !sghr_user_has_right($user, 'rec->read'))) accessforbidden();
$langs->load('sghr@sghr');    // InvalidToken
$langs->load('errors');
$langs->load('users');
$action_ = GETPOST('action_', 'aZ09');
$request_method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
$isWrite  = in_array($action_, array('cree_employe', 'refuse', 'relance', 'arreter', 'finaliser', 'lancer', 'change_etat'), true);
$isDelete = ($action_ === 'delete_user');
// Callers of these two actions parse the answer as JSON.
$jsonAnswer = in_array($action_, array('get_contact', 'change_etat'), true);

// Refused call (unknown action, bad token, record out of reach): an error text only, JSON for the callers that parse JSON.
$refuse = function ($message) use ($jsonAnswer) {
	if ($jsonAnswer) {
		header('Content-Type: application/json');
		echo json_encode(array('error' => $message));
	} else {
		print dol_escape_htmltag($message);
	}
	exit;
};

// Unknown action: nothing is read nor written.
if (!$isWrite && !$isDelete && $action_ !== 'get_contact') $refuse($langs->trans('ErrorBadParameters'));

// CSRF: every action, the read-only one included, must come from a POST carrying the token of the session.
if ($request_method !== 'POST' || !verifyToken(GETPOST('token', 'aZ09'))) {
	// Ajax endpoint: report through the session flash messages and answer with an error (no bare die()).
	recrutement_csrf_fail();
	$refuse($langs->trans('InvalidToken'));
}

// Rights per action (the recruitment read right is the entry gate above).
if ($isWrite && !$user->admin && !sghr_user_has_right($user, 'rec->write')) accessforbidden();
if ($isDelete && !$user->admin && !sghr_user_has_right($user, 'rec->write')) accessforbidden();
// The two user actions also need the core user management right (hasRight() accepts the old "creer"/"supprimer" names).
$canCreateUser = $user->admin || $user->hasRight('user', 'user', 'write') || $user->hasRight('user', 'user', 'creer');
$canDeleteUser = $user->admin || $user->hasRight('user', 'user', 'delete') || $user->hasRight('user', 'user', 'supprimer');
if ($action_ === 'cree_employe' && !$canCreateUser) accessforbidden();
if ($isDelete && !$canDeleteUser) accessforbidden();

	require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';

	dol_include_once('/sghr/recruitment/class/CandidateStage.class.php');
	dol_include_once('/sghr/recruitment/class/Candidate.class.php');
	dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');
	dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
	dol_include_once('/core/class/html.form.class.php');

	// dol_include_once('/contact/class/contact.class.php');

	$poste = new JobPosition($db);
	$contact = new Contact($db);
	$candidature = new Candidate($db);
	$etape = new CandidateStage($db);
	$id=(int) GETPOST('id', 'int');
	$id_=(int) GETPOST('id_', 'int');
	if($action_ == 'cree_employe'){
		// Every write works on a record loaded first, with the entity-filtered fetch of the class.
		if ($id_ <= 0 || $candidature->fetch($id_) <= 0) $refuse($langs->trans('ErrorRecordNotFound'));
		if ((int) $candidature->poste > 0) $poste->fetch((int) $candidature->poste);
		$data = '';
		$msg = 'Les étapes de candidature incomplètes';
		$type_msg = 'errors';
		$user_ = new User($db);
		$name = explode(' ', (string) $candidature->nom);
		$user_->login = isset($name[0]) ? $name[0] : '';
		$user_->lastname = isset($name[0]) ? $name[0] : '';
		$user_->firstname = isset($name[1]) ? $name[1] : '';
		$user_->email = $candidature->email;
		$user_->job = $poste->label;
		$user_->office_phone = $candidature->tel;
		$user_->user_mobile = $candidature->mobile;
		$user_->fk_user = (int) $candidature->responsable;

		if((int) $candidature->etape == 5 && $canCreateUser){
			$employe = $user_->create($user);
			if($employe > 0){
				$candidature->update($id_, array('employe' => $employe));
				$msg = 'L\'employé a été créé avec succès';
				$type_msg = 'warnings';
				// Same literal as the other actions: the caller (candidates/card.php) compares the answer with 'Ok'
				$data = 'Ok';
			}
			else{
				$msg='Erreur';
				$type_msg='errors';
				$data='Erreur';
			}
		}
		if($data == ''){
			$type_msg='errors';
			$msg='Les étapes de candidature incomplètes';
		}
		setEventMessages($msg, null, $type_msg);
		echo $data;

	}

	if($action_ == 'refuse'){
		$data = 'Ko';
		if ($id_ > 0 && $candidature->fetch($id_) > 0 && $candidature->update($id_, array('refuse' => 1)) > 0) $data = 'Ok';
		echo $data;
	}

	if($action_ == 'relance'){
		$data = 'Ko';
		if ($id_ > 0 && $candidature->fetch($id_) > 0 && $candidature->update($id_, array('refuse' => 0)) > 0) $data = 'Ok';
		echo $data;
	}

	if($action_ == 'arreter'){
		$poste_id=(int) GETPOST('poste', 'int');
		if ($poste_id <= 0 || $poste->fetch($poste_id) <= 0) $refuse($langs->trans('ErrorRecordNotFound'));
		$error = $poste->update($poste_id, array('status' => 'Recrutementarrete'));
		if($error > 0){
			setEventMessages('Le recrutement est arrêté pour ce poste', null);
			$data='Ok';
		}
		else{
			setEventMessages('Erreur', null, 'errors');
			$data='Ko';
		}
		echo $data;
	}

	if($action_ == 'finaliser'){
		$poste_id=(int) GETPOST('poste', 'int');
		if ($poste_id <= 0 || $poste->fetch($poste_id) <= 0) $refuse($langs->trans('ErrorRecordNotFound'));
		$data='';
		$candidature->fetchAll('','',0,0,' AND poste = '.$poste_id.' AND etape = 5');
		$nb=count($candidature->rows);
		if($nb>0){
			if ($poste->update($poste_id, array('status' => 'Recrutementfinalise')) > 0) {
				$data='Ok';
				setEventMessages('Le poste est finalisé', null, 'mesgs');
			} else {
				setEventMessages('Erreur', null, 'errors');
			}
		}
		else{
			setEventMessages('Aucun candidat signé une contrat', null, 'warnings');
		}

		echo $data;
	}

	if($action_ == 'lancer'){
		$poste_id=(int) GETPOST('poste', 'int');
		if ($poste_id <= 0 || $poste->fetch($poste_id) <= 0) $refuse($langs->trans('ErrorRecordNotFound'));
		$error = $poste->update($poste_id, array('status' => 'Recrutementencours'));
		if($error > 0){
			setEventMessages('Le recrutement est relancé pour ce poste', null, 'mesgs');
			$data='Ok';
		}
		else{
			setEventMessages('Erreur', null, 'errors');
			$data='Ko';
		}
		echo $data;
	}


	if($action_ == 'get_contact'){
		// IDOR hardening: a bare rec->read right only discloses a contact that is linked to a candidature
		// (llx_Candidate.contact of the current entity). Users allowed to read third-party contacts anyway
		// (core societe->lire right) or admins keep access to any contact id.
		$data = array();
		$allowed = false;
		if ($id > 0) {
			if (!empty($user->admin) || $user->hasRight('societe', 'lire')) {
				$allowed = true;
			} else {
				$allowed = ($candidature->fetchAll('', '', 1, 0, ' AND contact = '.$id) > 0);
			}
		}
		// The contact must also belong to the entities of the current user.
		if ($allowed && $contact->fetch($id) > 0 && in_array((int) $contact->entity, array_map('intval', explode(',', getEntity('contact'))), true)) {
			$data = array('email' => $contact->email, 'tel' => $contact->phone_pro, 'mobil' => $contact->phone_mobile);
		}
	 	echo json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	}
	//fiche_employe
	$id_candidature = (int) GETPOST('id_candidature', 'int');
	if($action_ == 'delete_user'){
		if ($id_candidature <= 0 || $candidature->fetch($id_candidature) <= 0) $refuse($langs->trans('ErrorRecordNotFound'));
		$msg = '';
		$employe = new User($db);
		$id_employe = (int) $candidature->employe;
		// Deletion is refused (nothing is written) by the same guards as the core user card: nobody deletes himself,
		// an admin only by an admin, a superadmin only by a superadmin, and only a user of the entities of the caller.
		$refused = '';
		if ($id_employe <= 0 || $employe->fetch($id_employe) <= 0) {
			$refused = $langs->trans('ErrorRecordNotFound');
		} elseif ($id_employe == (int) $user->id) {
			$refused = $langs->trans('NotAuthorized');
		} elseif (!in_array((int) $employe->entity, array_map('intval', explode(',', getEntity('user'))), true)) {
			$refused = $langs->trans('NotAuthorized');
		} elseif ($employe->admin && empty($user->admin)) {
			// If user to delete is an admin user and if logged user is not admin, we deny the operation.
			$refused = $langs->trans('OnlyAdminUsersCanDeleteAdminUsers');
		} elseif ($employe->admin && empty($employe->entity) && !empty($user->entity)) {
			// If user to delete is a superadmin user (admin + entity = 0) and logged user is not a superadmin, we deny the operation.
			$refused = $langs->trans('OnlySuperAdminUsersCanDeleteSuperAdminUsers');
		}
		if ($refused !== '') {
			setEventMessages($refused, null, 'errors');
			echo $msg;
			exit;
		}
		$employe->oldcopy = clone $employe;    // as the core user card does before the delete
		$result = $employe->delete($user);
		if($result < 0){
			$langs->load("errors");
			setEventMessages($langs->trans('ErrorUserCannotBeDelete'), null, 'errors');
		}else{
			$candidature->update($id_candidature, array('employe' => 0));
			$msg='Ok';
		}
		echo $msg;
	}
	if($action_ == 'change_etat'){
		$id_candidat=(int) GETPOST('id_candidat', 'int');
		$id_etat=(int) GETPOST('id_etat', 'int');
		$data = '';
		if ($id_candidat > 0 && $candidature->fetch($id_candidat) > 0 && $candidature->update($id_candidat, array('etape' => $id_etat)) > 0) {
			$etape->fetch($id_etat);
			// The colour goes into a CSS value on the caller pages: it is answered only when it is a plain #RRGGBB colour
			$color = isset($etape->color) ? (string) $etape->color : '';
			$data = array('color' => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : null, 'id_candidat' => $id_candidat);
		}
	 	echo json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	}

exit;
?>