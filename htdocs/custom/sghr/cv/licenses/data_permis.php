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
dol_include_once('/sghr/cv/class/CvLicense.class.php');
$cvProfile              = new Cv($db);
$CvLicense   = new CvLicense($db);
    $id = (int) GETPOST('permis_id', 'int');
    $data=GETPOST('data', 'aZ09');
    
    $fetchresult = $CvLicense->fetch($id);
    $item=$CvLicense;
    if($data == 'select'){
        // Licence types come from select_permis(): select_language() does not exist on this class (was a fatal error)
        $outdata = $CvLicense->select_permis((string) $item->type, 'permis_new['.$id.'][name]');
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
            $outdata .='<td align="center" >';
            $outdata .='<input type="text" style="width:100%;" name="type" value="'.dol_escape_htmltag((string) $item->type).'" autocomplete="off"/>';
            $outdata .='</td>';
            $outdata .='<td align="center" >';
            $outdata .='<input type="number" style="width:60px;" name="year" value="'.dol_escape_htmltag((string) $item->year).'" autocomplete="off"/>';
            $outdata .='</td>';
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