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
 * 	\file		admin/docsemployes.php
 * 	\ingroup employeedocs
 * 	\brief		Legacy setup page of the "customer portal" (EACCESS_* constants) inherited with the module.
 * 				Not linked from the module menus, administrators only; it may only write its own constants.
 */
// Dolibarr environment
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../main.inc.php")) $res=@include("../main.inc.php");       // For root directory
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php"); // For "custom"

if (! $res) { die("Include of main fails"); }

// Entry gate (first statement after the loader): the setup is for administrators only (internal users)
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0 || empty($user->admin)) {
    accessforbidden();
}

// Libraries
require_once DOL_DOCUMENT_ROOT . "/core/lib/admin.lib.php";
dol_include_once('/sghr/lib/sghr.lib.php');

// Translations
$langs->load("employeedocs@sghr");
$langs->load("admin");
$langs->load('sghr@sghr');   // InvalidToken

// Parameters
$action = GETPOST('action', 'alpha');

// Constants this page may write (nothing else can be set or deleted through it), stored for the current entity
$setupconstants = array(
    'EACCESS_ROOT_URL', 'EACCESS_TITLE', 'EACCESS_GOBACK_URL', 'EACCESS_PHONE', 'EACCESS_EMAIL', 'EACCESS_PRIMARY_COLOR',
    'EACCESS_HEADER_IMG', 'EACCESS_ACTIVATE_INVOICES', 'EACCESS_ACTIVATE_PROPALS', 'EACCESS_ACTIVATE_ORDERS',
    'EACCESS_LOGIN_EXTRA_HTML', 'EACCESS_RGPD_MSG',
);
// Constants edited as an HTML text, and the on/off switches (stored as 1, deleted when off)
$htmlconstants = array('EACCESS_LOGIN_EXTRA_HTML', 'EACCESS_RGPD_MSG');
$switchconstants = array('EACCESS_ACTIVATE_INVOICES', 'EACCESS_ACTIVATE_PROPALS', 'EACCESS_ACTIVATE_ORDERS');

/*
 * Actions
 */

// Every setting change is a POST carrying a valid CSRF token: anything else is ignored (message shown by the page)
if ($action !== '' && ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyToken(GETPOST('token', 'aZ09')))) {
    setEventMessages($langs->trans('InvalidToken'), null, 'errors');
    $action = '';
}

if (preg_match('/^set_([A-Z0-9_]+)$/', $action, $reg)) {
    $code = $reg[1];
    if (!in_array($code, $setupconstants, true)) {
        setEventMessages($langs->trans('ErrorBadParameters'), null, 'errors');
    } else {
        $value = in_array($code, $switchconstants, true) ? 1 : trim(GETPOST($code, in_array($code, $htmlconstants, true) ? 'restricthtml' : 'alpha'));
        if (dolibarr_set_const($db, $code, $value, 'chaine', 0, '', $conf->entity) > 0) {
            setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
        } else {
            setEventMessages($langs->trans('Error'), null, 'errors');
        }
    }
    // Post/Redirect/Get: reloading the page must not submit the change again
    header("Location: ".basename(__FILE__));
    exit;
}
if (preg_match('/^del_([A-Z0-9_]+)$/', $action, $reg)) {
    $code = $reg[1];
    if (!in_array($code, $setupconstants, true)) {
        setEventMessages($langs->trans('ErrorBadParameters'), null, 'errors');
    } else {
        if (dolibarr_del_const($db, $code, $conf->entity) > 0) {
            setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
        } else {
            setEventMessages($langs->trans('Error'), null, 'errors');
        }
    }
    // Post/Redirect/Get: reloading the page must not submit the change again
    header("Location: ".basename(__FILE__));
    exit;
}

/*
 * View
 */
$page_name = "docsemployesSetup";
llxHeader('', $langs->trans($page_name));

// Subheader
$linkback = '<a href="' . DOL_URL_ROOT . '/admin/modules.php">'
    . $langs->trans("BackToModuleList") . '</a>';
