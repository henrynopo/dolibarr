<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }
dol_include_once('/sghr/lib/sghr.lib.php');
// Entry gate: module enabled, internal user only, CV read right (before any data access)
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0) accessforbidden();
if (!$user->admin && !$user->hasRight('sghr', 'cv', 'read')) accessforbidden();


dol_include_once('/sghr/cv/class/Cv.class.php');
dol_include_once('/sghr/cv/class/CvLanguage.class.php');
$cvProfile              = new Cv($db);
$CvLanguage   = new CvLanguage($db);
    $id = (int) GETPOST('langue_id', 'int');
    $data=GETPOST('data', 'aZ09');
    
    $fetchresult = $CvLanguage->fetch($id);
    $item=$CvLanguage;
    // the stored language code is only trusted when it looks like one (it goes into a flag picture title and a translation key)
    $langcode = (is_string($item->name) && preg_match('/^[a-zA-Z]{2,3}(_[a-zA-Z]{2,4})?$/', $item->name)) ? $item->name : '';
    if($data == 'select'){
        $outdata = $CvLanguage->select_language($langcode, 'langues_new['.$id.'][name]');
        echo $outdata;
    }
    elseif($data == 'edit')
    {
        $langs->loadLangs(array('admin', 'languages', 'other', 'companies', 'products', 'members', 'projects', 'hrm', 'agenda'));

        if ($fetchresult <= 0) {
            // unknown row or row of another entity: nothing to edit
            echo '<tr><td colspan="3">'.dol_escape_htmltag($langs->trans('Error')).'</td></tr>';
            return;
        }
        $outdata = '<tr class="rating_edit">';
            $outdata.='<input name="id" type="hidden" value="'.$id.'">';
            $outdata.='<input name="id_ecv" type="hidden" value="'.(int) $item->fk_ecv.'">';
            $outdata.='<input name="action"  type="hidden" value="edit">';
            $outdata.='<input name="entity"  type="hidden" value="'.(int) $item->entity.'">';
            $outdata .='<td> '.picto_from_langcode($langcode).' '.dol_escape_htmltag((($langcode !== '') ? $langs->trans("Language_".$langcode) : (string) $item->name)).'</td>';
            $outdata .='<td align="center" >';
            $outdata .='<div class="rating" >';
            $rating='<input type="radio" id="st5_'.$id.'" name="value" value="5" /><label for="st5_'.$id.'"></label>';
                $rating.='<input type="radio" id="st4_'.$id.'" name="value" value="4" /><label for="st4_'.$id.'"></label>';
                $rating.='<input type="radio" id="st3_'.$id.'" name="value" value="3" /><label for="st3_'.$id.'"></label>';
                $rating.='<input type="radio" id="st2_'.$id.'" name="value" value="2" /><label for="st2_'.$id.'"></label>';
                $rating.='<input type="radio" id="st1_'.$id.'" name="value" value="1" /><label for="st1_'.$id.'"></label>';
                $rating = str_replace('value="'.(int) $item->value.'"', 'value="'.(int) $item->value.'" checked', $rating);
                $outdata .=$rating;
            $outdata .='</div></td>';
            $outdata.='<td align="center" style="width:8px;"><input type="submit" style="display:none" value="'.$langs->trans('Validate').'" name="bouton" class="butAction valider" /> <img src="'.dol_buildpath('/sghr/cv/images/check.png',2).'" height="25px" class="img_valider"></td>';
        $outdata .= '</tr>'; 
        $outdata .= '<tr><td colspan="3" style="border:none !important" align="right"><a href="./index.php?id_ecv='.(int) $item->fk_ecv.'" class="butAction">'.$langs->trans('Cancel').'</a></td><tr>';
        $outdata.='<script>$(document).ready(function(){$( ".datepickerecvmod" ).datepicker({dateFormat: "dd/mm/yy"}); $(".valider").hide(); $(".img_valider").click(function(){$(".valider").trigger("click")}); });</script>';
        echo $outdata; 
    }
?>
<script>
    $(document).ready(function(){
        $('.lg').select2();
    });
</script>