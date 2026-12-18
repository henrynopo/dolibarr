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


dol_include_once('/sghr/recruitment/class/JobPosition.class.php');
dol_include_once('/sghr/recruitment/class/Candidate.class.php');
dol_include_once('/sghr/recruitment/class/Tag.class.php');
dol_include_once('/sghr/recruitment/class/CandidateStage.class.php');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');
dol_include_once('/core/class/html.form.class.php');


$langs->load('recruitment@sghr');

$modname = $langs->trans("Candidate");
$etapes = new CandidateStage($db);
$Candidate = new Candidate($db);
$employe = new User($db);
$etiquette = new Tag($db);


$limit  = $conf->liste_limit+1;
$page   = GETPOST("page",'int');
$page = is_numeric($page) ? $page : 0;
$page = $page == -1 ? 0 : $page;
$offset = $limit * $page;
$pageprev = $page - 1;
$pagenext = $page + 1;

// No list filter on this page: the candidatures of the entity are loaded ONCE (fetchAll() filters on the current entity)
// and feed every block below: counter of the bar, candidatures grouped by stage, resources and cards of the kanban
$nbrtotal = $Candidate->fetchAll('', '', 0, 0, '');
$nbrtotalnofiltr = $nbrtotal;

// All candidatures of the entity grouped by stage: the stage loops of this page read this array (no query inside them)
$candidatsByStage = array();
$idsUser = array();
foreach ($Candidate->rows as $stagedCandidat) {
    $candidatsByStage[(int) $stagedCandidat->etape][] = $stagedCandidat;
    if ((int) $stagedCandidat->employe > 0) $idsUser[(int) $stagedCandidat->employe] = (int) $stagedCandidat->employe;
}
// Tag labels (rowid => label) in one query, same entity filter as Tag::fetch()
$tagLabels = array();
$etiquette->fetchAll();
foreach ($etiquette->rows as $tagRow) $tagLabels[(int) $tagRow->rowid] = $tagRow->label;
// Users linked to a candidature: one entity-filtered query
$map_user = recrutement_fetch_users($idsUser);


$morejs  = array();
llxHeader(array(), $modname,'','','','',$morejs,0,0);

// The bar links back to this page only (never to $_SERVER['PHP_SELF'], the browser can make it point anywhere); no sort on this page
print_barre_liste($modname, (int) $page, 'candidature.php', "", '', '', "", (int) $nbrtotal, (int) $nbrtotalnofiltr);
// print_barre_liste($modname, $page, $_SERVER["PHP_SELF"], "", $sortfield, $sortorder, "", $nbrtotal, $nbrtotalnofiltr,'',0,'','',$limit);


// print '<link rel="stylesheet" href="https://www.jqwidgets.com/jquery-widgets-documentation/jqwidgts/styles/jqx.base.css" type="text/css" />';
print '<link rel="stylesheet" href="'.dol_buildpath('/sghr/recruitment/candidates/css/kanban.css',2).'" type="text/css" />';

print '<script type="text/javascript" src="'.dol_buildpath('/sghr/recruitment/candidates/js/jqxcore.js',2).'"></script>';
print '<script type="text/javascript" src="'.dol_buildpath('/sghr/recruitment/candidates/js/jqxsortable.js',2).'"></script>';
print '<script type="text/javascript" src="'.dol_buildpath('/sghr/recruitment/candidates/js/jqxkanban.js',2).'"></script>';
print '<script type="text/javascript" src="'.dol_buildpath('/sghr/recruitment/candidates/js/jqxdata.js',2).'"></script>';

