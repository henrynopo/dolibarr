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
 * 	\file		admin/recrutement.php
 * 	\ingroup recruitment
 * 	\brief		This file is an example module setup page
 * 				Put some comments here
 */
// Dolibarr environment
$res = 0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php"); // From htdocs directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // From "custom" directory
if (! $res) { die('Include of main fails'); }

// Entry gate: module enabled, internal user and administrator only, before any data is read
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0 || !$user->admin) accessforbidden();

// Libraries
require_once DOL_DOCUMENT_ROOT . "/core/lib/admin.lib.php";
require_once '../lib/recrutement.lib.php';
dol_include_once('/sghr/lib/sghr.lib.php');    // verifyToken()

// Translations
$langs->load("recruitment@sghr");
$langs->load('sghr@sghr');    // InvalidToken

// Parameters
$action = GETPOST('action', 'aZ09');

// Constants this page is allowed to write
$setup_constants = array(
	'EACCESS_ROOT_URL', 'EACCESS_TITLE', 'EACCESS_GOBACK_URL', 'EACCESS_PHONE', 'EACCESS_EMAIL',
	'EACCESS_PRIMARY_COLOR', 'EACCESS_HEADER_IMG', 'EACCESS_ACTIVATE_INVOICES', 'EACCESS_ACTIVATE_PROPALS',
	'EACCESS_ACTIVATE_ORDERS', 'EACCESS_LOGIN_EXTRA_HTML', 'EACCESS_RGPD_MSG'
);

/*
 * Actions (a setting is only written by a POST carrying a valid token)
 */
$isWrite = (strpos($action, 'set_') === 0 || strpos($action, 'del_') === 0);
if ($isWrite && ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyToken(GETPOST('token', 'aZ09')))) {
	setEventMessages($langs->trans('InvalidToken'), null, 'errors');
	$action = '';
}

if (preg_match('/set_(.*)/',$action,$reg))
{
	$code=$reg[1];
	if (!in_array($code, $setup_constants, true)) accessforbidden();
	if (dolibarr_set_const($db, $code, GETPOST($code, 'restricthtml'), 'chaine', 0, '', $conf->entity) > 0)
	{
		header("Location: recrutement_setup.php");
		exit;
	}
	else
	{
		dol_print_error($db);
	}
}

if (preg_match('/del_(.*)/',$action,$reg))
{
	$code=$reg[1];
	if (!in_array($code, $setup_constants, true)) accessforbidden();
	if (dolibarr_del_const($db, $code, $conf->entity) > 0)
	{
		header("Location: recrutement_setup.php");
		exit;
	}
	else
	{
		dol_print_error($db);
	}
}

/*
 * View
 */
$page_name = "recrutementSetup";
llxHeader('', $langs->trans($page_name));

// Subheader
$linkback = '<a href="' . DOL_URL_ROOT . '/admin/modules.php">'
    . $langs->trans("BackToModuleList") . '</a>';
print load_fiche_titre($langs->trans($page_name), $linkback);

// Configuration header
$head = recrutementAdminPrepareHead();
print dol_get_fiche_head(
    $head,
    'settings',
    $langs->trans("ModuleName"),
    0,
    "recruitment@sghr"
);

if(!dol_include_once('/abricot/inc.core.php')) {
    print '<div class="error" >'. $langs->trans('AbricotNotFound'). ' <a href="http://wiki.atm-consulting.fr/index.php/Nos_modules_Dolibarr#Abricot" target="_blank">'. $langs->trans('AbricotWiki'). '</a></div>';
}

// Setup page goes here
$form=new Form($db);
$var=false;
print '<table class="noborder" width="100%">';

// (the "eaccess" customer gate of the original template is not part of this module: no Context class, no gate link)
_print_input_form_part('EACCESS_ROOT_URL',false,'',array('placeholder'=>'http://'),'input','EACCESS_ROOT_URL_HELP');
_print_input_form_part('EACCESS_TITLE',false,'',array(),'input','EACCESS_TITLE_HELP');
_print_input_form_part('EACCESS_GOBACK_URL',false,'',array(),'input','EACCESS_GOBACK_URL_HELP');
_print_input_form_part('EACCESS_PHONE');
_print_input_form_part('EACCESS_EMAIL',false,'',array(),'input','EACCESS_EMAIL_HELP');


_print_input_form_part('EACCESS_PRIMARY_COLOR', false, '', array('type'=>'color'),'input','EACCESS_PRIMARY_COLOR_HELP');
_print_input_form_part('EACCESS_HEADER_IMG',false,'',array('placeholder'=>'http://'),'input','EACCESS_HEADER_IMG_HELP');

