<?php
$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }
dol_include_once('/sghr/lib/sghr.lib.php');
if (!isModEnabled('sghr') || empty($user->id) || $user->socid > 0 || (!$user->admin && !sghr_user_has_right($user, 'rec->read'))) accessforbidden();

// No sort on the kanban by default (empty sort field = stored order); a requested one must be a real column of the Candidate table
$candidate_sortfields = array('rowid', 'sujet', 'nom', 'prenom', 'email', 'tel', 'mobile', 'poste', 'contact', 'etape', 'employe', 'refuse', 'date_depot', 'responsable', 'Department');
$sortfield = GETPOST('sortfield', 'aZ09');
$sortfield = in_array($sortfield, $candidate_sortfields, true) ? $sortfield : '';
$sortorder = preg_match('/^(asc|desc)$/i', GETPOST('sortorder', 'aZ09')) ? strtoupper(GETPOST('sortorder', 'aZ09')) : 'DESC';
$filter = '';

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
dol_include_once('/sghr/recruitment/class/Candidate.class.php');
dol_include_once('/sghr/recruitment/class/Tag.class.php');
dol_include_once('/sghr/recruitment/class/CandidateStage.class.php');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');
dol_include_once('/core/class/html.form.class.php');

require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';


$modname = $langs->trans("Candidate");

$langs->load('recruitment@sghr');
$langs->load('sghr@sghr');

$etapes         = new CandidateStage($db);
$Candidate   = new Candidate($db);
$candidatures2  = new Candidate($db);
$employe        = new User($db);
$etiquette      = new Tag($db);
$JobPosition         = new JobPosition($db);
$selectyear         = (int) GETPOST('selectyear', 'int');
$request_method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';

if (!empty($selectyear) && $selectyear != -1 ) {
  // $selectyear is an int: year filter of the list (the entity filter is added by Candidate::fetchAll())
  $filter .= " AND YEAR(date_depot) = ".(int) $selectyear;
}

$gridorlist = '';
// The view-mode switch changes a constant shared by every user of the entity: only a user allowed to write
// candidatures changes it, through a POST carrying the CSRF token (the two forms of the toolbar); otherwise
// (read-only user, GET, missing or bad token, unexpected value) the stored value is kept.
$canChooseView = ($user->admin || sghr_user_has_right($user, 'rec->write'));
$viewAsked = ($canChooseView && $request_method === 'POST' && verifyToken(GETPOST('token', 'aZ09'))) ? GETPOST('gridorlist', 'aZ09', 2) : '';
if ($viewAsked === 'GRID' || $viewAsked === 'LIST') {
  $res = dolibarr_set_const($db, 'RECRUTEMENT_OPTION_CHOOSE_GRIDORLIST', $viewAsked, 'chaine', 0, '', $conf->entity);
  $gridorlist = $viewAsked;
  } 
else{
  $gridorlist = (string) dolibarr_get_const($db, 'RECRUTEMENT_OPTION_CHOOSE_GRIDORLIST', $conf->entity);
}

if ($gridorlist == "LIST"){
    header('Location: '.dol_buildpath('/sghr/recruitment/candidates/index.php',2));
    exit;
}

$limit  = $conf->liste_limit+1;
$page   = GETPOST("page",'int');
$page = is_numeric($page) ? $page : 0;
$page = $page == -1 ? 0 : $page;
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;

$nbrtotal = $Candidate->fetchAll($sortorder, $sortfield, $limit, $offset, $filter);
$nbrtotalnofiltr = $candidatures2->fetchAll();


$arretiquette = $etiquette->getEtiquetteByRowid();

