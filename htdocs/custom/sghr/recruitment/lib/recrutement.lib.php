<?php
/* <one line to give the program's name and a brief idea of what it does.>
 * Copyright (C) 2015 ATM Consulting <support@atm-consulting.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

/**
 *	\file		lib/recrutement.lib.php
 *	\ingroup recruitment
 *	\brief		This file is an example module library
 *				Put some comments here
 */

function menu_candidature($id)
{
    global $langs, $conf, $db;
    $langs->load("recruitment@sghr");
    dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
    dol_include_once('/sghr/recruitment/class/Candidate.class.php');

    $id = (int) $id;
    $h = 0;
    $head = array();
    $candidature = new Candidate($db);
    $candidature->fetch($id);
    // Never the raw request URI in a link: the general tab is rebuilt from the int-cast id (the card page alone without one)
    $link = dol_buildpath("/sghr/recruitment/candidates/card.php", 2);
    if(!empty($id))
        $link = dol_buildpath("/sghr/recruitment/candidates/card.php?id=".$id,2);

        $head[$h][0] = $link;
        $head[$h][1] = $langs->trans("general");
        $head[$h][2] = 'general';
        $h++;

        if(!empty($id)){
            $head[$h][0] = dol_buildpath("/sghr/recruitment/cv/index.php?candidature=".$id,2);
            $head[$h][1] = $langs->trans("cv");
            $head[$h][2] = 'cv';
            $h++;
            $head[$h][0] = dol_buildpath("/sghr/recruitment/candidates/events.php?id_candid=".$id,2);
            $head[$h][1] = $langs->trans("Events_candid");
            $head[$h][2] = 'events';
            $h++;
        }
        if($candidature->employe){
            $head[$h][0] = dol_buildpath("/sghr/recruitment/candidates/fiche_employe.php?candidature=".$id,2);
            $head[$h][1] = $langs->trans("fiche_employe");
            $head[$h][2] = 'fiche_employe';
            $h++;
        }

    return $head;
}


function menu_poste($id)
{
    global $langs, $conf, $db;
    $langs->load("recruitment@sghr");
    dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
    dol_include_once('/sghr/recruitment/class/Candidate.class.php');

    $id = (int) $id;
    $h = 0;
    $head = array();

        $head[$h][0] = dol_buildpath("/sghr/recruitment/card.php?id=".$id,2);
        $head[$h][1] = $langs->trans("general");
        $head[$h][2] = 'general';
        $h++;

        $head[$h][0] = dol_buildpath("/sghr/recruitment/employe.php?poste=".$id,2);
        $head[$h][1] = $langs->trans("Candidate");
        $head[$h][2] = 'employes';
        $h++;

    return $head;
}



function menu_degrees($id)
{
    global $langs, $conf, $db;
    $langs->load("recruitment@sghr");
    dol_include_once('/sghr/recruitment/class/Candidate.class.php');

    $id = (int) $id;
    $h = 0;
    $head = array();

        $head[$h][0] = dol_buildpath("/sghr/recruitment/candidates/degrees/card.php?id=".$id,2);
        $head[$h][1] = $langs->trans("general");
        $head[$h][2] = 'general';
        $h++;

        $majors = new rect_majors($db);
        $majors->fetchAll('','',0,0, 'AND fk_degree='.$id);

        $nb = count($majors->rows);
        $nb = $nb ? $nb : 0;
        $padge = '<span class="badge marginleftonlyshort">'.$nb.'</span>';

        $head[$h][0] = dol_buildpath("/sghr/recruitment/candidates/degrees/indexmajor.php?id_degree=".$id,2);
        $head[$h][1] = $langs->trans("majors").' '.$padge;
        $head[$h][2] = 'majors';
        $h++;

    return $head;
}

/**
 * Value for a LIKE '...' comparison: LIKE wildcards (% and _) are made literal, then the value is SQL-escaped.
 * The caller keeps responsibility for the surrounding quotes and wildcards (e.g. "'%".recrutement_sql_like($v)."%'").
 *
 * @param  string $value Raw value coming from the request
 * @return string        Escaped value
 */
function recrutement_sql_like($value)
{
	global $db;

	$value = str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string) $value);
	return $db->escape($value);
}

