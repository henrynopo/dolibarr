<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');
// Fragment included by skill_admin/card.php only: entry gate, rights (cv->delete for confirm_delete) and CSRF token are checked by the includer.

if ($action == 'confirm_delete' && GETPOST('confirm') == 'yes' ) {

	if (!$id || $id <= 0) {
		header('Location: ./card.php?action=request&error=dalete_failed&id='.$id);
		exit;
	}

	$page = (int) GETPOST('page', 'int');

	$fetchresult = $Skill->fetch($id);
	if ($fetchresult <= 0) {	// unknown id (or row of another entity): nothing to delete
		setEventMessages($langs->trans('Error'), null, 'errors');
		header('Location: index.php?page='.$page);
		exit;
	}
	$iconname = (string) $Skill->icon;

	$error = $Skill->delete();

	if ($error == 1) {
		$dir = DOL_DATA_ROOT.'/ecv'.'/Skill/';
		$iconfile = $dir.basename($iconname);
		// The icon directory is shared by all skills and entities: the file is removed only when no other skill uses it.
		if ($iconname !== '' && basename($iconname) === $iconname && is_file($iconfile) && cvCountOtherSkillIconUsers($db, $iconname, $id) === 0) {
			unlink($iconfile);
		}
		header('Location: index.php?delete='.(int) $id.'&page='.$page);
		exit;
	}
	else {
		setEventMessages($langs->trans('Error'), $Skill->errors, 'errors');
		header('Location: card.php?id='.(int) $id.'&delete=1&page='.$page);
		exit;
	}
}


if( ($id && empty($action)) || $action == "delete" ){

	if($action == "delete"){
		// formconfirm(page, title, question, action, formquestion, selectedchoice, useajax): "Yes" goes to page + action=confirm_delete&confirm=yes
		// with the CSRF token added by the dialog, "No" goes back to page.
		print $form->formconfirm("card.php?id=".(int) $id."&page=".(int) $page, $langs->trans('Confirmation'), $langs->trans('msgconfirmdelet'), "confirm_delete", '', 0, 1);
	}

	$fetchresult = $Skill->fetch($id);
	$item = $Skill;
	if ($fetchresult <= 0) {
		print '<div class="error">'.$langs->trans('Error').'</div>';
	} else {
		print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'"  class="competcecv"><input type="hidden" name="token" value="'.newToken().'">';

		print '<input type="hidden" name="confirm" value="no" id="confirm" />';
		print '<input type="hidden" name="id" value="'.(int) $id.'" />';
		print '<input type="hidden" name="page" value="'.(int) $page.'" />';
		print '<table class="border" width="100%">';
		print '<tbody>';

		print '<tr>';
			print '<td class="titlefieldcreate">'.$langs->trans('ecv_competence');
			print '<td>'.dol_escape_htmltag($item->name).'</td>';
		print '</tr>';

		print '<tr>';
			print '<td  >'.$langs->trans('ecv_icon_competence');
			print '<td >';
			print '<div id="wrapper"><ul>';
			if (!empty($item->icon)) {
				$minifile = basename((string) $item->icon);
				// getAdvancedPreviewUrl() returns an empty array when the file type is not allowed for preview
				$dt_files = getAdvancedPreviewUrl('ecv', 'Skill/'.$minifile, 1, '&entity='.(int) $conf->entity);
				if (is_array($dt_files) && !empty($dt_files['url'])) {
					print '<li>';
					print ' <a href="'.dol_escape_htmltag($dt_files['url']).'" class="'.dol_escape_htmltag($dt_files['css']).'" target="'.dol_escape_htmltag($dt_files['target']).'" mime="'.dol_escape_htmltag($dt_files['mime']).'">' ;
					print '<img class="photo" title="'.dol_escape_htmltag($minifile).'" alt="Fichier binaire" src="'.dol_escape_htmltag($dt_files['url']).'" border="0" name="image" >';
					print '</a> ';
					print '</li>';
				}
			}
			print '</ul></div></td>';
		print '</tr>';
		print '</tbody>';
		print '</table>';

		// Actions
		$canwrite = ($user->admin || sghr_user_has_right($user, 'cv->write'));
		$candelete = ($user->admin || sghr_user_has_right($user, 'cv->delete'));
		print '<table class="" width="100%">';
		print '<tr>';
			print '<td colspan="2" >';
				print '<br>';
				if ($canwrite) {
					print '<a href="./card.php?id='.(int) $id.'&amp;action=edit" class="butAction">'.$langs->trans('Modify').'</a>';
				}
				if ($candelete) {
					print '<a href="./card.php?id='.(int) $id.'&amp;action=delete" class="butActionBTNC butActionDelete">'.$langs->trans('Delete').'</a>';
				}
				print '<a href="./index.php?page='.(int) $page.'" class="butAction">'.$langs->trans('Cancel').'</a>';
			print '</td>';
		print '</tr>';
		print '</table>';
		print '<div id="lightbox" style="display:none;"><p>X</p><div id="content"><img src="" /></div></div>';

		print '</form>';
	}
}

?>