// Labels of the job positions of the listed candidatures, loaded in one query (no query inside the kanban loops)
$ids_poste = array();
for ($i = 0; $i < count($Candidate->rows); $i++) {
  if ((int) $Candidate->rows[$i]->poste > 0) $ids_poste[(int) $Candidate->rows[$i]->poste] = (int) $Candidate->rows[$i]->poste;
}
$map_poste = array();
if (count($ids_poste)) {
  $resqlPostes = $db->query("SELECT rowid, label FROM ".MAIN_DB_PREFIX."JobPosition WHERE entity = ".(int) $conf->entity." AND rowid IN (".implode(',', $ids_poste).")");
  while ($resqlPostes && $objPoste = $db->fetch_object($resqlPostes)) $map_poste[(int) $objPoste->rowid] = $objPoste->label;
  if ($resqlPostes) $db->free($resqlPostes);
}

// print_r($arretiquette);

$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);

// The bar and the filter form link back to this page only (never to $_SERVER['PHP_SELF'], the browser can make it point anywhere)
print_barre_liste($modname, (int) $page, 'kanban.php', "", $sortfield, $sortorder, "", (int) $nbrtotal, (int) $nbrtotalnofiltr);
// print_barre_liste($modname, $page, $_SERVER["PHP_SELF"], "", $sortfield, $sortorder, "", $nbrtotal, $nbrtotalnofiltr,'',0,'','',$limit);


// print '<link rel="stylesheet" href="https://www.jqwidgets.com/jquery-widgets-documentation/jqwidgts/styles/jqx.base.css" type="text/css" />';
print '<link rel="stylesheet" href="'.dol_buildpath('/sghr/recruitment/candidates/css/kanban.css',2).'" type="text/css" />';
print '<script type="text/javascript" src="'.dol_buildpath('/sghr/recruitment/candidates/js/jqxcore.js',2).'"></script>';
print '<script type="text/javascript" src="'.dol_buildpath('/sghr/recruitment/candidates/js/jqxsortable.js',2).'"></script>';
print '<script type="text/javascript" src="'.dol_buildpath('/sghr/recruitment/candidates/js/jqxkanban.js',2).'"></script>';
print '<script type="text/javascript" src="'.dol_buildpath('/sghr/recruitment/candidates/js/jqxdata.js',2).'"></script>';

// View switch: the two POST forms (token and asked view inside) stand outside the filter form below, the icon
// buttons of the toolbar submit them through their form attribute. They are not printed for a user who may not
// change the shared constant (the switch is then hidden).
if ($canChooseView) {
  print '<form id="sghrviewlist" method="post" action="index.php" style="display:none;"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="gridorlist" value="LIST"></form>';
  print '<form id="sghrviewgrid" method="post" action="kanban.php" style="display:none;"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="gridorlist" value="GRID"></form>';
}
print '<form method="get" action="kanban.php" class="kanban_recrut">'."\n";
  print '<div style="float: left; margin-bottom: 8px; width:100%;">';
      print '<div style="width:10%; float:left;" >';
          if ($canChooseView) {
              print '<button type="submit" form="sghrviewlist" class="icon_list" data-type="list" style="border:0; background:none; padding:0;"><img src="'.dol_buildpath('/sghr/recruitment/img/list.png',2).'" style="height:30px" id="list" alt=""></button>';
              print '<button type="submit" form="sghrviewgrid" class="icon_list" data-type="grid" style="border:0; background:none; padding:0;"><img src="'.dol_buildpath('/sghr/recruitment/img/grip.png',2).'" style="height:30px" id="grid" alt=""></button>';
          }
      print '</div>';

      print '<div class="statusdetailcolorsback" style="">';
          $etapes->fetchAll();    // stages of the entity (filter applied by CandidateStage::fetchAll()), loaded once for this page
          $arr_etapes=[];
          for ($i=0; $i <count($etapes->rows); $i++) {
            $etape=$etapes->rows[$i];
            $arr_etapes[(int) $etape->rowid]=0;
            // candidatures of the listed page, counted in memory (no query inside the loops)
            for ($j=0; $j < count($Candidate->rows) ; $j++) {
              $candidat=$Candidate->rows[$j];
              if((int) $candidat->etape == (int) $etape->rowid){ $arr_etapes[(int) $etape->rowid]++; };
            }
              // colour of the legend: hexadecimal notation of the colour pickers only, grey otherwise
              $etapeColor = recrutement_css_color($etape->color);
              print '<span class="statusname STATUSPROPAL_0">';
                print '<span class="colorstatus" style="background:'.($etapeColor !== '' ? $etapeColor : '#808080').';"></span>';
                print '<span class="labelstatus"><span class="counteleme">'.$arr_etapes[(int) $etape->rowid].'</span></span>&nbsp';
                print dol_escape_htmltag($langs->trans($etape->label));
              print '</span>';
          }
          // print_r($arr_etapes);die();
      print '</div>';

       print '<div style="width:20%; float:right;" >';
          print '<a href="card.php?action=add" class="butAction" id="add" >'.$langs->trans("Add").'</a>';
      print '</div>';
  print '</div>';

  print '<div style="width:100%; float:left" >';
      print'<select style="float:left;" id="selectyear" name="selectyear">';
        $years = $Candidate->getYears("date_depot");
        // die($selectyear);
        print'<option value="-1" >'.$langs->trans("Toutes").'</option>';
        krsort($years);
        foreach ($years as $key => $value) {
          $slctd2="";
          if($key == $selectyear){
            $slctd2="selected";
          }
          print'<option value="'.(int) $key.'" '.$slctd2.'>'.(int) $key.'</option>';
        }
      print'</select>';
      print '<input type="image" name="button_search" src="'.img_picto($langs->trans("Search"),'search.png','','',1).'" value="'.dol_escape_htmltag($langs->trans("Search")).'" title="'.dol_escape_htmltag($langs->trans("Search")).'">';
  print '</div>';
