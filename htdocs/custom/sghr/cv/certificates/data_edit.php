<?php
// Fragment loaded by AJAX (index.php, "edit" icon of one certificate). Read only: returns the edit row of the certificate.
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom"
if (! $res) { die('Include of main fails'); }

// Entry gate (this script is directly reachable): module enabled, internal user only, cv read right
if (!isModEnabled('sghr')) accessforbidden();
if (empty($user->id) || $user->socid > 0) accessforbidden();
dol_include_once('/sghr/lib/sghr.lib.php');
if (!$user->admin && !sghr_user_has_right($user, 'cv->read')) accessforbidden();


dol_include_once('/sghr/cv/class/Cv.class.php');
dol_include_once('/sghr/cv/class/CvCertificate.class.php');
dol_include_once('/sghr/cv/lib/cv.lib.php');
$cvProfile              = new Cv($db);
$CvCertificate   = new CvCertificate($db);
    $id = (int) GETPOST('id', 'int');
    // fetch() is limited to the current entity: an unknown row must not produce an empty edit row
    if ($id <= 0 || $CvCertificate->fetch($id) <= 0) {
        echo '<tr><td colspan="7">'.dol_escape_htmltag($langs->trans('Error')).'</td></tr>';
        return;
    }
    $item=$CvCertificate;
    $debut = cvFormatDmy($item->debut);
    $fin = cvFormatDmy($item->fin);
    $data = '';
    $data.='<tr>';
            $data.='<input name="id" type="hidden" value="'.(int) $id.'">';
            $data.='<input name="id_ecv" type="hidden" value="'.(int) $item->fk_ecv.'">';
            $data.='<input name="action"  type="hidden" value="edit">';
            // no "entity" field any more: the server forces the entity of the current context
        $data.='<td style="width:14px;"><input  type="text" name="etablissement" value="'.dol_escape_htmltag($item->etablissement).'" autocomplete="off"  /></td> ';


        $data.='<td> <input style="width:95%;" name="intitule" autocomplete="off" value="'.dol_escape_htmltag($item->intitule).'" /></td>';


        $data.='<td style="width:8px;"><input type="text" name="debut" class="datepickerecvmod debut" id="debut" value="'.dol_escape_htmltag($debut).'" autocomplete="off" /></td>';

        $data.='<td style="width:8px;"><input  type="text" name="fin" class="datepickerecvmod fin" id="fin" value="'.dol_escape_htmltag($fin).'" autocomplete="off"  /></td> ';
        $data.='<td> <textarea style="width:95%;" name="description" autocomplete="off">'.dol_escape_htmltag($item->description, 0, 1).'</textarea></td>';

        $data.='<td><input type="file" accept="image/*,.pdf,application/pdf" class="copie" id="copie" name="copie" style="display:none;" autocomplete="off"/>';
        $data.='<span>';
            if($item->copie){
                $data.= dol_escape_htmltag($item->copie);
            }
        $data.='</span>';
        $data.='<a class="butAction" id="upload" onclick="getcopie(this);" style="background-color:#3c4664; color:white; float: right;" > Upload </a></td>';

        $data.='<td align="center" style="width:8px;"><input type="submit" value="'.dol_escape_htmltag($langs->trans('Validate')).'" name="bouton" class="butAction valider" /> <img src="'.dol_buildpath('/sghr/cv/images/check.png',2).'" height="25px" class="img_valider"></td>';
    $data.='</tr>';
    $data .= '<tr><td colspan="7" style="border:none !important" align="right"><a href="./index.php?id_ecv='.(int) $item->fk_ecv.'" class="butAction">'.$langs->trans('Cancel').'</a></td><tr>';

    $data.='<script>$(document).ready(function(){$( ".datepickerecvmod" ).datepicker({dateFormat: "dd/mm/yy"}); $(".valider").hide(); $(".img_valider").click(function(){$(".valider").trigger("click")}); });</script>';

    echo $data;
?>
<script>
    $(document).ready(function(){
        $(".niveau").select2();
        $( "#debut" ).change( function(){
            $min=$(this).val();
            $("#fin").datepicker( "option", "minDate", $min );
        });
        $( "#fin" ).change( function(){
            $max=$(this).val();
            $("#debut" ).datepicker( "option", "maxDate", $max );
        });


    });
</script>
