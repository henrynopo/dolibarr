<?php 

if (!defined('NOREQUIRESOC')) {
	define('NOREQUIRESOC', '1');
}
if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', 1);
}
if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', 1);
}
if (!defined('NOLOGIN')) {
	define('NOLOGIN', 1);
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', 1);
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', 1);
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}

// define('ISLOADEDBYSTEELSHEET', '1');
// session_cache_limiter('public');

$res=0;
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // sghr subdir depth
if (! $res && file_exists("../../../../main.inc.php")) $res=@include("../../../../main.inc.php"); // sghr sub-subdir depth
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include("../../../../../main.inc.php"); // sghr deeper
if (! $res && file_exists("../../main.inc.php")) $res=@include("../../main.inc.php");       // For root directory
if (! $res && file_exists("../../../main.inc.php")) $res=@include("../../../main.inc.php"); // For "custom" 
if (! $res) { die('Include of main fails'); }

// Define mime type
top_httphead('text/javascript');
header('X-Content-Type-Options: nosniff');

// This script is declared in module_parts['js'], so Dolibarr requests it on every page. It embeds the
// degree dictionary and recruitment widgets: it is served only to internal users holding a
// recruitment right. Everybody else gets an empty script (never an HTML error page inside <script>).
// Entry gate, right after the loader and the content type: everybody else gets an empty script
if (!isModEnabled('sghr') || empty($user->id) || !empty($user->socid)
	|| (!$user->admin && !($user->hasRight('sghr', 'rec', 'read') || $user->hasRight('sghr', 'cv', 'read')))) {
	exit;
}
dol_include_once('/sghr/lib/sghr.lib.php');
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');    // recrutement_degree_list(): the one query of this script


dol_include_once('/core/lib/functions.lib.php');
dol_include_once('/core/class/html.formother.class.php');


$formother = new FormOther($db);
// Define mime type
global $langs;
$var = false;

// Degrees of the current entity as plain values: the "add a level" row below builds its <option> elements from this
// list and inserts the labels as text, they never travel inside an HTML string. The JSON_HEX_* flags keep the literal
// inert inside a <script> block whatever the labels contain. The dictionary goes to recruitment readers only
// (getMajors.php asks for the same right).
$sghrDegreeOptions = array();
if ($user->admin || $user->hasRight('sghr', 'rec', 'read')) {
	foreach (recrutement_degree_list() as $sghrDegree) {
		$sghrDegreeOptions[] = array('value' => (int) $sghrDegree->rowid, 'label' => (string) $sghrDegree->label);
	}
}
$sghrDegreesJson = json_encode($sghrDegreeOptions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
if (!is_string($sghrDegreesJson)) $sghrDegreesJson = '[]';    // a label the encoder refuses must not break the script

?>

// Degrees of the current entity: [{value, label}], built as <option> elements by the "add a level" handler
var sghrDegreeOptions = <?php echo $sghrDegreesJson; ?>;

jQuery(document).ready(function() {
 $('#validatesumitbutton').click(function(){
		$('input[type="submit"]').click();
	});
	// $( ".datepickerncon" ).datepicker({
	//     dateFormat: 'dd/mm/yy'
	// });
	$('.select_degrees').select2();
	$('.select_majors').select2();
	$('.tablerecrutement #select_srch_nom').select2();
	$('.tablerecrutement #select_srch_poste').select2();
	$('#add_major').click(function(){
		var rowId = $('#tab_level').find('tr').length;
		// The row is built as elements, never as an HTML string: the degree list comes from sghrDegreeOptions
		// and every label is inserted as text (new Option(text, value))
		var $degreeSelect = $('<select>').attr('name', 'leveled['+rowId+'][degree]').addClass('select_degrees').on('change', function() { GetMajors(this); });
		$degreeSelect.append(new Option('', ''));
		$.each(sghrDegreeOptions, function(i, degreeOption) {
			$degreeSelect.append(new Option(degreeOption.label, degreeOption.value));
		});
		var $majorSelect = $('<select>').attr('name', 'leveled['+rowId+'][major]').addClass('select_majors');
		var $yearInput = $('<input>').attr({type: 'number', name: 'leveled['+rowId+'][year]', min: '0'}).addClass('select_years maxwidth75imp').val('<?php echo (int) date('Y'); ?>');
		var $deleteLink = $('<a>').addClass('deletelevel').on('click', function() { DeleteLevel(this); });
		$deleteLink.html('<?php echo dol_escape_js(img_delete()); ?>');    // static icon of the core, no record data
		var $row = $('<tr>')
			.append($('<td>').css('text-align', 'center').append($degreeSelect))
			.append($('<td>').css('text-align', 'center').append($majorSelect))
			.append($('<td>').css('text-align', 'center').append($yearInput))
			.append($('<td>').css('text-align', 'center').addClass('width50').append($deleteLink));
		$('#tab_level').append($row);
    	$('.select_degrees').select2();
		$('.select_majors').select2();
    });


	
});

$(window).on('load', function() {
	$(".datepickerncon").datepicker("destroy");
	$('.datepickerncon').removeClass('hasDatepicker');
	$("input.datepickerncon").datepicker({
		dateFormat: "dd/mm/yy"
	});

	// $('.timepicker99').timepicker({
	//     format: 'H:i',
	// });
	
});

function GetMajors(x) {
	val = $(x).val();
	// CSRF token: getMajors.php (a NOTOKENRENEWAL endpoint) refuses a POST without the session token, the one the core
	// documents for AJAX calls (currentToken())
	tk = '<?php echo dol_escape_js(currentToken()); ?>';
	// The core compares the posted token with $_SESSION['token']: a form token equals it only with the default token settings
	$.ajax({
		data:{'fk_degree':val,'token':tk},
		url:'<?php echo dol_escape_js(dol_buildpath("/sghr/recruitment/candidates/ajax/getMajors.php", 2)); ?>',
		type:'POST',
		dataType: 'json',
        success:function(data){
			// The endpoint answers a JSON list of {value, label} (or an {error} object): the options are built as
			// elements and the labels inserted as text, the answer is never used as HTML
			var $majors = $(x).parents('tr').find('.select_majors');
			$majors.empty();
			if (data && !data.error && Array.isArray(data)) {
				$.each(data, function(i, majorOption) {
					$majors.append(new Option(majorOption.label, majorOption.value));
				});
			}
			$majors.trigger('change');    // select2 reads the select again
        }
	});
}

function DeleteLevel(x) {
	$(x).parents('tr').remove();
}

function RemoveLevel(x) {
	Dataremove = $('.dataremove').val();
	if(Dataremove) newdata = Dataremove+','+$(x).data('id');
	else newdata = $(x).data('id');
	$('.dataremove').val(newdata);
	DeleteLevel($(x));
}

function textarea_autosize(){
  	$("textarea").each(function(textarea) {
		$(this).height($(this)[0].scrollHeight);
		$(this).css('resize', 'none');
  	});
}

function get_status_appreciation(input) {
	$status=$(input).data('status');
	$id=$(input).val();
	if($id > 2){
		$('.appreciationdetail').addClass('greenbg');
		$('.appreciationdetail').removeClass('redbg');
	}else{
	 	$('.appreciationdetail').removeClass('greenbg');
		$('.appreciationdetail').addClass('redbg');
	}
	$('.appreciationdetail').text($status);
}