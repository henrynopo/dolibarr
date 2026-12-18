<?php
// Fragment of a card page (included after its gate): never a direct entry point
if (!isset($GLOBALS['db']) || !is_object($GLOBALS['db'])) die('Forbidden');

    if ($action == 'create' && $request_method === 'POST') {


        $nom = GETPOST('nom', 'alpha');
        $type = GETPOST('type', 'aZ09');
        if(GETPOST('type_', 'aZ09')){
            $type=GETPOST('type_', 'aZ09');
        }
        if (!in_array($type, array('fichier', 'url'), true)) $type = 'fichier';
        $date =date('Y-m-d');
        $poste = (int) GETPOST('poste', 'int');
        $id_candidature = (int) GETPOST('candidature', 'int');
        $url='';
        if(GETPOST('url', 'alpha')){
            $url=recrutement_safe_url(GETPOST('url', 'alpha'));
        }
        $candidature->fetch($id_candidature);
        $insert = array(
            'nom'         =>  $nom,
            'type'        =>  $type,
            'date'        =>  $date,
            'fichier'     =>  trim($url),
            'poste'       =>  (int) $candidature->poste,
            'candidature' =>  $id_candidature,
            'entity' =>  (int) $conf->entity,
        );
        // print_r($insert);die();
        $avance = $cv->create(0,$insert);
        $cv->fetch($avance);
        // If no SQL error we redirect to the request card
        if ($avance > 0 ) {

            $TFile = $_FILES['document'];
            if (!empty($TFile['name'])) {

                // Upload durci : nom de fichier filtre + liste blanche d'extensions (aucun script/executable), dossier cree sous le repertoire de donnees de l'entite
                $upload_dir = sghr_legacy_data_dir('recrutement').'/Candidate/'.(int) $id_candidature.'/cv/'.(int) $avance.'/';
                $filname = recrutement_upload_filename($TFile['name']);
                if ($filname === '') {
                    setEventMessages($langs->trans('ErrorBadParameters'), null, 'errors');
                } elseif ($TFile['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($TFile['tmp_name'])) {
                    setEventMessages($langs->trans('ErrorFileSizeTooLarge'), null, 'errors');
                } elseif (dol_mkdir($upload_dir) >= 0) {
                    $destfull = $upload_dir.$filname;

                    $resupload  = dol_move_uploaded_file($TFile['tmp_name'], $destfull, 0, 0, $TFile['error'], 0);
                    if ($resupload > 0) {
                        $cv->update($avance, array('fichier' => $filname));
                    } else {
                        setEventMessages($langs->trans('ErrorFailedToSaveFile'), null, 'errors');
                    }
                }
            }

            header('Location: ./card.php?id='. (int) $avance.'&action=edit&candidature='.(int) $id_candidature);
            exit;
        }
        else {
            header('Location: card.php?action=request&error=SQL_Create&msg='.urlencode(is_array($cv->errors) ? implode(',', $cv->errors) : (string) $cv->error));
            exit;
        }
    }

    if($action == "add"){
        $poste = (int) GETPOST('poste', 'int');
        $candidature=(int) GETPOST('candidature', 'int');
        print '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'" enctype="multipart/form-data" ><input type="hidden" name="token" value="'.newToken().'">';

        print '<input type="hidden" name="action" value="create" />';
        print '<input type="hidden" name="page" value="'.(int) $page.'" />';
        print '<input type="hidden" name="poste" value="'.$poste.'" />';
        print '<input type="hidden" name="candidature" value="'.$candidature.'" />';
        print '<table class="border nc_table_" width="100%">';
            print '<tbody>';

            print '<tr>';
                print '<td class="fieldrequired firsttd200px">'.$langs->trans('nom').'</td>';
                print '<td ><input type="text" class="" required id="nom"  style="padding:8px 0px 8px 8px; width:100%" name="nom"  autocomplete="off"/>';
                print '</td>';
            print '</tr>';

            print '<tr>';
                print '<td >'.$langs->trans('type').'</td>';
                print '<td>';
                    print '<select name="type" id="type" class="width150">';
                        print '<option value="fichier">'.$langs->trans('fiche').'</option>';
                        print '<option value="url">'.$langs->trans('url').'</option>';
                    print '</select>';
                print '</td>';
            print '</tr>';

            print '<tr>';
                print '<td>'.$langs->trans('fichiers').'</td>';
                print '<td>';
                    print '<input type="file" name="document" id="fichier" style="display:none;">';
                    print '<input type="text" id="name" style="display:none;" readonly>';
                    print '<a class="butAction" id="importer" >'.$langs->trans('importer').'</a>';
                    print '<input type="text" name="url" id="url" style="display:none">';
                print '</td>';
            print '</tr>';

            print '</tbody>';
        print '</table>';
       
       
        // Actions
            print '<table class="" width="100%">';
            print '<tr>';
                print '<td colspan="2" >';
                print '<br>';
                print '<input type="submit" value="'.$langs->trans('Validate').'" name="bouton" class="butAction inpt_submit" style="display:none;" />';
                print '<a class="butAction" id="validatesumitbutton">'.$langs->trans('Validate').'</a>';
                print '<a href="./index.php?page='.(int) $page.'&candidature='.(int) $candidature.'" class="butAction">'.$langs->trans('Cancel').'</a>';
            print '</tr>';
            print '</table>';

        print '</form>';
    }

?>

<script>
    $(function(){
        $('#importer').click(function(){
            $('#fichier').trigger('click');
        });
        $('#type').select2();
        $('#type').change(function(){
            if($('#type').val()=="url"){
                $('#url').show();
                $('#importer').hide();
                $('#name').hide();
            }
            else{
                $('#url').hide();
                $('#importer').show();
            }
        });
        $('#fichier').change(function(){
            $val  = $('#fichier').val().split('\\');
            $name = $val[$val.length-1];
            $('#name').show();
            $('#name').val($name);
        });


    });
</script>