_print_title('EACCESS_ACTIVATE_MODULES');
_print_on_off('EACCESS_ACTIVATE_INVOICES',false, 'EACCESS_need_some_rights');

_print_on_off('EACCESS_ACTIVATE_PROPALS',false, 'EACCESS_need_some_rights');
_print_on_off('EACCESS_ACTIVATE_ORDERS',false, 'EACCESS_need_some_rights');
//_print_on_off('EACCESS_ACTIVATE_EXPEDITIONS');
//_print_on_off('EACCESS_ACTIVATE_FORMATIONS');


_print_input_form_part('EACCESS_LOGIN_EXTRA_HTML',false,'',array(),'textarea');
if(empty($conf->global->EACCESS_RGPD_MSG)){
    dolibarr_set_const($db,'EACCESS_RGPD_MSG',$langs->trans('EACCESS_RGPD_MSG_default',$conf->global->MAIN_INFO_SOCIETE_NOM), 'chaine', 0, '', $conf->entity) ;
}
_print_input_form_part('EACCESS_RGPD_MSG',false,'',array(),'textarea');


print '</table>';

llxFooter();

$db->close();


/**
 * Tabs of this setup page (the former helper lived in a lib that no longer exists: defined here so the page can render)
 *
 * @return array<string,array{0:string,1:string,2:string}> Array of [url, label, id] like Dolibarr head arrays
 */
function recrutementAdminPrepareHead()
{
    global $langs;
    $h = 0;
    $head = array();
    $head[$h][0] = 'recrutement_setup.php';
    $head[$h][1] = $langs->trans("Settings");
    $head[$h][2] = 'settings';
    $h++;
    return $head;
}

function _print_title($title="")
{
    global $langs;
    print '<tr class="liste_titre">';
    print '<td>'.$langs->trans($title).'</td>'."\n";
    print '<td align="center" width="20">&nbsp;</td>';
    print '<td align="center" ></td>'."\n";
    print '</tr>';
}

function _print_on_off($confkey, $title = false, $desc ='')
{
    global $var, $bc, $langs, $conf;
    $var=!$var;
    
    print '<tr '.$bc[$var].'>';
    print '<td>'.($title?$title:$langs->trans($confkey));
    if(!empty($desc))
    {
        print '<br><small>'.$langs->trans($desc).'</small>';
    }
    print '</td>';
    print '<td align="center" width="20">&nbsp;</td>';
    print '<td align="center" width="300">';
    print '<form method="POST" action="recrutement_setup.php"><input type="hidden" name="token" value="'.newToken().'">';
    print '<input type="hidden" name="action" value="set_'.$confkey.'">';
    print ajax_constantonoff($confkey);
    print '</form>';
    print '</td></tr>';
}

function _print_input_form_part($confkey, $title = false, $desc ='', $metas = array(), $type='input', $help = false)
{
    global $var, $bc, $langs, $conf, $db;
    $var=!$var;
    
    $form=new Form($db);
    
    $defaultMetas = array(
        'name' => $confkey
    );
    
    if($type!='textarea'){
        $defaultMetas['type']   = 'text';
        $defaultMetas['value']  = getDolGlobalString($confkey);
    }
    
    
    $metas = array_merge ($defaultMetas, $metas);
    $metascompil = '';
    foreach ($metas as $key => $values)
    {
        $metascompil .= ' '.$key.'="'.dol_escape_htmltag((string) $values).'" ';
    }
    
    print '<tr '.$bc[$var].'>';
    print '<td>';
    
    if(!empty($help)){
        print $form->textwithtooltip( ($title?$title:$langs->trans($confkey)) , $langs->trans($help),2,1,img_help(1,''));
    }
    else {
        print $title?$title:$langs->trans($confkey);
    }
    
    if(!empty($desc))
    {
        print '<br><small>'.$langs->trans($desc).'</small>';
    }
    
    print '</td>';
    print '<td align="center" width="20">&nbsp;</td>';
    print '<td align="right" width="300">';
    print '<form method="POST" action="recrutement_setup.php"><input type="hidden" name="token" value="'.newToken().'">';
    print '<input type="hidden" name="action" value="set_'.$confkey.'">';
    if($type=='textarea'){
        print '<textarea '.$metascompil.'  >'.dol_htmlentities(getDolGlobalString($confkey)).'</textarea>';
    }
    else {
        print '<input '.$metascompil.'  />';
    }
    
    print '<input type="submit" class="butAction" value="'.$langs->trans("Modify").'">';
    print '</form>';
    print '</td></tr>';
}
