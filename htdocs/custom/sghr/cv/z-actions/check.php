<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }
// Entry gate: module enabled, internal user only, cv read right.
if (!isModEnabled('sghr')) accessforbidden();
if (empty($user->id) || $user->socid > 0) accessforbidden();
dol_include_once('/sghr/lib/sghr.lib.php');
if (!$user->admin && !sghr_user_has_right($user, 'cv->read')) accessforbidden();


dol_include_once('/sghr/cv/class/Cv.class.php');

$cvProfile              = new Cv($db);

$element = GETPOST('element', 'aZ09');

if($element == 'ADHERENT'){
    $html = $cvProfile->select_user(0,'fk_user',1,"rowid","login");
}else{
    $html = $cvProfile->select_adherent(0,'fk_adherent',1,"rowid","login");
}
    	
header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
echo json_encode($html);

?>
