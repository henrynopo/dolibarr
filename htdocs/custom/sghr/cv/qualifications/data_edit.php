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
dol_include_once('/sghr/cv/class/CvQualification.class.php');
$cvProfile              = new Cv($db);
$CvQualification   = new CvQualification($db);
    $id = (int) GETPOST('id', 'int');

    // $id_delete=GETPOST('delete_id');
    // if(!empty($id_delete)){
    //     $representant->fetch($id_delete);
    //     $error = $representant->delete();
    // }
    if ($id <= 0 || $CvQualification->fetch($id) <= 0) {
        // unknown row or row of another entity: nothing to edit
        echo '<tr><td colspan="3">'.dol_escape_htmltag($langs->trans('Error')).'</td></tr>';
        return;
    }
    $item=$CvQualification;
 
    $data.='<tr>';
            $data.='<input name="id" type="hidden" value="'.$id.'">';
            $data.='<input name="id_ecv" type="hidden" value="'.(int) $item->fk_ecv.'">';
            $data.='<input name="action"  type="hidden" value="edit">';
            $data.='<input name="entity"  type="hidden" value="'.(int) $item->entity.'">';
        $data.='<td ><input  type="text" name="name" value="'.dol_escape_htmltag((string) $item->name).'" autocomplete="off" style="width:99%;" /></td> ';

        $data.='<td align="center" ><input type="submit" value="'.$langs->trans('Validate').'" name="bouton" class="butAction valider" /> <img src="'.dol_buildpath('/sghr/cv/images/check.png',2).'" height="25px" class="img_valider"></td>';
    $data.='</tr>';
    $data.= '<tr><td colspan="3" style="border:none !important" align="right"><a href="./index.php?id_ecv='.(int) $item->fk_ecv.'" class="butAction">'.$langs->trans('Cancel').'</a></td><tr>';
    
    $data.='<script>$(document).ready(function(){ $(".valider").hide(); $(".img_valider").click(function(){$(".valider").trigger("click")}); });</script>';
    	
    echo $data;
?>
<script>
    $(document).ready(function(){
        $( "#debut" ).change( function(){
            $min=$(this).val();
            $("#fin").datepicker( "option", "minDate", $min );
        });
        $( "#fin" ).change( function(){
            $max=$(this).val();
            $("#debut").datepicker( "option", "maxDate", $max );
        });
        

    });
</script>