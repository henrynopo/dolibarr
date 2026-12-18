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
 *	\file		lib/cv.lib.php
 *	\ingroup cv
 *	\brief		This file is an example module library
 *				Put some comments here
 */

function ecvAdminPrepareHead($id_ecv)
{
    global $langs, $conf, $db;
    $langs->load("cv@sghr");
    $id_ecv = (int) $id_ecv;

    $h = 0;
    $head = array();
	dol_include_once('/sghr/cv/class/CvSkill.class.php');
	dol_include_once('/sghr/cv/class/Cv.class.php');
    if(!empty($id_ecv)){
        $Skill = new CvSkill($db);
        $head[$h][0] = dol_buildpath("/sghr/cv/card.php?id=".$id_ecv, 2);
        $head[$h][1] = $langs->trans("e_cv");
        $head[$h][2] = 'ecv';
        $h++;
        $head[$h][0] = dol_buildpath("/sghr/cv/experience/index.php?id_ecv=".$id_ecv,2);
        $head[$h][1] = $langs->trans("ecv_experiences");
        $head[$h][2] = 'experiences';
        $h++;
        $head[$h][0] = dol_buildpath("/sghr/cv/education/index.php?id_ecv=".$id_ecv,2);
        $head[$h][1] = $langs->trans("ecv_formations");
        $head[$h][2] = 'formations';
        $h++;
        $head[$h][0] = dol_buildpath("/sghr/cv/certificates/index.php?id_ecv=".$id_ecv,2);
        $head[$h][1] = $langs->trans("ecv_certificats");
        $head[$h][2] = 'certificats';
        $h++;
        $head[$h][0] = dol_buildpath("/sghr/cv/qualifications/index.php?id_ecv=".$id_ecv,2);
        $head[$h][1] = $langs->trans("ecv_qualifications");
        $head[$h][2] = 'qualifications';
        $h++;
        $head[$h][0] = dol_buildpath("/sghr/cv/skills/index.php?id_ecv=".$id_ecv,2);
        $head[$h][1] = $langs->trans("ecv_competences");
        $head[$h][2] = 'Skill';
        $h++;
        $head[$h][0] = dol_buildpath("/sghr/cv/languages/index.php?id_ecv=".$id_ecv,2);
        $head[$h][1] = $langs->trans("ecv_langues");
        $head[$h][2] = 'langues';
        $h++;
        $head[$h][0] = dol_buildpath("/sghr/cv/licenses/index.php?id_ecv=".$id_ecv,2);
        $head[$h][1] = $langs->trans("ecv_permis_circulations");
        $head[$h][2] = 'permis';
        $h++;
    }
    else{
        $head[$h][0] = dol_buildpath("/sghr/cv/card.php?action=add", 2);
        $head[$h][1] = $langs->trans("e_cv");
        $head[$h][2] = 'ecv';
        $h++;
    }
    return $head;
}

/**
 * Load in one query the users or members needed by a CV list and return them as core objects
 * (keyed by id) so that getNomUrl() can be called without a fetch() per row.
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$type	'user' or 'member'
 * @param	array	$ids	List of ids
 * @return	array			Array of id => User|Adherent (objects populated from the row, secrets never loaded)
 */
function cvBatchLoadLinkedObjects($db, $type, $ids)
{
	$out = array();
	$ids = array_map('intval', array_unique((array) $ids));
	$ids = array_filter($ids);
	if (empty($ids)) return $out;

	if ($type == 'member') {
		dol_include_once('/adherents/class/adherent.class.php');
		$sql = "SELECT a.* FROM ".MAIN_DB_PREFIX."adherent as a WHERE a.rowid IN (".implode(',', $ids).") AND a.entity IN (".getEntity('member').")";
	} else {
		$sql = "SELECT u.* FROM ".MAIN_DB_PREFIX."user as u WHERE u.rowid IN (".implode(',', $ids).") AND u.entity IN (".getEntity('user').")";
	}
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__METHOD__.' '.$db->lasterror(), LOG_ERR);
		return $out;
	}
	$hidden = array('password', 'pass_crypted', 'pass_temp', 'api_key'); // never loaded in memory
	while ($obj = $db->fetch_object($resql)) {
		$o = ($type == 'member') ? new Adherent($db) : new User($db);
		foreach (get_object_vars($obj) as $k => $v) {
			if (in_array($k, $hidden, true) || preg_match('/[^a-z0-9_]/', $k)) continue;
			$o->{$k} = $v;
		}
		$o->id = (int) $obj->rowid;
		$status = isset($obj->status) ? $obj->status : (isset($obj->statut) ? $obj->statut : null);
		$o->statut = $status;
		$o->status = $status;
		$out[(int) $obj->rowid] = $o;
	}
	$db->free($resql);
	return $out;
}

