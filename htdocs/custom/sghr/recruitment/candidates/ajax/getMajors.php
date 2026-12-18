<?php
if (!defined('NOTOKENRENEWAL'))  define('NOTOKENRENEWAL', 1);

	$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
	if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php");       // For root directory
	if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // For "custom" 
	if (! $res) { die('Include of main fails'); }
	// Entry gate, first statement after the loader: module enabled, internal user with the recruitment read right
	if (!isModEnabled('sghr') || empty($user->id) || !empty($user->socid) || (!$user->admin && !$user->hasRight('sghr', 'rec', 'read'))) accessforbidden();
	dol_include_once('/sghr/lib/sghr.lib.php');    // verifyToken() used by the CSRF check below
	dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');    // recrutement_majors_by_degree(): the one query of this endpoint

	// POST AJAX endpoint (caller recruitment.js.php GetMajors() sends the session token): refuse a missing/invalid CSRF token
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyToken(GETPOST('token', 'aZ09'))) {
		$langs->load('sghr@sghr');
		setEventMessages($langs->trans('InvalidToken'), null, 'errors');
		http_response_code(403);
		exit;
	}


	// Majors of the requested degree as plain values: the caller (recruitment.js.php GetMajors()) builds its <option>
	// elements from this list and inserts the labels as text. The JSON_HEX_* flags keep the answer inert even when a
	// browser reads it as markup. The list comes from one entity-filtered query.
	$fk_degree = (int) GETPOST('fk_degree', 'int');
	$data = array();
	if ($fk_degree > 0) {
		$majorsByDegree = recrutement_majors_by_degree();
		if (isset($majorsByDegree[$fk_degree])) {
			foreach ($majorsByDegree[$fk_degree] as $majorRow) {
				$data[] = array('value' => (int) $majorRow->rowid, 'label' => (string) $majorRow->label);
			}
		}
	}
	$json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	header('Content-Type: application/json');
	header('X-Content-Type-Options: nosniff');
	if ($json === false) {
		// A label the encoder refuses (invalid UTF-8): an explicit error instead of a partial list the form would save
		http_response_code(500);
		$json = '{"error":"encode"}';
	}
	echo $json;