/**
 * Convert a day/month/year date (the format of the date pickers of the legacy pages) into a SQL date.
 *
 * @param  string $value Raw value coming from the request
 * @return string        'Y-m-d', or '' when the value is not a valid date
 */
function recrutement_sql_date($value)
{
	if (!preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{2}|\d{4})$/', trim((string) $value), $m)) return '';
	$year = (int) $m[3];
	if ($year < 100) $year += 2000;
	if (!checkdate((int) $m[2], (int) $m[1], $year)) return '';
	return $year.'-'.str_pad($m[2], 2, '0', STR_PAD_LEFT).'-'.str_pad($m[1], 2, '0', STR_PAD_LEFT);
}

/**
 * Value ready to be pasted in the INSERT/UPDATE statements built by the legacy recruitment classes.
 * Numbers stay unquoted, an empty string stays '' (text columns), null becomes the SQL keyword NULL (INT, DATE and
 * DATETIME columns refuse '' when the server runs in strict mode), anything else is SQL-escaped inside single quotes.
 * Only a plain decimal text (id, amount) is kept unquoted: any other numeric-looking text ("1e5", "+7", ".5")
 * is stored as text, exactly as typed.
 *
 * @param  mixed $value Value to store
 * @return string        SQL literal
 */
function recrutement_sql_value($value)
{
	global $db;

	if ($value === null || $value === '') return $value === null ? "NULL" : "''";
	if (is_int($value) || is_float($value)) return (string) $value;
	if (is_string($value) && preg_match('/^-?[0-9]+(\.[0-9]+)?$/', trim($value))) return trim($value);
	return "'".$db->escape($value)."'";
}

/**
 * Load in ONE query the users needed by a list page (replaces a User::fetch() inside a foreach).
 * Users are restricted to the entities of the current user (same rule as the core "u.entity IN (getEntity('user'))" joins).
 *
 * @param  array $ids  User ids
 * @return array       rowid => User (hydrated from the query, no extra database call)
 */
function recrutement_fetch_users($ids)
{
	global $db;

	$map = array();
	$list = array();
	foreach ((array) $ids as $id) {
		$id = (int) $id;
		if ($id > 0) $list[$id] = $id;
	}
	if (empty($list)) return $map;

	$sql = 'SELECT u.rowid, u.lastname, u.firstname, u.login, u.email, u.photo, u.gender, u.admin, u.statut, u.employee, u.job';
	$sql .= ' FROM '.MAIN_DB_PREFIX.'user AS u';
	$sql .= ' WHERE u.rowid IN ('.implode(',', $list).')';
	$sql .= ' AND u.entity IN ('.getEntity('user').')';
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__METHOD__.' '.$db->lasterror(), LOG_ERR);
		return $map;
	}
	while ($obj = $db->fetch_object($resql)) {
		$u = new User($db);
		$u->id = $u->rowid = (int) $obj->rowid;
		$u->ref = (string) $obj->rowid;
		$u->lastname = $obj->lastname;
		$u->firstname = $obj->firstname;
		$u->login = $obj->login;
		$u->email = $obj->email;
		$u->photo = $obj->photo;
		$u->gender = $obj->gender;
		$u->admin = $obj->admin;
		$u->statut = $obj->statut;
		$u->employee = $obj->employee;
		$u->job = $obj->job;
		$map[(int) $obj->rowid] = $u;
	}
	$db->free($resql);
	return $map;
}

/**
 * Tell whether an uploaded file name is an acceptable CV/document for the recruitment module.
 * Allow-list of document extensions (no script, executable or HTML that a browser could run), applied on the final
 * extension and on the whole sanitised name (defeats the "cv.php.pdf" style of names).
 *
 * @param  string $filename Raw file name
 * @return string           Sanitised file name, or '' when refused
 */