/**
 * True when $value is one of the allowed CV templates (cv_1, cv_2, cv_3). Used before including an export script.
 *
 * @param	string	$value	Raw value (request)
 * @return	string|false	The validated template name or false
 */
function cvAllowedTemplate($value)
{
	$value = trim((string) $value);
	return in_array($value, array('cv_1', 'cv_2', 'cv_3'), true) ? $value : false;
}

/**
 * Format a date coming from the database (YYYY-MM-DD, optionally followed by a time) or from a form (dd/mm/YYYY)
 * as dd/mm/YYYY. Returns '' on anything else, so a malformed legacy value never produces a PHP warning or a garbage output.
 *
 * @param	string	$datevalue	Raw date value
 * @return	string				dd/mm/YYYY or ''
 */
function cvFormatDmy($datevalue)
{
	$datevalue = trim((string) $datevalue);
	$m = array();
	if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $datevalue, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
		return $m[3].'/'.$m[2].'/'.$m[1];
	}
	if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})/', $datevalue, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
		return $m[1].'/'.$m[2].'/'.$m[3];
	}
	return '';
}

/**
 * Validate a dd/mm/YYYY date (form posting) and return it as YYYY-MM-DD for the database, or '' when invalid.
 *
 * @param	string	$datevalue	Raw form value
 * @return	string				YYYY-MM-DD or ''
 */
function cvDateDmyToSql($datevalue)
{
	$m = array();
	if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/D', trim((string) $datevalue), $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
		return $m[3].'-'.$m[2].'-'.$m[1];
	}
	return '';
}

/**
 * Validate an uploaded picture (skill icon): it must be a real upload, its extension must be in an image allow-list
 * and, for the formats PHP can inspect, its content must be an image. Returns the sanitised file name to store, or '' when refused.
 *
 * @param	string	$tmpname	Uploaded temporary file ($_FILES[...]['tmp_name'])
 * @param	string	$filename	Client file name ($_FILES[...]['name'])
 * @return	string				Sanitised file name (no directory part) or ''
 */
