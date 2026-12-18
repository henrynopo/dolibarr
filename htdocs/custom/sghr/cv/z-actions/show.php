<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');
// Fragment included by card.php only: entry gate, rights per action (cv->delete for confirm_delete) and CSRF token are checked by the includer.

if ($action == 'confirm_delete' && $request_method === 'POST' && GETPOST('confirm') == 'yes' ) {

	if (!$id || $id <= 0) {
		header('Location: ./card.php?action=request&error=dalete_failed&id='.$id);
		exit;
	}

	$page = (int) GETPOST('page', 'int');

	// The CV must exist in the current entity before anything is deleted (Cv::delete() uses the rowid loaded by fetch()).
	$fetchresult = $cvProfile->fetch($id);
	if ($fetchresult <= 0) {
		setEventMessages($langs->trans('Error'), null, 'errors');
		header('Location: ./card.php?id='.(int) $id.'&page='.$page);
		exit;
	}

	// Child rows: one DELETE per table (fixed list of tables, no query per row), scoped to this CV and to the current entity,
	// same scope as the fetch()+delete() per row it replaces. CvLicense rows were never deleted here (legacy behaviour kept).
	$childscope = ' WHERE fk_ecv = '.(int) $id.' AND entity = '.(int) $conf->entity;
	$childerror = 0;
	foreach (array('CvCertificate', 'CvExperience', 'CvSkill', 'CvEducation', 'CvLanguage', 'CvQualification') as $childtable) {
		$resql = $db->query('DELETE FROM '.MAIN_DB_PREFIX.$childtable.$childscope);
		if (!$resql) {
			$childerror++;
			dol_syslog(__FILE__.' delete children of cv '.$id.' in '.$childtable.' '.$db->lasterror(), LOG_ERR);
		}
	}

	$error = ($childerror > 0) ? -1 : $cvProfile->delete();
	if ($error == 1) {
		header('Location: index.php?delete='.(int) $id.'&page='.$page);
		exit;
	} else {
		setEventMessages($langs->trans('Error'), null, 'errors');
		header('Location: card.php?id='.(int) $id.'&delete=1&page='.$page);
		exit;
	}
}


if( ($id && empty($action)) || $action == "delete" ){

	if ($action == "delete") {
		// formconfirm(page, title, question, action, formquestion, selectedchoice, useajax): "Yes" goes to page + action=confirm_delete&confirm=yes
		// with the CSRF token added by the dialog, "No" goes back to page.
		print $form->formconfirm("card.php?id=".(int) $id."&page=".(int) $page, $langs->trans('Confirmation'), $langs->trans('msgconfirmdelet'), "confirm_delete", '', 0, 1);
	}

	$fetchresult = $cvProfile->fetch($id);
	$item = $cvProfile;
	$date = cvFormatDmy($item->datehire);

	if ($fetchresult <= 0) {
		print '<div class="error">'.$langs->trans('Error').'</div>';
	} else {
		print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" class="card_ecv"><input type="hidden" name="token" value="'.newToken().'">';

		print '<input type="hidden" name="confirm" value="no" id="confirm" />';
		print '<input type="hidden" name="id" value="'.(int) $id.'" />';
		print '<input type="hidden" name="page" value="'.(int) $page.'" />';
		print '<table class="border nc_table_" width="100%">';
		print '<tbody>';

		if ($item->useroradherent == 'ADHERENT') {
			$resfetch = ($adherent_cv->fetch((int) $item->fk_user) > 0);
			$nameusr = $resfetch ? $adherent_cv->getNomUrl(1) : '';
		} else {
			$resfetch = ($user_cv->fetch((int) $item->fk_user) > 0);
			$nameusr = $resfetch ? $user_cv->getNomUrl(1) : '';
		}
		print '<tr>';
			print '<td >'.$langs->trans('ecv_ref').'</td>';
			print '<td >'.$item->getNomUrl(0).'</td>';
		print '</tr>';

		print '<tr>';
			if ($item->useroradherent == 'ADHERENT')
				print '<td >'.$langs->trans('ecv_Member').'</td>';
			else
				print '<td >'.$langs->trans('ecv_employe').'</td>';
			if (!empty($item->fk_user) && $nameusr !== '') {
				print '<td >'.$nameusr.'</td>';
			}
		print '</tr>';

		print '<tr>';
			print '<td >'.$langs->trans('ecv_date').'</td>';
			print '<td>'.dol_escape_htmltag($date).'</td>';
		print '</tr>';

		//$name_cv=['cv_1'=>'Modéle 1','cv_2'=>'Modéle 2','cv_3'=>'Modéle 3'];
		$name_cv=array('cv_1'=>$langs->trans('Modéle').' 1','cv_2'=>$langs->trans('Modéle').' 2','cv_3'=>$langs->trans('Modéle').' 3');
		// Template name is validated (also used as a file name) and falls back to cv_1 when the stored value is unknown.
		$cvtemplate = cvAllowedTemplate($item->module);
		if ($cvtemplate === false) $cvtemplate = 'cv_1';

		print '<tr class="hideonsmartphone">';
			print '<td >'.$langs->trans('ecv_modele').'</td>';

			print '<td colspan="3" id="files">';
			print '<div id="wrapper"><ul>';
			{
				$cv = dol_escape_htmltag(dol_buildpath("/sghr/cv/images/".$cvtemplate.".png", 2));
				print '<li> <a href="'.$cv.'" class="lightbox_trigger"> <img   alt="Photo" src="'.$cv.'" ><br><b align="center">'.dol_escape_htmltag($name_cv[$cvtemplate]).'</b></a> </li>';
			}
			print '</ul></div></td>';
		print '</tr>';

		print '<tr>';
			print '<td >'.$langs->trans('ecv_poste').'</td>';
			print '<td>'.dol_escape_htmltag($item->poste, 1, 1).'</td>';
		print '</tr>';

		print '<tr>';
			print '<td >'.$langs->trans('ecv_objectifs').'</td>';
			print '<td >'.dol_escape_htmltag($item->objectifs, 1, 1).'</td>';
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
				print '<a style="float:right;"  href="./card.php?id='.(int) $id.'&amp;action_export=pdf&amp;id_cv='.$cvtemplate.'&amp;token='.newToken().'" target="_blank" class="butAction">'.$langs->trans('Export_pdf').'</a>';
			print '</td>';
		print '</tr>';
		print '</table>';

		print '<div id="lightbox" style="display:none;"><p>X</p><div id="content"><img src="" /></div></div>';
		print '</form>';
	}
}

?>