print '<div class="div_h">';

  print '<div style="float: left; margin-bottom: 8px; width:10%;">';
      print '<a class="icon_list" data-type="list" href="'.dol_buildpath('/sghr/recruitment/candidates/index.php',2).'"> <img  src="'.dol_buildpath('/sghr/recruitment/img/list.png',2).'" style="height:30px" id="list" ></a>';
      print '<a class="icon_list" data-type="grid"> <img src="'.dol_buildpath('/sghr/recruitment/img/grip.png',2).'" style="height:30px" id="grid" ></a> ';
  print '</div>';

  print '<div class="statusdetailcolorsback" style="display: block;">';
      $etapes->fetchAll();    // stages of the entity (the filter is applied by CandidateStage::fetchAll()), loaded once for this page
      for ($i=0; $i <count($etapes->rows); $i++) {
        $etape=$etapes->rows[$i];
        // candidatures of this stage, taken from the array loaded in one query above (no query inside the loop)
        $stageCandidats = isset($candidatsByStage[(int) $etape->rowid]) ? $candidatsByStage[(int) $etape->rowid] : array();
        $nb=count($stageCandidats);
        // colour of the legend: hexadecimal notation of the colour pickers only, grey otherwise
        $etapeColor = recrutement_css_color($etape->color);
        print '<span class="statusname STATUSPROPAL_0">';
          print '<span class="colorstatus" style="background:'.($etapeColor !== '' ? $etapeColor : '#808080').';"></span>';
          print dol_escape_htmltag($langs->trans($etape->label));
          print '<span class="labelstatus"><span class="counteleme">'.$nb.'</span></span>';
        print '</span>';
      }
  print '</div>';


  print '<div style="float: left; margin-bottom: 8px; width:20%">';
      print '<a href="card.php?action=add" class="butAction" id="add" >'.$langs->trans("Add").'</a>';
  print '</div>';

print '</div>';

print '<div id="kanban"></div>';
?>

