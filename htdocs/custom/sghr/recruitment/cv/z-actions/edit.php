<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');

if ($action == 'update' && $request_method === 'POST') {

    $page  = (int) GETPOST('page', 'int');

    // $d1 = GETPOST('debut');
    // $f1 = GETPOST('fin');
    $candidature_id = (int) GETPOST('candidature', 'int');
    $id = (int) GETPOST('id', 'int');
    $cv->fetch($id);
    $nom = GETPOST('nom', 'alpha');
    $type = GETPOST('type', 'aZ09');
    if (!in_array($type, array('fichier', 'url'), true)) $type = 'fichier';
    $date =date('Y-m-d');
    // L'entite n'est jamais prise dans la requete: toujours l'entite courante
    $entity = (int) $conf->entity;
    $url='';
    if($type == 'url' && GETPOST('url', 'alpha')){
        $url=recrutement_safe_url(GETPOST('url', 'alpha'));
    }
    // Un CV de type "fichier" conserve le nom du fichier deja stocke (seul l'upload ou la suppression le change)
    $fichier = ($type == 'url') ? $url : (string) $cv->fichier;
    $data = array(
        'nom'         =>  $nom,
        'type'        =>  $type,
        'date'        =>  $date,
        'fichier'     =>  $fichier,
        'candidature' =>  $candidature_id,
        'entity' =>  $entity,
    );
    $isvalid = $cv->update($id, $data);
    $cv->fetch($id);
    // $composantes_new = (GETPOST('composantes_new'));
    // $composantes = (GETPOST('composantes'));
    // $composants_deleted = explode(',', GETPOST('composants_deleted'));
    // Seul le fichier reellement rattache a cette ligne peut etre supprime (plus de chemin construit depuis la requete)
    $cv_deleted = GETPOST('cv_deleted', 'alpha');

    if ($isvalid > 0) {

         if($cv_deleted !== '' && (string) $cv->fichier !== '' && basename((string) $cv->fichier) === $cv_deleted){

            $delpath = recrutement_cv_path($cv->candidature, $id, $cv->fichier);
            if($delpath !== '' && is_file($delpath)){
                unlink($delpath);
                $cv->update($id, array('fichier' => ''));
            }

        }

        if(!empty($_FILES['document']['name'])){

            $TFile = $_FILES['document'];
            $filname = recrutement_upload_filename($TFile['name']);
            if ($filname === '') {
                setEventMessages($langs->trans('ErrorBadParameters'), null, 'errors');
            } elseif ($TFile['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($TFile['tmp_name'])) {
                setEventMessages($langs->trans('ErrorFileSizeTooLarge'), null, 'errors');
            } else {
                $upload_dir = sghr_legacy_data_dir('recrutement').'/Candidate/'.(int) $cv->candidature.'/cv/'.(int) $id.'/';
                if (dol_mkdir($upload_dir) >= 0)
                {
                    $destfull = $upload_dir.$filname;

                    $resupload  = dol_move_uploaded_file($TFile['tmp_name'], $destfull, 0, 0, $TFile['error'], 0);
                    if ($resupload > 0) {
                        // l'ancien fichier de cette ligne est remplace
                        $oldpath = ((string) $cv->fichier !== '') ? recrutement_cv_path($cv->candidature, $id, $cv->fichier) : '';
                        if ($oldpath !== '' && $oldpath !== $destfull && is_file($oldpath)) unlink($oldpath);
                        $result = $cv->update($id, array('fichier' => $filname));
                    } else {
                        setEventMessages($langs->trans('ErrorFailedToSaveFile'), null, 'errors');
                    }
                }
            }
        }
        header('Location: ./card.php?id='.(int) $id.'&candidature='.(int) $candidature_id);
        exit;
    }
    else {
        header('Location: ./card.php?id='.(int) $id.'&update=0');
        exit;
    }
}
$etat =GETPOST('etat', 'aZ09');


if($action == "edit"){

    print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" class="card_cvcandid"><input type="hidden" name="token" value="'.newToken().'">';

    print '<input type="hidden" name="action" value="update" />';
    print '<input type="hidden" name="id" value="'.(int) $id.'" />';
    print '<input type="hidden" name="page" value="'.(int) $page.'" />';
    print '<input type="hidden" name="entity" value="'.(int) $conf->entity.'" />';
    print '<input type="hidden" name="candidature" value="'.(int) $candidature_id.'" />';
    print '<table class="border nc_table_" width="100%">';
        print '<tbody>';
            $cv->fetch($id);
            $item = $cv;
            print '<tr>';
                print '<td class="fieldrequired firsttd200px">'.$langs->trans('nom').'</td>';
                print '<td ><input type="text" class="" id="nom" required value="'.dol_escape_htmltag($item->nom).'"  style="padding:8px 0px 8px 8px; width:100%" name="nom"  autocomplete="off"/>';
                print '</td>';
            print '</tr>';

            print '<tr>';
                $candidature->fetch($item->candidature);
                print '<td >'.$langs->trans('candidature').'</td>';
                print '<td >'.$candidature->getNomUrl(0).'</td>';
            print '</tr>';

            print '<tr>';
                print '<td >'.$langs->trans('type').'</td>';
                print '<td>';
                    $select = '<select name="type" id="type" class="width150">';
                        $select.= '<option value="fichier" >'.$langs->trans('fiche').'</option>';
                        $select.= '<option value="url">'.$langs->trans('url').'</option>';
                    $select.= '</select>';
                    $select =str_replace('value="'.dol_escape_htmltag($item->type).'"','value="'.dol_escape_htmltag($item->type).'" selected',$select);
                    print $select;
                print '</td>';
            print '</tr>';

            print '<tr>';
                print '<td>'.$langs->trans('fichiers').'</td>';
                print '<td>';
                    if($item->type == 'fichier'){
                        $stl_url = 'display:none;';
                        $stl_file = '';
                    }else{
                        $stl_file = 'display:none';
                        $stl_url = '';
                    }
                    if($item->fichier){
                        print '<div id="d_wrapper" style="'.$stl_file.'"> <ul>';


                            $array_img=[
                                'doc'   => dol_buildpath('/sghr/recruitment/images/doc.png',2),
                                'docx'  => dol_buildpath('/sghr/recruitment/images/doc.png',2),
                                'ppt'   => dol_buildpath('/sghr/recruitment/images/ppt.png',2),
                                'pptx'  => dol_buildpath('/sghr/recruitment/images/ppt.png',2),
                                'xls'   => dol_buildpath('/sghr/recruitment/images/xls.png',2),
                                'xlsx'  => dol_buildpath('/sghr/recruitment/images/xls.png',2),
                                'txt'   => dol_buildpath('/sghr/recruitment/images/text.png',2),
                                'sans'  => dol_buildpath('/sghr/recruitment/images/sans.png',2),
                            ];
                            
                            $ext = explode(".",$item->fichier);
                            $ext = $ext[count($ext) - 1];
                            print '<li>';
                                $minifile = getImageFileNameForSize($item->fichier, '');
                                $minifile = dol_escape_htmltag($minifile);
                                // Telechargement via le point d'entree du module (cv/card.php), le lien core document.php est mort
                                $dt_files = array('url' => recrutement_cv_url($item, 1), 'css' => 'documentpreview', 'target' => '_blank', 'mime' => '');
                                if(in_array($ext, ['png','jpeg','jpg','gif','tif'])){
                                    print ' <a href="'.$dt_files['url'].'" class="'.$dt_files['css'].'" target="'.$dt_files['target'].'" rel="noopener noreferrer">' ;
                                        print '<img class="photo" title="'.$minifile.'" alt="Fichier binaire" src="'.recrutement_cv_url($item, 1).'" border="0" name="image" >';
                                    print '</a> ';
                                }
                                else{
                                    if(array_key_exists($ext, $array_img)){
                                        $src = $array_img[$ext];
                                        print ' <a href="'.recrutement_cv_url($item).'" title="'.$minifile.'">' ;
                                            print '<img class="photo" alt="Fichier binaire" src="'.$src.'" border="0" name="image" >';
                                        print '</a> ';
                                    }elseif($ext == 'pdf'){
                                        $src_pdf = dol_buildpath('/sghr/recruitment/images/pdf.png',2);
                                        print ' <a href="'.$dt_files['url'].'" class="'.$dt_files['css'].'" target="'.$dt_files['target'].'" rel="noopener noreferrer" title="'.$minifile.'">' ;
                                            print '<img class="photo" alt="Fichier binaire" src="'.$src_pdf.'" border="0" name="image" >';
                                        print '</a> ';
                                    }else{
                                        $src = $array_img['sans'];
                                        print ' <a href="'.recrutement_cv_url($item).'" title="'.$minifile.'">' ;
                                            print '<img class="photo" alt="Fichier binaire" src="'.$src.'" border="0" name="image" >';
                                        print '</a> ';
                                    }
                                }
                                print '<div class="files" align="left" data-file="'.$minifile.'">'.img_delete('default','class="remove_cv"').' <span class="name_file">'.dol_trunc($minifile, 10).'</span></div>';

                            print '</li>';  

                            print '<input type="hidden" name="cv_deleted" id="cv_deleted" >';
                        print '</ul></div>';
                    }

                    // print '<img  src="'.DOL_MAIN_URL_ROOT.'/theme/md/img/edit.png" id="edit">';
                print '<input type="text" style="'.$stl_url.'" value="'.dol_escape_htmltag(recrutement_safe_url($item->fichier)).'"  name="url" id="url">';
                print '<a class="butAction" style="'.$stl_file.'" id="importer" >'.$langs->trans('importer').'</a>';
                print '<input type="file" name="document" id="fichier" style="display:none;">';
                print '</td>';
            print '</tr>';

        print '</tbody>';
    print '</table>';

    //  if($item->poste){
    //     $id_general=$item->poste;
    //     $source='poste';
    // }elseif($item->candidature){
    //     $id_general=$item->candidature;
    //     $source='candidature';
    // }

    $id_general=$candidature_id;
    $source='candidature';
    // Actions

    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" >';
            print '<br>';
            print '<a class="butAction" id="validatesumitbutton">'.$langs->trans('Validate').'</a>';
            print '<input type="submit" value="'.$langs->trans('Validate').'" style="display:none" name="bouton" class="butAction inpt_submit" />';
            print '<a href="./index.php?page='.(int) $page.'&'.$source.'='.(int) $id_general.'&candidature='.(int) $candidature_id.'" class="butAction">'.$langs->trans('Cancel').'</a>';
        print '</td>';
    print '</tr>';
    print '</table>';

    print '</form>';
    print '<div id="lightbox" style="display:none;"><p>X</p><div id="content"><img src="" /></div></div>';

    ?>
    <?php
}

?>


<script>
    $(function(){

        $('span.remove_cv').click(function() {
            var filename = $(this).parent().data("file");
            $('#cv_deleted').val(filename);
            $(this).parent().parent().remove();
        });


        $('#importer').click(function(){
            $('#fichier').trigger('click');
        });
        $('#edit').click(function(){
            $('#fichier').trigger('click');
        });
        $('#type').select2();
        $('#type').change(function(){
            if($('#type').val()=="url"){
                $('#url').show();
                $('#url').attr('readonly',false);
                $('#importer').hide();
                $('#edit').hide();
            }
            else{
                // $('#url').val('');
                $('#url').attr('readonly',true);
                $('#importer').show();
            }
        });
        $('#fichier').change(function(){
            $val  = $('#fichier').val().split('\\');
            $name = $val[$val.length-1];
            if($name!=''){
                $('#url').html('');
                $('#url').val($name);
            }
        });

    });
</script>

<style>
    #edit:hover{
        cursor: pointer;
    }
</style>