function cvValidateIconUpload($tmpname, $filename)
{
	$filename = dol_sanitizeFileName(trim((string) $filename), '');
	$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
	if ($filename === '' || $ext === '' || !in_array($ext, array('png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'bmp', 'ico'), true)) {
		return '';
	}
	if (empty($tmpname) || !is_uploaded_file($tmpname)) {
		return '';
	}
	if (in_array($ext, array('png', 'jpg', 'jpeg', 'gif', 'bmp'), true)) {
		$info = @getimagesize($tmpname);
		if ($info === false || empty($info[2])) {
			return '';
		}
	}
	return $filename;
}

/**
 * Validate an uploaded attachment (certificate copy, experience document...): it must be a real upload, its extension
 * must be in the allow-list (pictures + pdf) and its content must be a picture PHP can read or start with a PDF header.
 * Returns the sanitised file name to store, or '' when refused.
 *
 * @param	string	$tmpname	Uploaded temporary file ($_FILES[...]['tmp_name'])
 * @param	string	$filename	Client file name ($_FILES[...]['name'])
 * @return	string				Sanitised file name (no directory part) or ''
 */
function cvValidateDocumentUpload($tmpname, $filename)
{
	$filename = dol_sanitizeFileName(trim(dol_string_nohtmltag((string) $filename, 0)), '');
	$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
	if ($filename === '' || $ext === '' || !in_array($ext, array('png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'pdf'), true)) {
		return '';
	}
	if (empty($tmpname) || !is_uploaded_file($tmpname) || !is_file($tmpname)) {
		return '';
	}
	if ($ext === 'pdf') {
		// A PDF file must start with its magic header (whatever the extension claims)
		$head = @file_get_contents($tmpname, false, null, 0, 5);
		if (!is_string($head) || substr($head, 0, 5) !== '%PDF-') {
			return '';
		}
	} else {
		$info = @getimagesize($tmpname);
		if ($info === false || empty($info[2])) {
			return '';
		}
	}
	return $filename;
}

/**
 * Clean a free text value coming from a posted array (the per-field GETPOST filters cannot be applied inside arrays):
 * keeps line feeds, removes HTML and trims. The value is still escaped on output.
 *
 * @param	mixed	$value	Raw posted value
 * @return	string			Cleaned text
 */
function cvCleanText($value)
{
	if (is_array($value)) {
		return '';
	}
	return trim(dol_string_nohtmltag((string) $value, 0, 'UTF-8', 0, 0));
}

/**
 * Translate a stored code with the language files only when it is one of the expected keys, otherwise return it
 * escaped as plain text: Langs::trans() returns an unknown key unescaped, so stored data must never be given to it.
 *
 * @param	string	$value			Stored value (code or free text)
 * @param	array	$allowedkeys	List of the translatable codes
 * @return	string					Translated label or escaped text
 */
function cvTransAllowed($value, $allowedkeys)
{
	global $langs;
	$value = (string) $value;
	if (in_array($value, $allowedkeys, true)) {
		return $langs->trans($value);
	}
	return dol_escape_htmltag($value);
}

/**
 * Number of skill rows (all entities, the icon directory DOL_DATA_ROOT/ecv/Skill is shared) other than $excluderowid that
 * reference the same icon file. An icon file may be deleted only when this returns 0.
 *
 * @param	DoliDB	$db				Database handler
 * @param	string	$icon			Icon file name as stored in llx_Skill.icon
 * @param	int		$excluderowid	Skill rowid to exclude
 * @return	int						Number of other rows (-1 on SQL error: nothing must be deleted then)
 */
function cvCountOtherSkillIconUsers($db, $icon, $excluderowid)
{
	$icon = basename((string) $icon);
	if ($icon === '') {
		return 0;
	}
	$sql = 'SELECT COUNT(*) AS nb FROM '.MAIN_DB_PREFIX.'Skill WHERE icon = \''.$db->escape($icon).'\' AND rowid <> '.(int) $excluderowid;
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__METHOD__.' '.$db->lasterror(), LOG_ERR);
		return -1;
	}
	$obj = $db->fetch_object($resql);
	$db->free($resql);
	return (int) $obj->nb;
}

/**
 * Load in one query the skills referenced by a list of CV skill rows, so that a CV export never runs
 * one query per skill row (Skill::fetch() must not be called inside a loop).
 *
 * @param	DoliDB	$db				Database handler
 * @param	array	$cvSkillRows	Rows returned by CvSkill::fetchAll() (objects holding fk_competance)
 * @return	array					Array of skill id => stdClass (rowid, name, icon) for the current entity only
 */
function cvFetchSkillsById($db, $cvSkillRows)
{
	global $conf;

	$out = array();
	$ids = array();
	foreach ((array) $cvSkillRows as $row) {
		if (isset($row->fk_competance)) {
			$ids[] = (int) $row->fk_competance;
		}
	}
	$ids = array_values(array_unique(array_filter($ids)));
	if (empty($ids)) {
		return $out;
	}

	$sql = 'SELECT rowid, name, icon FROM '.MAIN_DB_PREFIX.'Skill';
	$sql .= ' WHERE rowid IN ('.implode(',', $ids).') AND entity = '.(int) $conf->entity;
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__METHOD__.' '.$db->lasterror(), LOG_ERR);
		return $out;
	}
	while ($obj = $db->fetch_object($resql)) {
		$out[(int) $obj->rowid] = $obj;
	}
	$db->free($resql);
	return $out;
}


