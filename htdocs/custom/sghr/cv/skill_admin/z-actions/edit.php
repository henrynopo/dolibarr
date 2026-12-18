<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');
// Fragment included by skill_admin/card.php only: entry gate, rights (cv->write) and CSRF token are checked by the includer.

if ($action == 'update' && $request_method === 'POST') {

	global $conf;

	$page = (int) GETPOST('page', 'int');

	$name = GETPOST('name', 'alphanohtml');	// no addslashes(): Skill::update() escapes the value for the database
	$fetchresult = $Skill->fetch($id);
	if ($fetchresult <= 0) {	// unknown id (or row of another entity): nothing to update
		setEventMessages($langs->trans('Error'), null, 'errors');
		header('Location: ./index.php?page='.$page);
		exit;
	}
	if ($name === '') {
		setEventMessages($langs->trans('ErrorFieldFormat'), null, 'errors');
		header('Location: ./card.php?id='.(int) $id.'&action=edit&page='.$page);
		exit;
	}
	$oldicon = (string) $Skill->icon;

	// The entity is never taken from the request: a skill can not be moved to another entity from this form.
	$data = array('name' => $name, 'entity' => (int) $conf->entity);

	$isvalid = $Skill->update($id, $data);

	if ($isvalid > 0) {
		// New icon (optional): image allow-list + real image content (cvValidateIconUpload() returns the sanitised file name).
		if (isset($_FILES['icon']) && !empty($_FILES['icon']['name'])) {
			$iconname = cvValidateIconUpload($_FILES['icon']['tmp_name'], $_FILES['icon']['name']);
			if ($iconname === '') {
				setEventMessages($langs->trans('ErrorFieldFormat'), null, 'errors');
			} else {
				$upload_dir = DOL_DATA_ROOT.'/ecv'.'/Skill/';
				if (dol_mkdir($upload_dir) >= 0) {
					$destfull = $upload_dir.$iconname;	// fixed directory + sanitised file name
					// The icon directory is shared by all skills and entities: an existing file is replaced only when
					// it is the icon of this skill and no other skill uses the same file name.
					if (basename($oldicon) === $iconname && is_file($destfull) && cvCountOtherSkillIconUsers($db, $iconname, $id) === 0) {
						unlink($destfull);
					}
					$resupload = dol_move_uploaded_file($_FILES['icon']['tmp_name'], $destfull, 0, 0, $_FILES['icon']['error'], 0);
					if (!is_string($resupload) && $resupload > 0) {
						$Skill->update($id, array('icon' => $iconname));
						$oldfile = $upload_dir.basename($oldicon);
						if ($oldicon !== '' && basename($oldicon) !== $iconname && is_file($oldfile) && cvCountOtherSkillIconUsers($db, $oldicon, $id) === 0) {
							unlink($oldfile);	// previous icon file, inside the skill directory only
						}
					}
				}
			}
		}

		header('Location: ./card.php?id='.(int) $id);
		exit;
	}
	else {
		setEventMessages($langs->trans('Error'), $Skill->errors, 'errors');
		header('Location: ./card.php?id='.(int) $id.'&action=edit&page='.$page);
		exit;
	}
}
if($action == "edit"){

	print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="competcecv"><input type="hidden" name="token" value="'.newToken().'">';

	$Skill->fetchAll('','',0,0,' and rowid = '.(int) $id);
	if (!is_object($Skill->rows[0])) {	// unknown id (or row of another entity): no form
		print '<div class="error">'.$langs->trans('Error').'</div>';
		return;
	}
	$item = $Skill->rows[0];

	print '<input type="hidden" name="action" value="update" />';
	print '<input type="hidden" name="id" value="'.(int) $id.'" />';
	print '<input type="hidden" name="page" value="'.(int) $page.'" />';
	print '<input type="hidden" name="entity" value="'.(int) $item->entity.'" />';


	print '<table class="border" width="100%">';
	print '<tbody>';
	print '<tr>';
	print '<td class="titlefieldcreate">'.$langs->trans('ecv_competence').'</td>';
	print '<td><input type="text" class="" id="name" name="name" required value="'.dol_escape_htmltag($item->name).'"  autocomplete="off"/>';
	print '</td>';
	print '</tr>';
	print '<tr>';
		print '<td >'.$langs->trans('ecv_icon_competence').'</td>';
		print '<td>';
		print '<div id="wrapper"> <ul style="list-style: none;">';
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
		print '</ul></div>';
		print '<input type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/bmp,image/svg+xml,image/x-icon" class="icon" id="icon" name="icon"  autocomplete="off"/>';
	print '</td>';
	print '</tr>';

	print '</tbody>';
	print '</table>';

	// Actions
	print '<table class="" width="100%">';
	print '<tr>';
		print '<td colspan="2" >';
		print '<br>';
		print '<input type="submit" value="'.$langs->trans('Validate').'" name="bouton" class="butAction" />';
		print '<a href="./card.php?id='.(int) $id.'" class="butAction">'.$langs->trans('Cancel').'</a>';
		print '</td>';
	print '</tr>';
	print '</table>';

	print '<div id="lightbox" style="display:none;"><p>X</p><div id="content"><img src="" /></div></div>';
	print '</form>';

	?>

	<?php
}

?>