<script>
  $(document).ready(function () {
            // var color_tag = [

                   
            // ];
            // console.log(color_tag);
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
                      for ($i=0; $i < $nb; $i++) {
                          $etape=$etapes->rows[$i] ;
                          // candidatures of this stage, taken from the array loaded in one query above (no query inside the loop)
                          $stageRows = isset($candidatsByStage[(int) $etape->rowid]) ? $candidatsByStage[(int) $etape->rowid] : array();
                          $nb_c=count($stageRows);
                          // colour of the cards of the stage: hexadecimal notation only, grey otherwise
                          $etapeColor = recrutement_css_color($etape->color);
                          if ($etapeColor === '') $etapeColor = '#808080';
                          for ($j=0; $j < $nb_c; $j++) {
                          $tag='';
                              $candidature=$stageRows[$j];
                              // Tags of the candidature: a comma separated list of dictionary rowids. Labels come from the array
                              // loaded in one query above (empty and unknown entries are skipped)
                              foreach(explode(",", (string) $candidature->Tag) as $tagId){
                                  $tagId = (int) $tagId;
                                  if ($tagId <= 0 || !isset($tagLabels[$tagId])) continue;
                                  // the kanban inserts the keyword as HTML: label escaped for HTML, then for the JavaScript string
                                  $tagLabel = dol_escape_js(dol_escape_htmltag($tagLabels[$tagId]), 0, 0);
                                  if($tag == ''){
                                    $tag.=$tagLabel;
                                  }else{
                                    $tag.=','.$tagLabel;
                                  }
                              }
                              // the kanban inserts the text as HTML: values escaped for HTML, then for the JavaScript string
                              $cardSubject = dol_escape_js(dol_escape_htmltag($candidature->sujet), 0, 0);
                              $cardEmail = dol_escape_js(dol_escape_htmltag($candidature->email), 0, 0);
                              print '{ id: "'.(int) $candidature->rowid.'", state: "etape_'.(int) $etape->rowid.'", label: "<b data-id='.(int) $candidature->rowid.' >'.$cardSubject.'</b><br>'.$cardEmail.'", tags: "'.$tag.'", hex: "'.$etapeColor.'", resourceId: '.(int) $candidature->rowid.' },';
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
                          // candidatures already loaded above (no second query)
                          $nb_c=count($Candidate->rows);
                          for ($j=0; $j < $nb_c; $j++) {
                              $candidature=$Candidate->rows[$j];
                              // name taken from the users loaded in one query above (no query inside the loop); an unknown user has an empty name
                              $sghrFirstname = isset($map_user[(int) $candidature->employe]) ? (string) $map_user[(int) $candidature->employe]->firstname : '';
                              $sghrLastname = isset($map_user[(int) $candidature->employe]) ? (string) $map_user[(int) $candidature->employe]->lastname : '';
                              // the kanban inserts the name as HTML: escaped for HTML, then for the JavaScript string
                              $resourceName = dol_escape_js(dol_escape_htmltag($sghrFirstname.' '.$sghrLastname), 0, 0);
                              print '{ id: '.(int) $candidature->rowid.', name: "'.$resourceName.'", image: "'.dol_buildpath('/sghr/recruitment/img/user.png',2).'", common: true },';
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
                var resourcesDataAdapter = new $.jqx.dataAdapter(resourcesSource);
                return resourcesDataAdapter;
            }
            $('#kanban').jqxKanban({
                resources: resourcesAdapterFunc(),
                source: dataAdapter,
                height: 600,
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
            // $('#kanban').jqxKanban({
            //     width: getWidth('kanban'),
            //     resources: resourcesAdapterFunc(),
            //     source: dataAdapter,
            //     columns: [
            //         { text: "Backlog", dataField: "new" },
            //         { text: "In Progress", dataField: "work" },
            //         { text: "Done", dataField: "done" }
            //     ]
            // });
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
            <?php
                // tags and candidatures already loaded above (no second query)
                $nb_tag=count($etiquette->rows);
                for ($j=0; $j < count($Candidate->rows); $j++) {
                    $candidat=$Candidate->rows[$j];
                    ?>

                    $('#kanban_<?php echo (int) $candidat->rowid ?>').find('.jqx-kanban-item-text').append('<a id="show_<?php echo (int) $candidat->rowid ?>" href="<?php echo dol_escape_js(dol_buildpath('/sghr/recruitment/candidates/card.php?id='.(int) $candidat->rowid, 2)) ?>" style="display:none"></a>');

                    $('div#kanban_<?php echo (int) $candidat->rowid ?>').find('.jqx-kanban-item-footer').find('.jqx-kanban-item-keyword').each(function(){
                        <?php
                        for ($i=0; $i < $nb_tag; $i++) {
                          $tag=$etiquette->rows[$i];
                          // the keyword is compared as text; its colour must be a hexadecimal notation
                          $tagColor = recrutement_css_color($tag->color);
                          ?>
                          if($(this).text() == '<?php echo dol_escape_js($tag->label) ?>'){
                            <?php if ($tagColor !== '') { ?>
                            $(this).css('background-color','<?php echo $tagColor ?>');
                            <?php } ?>
                            $(this).css('color','white');
                            $(this).css('border','0px');
                          }
                        <?php
                        }
                        ?>
                    });

                    $('#kanban_<?php echo (int) $candidat->rowid ?> .jqx-kanban-item-text').find('b').click(function(){
                        location.href=$('#show_<?php echo (int) $candidat->rowid ?>').attr('href');
                    });

                <?php
                }
            ?>
        });
        function show(id) {
            $id=$(id).data('id');
            console.log($('#show_'+$id).attr('href'));
            
            // $('#show_'+$id).href('click');
        }
</script>

<style>
  .jqx-kanban-column{
    /*width: 20% !important;*/
  }
  #kanban{
    width: 100% !important;
  }
  #add{
    float: right;
  }
  #grid{
    background-color:rgba(0, 0, 0, 0.15);
  }
  .jqx-kanban-column-container .jqx-widget-content .jqx-widget .jqx-sortable .jqx-disableselect{
        background-color: gainsboro !important;
  }
  a:hover {
     text-decoration: none; 
     color: black; 
     cursor: pointer;
  }
  .statusdetailcolorsback{
    float:left;
    width: 70%;
      text-align: center;
      display: none;
  }
  .statusdetailcolorsback .statusname {
      line-height: 15px;
      padding: 0 15px;
  }
  .statusdetailcolorsback .colorstatus {
      height: 12px;
      width: 41px;
      display: inline-block;
      border: 0.1px dashed #a9a9a9;
      margin-right: 3px;
  }
  .div_h{
    width: 100%;
  }
  .statusdetailcolorsback .counteleme {
      /*margin-right: 2px;*/
      font-weight: bold;
  }
  
  .statusdetailcolorsback .statusname {
      line-height: 15px;
      padding: 0 15px;
  }
  .jqx-kanban-item-text b:hover{
    cursor: pointer;
  }
</style>


<?php
llxFooter();
if (is_object($db)) $db->close();
?>