print load_fiche_titre($langs->trans($page_name), $linkback);

// No configuration tabs: the helper building them belonged to the legacy module and is not available here

// Setup page goes here
$form=new Form($db);
$var=false;
print '<table class="noborder" width="100%">';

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
_print_input_form_part('EACCESS_RGPD_MSG',false,'',array(),'textarea');


print '</table>';

llxFooter();

$db->close();


function _print_title($title="")
{
    global $langs;
    print '<tr class="liste_titre">';
    print '<td>'.dol_escape_htmltag($langs->trans($title)).'</td>'."\n";
    print '<td align="center" width="20">&nbsp;</td>';
    print '<td align="center" ></td>'."\n";
    print '</tr>';
}

function _print_on_off($confkey, $title = false, $desc ='')
{
    global $var, $bc, $langs, $conf;
    $var=!$var;

    $is_on = !empty($conf->global->{$confkey});
    print '<tr '.$bc[$var].'>';
    print '<td>'.($title ? dol_escape_htmltag($title) : dol_escape_htmltag($langs->trans($confkey)));
    if(!empty($desc))
    {
        print '<br><small>'.dol_escape_htmltag($langs->trans($desc)).'</small>';
    }
    print '</td>';
    print '<td align="center" width="20">&nbsp;</td>';
    print '<td align="center" width="300">';
    // The switch is a POST form carrying the CSRF token (a setting never changes through a GET link)
    print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" style="display:inline-block;margin:0;padding:0;">';
    print '<input type="hidden" name="token" value="'.newToken().'">';
    print '<input type="hidden" name="action" value="'.($is_on ? 'del_' : 'set_').dol_escape_htmltag($confkey).'">';
    print '<button type="submit" class="reposition" style="border:0;background:none;padding:0;cursor:pointer;">'.img_picto($langs->trans($is_on ? "Enabled" : "Disabled"), $is_on ? 'switch_on' : 'switch_off').'</button>';
    print '</form>';
    print '</td></tr>';
}

function _print_input_form_part($confkey, $title = false, $desc ='', $metas = array(), $type='input', $help = false)
{
    global $var, $bc, $langs, $conf, $db;
    $var=!$var;

    $form=new Form($db);

    // Current value of the constant (escaped when rendered)
    $value = (string) getDolGlobalString($confkey);
    $defaultMetas = array(
        'name' => $confkey
    );

    if($type!='textarea'){
        $defaultMetas['type']   = 'text';
        $defaultMetas['value']  = $value;
    }

    $metas = array_merge ($defaultMetas, $metas);
    $metascompil = '';
    foreach ($metas as $key => $values)
    {
        $metascompil .= ' '.dol_escape_htmltag($key).'="'.dol_escape_htmltag($values).'" ';
    }
    $label = ($title ? dol_escape_htmltag($title) : dol_escape_htmltag($langs->trans($confkey)));
    print '<tr '.$bc[$var].'>';
    print '<td>';

    if(!empty($help)){
        print $form->textwithtooltip($label, dol_escape_htmltag($langs->trans($help)), 2, 1, img_help(1,''));
    }
    else {
        print $label;
    }

    if(!empty($desc))
    {
        print '<br><small>'.dol_escape_htmltag($langs->trans($desc)).'</small>';
    }

    print '</td>';
    print '<td align="center" width="20">&nbsp;</td>';
    print '<td align="right" width="300">';
    print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
    print '<input type="hidden" name="token" value="'.newToken().'">';
    print '<input type="hidden" name="action" value="set_'.dol_escape_htmltag($confkey).'">';
    if($type=='textarea'){
        print '<textarea '.$metascompil.'  >'.dol_escape_htmltag($value).'</textarea>';
    }
    else {
        print '<input '.$metascompil.'  />';
    }

    print '<input type="submit" class="butAction" value="'.$langs->trans("Modify").'">';
    print '</form>';
    print '</td></tr>';
}