function recrutement_upload_filename($filename)
{
	$filename = dol_sanitizeFileName(dol_sanitizePathName(basename((string) $filename)));
	if ($filename === '' || $filename === '.' || $filename === '..') return '';
	if (preg_match('/\.(php\d*|phtml|phar|phps|pht|htaccess|htpasswd|shtml|shtm|stm|cgi|pl|py|sh|bash|bat|cmd|exe|com|scr|msi|jsp|asp|aspx|html?|svg|svgz|xht|xhtml|htc|js|mjs|wsf)(\.|$)/i', $filename)) return '';
	$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
	if (!in_array($ext, array('pdf', 'doc', 'docx', 'dot', 'dotx', 'odt', 'rtf', 'txt', 'xls', 'xlsx', 'ods', 'csv', 'ppt', 'pptx', 'odp', 'pps', 'ppsx', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff', 'msg', 'eml'), true)) return '';
	return $filename;
}

/**
 * Absolute path of a stored CV, confined to the recruitment data directory (defeats "../" in a stored or posted file name).
 *
 * @param  int    $candidature Id of the candidature
 * @param  int    $cvrowid     Id of the cv_recrutement row
 * @param  string $filename    File name as stored
 * @return string              Absolute path, or '' when it escapes the data directory
 */
function recrutement_cv_path($candidature, $cvrowid, $filename)
{
	$filename = recrutement_upload_filename($filename);
	if ($filename === '') return '';
	if (!function_exists('sghr_legacy_data_dir')) dol_include_once('/sghr/lib/sghr.lib.php');
	$base = sghr_legacy_data_dir('recrutement');
	$dir = $base.'/Candidate/'.(int) $candidature.'/cv/'.(int) $cvrowid;
	$realdir = realpath($dir);
	if ($realdir === false || strpos(str_replace('\\', '/', $realdir), str_replace('\\', '/', rtrim($base, '/')).'/') !== 0) return '';
	$path = $realdir.'/'.$filename;
	$realpath = realpath($path);
	if ($realpath === false || strpos(str_replace('\\', '/', $realpath), str_replace('\\', '/', $realdir).'/') !== 0) return '';
	return $realpath;
}

/**
 * Load in ONE query the contacts (llx_socpeople) needed by a list page (replaces a Contact::fetch() inside a foreach).
 * Contacts are restricted to the entities of the current user.
 *
 * @param  array $ids  Contact ids
 * @return array       rowid => Contact (hydrated from the query, no extra database call)
 */
function recrutement_fetch_contacts($ids)
{
	global $db;

	$map = array();
	$list = array();
	foreach ((array) $ids as $id) {
		$id = (int) $id;
		if ($id > 0) $list[$id] = $id;
	}
	if (empty($list)) return $map;
	if (!class_exists('Contact')) require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';

	$sql = 'SELECT c.rowid, c.entity, c.fk_soc, c.civility, c.lastname, c.firstname, c.poste, c.email, c.phone, c.phone_mobile, c.phone_perso, c.fax';
	$sql .= ', c.address, c.zip, c.town, c.fk_country, c.photo, c.statut, c.no_email, c.priv';
	$sql .= ' FROM '.MAIN_DB_PREFIX.'socpeople AS c';
	$sql .= ' WHERE c.rowid IN ('.implode(',', $list).')';
	$sql .= ' AND c.entity IN ('.getEntity('contact').')';
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__METHOD__.' '.$db->lasterror(), LOG_ERR);
		return $map;
	}
	while ($obj = $db->fetch_object($resql)) {
		$c = new Contact($db);
		$c->id = $c->ref = (int) $obj->rowid;
		$c->entity = (int) $obj->entity;
		$c->socid = (int) $obj->fk_soc;
		$c->civility_id = $c->civility_code = $obj->civility;
		$c->lastname = $obj->lastname;
		$c->firstname = $obj->firstname;
		$c->poste = $obj->poste;
		$c->email = $obj->email;
		$c->phone_pro = $obj->phone;
		$c->phone_mobile = $obj->phone_mobile;
		$c->phone_perso = $obj->phone_perso;
		$c->fax = $obj->fax;
		$c->address = $obj->address;
		$c->zip = $obj->zip;
		$c->town = $obj->town;
		$c->country_id = (int) $obj->fk_country;
		$c->photo = $obj->photo;
		$c->statut = $obj->statut;
		$c->no_email = $obj->no_email;
		$c->priv = $obj->priv;
		$map[(int) $obj->rowid] = $c;
	}
	$db->free($resql);
	return $map;
}

/**
 * Report an invalid CSRF token without killing the page (event message shown on the next render).
 * The caller must also clear its own action variables so the action is skipped.
 *
 * @return void
 */
function recrutement_csrf_fail()
{
	global $langs;
	$langs->load('sghr@sghr');
	$langs->load('errors');
	http_response_code(403);
	setEventMessages($langs->trans('InvalidToken'), null, 'errors');
}

/**
 * Validate a colour coming from the request or the database before it goes into a style attribute.
 * Only the hexadecimal notation of the colour pickers ("#rgb" / "#rrggbb") is accepted.
 *
 * @param  string $value Raw colour
 * @return string        The colour, or '' when it is anything else
 */
function recrutement_css_color($value)
{
	$value = trim((string) $value);
	return preg_match('/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/', $value) ? $value : '';
}

/**
 * Keep only absolute http(s) URLs (a stored "url" CV must never become a javascript:/data: link).
 *
 * @param  string $url Raw URL
 * @return string      Cleaned URL, or '' when refused
 */
function recrutement_safe_url($url)
{
	$url = trim((string) $url);
	if ($url === '' || preg_match('/[\x00-\x20\x7f]/', $url)) return '';
	$scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
	if (!in_array($scheme, array('http', 'https'), true)) return '';
	return $url;
}

/**
 * URL of the in-module endpoint that serves a stored CV file (cv/card.php, action=download).
 * Core document.php cannot be used: the legacy "recrutement" modulepart is not registered by the sghr module.
 *
 * @param  object $cv     cv_recrutement row (rowid loaded)
 * @param  int    $inline 1 to ask the browser to display the file instead of downloading it
 * @return string         Relative URL, valid from any page of the recruitment/cv directory
 */
function recrutement_cv_url($cv, $inline = 0)
{
	return 'card.php?action=download&id='.(int) (isset($cv->rowid) ? $cv->rowid : 0).($inline ? '&inline=1' : '');
}

/**
 * Stream a stored CV file to the browser. The path is rebuilt from the database row (never from the request),
 * confined to the recruitment data directory and the file must pass the upload allow-list.
 * Only images and PDF are displayed inline; anything else is forced to download as a binary attachment.
 *
 * @param  object $cv     cv_recrutement row fetched for the current entity
 * @param  int    $inline 1 to allow inline display for image/pdf types
 * @return bool           True when the file was sent, False when it was refused or missing
 */
function recrutement_cv_output($cv, $inline = 0)
{
	global $langs;

	$filename = basename((string) (isset($cv->fichier) ? $cv->fichier : ''));
	if (empty($cv->rowid) || empty($cv->candidature) || $filename === '' || (isset($cv->type) && $cv->type !== 'fichier')) return false;
	$fullpath = recrutement_cv_path($cv->candidature, $cv->rowid, $filename);
	if ($fullpath === '' || !is_file($fullpath) || !is_readable($fullpath)) return false;

	if (!function_exists('dol_mimetype')) require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
	$type = 'application/octet-stream';
	$disposition = 'attachment';
	$ext = strtolower(pathinfo($fullpath, PATHINFO_EXTENSION));
	if ($inline && in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'pdf'), true)) {
		$type = dol_mimetype($fullpath);
		$disposition = 'inline';
	}

	// Never let the browser sniff another type or execute the answer in the application origin
	header('Content-Type: '.$type);
	header('Content-Disposition: '.$disposition.'; filename="'.preg_replace('/[^A-Za-z0-9._ \-]/', '_', dol_string_unaccent($filename)).'"');
	header('Content-Length: '.(string) filesize($fullpath));
	header('X-Content-Type-Options: nosniff');
	header('Cache-Control: private, max-age=0, must-revalidate');
	header('Pragma: no-cache');
	header('Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'; sandbox');
	session_write_close();
	$result = readfile($fullpath);
	return $result !== false;
}