print '</form>';
print '<div style="clear:both;"></div>';
print '<div id="kanban"></div>';
?>

<script>
  $(document).ready(function () {

            var fields = [
                { name: "id", type: "string" },
                { name: "status", map: "state", type: "string" },
                { name: "text", map: "label", type: "string" },
                { name: "tags", type: "string" },
                { name: "color", map: "hex", type: "string" },
                { name: "resourceId", type: "number" }
            ];
            var source =
             {
                 localData: [
                    <?php
                      // stages already loaded above (no second query)
                      $nb=count($etapes->rows);
                      $countrec = 0;
                      // The kanban renders the card fields as HTML: escape for HTML first, then for the JavaScript string
                      // (backslashes and line breaks included); a card is shown on one line
                      $cardText = function ($value) { return dol_escape_js(dol_escape_htmltag(trim(preg_replace('/\s+/', ' ', (string) $value)), 0, 0)); };
                      for ($i=0; $i < $nb; $i++) {
                          $etape=$etapes->rows[$i] ;
                          // colour of the cards of the stage: hexadecimal notation only, grey otherwise
                          $etapeColor = recrutement_css_color($etape->color);
                          if ($etapeColor === '') $etapeColor = '#808080';
                          $nb_c=count($Candidate->rows);
                          for ($j=0; $j < $nb_c; $j++) {
                              $candidature=$Candidate->rows[$j];
                              if((int) $candidature->etape == (int) $etape->rowid ){
                                // Tags of the candidature: a comma separated list of dictionary rowids (rows loaded in one query before
                                // the loop). The kanban renders each "label:colour" keyword with the colour in a style attribute: a label
                                // never carries the two separators, the colour must be a hexadecimal notation (empty and unknown entries are skipped)
                                $tagItems = array();
                                foreach(explode(",", (string) $candidature->Tag) as $tagId){
                                    $tagId = (int) $tagId;
                                    if ($tagId <= 0 || !isset($arretiquette[$tagId])) continue;
                                    $tagColor = recrutement_css_color($arretiquette[$tagId]['color']);
                                    $tagItems[] = str_replace(array(':', ','), ' ', $langs->trans($arretiquette[$tagId]['label'])).($tagColor !== '' ? ':'.$tagColor : '');
                                }
                                $tag = $cardText(implode(",", $tagItems));
                                $sujet =  $cardText($candidature->nom.' '.$candidature->prenom);
                                $email =  $cardText($candidature->email);
                                // label taken from the array loaded in one query before the loop (no query inside it); unknown job: no label
                                $poste =  $cardText(isset($map_poste[(int) $candidature->poste]) ? $map_poste[(int) $candidature->poste] : '');

                                print '{ id: "'.(int) $candidature->rowid.'", state: "etape_'.(int) $etape->rowid.'", label: "<b>'.$sujet.'</b><br><span class=\'poste\'>'.$poste.'</span><br><span class=\'email\'>'.$email.'</span>", tags: "'.$tag.'", hex: "'.$etapeColor.'", resourceId: '.(int) $candidature->rowid.' },';
                                $countrec++;

                              }
                          }

                      }
                    ?>
                 ],
                 dataType: "array",
                 dataFields: fields
             };
            var dataAdapter = new $.jqx.dataAdapter(source);
            var resourcesAdapterFunc = function () {
                var resourcesSource =
                {
                    localData: [
                        <?php
                            // candidatures of the entity without the year filter: one load for the resources (no query inside the loop below)
                            $Candidate->fetchAll('','',0,0,'');
                            $idsResponsable = array();
                            for ($j = 0; $j < count($Candidate->rows); $j++) if ((int) $Candidate->rows[$j]->responsable > 0) $idsResponsable[(int) $Candidate->rows[$j]->responsable] = (int) $Candidate->rows[$j]->responsable;
                            $map_user = recrutement_fetch_users($idsResponsable); // one entity-filtered query (no query inside the loop below)
                            $nb_c=count($Candidate->rows);
                            // the kanban renders the resource name and image as HTML: escape for HTML first, then for the JavaScript string
                            $resourceText = function ($value) { return dol_escape_js(dol_escape_htmltag($value), 0, 0); };
                            for ($j=0; $j < $nb_c; $j++) {
                              $candidature=$Candidate->rows[$j];
                              // user taken from the array loaded in one query before the loop (no query inside it); unknown user: no responsable
                              $user_ = isset($map_user[(int) $candidature->responsable]) ? $map_user[(int) $candidature->responsable] : null;
                              if(is_object($user_)){
                                  $name = $resourceText($langs->trans('responsable_recut'))." : ".'\n';
                                  $name .= $resourceText($langs->trans("Name")).' : '.$resourceText($user_->firstname.' '.$user_->lastname) ;
                                  if (! empty($user_->login))
                                      $name .= '('.$resourceText($user_->login).') \n';
                                  else
                                      $name .= '\n';
                                  if (! empty($user_->email))
                                      $name .= $resourceText($langs->trans("EMail")).': '.$resourceText($user_->email);
                                  if (! empty($user_->admin))
                                      $name .= '\n'.$resourceText($langs->trans("Administrator")).' : '.$resourceText(yn($user_->admin)).'\n';
                                  // photo of the user (core endpoint); the stored file name is url encoded
                                  $src = DOL_URL_ROOT.'/viewimage.php?modulepart=userphoto&entity='.(int) $conf->entity.'&file='.(int) $candidature->responsable.'/'.rawurlencode((string) $user_->photo).'&perm=download';
                                  print '{ id: "'.(int) $candidature->rowid.'", name: "'.$name.'", image: "'.$resourceText($src).'", common: true },';
                              }else{
                                  print '{ id: "'.(int) $candidature->rowid.'", name: "'.$resourceText($langs->trans("aucun_resp")).'", image: "'.dol_buildpath('/sghr/recruitment/img/user.png',2).'", common: true },';
                              }
                          }
                        ?>
                          
                    ],
                    dataType: "array",
                    dataFields: [
                         { name: "id", type: "number" },
                         { name: "name", type: "string" },
                         { name: "image", type: "string" },
                         { name: "common", type: "boolean" }
                    ]
                };
                    console.log(resourcesSource);
                var resourcesDataAdapter = new $.jqx.dataAdapter(resourcesSource);
                return resourcesDataAdapter;
            }

            $('#kanban').jqxKanban({
                resources: resourcesAdapterFunc(),
                source: dataAdapter,
                height: 590,
                columns: [
                    <?php
                        // stages already loaded above (no second query)
                        $nb=count($etapes->rows);
                        for ($i=0; $i < $nb; $i++) {
                            $etape=$etapes->rows[$i];
                            // the kanban inserts the title as HTML: escaped for HTML, then for the JavaScript string
                            print '{ text: "'.dol_escape_js(dol_escape_htmltag($langs->trans($etape->label)), 0, 0).'", dataField: "etape_'.(int) $etape->rowid.'" },';
                        }
                    ?>
                ]
            });

            var log = new Array();
            var updateLog = function () {
                var count = 0;
                var str = "";
                for (var i = log.length - 1; i >= 0; i--) {
                    str += log[i] + "<br/>";
                    count++;
                    if (count > 10)
                        break;
                }
                $("#log").html(str);
            }

            $('#kanban').on('itemMoved', function (event) {
                var args = event.args;
                var itemId = args.itemId;
                var oldParentId = args.oldParentId;
                var newParentId = args.newParentId;
                var itemData = args.itemData;
                var oldColumn = args.oldColumn;
                var newColumn = args.newColumn;
               
                $id_candidat=itemId;
                $id_old=oldColumn['dataField'].split('_');
                $id_new=newColumn['dataField'].split('_');
                $id_old=$id_old[1];
                $id_new=$id_new[1];
                  $.ajax({
                    data:{token:'<?php echo currentToken(); ?>','id_candidat':$id_candidat,'id_etat':$id_new},
                    url:"<?php echo dol_buildpath('/sghr/recruitment/candidates/info_contact.php?action_=change_etat',2); ?>",
                    type:'POST',
                    dataType: "json",
                    success:function($data){
                        $('#kanban_'+$data['id_candidat']).find('.jqx-kanban-item-color-status').css('background-color','5px solid '+$data['color']);
                    }
                  });

                log.push("itemMoved is raised");
                updateLog();
            });
            $('#kanban').on('columnCollapsed', function (event) {
                var args = event.args;
                var column = args.column;
                // log.push("columnCollapsed is raised");
                updateLog();
            });
            $('#kanban').on('columnExpanded', function (event) {
                var args = event.args;
                var column = args.column;
                log.push("columnExpanded is raised");
                updateLog();
            });
            $('#kanban').on('itemAttrClicked', function (event) {
              console.log(event);
                var args = event.args;
                var itemId = args.itemId;
                var attribute = args.attribute; // template, colorStatus, content, keyword, text, avatar
                log.push("itemAttrClicked is raised");
                updateLog();
            });
            $('#kanban').on('columnAttrClicked', function (event) {
                var args = event.args;
                var column = args.column;
                var cancelToggle = args.cancelToggle; // false by default. Set to true to cancel toggling dynamically.
                var attribute = args.attribute; // title, button
                log.push("columnAttrClicked is raised");
                updateLog();
            });



            $('.jqx-kanban-item-text').find('b').click(function(){
                $id=$(this).parent().parent().attr('id');
                $id=$id.split('_');
                location.href="<?php echo dol_buildpath('/sghr/recruitment/candidates/card.php?id=',2)?>"+$id[1];

                // location.href=$('#show_8').attr('href');
            });

        });
</script>

<?php
llxFooter();
if (is_object($db)) $db->close();
?>