<?php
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
dol_include_once('/sghr/employeedocs/class/EmployeeDocs.class.php');
dol_include_once('/sghr/lib/sghr.lib.php');

// Translations
$langs->load("employeedocs@sghr");
$langs->load("propal");
$langs->load("admin");
$langs->load('sghr@sghr');   // InvalidToken

// Parameters
$action = GETPOST('action', 'alpha');

// Every setting change is a POST carrying a valid CSRF token: anything else is ignored (message shown by the page)
$setupactions = array('setdocemail', 'setdocemail_beforeafter', 'docsemployes_mails', 'docsemployes_sendtomail');
if (in_array($action, $setupactions, true) && ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyToken(GETPOST('token', 'aZ09')))) {
    setEventMessages($langs->trans('InvalidToken'), null, 'errors');
    $action = '';
}
// Constants the on/off switches may write
$switchconstants = array(
    'setdocemail' => array('DOCSEMPLOYES_SEND_EMAIL'),
    'setdocemail_beforeafter' => array('DOCSEMPLOYES_SEND_EMAIL_EVRYDAY_BEFORE', 'DOCSEMPLOYES_SEND_EMAIL_EVRYDAY_AFTER'),
);

if (isset($switchconstants[$action])) {
    // on/off switch of one of the constants of this page (stored for the current entity)
    $name = GETPOST('name', 'aZ09');
    $value = (GETPOST('value', 'int') ? 1 : 0);
    $error = 0;
    if (!in_array($name, $switchconstants[$action], true)) {
        $error++;
    } else {
        $res = dolibarr_set_const($db, $name, $value, 'chaine', 0, '', $conf->entity);
        if (!$res) $error++;
    }

    if (!$error) {
        if ($action == 'setdocemail') activateModule('modCron');
        setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
    } else {
        setEventMessages($langs->trans("Error"), null, 'errors');
    }
}
elseif ($action == 'docsemployes_mails') {
    // number of days before the expiry date of a document to send the alert (stored for the current entity)
    $nbrd = GETPOST('DOCSEMPLOYES_EMAIL_DAYS_BEFORE', 'int');
    $error = 0;
    if ($nbrd <= 0) {
        $error++;
    } else {
        $res = dolibarr_set_const($db, 'DOCSEMPLOYES_EMAIL_DAYS_BEFORE', $nbrd, 'chaine', 0, '', $conf->entity);
        if (!$res) $error++;
    }

    if (!$error) {
        setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
    } else {
        setEventMessages($langs->trans("Error"), null, 'errors');
    }
}
elseif ($action == 'docsemployes_sendtomail') {
    // address receiving the alerts (stored for the current entity)
    $sendto = trim(GETPOST('DOCSEMPLOYES_SENDTOMAIL', 'alpha'));
    if ($sendto !== '' && !isValidEmail($sendto)) {
        setEventMessages($langs->trans('ErrorFieldFormat', $langs->transnoentities('Send_Mail_To')), null, 'errors');
    } else {
        $res = dolibarr_set_const($db, "DOCSEMPLOYES_SENDTOMAIL", $sendto, 'chaine', 0, '', $conf->entity);
        if (!$res) {
            setEventMessages($langs->trans("Error"), null, 'errors');
        } else {
            setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
        }
    }
}
if(!empty($action)){
    header('Location: ./docsemployes_setup.php');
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

// // Configuration header
// $head = employeedocsAdminPrepareHead();
// dol_fiche_head(
//     $head,
//     'setting',
//     $langs->trans("Configuration"),
//     0,
//     "employeedocs@sghr"
// );

// Setup page goes here
$form=new Form($db);
$var=false;

// On/off switch rendered as a small POST form carrying the CSRF token (a setting never changes through a GET link)
$setupswitch = function ($switchaction, $constantname, $is_on) use ($langs) {
    $html = '<form method="post" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" style="display:inline-block;margin:0;padding:0;">';
    $html .= '<input type="hidden" name="token" value="'.newToken().'">';
    $html .= '<input type="hidden" name="action" value="'.dol_escape_htmltag($switchaction).'">';
    $html .= '<input type="hidden" name="name" value="'.dol_escape_htmltag($constantname).'">';
    $html .= '<input type="hidden" name="value" value="'.($is_on ? 0 : 1).'">';
    $html .= '<button type="submit" class="reposition" style="border:0;background:none;padding:0;cursor:pointer;">'.img_picto($langs->trans($is_on ? "Activated" : "Disabled"), $is_on ? 'switch_on' : 'switch_off').'</button>';
    $html .= '</form>';
    return $html;
};


$MenuMembers=$conf->global->ECV_GENERATE_CV_FOR_ADHERENTS;

print '<div class="setepparcauto">';
    // main on/off switch of the document expiry alerts
        print '<table class="noborder" width="100%">';

            print '<tr class="liste_titre">';
                print '<td>'.$langs->trans("Parameter").'</td>';
                print '<td>'.$langs->trans("Value").'</td>';
            print '</tr>';

            print '<tr>';
                print '<td>';

                $helpcontent = $langs->trans("docsemployescheckDocsMails");
                print $form->textwithpicto($langs->trans("docsemployescheckDocsMails"), $helpcontent, 1, 'help', '', 0, 2, 'watermarktooltip');

                print '</td>';
                print '<td>'.$setupswitch('setdocemail', 'DOCSEMPLOYES_SEND_EMAIL', !empty($conf->global->DOCSEMPLOYES_SEND_EMAIL)).'</td>';
            print '</tr>';

        print '</table>';
if (!empty($conf->global->DOCSEMPLOYES_SEND_EMAIL)) {
    
    print '<br>';

    print '<form id="col6-form" method="post" action="docsemployes_setup.php">';
        print '<input type="hidden" name="token" value="'.newToken().'">';
        print '<input type="hidden" name="action" value="docsemployes_sendtomail">';
        print '<br>';
        print '<table class="noborder" width="100%">';
            $sendto = '';
            if(!empty($conf->global->DOCSEMPLOYES_SENDTOMAIL)) 
                $sendto = $conf->global->DOCSEMPLOYES_SENDTOMAIL;
            print '<tr>';
                print '<td style="width:;" colspan="2">';
                    print $langs->trans("Send_Mail_To")."&nbsp;&nbsp;";
                    print '<input type="email" name="DOCSEMPLOYES_SENDTOMAIL" value="'.dol_escape_htmltag($sendto).'" style="width:250px;"> ';
                    print '<input type="submit" class="butAction" value="'.$langs->trans("Validate").'">';
                print '</td>';
            print '</tr>';
        print '</table>';
    print '</form>';

    print '<br>';

    // number of days before the expiry date of a document the alert is sent
    print '<form id="col5-form" method="post" action="docsemployes_setup.php">';
        print '<input type="hidden" name="token" value="'.newToken().'">';
        print '<input type="hidden" name="action" value="docsemployes_mails">';
        print '<br>';
            print '<table class="noborder" width="100%">';

                $nbd = 7;
                if(!empty($conf->global->DOCSEMPLOYES_EMAIL_DAYS_BEFORE)) 
                    $nbd = $conf->global->DOCSEMPLOYES_EMAIL_DAYS_BEFORE;

                print '<tr>';
                    print '<td style="width:;" colspan="2">';
                    print $langs->trans("Send_Mail_Before")."&nbsp;&nbsp;";

                    print '<input type="number" min="1" step="1" name="DOCSEMPLOYES_EMAIL_DAYS_BEFORE" value="'.(int) $nbd.'" style="width:50px;"> '.$langs->trans("Days")." ".$langs->trans("Before_Validity_Date");

                    print '<input type="submit" class="butAction" value="'.$langs->trans("Validate").'">';
                    print '</td>';
                print '</tr>';

            print '</table>';
    print '</form>';

    // on/off switches of the daily alerts (each switch is its own POST form: forms must not be nested)
    print '<table class="noborder" width="100%">';

                // DOCSEMPLOYES_SEND_EMAIL_EVRYDAY_BEFORE
                print '<tr>';
                    print '<td style="width: 230px; white-space: nowrap;">';

                    $tittxt = $langs->trans("SendMailEvryDayBefore");
                    $substitutionarray['__NBRDAYS__'] = '<b>'.(int) $nbd.'</b>';
                    complete_substitutions_array($substitutionarray, $langs);
                    $txttosh = make_substitutions($tittxt, $substitutionarray);

                    print $txttosh;

                    print '</td>';
                    print '<td>'.$setupswitch('setdocemail_beforeafter', 'DOCSEMPLOYES_SEND_EMAIL_EVRYDAY_BEFORE', !empty($conf->global->DOCSEMPLOYES_SEND_EMAIL_EVRYDAY_BEFORE)).'</td>';
                print '</tr>';

                // DOCSEMPLOYES_SEND_EMAIL_EVRYDAY_AFTER
                print '<tr>';
                    print '<td style="width: 230px; white-space: nowrap;">';

                    print $langs->trans("SendMailEvryDayAfter");

                    print '</td>';
                    print '<td>'.$setupswitch('setdocemail_beforeafter', 'DOCSEMPLOYES_SEND_EMAIL_EVRYDAY_AFTER', !empty($conf->global->DOCSEMPLOYES_SEND_EMAIL_EVRYDAY_AFTER)).'</td>';
                print '</tr>';

            print '</table>';

    print '<br>';

  
    $cronid = '';

    // The job was registered by the legacy module (module_name 'docsemployes', possibly renamed to 'sghr' at the merge)
    $sql = "SELECT rowid FROM " . MAIN_DB_PREFIX. "cronjob WHERE module_name IN ('sghr', 'docsemployes') AND classesname = 'employeedocs/class/EmployeeDocs.class.php' AND objectname = 'docsemployes' AND methodename = 'checkDocsMails'";
    $resql = $db->query($sql);

    if ($resql) {
        $obj = $db->fetch_object($resql);
        if ($obj) {
            $cronid = (int) $obj->rowid;
        }
        $db->free($resql);
    }

    if($cronid){
        print '<div>';
        print '<h4>'.$langs->trans("StepToFollowParcInterventionEmail").' : </h4>';
        print '</div>';

        print '<ol class="parclist">';
            // print '<li>'.$langs->trans("ActivateTravauxPlanifModule").'</li>';
            print '<li>';
            print $langs->trans("Gotothe");
            print ' <a target="_blank" href="'.dol_buildpath('/cron/admin/cron.php',2).'">'.$langs->trans("ConfigurationPageTravPlan").'</a> ';
            print $langs->trans("GenerateKeySecurity");
            print '<br>';
            print '</li>';
            print '<li>'.$langs->trans("VerifyThatEmailSentInYourPlateform").'<br></li>';
            // print '<li>';
            if(empty($conf->global->CRON_KEY)){
                print '<div class="pserrorcls">';
                print '<br><i>'.$langs->trans("PSSecurityKeyNotGenerated") .' (1.)</i>';
                print '</div>';
                // print '<br>';
            }
            // print '<li>';
            
            // // print $langs->trans("CopyTheLinkBelowToTheFile").' "<b>'.dol_buildpath('/conf/',1).'conf.php</b>" '.$langs->trans("WithTheLink").' :<br>';
            // print $langs->trans("CopyTheLinkBelowToTheFile").' "<b>'.dol_buildpath('/conf/conf.php',1).'</b>" :<br>';

            // $thlink = '';
            // $thlink .= "\$dolibarr_main_url_docsemployes_cronjob='";


            // global $dolibarr_main_url_root;
            // $urlwithouturlroot = preg_replace('/'.preg_quote(DOL_URL_ROOT, '/').'$/i', '', trim($dolibarr_main_url_root));
            // $urlwithroot = $urlwithouturlroot.DOL_URL_ROOT;
            // $url = $urlwithroot.'/public/cron/cron_run_jobs.php?'.(empty($conf->global->CRON_KEY) ? '' : 'securitykey='.$conf->global->CRON_KEY.'&').'userlogin='.$user->login.'&id='.$cronid;
            // $thlink .= $url."';<br>\n";

            // print '<div></div>';
            // print '<div class="divlink">'.$thlink.'</div>';
            // print '<div></div>';

            // print '<a href="'.dol_buildpath('/sghr/employeedocs/img/conf.png',2).'" target="_blank"><img src="'.dol_buildpath('/sghr/employeedocs/img/conf.png',2).'" alt="" class="" style="height:320px;margin: 10px 0 0;"></a>';
            // global $dolibarr_main_url_docsemployes_cronjob;
            // if(empty($dolibarr_main_url_docsemployes_cronjob)){
            //     print '<div class="pserrorcls">';
            //     print '<br><i>'.$langs->trans("StepThreeNotYet") .'</i>';
            //     print '</div>';
            // }
            // print '</li>';

            print '<li>';
           
            print $langs->trans("TheLinkTheFileToMakeInYourServerToBeExecute").' '.$langs->trans("Everydays").':<br>';
            // $thlink .= ' '.$langs->trans("Everydays").'<br>.';

            // $thlink = dol_buildpath('/sghr/employeedocs/cronjob.php');

            $thlink = '';

            $url_cron = 'cron_run_jobs';
            $ardolv = DOL_VERSION;
            $ardolv = explode(".", $ardolv);
            $dolvs = $ardolv[0];
            if($dolvs>14){
                $url_cron = 'cron_run_jobs_by_url';
            }

            global $dolibarr_main_url_root;
            $urlwithouturlroot = preg_replace('/'.preg_quote(DOL_URL_ROOT, '/').'$/i', '', trim($dolibarr_main_url_root));
            $urlwithroot = $urlwithouturlroot.DOL_URL_ROOT;
            $url = $urlwithroot.'/public/cron/'.$url_cron.'.php?'.(empty($conf->global->CRON_KEY) ? '' : 'securitykey='.rawurlencode($conf->global->CRON_KEY).'&').'userlogin='.rawurlencode($user->login);
            print '<b>'.dol_escape_htmltag($url).'</b>';

            print '<br>';
            print '</li>';
        print '</ol>';
    }else{
        print '<div class="pserrorcls">';
        print '<br><i>'.$langs->trans("DesacAndActivModule").'</i>';
        print '</div>';
    }

}

print '</div>';

llxFooter();

$db->close();