/**
 * Degrees of the current entity, loaded with ONE query per page.
 * Replaces Candidate::select_degrees(), which runs one query per call: a form showing N level rows
 * must load the list once and build every <select> in memory.
 *
 * @return array  rowid => row (->rowid, ->label)
 */
function recrutement_degree_list()
{
	global $db, $conf;

	$list = array();
	$sql = 'SELECT rowid, label FROM '.MAIN_DB_PREFIX.'rect_degrees';
	$sql .= ' WHERE entity = '.(int) $conf->entity.' ORDER BY rowid';
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__METHOD__.' '.$db->lasterror(), LOG_ERR);
		return $list;
	}
	while ($obj = $db->fetch_object($resql)) {
		$list[(int) $obj->rowid] = $obj;
	}
	$db->free($resql);
	return $list;
}

/**
 * Majors of the current entity grouped by degree, loaded with ONE query per page.
 * Replaces Candidate::select_majors(), which runs one query per call.
 *
 * @return array  fk_degree => list of rows (->rowid, ->fk_degree, ->label)
 */
function recrutement_majors_by_degree()
{
	global $db, $conf;

	$map = array();
	$sql = 'SELECT rowid, fk_degree, label FROM '.MAIN_DB_PREFIX.'rect_majors';
	$sql .= ' WHERE entity = '.(int) $conf->entity.' ORDER BY rowid';
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__METHOD__.' '.$db->lasterror(), LOG_ERR);
		return $map;
	}
	while ($obj = $db->fetch_object($resql)) {
		$map[(int) $obj->fk_degree][] = $obj;
	}
	$db->free($resql);
	return $map;
}

