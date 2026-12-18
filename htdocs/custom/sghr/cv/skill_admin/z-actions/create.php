
<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');
// Fragment included by skill_admin/card.php only: entry gate, rights (cv->write) and CSRF token are checked by the includer.

if ($action == 'create' && $request_method === 'POST') {

	global $conf;

	$name = GETPOST('name', 'alphanohtml');
	if ($name === '') {
		setEventMessages($langs->trans('ErrorFieldFormat'), null, 'errors');
		header('Location: ./card.php?action=add&page='.(int) $page);
		exit;
	}

	// Icon upload is optional: image allow-list + real image content (cvValidateIconUpload() returns the sanitised file name).
	$iconname = '';
	if (isset($_FILES['icon']) && !empty($_FILES['icon']['name'])) {
		$iconname = cvValidateIconUpload($_FILES['icon']['tmp_name'], $_FILES['icon']['name']);
		if ($iconname === '') {
			setEventMessages($langs->trans('ErrorFieldFormat'), null, 'errors');
			header('Location: ./card.php?action=add&page='.(int) $page);
			exit;
		}
	}

	$insert = array(
		'name' => $name,
		'entity' => (int) $conf->entity,
	);
	if ($iconname !== '') {
		$insert['icon'] = $iconname;
	}

	$avance = (int) $Skill->create($insert, 1);

	//If no SQL error we redirect to the request card
	if ($avance > 0) {
		if ($iconname !== '') {
			$upload_dir = DOL_DATA_ROOT.'/ecv'.'/Skill/';
			if (dol_mkdir($upload_dir) >= 0) {
				$destfull = $upload_dir.$iconname;	// fixed directory + sanitised file name, existing file never overwritten
				$resupload = dol_move_uploaded_file($_FILES['icon']['tmp_name'], $destfull, 0, 0, $_FILES['icon']['error'], 0);
				if (!is_string($resupload) && $resupload > 0) {
					$Skill->update($avance, array('icon' => $iconname));
				} else {
					setEventMessages($langs->trans('Error'), null, 'errors');
				}
			}
		}
		header('Location: ./card.php?id='.(int) $avance);
		exit;
	} else {
		// SQL error: reported as an event message, never as a detail in the URL
		setEventMessages($langs->trans('Error'), $Skill->errors, 'errors');
		header('Location: ./card.php?action=add&page='.(int) $page);
		exit;
	}
}

if($action == "add"){

	print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="competcecv"><input type="hidden" name="token" value="'.newToken().'">';

	print '<input type="hidden" name="action" value="create" />';
	print '<input type="hidden" name="page" value="'.(int) $page.'" />';
	print '<table class="border nc_table_" width="100%">';
	print '<tr>';
		print '<td class="titlefieldcreate">'.$langs->trans('ecv_competence').'</td>';
		print '<td><input type="text" name="name" required /></td>';
	print '</tr>';
	print '<tbody>';
	print '<tr>';
		print '<td>'.$langs->trans('ecv_icon_competence').'</td>';
		print '<td>';
		print '<input type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/bmp,image/svg+xml,image/x-icon" class="icon" id="icon" name="icon"  autocomplete="off"/>';
	print '</td>';

	print '</tr>';


	print '</tbody>';
	print '</table>';
	print '<br>';

	print '<br>';

	// Actions
	print '<table class="" width="100%">';
	print '<tr>';
		print '<td colspan="2" >';
		print '<br>';
		print '<input type="submit" value="'.$langs->trans('Validate').'" name="bouton" class="butAction" />';
		print '<a href="./index.php?page='.(int) $page.'" class="butAction">'.$langs->trans('Cancel').'</a>';
	print '</tr>';
	print '</table>';

	print '</form>';
	?>


	<?php
}
