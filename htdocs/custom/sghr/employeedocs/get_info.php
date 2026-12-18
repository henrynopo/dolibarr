<?php
// Ajax endpoint: keep the session token stable (the caller sends the current token of its page)
define('NOTOKENRENEWAL', 1);
	$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
	if (! $res && file_exists("../main.inc.php")) $res=@include("../main.inc.php");       // For root directory
	if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php"); // For "custom" 
	if (! $res) { die('Include of main fails'); }


// Entry gate: module enabled, authenticated internal user, sghr documents write right
// (the value returned feeds the create/edit forms, which already require this right)
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0 || (!$user->admin && !$user->hasRight('sghr', 'docs', 'write'))) {
	accessforbidden();
}

header('Content-Type: text/plain; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$out = '';

$id_user = GETPOST('id_user', 'int');
if ($id_user > 0) {
	$user_ = new User($db);
	$result = $user_->fetch($id_user);
	// Multi-company: the target user must belong to the current entity scope
	if ($result > 0 && in_array((int) $user_->entity, array_map('intval', explode(',', getEntity('user'))), true)) {
		$out = (string) $user_->email;
	}
}

echo $out;

?>