/**
 * <option> list of a dictionary (same markup as Candidate::select_degrees() / select_majors()): an empty
 * entry first, then one entry per row, the stored one selected. A stored id that is no longer in the list
 * (entry deleted, or moved to another entity) stays selected instead of being silently emptied on save.
 *
 * @param  int|string $value  rowid to select
 * @param  array      $rows   dictionary rows (->rowid, ->label)
 * @return string              HTML options, labels escaped
 */
function recrutement_option_list($value, array $rows)
{
	$options = '<option></option>';
	foreach ($rows as $row) {
		$options .= '<option value="'.(int) $row->rowid.'">'.dol_escape_htmltag((string) $row->label, 0).'</option>';
	}
	$value = (int) $value;
	if ($value > 0) {
		if (strpos($options, 'value="'.$value.'"') !== false) {
			$options = str_replace('value="'.$value.'"', 'value="'.$value.'" selected', $options);
		} else {
			$options .= '<option value="'.$value.'" selected>#'.$value.'</option>';
		}
	}
	return $options;
}

/**
 * Degree options of the current entity, from the list loaded by recrutement_degree_list().
 *
 * @param  int|string $value    rowid to select
 * @param  array      $degrees  recrutement_degree_list()
 * @return string                HTML options
 */
function recrutement_degree_options($value, array $degrees)
{
	return recrutement_option_list($value, $degrees);
}

/**
 * Major options of one degree, from the list loaded by recrutement_majors_by_degree().
 *
 * @param  int|string $value           rowid to select
 * @param  int|string $fkDegree        Degree the majors must belong to
 * @param  array      $majorsByDegree  recrutement_majors_by_degree()
 * @return string                       HTML options
 */
function recrutement_major_options($value, $fkDegree, array $majorsByDegree)
{
	$fkDegree = (int) $fkDegree;
	return recrutement_option_list($value, isset($majorsByDegree[$fkDegree]) ? $majorsByDegree[$fkDegree] : array());
}

/**
 * SQL predicate limiting a legacy recruitment table to the current entity.
 *
 * Several tables of the legacy module (llx_Candidate, llx_CandidateStage, ...) were not created by the SQL
 * files shipped with this module, so their columns are only known at runtime: the predicate is added when
 * the table carries the multicompany `entity` column, and is empty otherwise (the table is then shared, as
 * it always was). The schema is probed once per table and request.
 *
 * @param  string $table  table name without prefix (letters, digits and _ only)
 * @return string         " AND entity = <current entity>" or ''
 */
function recrutement_entity_predicate($table)
{
	global $db, $conf;

	$table = preg_replace('/[^A-Za-z0-9_]/', '', (string) $table);
	if ($table === '') return '';
	static $cache = array();
	if (!isset($cache[$table])) {
		$cache[$table] = false;
		$resql = $db->query('SHOW COLUMNS FROM '.MAIN_DB_PREFIX.$table." LIKE 'entity'");
		if ($resql) {
			$cache[$table] = ($db->num_rows($resql) > 0);
			$db->free($resql);
		}
	}
	return $cache[$table] ? ' AND entity = '.(int) $conf->entity : '';
}


