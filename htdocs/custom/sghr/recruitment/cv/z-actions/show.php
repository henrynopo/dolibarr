<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');

if ($action == 'confirm_delete' && GETPOST('confirm', 'aZ09') == 'yes' ) {
    
    if (!$id || $id <= 0) {
        header('Location: ./card.php?action=request&error=dalete_failed&id='.(int) $id);
        exit;
    }

    $page  = (int) GETPOST('page', 'int');
    $id_candidature = (int) GETPOST('id_candidature', 'int');
    $parms='';
    // die($candidature);
    $cv->fetch($id);
    if($cv){
        // $parms='&candidature='.$candidature;
        $parms='&candidature='.$cv->candidature;
    }

    $error = $cv->delete();

    if ($error == 1) {

        // Seul le fichier rattache a la ligne supprimee est efface, et seulement s'il est confine au repertoire de donnees
        $delpath = ((string) $cv->fichier !== '') ? recrutement_cv_path($cv->candidature, $id, $cv->fichier) : '';
        if ($delpath !== '' && is_file($delpath)) {
            unlink($delpath);
        }

        header('Location: index.php?delete='.(int) $id.'&candidature='.(int) $cv->candidature.'&page='.(int) $page);
        exit;
    }
    else {
        header('Location: card.php?delete=1&candidature='.(int) $cv->candidature.'&page='.(int) $page);
        exit;
    }
}


if( ($id && empty($action)) || $action == "delete" ){
    
    // $h = 0;
    // $head = array();
    // $head[$h][0] = dol_buildpath("/avancementtravaux/card.php?id=".$id, 1);
    // $head[$h][1] = $langs->trans($modname);
    // $head[$h][2] = 'affichage';
    // $h++;
    // dol_fiche_head($head,'affichage',"",0,"logo@avancementtravaux");

    $id_candidature = (int) GETPOST('candidature', 'int');

    $cv->fetch($id);
    $item = $cv;

    if($action == "delete"){
        print $form->formconfirm("card.php?id=".(int) $id."&page=".(int) $page.'&candidature='.(int) $item->candidature, dol_escape_htmltag($langs->trans('Confirmation')) , dol_escape_htmltag($langs->trans('msgconfirmdelet')),"confirm_delete", 'index.php?page='.(int) $page.'&candidature='.(int) $item->candidature, 0, 0); // no ajax: ajax confirmation sends the delete as GET, handler requires POST
    }

    print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'"  class="card_cvcandid"><input type="hidden" name="token" value="'.newToken().'">';

        print '<input type="hidden" name="confirm" itemue="no" id="confirm" />';
        print '<input type="hidden" name="id" value="'.(int) $id.'" />';
        print '<input type="hidden" name="id_candidature" value="'.(int) $item->candidature.'" />';
        print '<input type="hidden" name="page" value="'.(int) $page.'" />';
        print '<table class="border" width="100%">';

        print '<tbody>';
            print '<tr>';
                print '<td style="width:20% !important">'.$langs->trans('nom');
                print '<td style="width:80% !important">'.dol_escape_htmltag($item->nom).'</td>';
            print '</tr>';

            print '<tr>';

                    $candidature->fetch($item->candidature);
                    print '<td >'.$langs->trans('candidature').'</td>';
                    print '<td >'.$candidature->getNomUrl().'</td>';

            print '</tr>';

            print '<tr>';
                print '<td >'.$langs->trans('fichiers');
                print '<td>';
                    print '<div id="d_wrapper"><ul>';
                        print '<li>';            
                            if($item->fichier){

                                if($item->type == 'fichier' && $item->fichier){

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
                                    $minifile = dol_escape_htmltag(getImageFileNameForSize($item->fichier, ''));  
                                    $dt_files = array('url' => recrutement_cv_url($item, 1), 'css' => 'documentpreview', 'target' => '_blank', 'mime' => '');
                                    if(in_array($ext, ['png','jpeg','jpg','gif','tif'])){
                                        print ' <a href="'.$dt_files['url'].'" class="'.$dt_files['css'].'" target="'.$dt_files['target'].'" rel="noopener noreferrer" mime="'.$dt_files['mime'].'" title="'.$minifile.'" >' ;
                                            print '<img class="photo" title="'.$minifile.'" alt="Fichier binaire" src="'.recrutement_cv_url($item, 1).'" border="0" name="image" >';
                                        print '</a> ';
                                    }

                                    elseif($ext == 'pdf'){
                                        print ' <a href="'.$dt_files['url'].'" class="'.$dt_files['css'].'" mime="'.$dt_files['mime'].'" target="'.$dt_files['target'].'" rel="noopener noreferrer" title="'.$minifile.'" >';
                                            $src = dol_buildpath('/sghr/recruitment/images/pdf.png',2);
                                            print '<img class="photo" alt="Fichier binaire" src="'.$src.'" border="0" name="image" >';
                                        print '</a>' ;
                                    }elseif(array_key_exists($ext,$array_img)){
                                        print ' <a href="'.recrutement_cv_url($item).'" class="'.$dt_files['css'].'" mime="'.$dt_files['mime'].'" target="'.$dt_files['target'].'" rel="noopener noreferrer" title="'.$minifile.'" >';
                                            $src = $array_img[$ext];
                                            print '<img class="photo" alt="Fichier binaire" src="'.$src.'" border="0" name="image" >';
                                        print '</a>' ;
                                    }else{
                                        $src = $array_img['sans'];
                                        print ' <a href="'.recrutement_cv_url($item).'"  title="'.$minifile.'">';
                                            print '<img class="photo" alt="Fichier binaire" src="'.$src.'" border="0" name="image" >';
                                        print '</a>' ;
                                    }

                                }elseif($item->type == 'url'){
                                    print '<a  href="'.dol_escape_htmltag(recrutement_safe_url($item->fichier)).'" target="_blank" rel="noopener noreferrer" name="action"  ><img alt="Photo" style="height:20px; max-width: 20px;" src="'.dol_buildpath('/sghr/recruitment/img/url.png',2).'" ></a>';
                                }

                            }
                        print '</li>';            
                    print '</ul></div>';
                print '</td>';
            print '</tr>';
        print '</tbody>';

    print '</table>';

    // Actions
    print '<table class="" width="100%">';
    print '<tr>';
        print '<td colspan="2" >';
            print '<br>';
            print '<a href="./card.php?id='.(int) $id.'&action=edit&candidature='.(int) $item->candidature.'" class="butAction">'.$langs->trans('Modify').'</a>';
            print '<a href="./card.php?id='.(int) $id.'&action=delete&candidature='.(int) $item->candidature.'" class="butActionBTNC butActionDelete">'.$langs->trans('Delete').'</a>';

            print '<a href="./index.php?page='.(int) $page.'&candidature='.(int) $item->candidature.'" class="butAction">'.$langs->trans('Cancel').'</a>';
        print '</td>';
    print '</tr>';
    print '</table>';

    print '</form>';
    
    
}

?>

<script>
    $(document).ready(function(){

         $('.delete_copie').click(function(e) {
            e.preventDefault();
            var filename = $(this).data("file");
            var file_deleted = $('#copie_deleted').val();
            if( file_deleted == '' )
                $('#copie_deleted').val(filename);            
            else
                $('#copie_deleted').val(file_deleted+','+filename);
            $(this).parent('li').remove();
        });

    });
</script>