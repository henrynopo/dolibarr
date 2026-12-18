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
dol_include_once('/sghr/cv/class/CvSkill.class.php');


$cvProfile              = new Cv($db);
$CvSkill   = new CvSkill($db);
$Skill   = new Skill($db);
    $id = (int) GETPOST('langue_id', 'int');
    $data=GETPOST('data', 'aZ09');
    $fetchresult = $CvSkill->fetch($id);
    $item=$CvSkill;
    $Skill->fetch((int) $item->fk_competance);
    if($data == 'select'){
        $outdata = $CvSkill->select_competances((int) $item->fk_competance, 'competances_new['.$id.'][name]');
        echo $outdata;
    }
    elseif($data == 'edit')
    {

        $minifile = getImageFileNameForSize((string) $Skill->icon, '');  
        $dt_files = getAdvancedPreviewUrl('ecv', 'Skill/'.$minifile, 1, '&entity='.(int) $conf->entity);
                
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
            
            $outdata .='<td>';

            $urlfile = DOL_DATA_ROOT.'/ecv'.'/Skill/'.$minifile;
            
            if(@getimagesize($urlfile))
            $outdata .=' <img alt="Photo" src="'.DOL_URL_ROOT.'/viewimage.php?modulepart=ecv&amp;entity='.(int) $conf->entity.'&amp;file=Skill/'.urlencode($minifile).'&amp;perm=download" height="30px" >';
            $outdata .= dol_escape_htmltag((string) $Skill->name);
            $outdata .='</td>';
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
        $('.select_competances').select2();
    });
</script>