<?php 
require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php'; 

// dol_include_once('/sghr/employeedocs/class/EmployeeDocs.class.php');
// require_once 'PHPMailer/src/SMTP.php';
// require_once 'PHPMailer/src/PHPMailer.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/CMailFile.class.php';

// dol_include_once('/sghr/employeedocs/notifications/PHPMailer/src/SMTP.php');
// dol_include_once('/sghr/employeedocs/notifications/PHPMailer/src/PHPMailer.php');


class EmployeeDocs extends Commonobject{ 

	public $errors = array();
	// emails (rowid => email) of the employees of the rows, preloaded by checkDocsMails()
	public $user_emails = array();
	public $rowid;
	public $number;

	public $element='docsemployes';
	public $table_element='docsemployes';
	
	public function __construct($db){ 
		$this->db = $db;
		return 1;
    }


	// Columns of llx_docsemployes a create()/update() may write, with their type:
	// 'int' => cast to integer, 'date' => 'YYYY-MM-DD' or NULL, 'text' => escaped string.
	private static function getWritableColumns()
	{
		return array(
			'number' => 'text', 'issuedate' => 'date', 'expirydate' => 'date', 'date_notification' => 'date',
			'file' => 'text', 'fk_user' => 'int', 'fk_type_document' => 'int', 'sendmail' => 'int',
			'description' => 'text', 'destinataire' => 'text', 'entity' => 'int',
		);
	}

	/**
	 * SQL literal of a value for one of the writable columns (table llx_docsemployes).
	 * The caller gives the raw value (never pre-escaped); an unknown column gives NULL.
	 *
	 * @param  string $column      Column name, one of getWritableColumns()
	 * @param  mixed  $value       Raw value
	 * @param  bool   $emptyisnull true = an empty value is stored as NULL (create), false = stored as empty value (update)
	 * @return string              SQL literal
	 */
	private function getSqlLiteral($column, $value, $emptyisnull = true)
	{
		$columns = self::getWritableColumns();
		if (!isset($columns[$column])) {
			return 'NULL';
		}
		if ($columns[$column] == 'int') {
			// an empty integer (no employee, no type) is stored as NULL
			if (empty($value)) {
				return 'NULL';
			}
			return (string) (int) $value;
		}
		if ($columns[$column] == 'date') {
			if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && $value !== '0000-00-00') {
				return "'".$this->db->escape($value)."'";
			}
			return 'NULL';
		}
		$value = (string) $value;
		if ($emptyisnull && $value === '') {
			return 'NULL';
		}
		return "'".$this->db->escape($value)."'";
	}

	public function create($echo_sql = 0, $insert = array())
	{
		$sql  = "INSERT INTO " . MAIN_DB_PREFIX .$this->table_element." ( ";
		$sql_column = '';
		$sql_value = '';
		foreach ($insert as $column => $value) {
			if (!is_string($column) || !preg_match('/^[a-z_]+$/', $column)) continue;
			$sql_column .= " , `".$column."`";
			$sql_value .= " , ".$this->getSqlLiteral($column, $value, true);
		}

		$sql .= substr($sql_column, 2)." ) VALUES ( ".substr($sql_value, 2)." )";
		$resql = $this->db->query($sql);

		if (!$resql) {
			$this->db->rollback();
			$this->errors[] = 'Error '.get_class($this).' '. $this->db->lasterror();
			return 0;
		}
		return (int) $this->db->last_insert_id($this->table_element);
	}

	public function update($id, array $data,$echo_sql=0)
	{
		global $conf;
		dol_syslog(__METHOD__, LOG_DEBUG);

		$id = (int) $id;
		if (!$id || $id <= 0)
			return false;
        // print_r($data);die();
        $sets = array();
        if (count($data) && is_array($data))
            foreach ($data as $key => $val) {
				if (!is_string($key) || !preg_match('/^[a-z_]+$/', $key)) continue;
				// an empty date ('' for expirydate) is stored as NULL
                $sets[] = "`". $key. "` = ". $this->getSqlLiteral($key, $val, false);
            }
        if (empty($sets)) return false;

        $sql  = 'UPDATE ' . MAIN_DB_PREFIX .$this->table_element. ' SET '.implode(', ', $sets);
        $sql .= ' WHERE rowid = ' . $id.' AND entity = '.(int) $conf->entity;
		// die($sql);

        $resql = $this->db->query($sql);

		if (!$resql) {
			$this->db->rollback();
			$this->errors[] = 'Error '.get_class($this).' : '. $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	public function delete($echo_sql=0)
	{
		global $conf;
		dol_syslog(__METHOD__, LOG_DEBUG);

		$sql 	= 'DELETE FROM ' . MAIN_DB_PREFIX .$this->table_element.' WHERE rowid = ' . ((int) $this->rowid).' AND entity = '.(int) $conf->entity;
		$resql 	= $this->db->query($sql);
		
		if (!$resql) {
			$this->db->rollback();
			$this->errors[] = 'Error '.get_class($this).' : '.$this->db->lasterror();
			return -1;
		} 

		return 1;
	}

	public function fetchAll($sortorder = '', $sortfield = '', $limit = 0, $offset = 0, $filter = '', $filtermode = 'AND')
	{
		global $conf;
		dol_syslog(__METHOD__, LOG_DEBUG);

		$sql = "SELECT * FROM ";
		$sql .= MAIN_DB_PREFIX .$this->table_element;
		$sql .= ' WHERE entity='.(int) $conf->entity;
		if (!empty($filter)) {
			$sql .= " ".$filter;
		}

		if (!empty($sortfield)) {
			$sql .= $this->db->order($sortfield, $sortorder);
		}

		$limit = (int) $limit;
		$offset = (int) $offset;
		if (!empty($limit)) {
			if($offset==1)
				$sql .= " limit ".$limit;
			else
				$sql .= " limit ".$offset.",".$limit;				
		}
		// echo($sql);die();

		$this->rows = array();
		$resql = $this->db->query($sql);

		if ($resql) {
			$num = $this->db->num_rows($resql);

			while ($obj = $this->db->fetch_object($resql)) {
				$line = new stdClass;
                $line->id    = $obj->rowid;
				$line->rowid 	= $obj->rowid;
				$line->number 	=  $obj->number;
				$line->issuedate 	=  $obj->issuedate;
				$line->expirydate 	=  $obj->expirydate;
				$line->date_notification 	=  $obj->date_notification;
				$line->fk_type_document 	=  $obj->fk_type_document;
				$line->fk_user 	=  $obj->fk_user;
				$line->file 	=  $obj->file;
				$line->description 	=  $obj->description;
				$line->destinataire 	=  $obj->destinataire;
				$line->sendmail 	=  $obj->sendmail;
				$line->entity 	=  $obj->entity;
                // ....

				$this->rows[] 	= $line;
			}
			$this->db->free($resql);

			return $num;
		} else {
			$this->errors[] = 'Error ' . $this->db->lasterror();
			dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);

			return -1;
		}
	}

	public function fetch($id, $name = null)
	{
		global $conf;
		dol_syslog(__METHOD__, LOG_DEBUG);

		$sql = 'SELECT * FROM ' . MAIN_DB_PREFIX .$this->table_element. ' WHERE rowid = ' . ((int) $id);
		$sql .= ' AND entity='.(int) $conf->entity;

		$resql = $this->db->query($sql);
		if ($resql) {
			$numrows = $this->db->num_rows($resql);
			
			if ($numrows) {
				$obj 			= $this->db->fetch_object($resql);
                $this->id    = $obj->rowid;
				$this->rowid 	= $obj->rowid;
				$this->number 	=  $obj->number;
				$this->issuedate 	=  $obj->issuedate;
				$this->expirydate 	=  $obj->expirydate;
				$this->date_notification 	=  $obj->date_notification;
				$this->fk_type_document 	=  $obj->fk_type_document;
				$this->fk_user 	=  $obj->fk_user;
				$this->file 	=  $obj->file;
				$this->description 	=  $obj->description;
				$this->destinataire 	=  $obj->destinataire;
				$this->sendmail 	=  $obj->sendmail;
				$this->entity 	=  $obj->entity;
                // ....
			}

			$this->db->free($resql);

			if ($numrows) {
				return 1 ;
			} else {
				return 0;
			}
		} else {
			$this->errors[] = 'Error ' . $this->db->lasterror();
			dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);
			return -1;
		}
	}

	// Value of a select option: integer for the primary keys, HTML escaped text otherwise
	private function optionValue($field, $value)
	{
		if ($field == 'rowid' || $field == 'id') {
			return (string) (int) $value;
		}
		return dol_escape_htmltag((string) $value);
	}

	public function select_with_filter($selected=0,$name='select_',$showempty=1,$val="rowid",$opt="label",$id='',$attr=''){

	    global $conf;

	    $moreforfilter = '';
	    $nodatarole = '';
	    $id = (!empty($id)) ? $id : $name;
	    // column names are taken from an allow-list, ids are letters only, $attr keeps its boolean attributes only
	    if (!in_array($val, array('rowid', 'id', 'name', 'label', 'login', 'ref'), true)) $val = 'rowid';
	    if (!in_array($opt, array('rowid', 'id', 'name', 'label', 'login', 'ref'), true)) $opt = 'label';
	    $id = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $id);
	    $name = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $name);
	    $attrhtml = '';
	    foreach (array('disabled', 'readonly', 'required', 'multiple') as $flag) {
	    	if (preg_match('/\b'.$flag.'\b/i', (string) $attr)) $attrhtml .= ' '.$flag;
	    }

	    $moreforfilter.='<select width="100%"'.$attrhtml.' class="flat" id="select_'.dol_escape_htmltag($id).'" name="'.dol_escape_htmltag($name).'">';
	    if ($showempty) $moreforfilter.='<option value="0">&nbsp;</option>';

    	$sql = "SELECT `".$val."`,`".$opt."` FROM ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= ' WHERE entity='.(int) $conf->entity;
		//echo $sql."<br>";
    	$resql = $this->db->query($sql);

		if ($resql) {
			$num = $this->db->num_rows($resql);

			while ($obj = $this->db->fetch_object($resql)) {
				$moreforfilter.='<option value="'.$this->optionValue($val, $obj->$val).'"';
	            if ($obj->$val == $selected) $moreforfilter.=' selected';
	            $moreforfilter.='>'.$this->optionValue($opt, $obj->$opt).'</option>';
			}
			$this->db->free($resql);
		}

	    $moreforfilter.='</select>';
	    $moreforfilter.='<style>#s2id_select_'.dol_escape_htmltag($name).'{ width: 100% !important;}</style>';
	    return $moreforfilter;
	}

	public function select_documents_type($selected=0,$name='select_',$showempty=1,$val="rowid",$opt="label",$id=''){
	    global $conf;
	    $moreforfilter = '';
	    $nodatarole = '';
	    $id = (!empty($id)) ? $id : $name;
	    
	    $objet = "label";
	    // column names are taken from an allow-list, ids are letters only
	    if (!in_array($val, array('rowid', 'name'), true)) $val = 'rowid';
	    if (!in_array($opt, array('rowid', 'name'), true)) $opt = 'name';
	    $id = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $id);
	    $name = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $name);

	    $moreforfilter.='<select class="flat" id="'.dol_escape_htmltag($id).'" name="'.dol_escape_htmltag($name).'" '.$nodatarole.'>';
	    if ($showempty) $moreforfilter.='<option value="0">&nbsp;</option>';

    	$sql = "SELECT * FROM ".MAIN_DB_PREFIX."type_document";
		$sql .= ' WHERE entity='.(int) $conf->entity;
    	// $sql2= "SELECT * FROM ".MAIN_DB_PREFIX."user";
    	$resql = $this->db->query($sql);
		if ($resql) {
			$num = $this->db->num_rows($resql);
			
			while ($obj = $this->db->fetch_object($resql)) {
				$moreforfilter.='<option value="'.$this->optionValue($val, $obj->$val).'" data-ref="'.$this->optionValue($opt, $obj->$opt).'"';
	            if ($obj->$val == $selected) $moreforfilter.=' selected';
	            $moreforfilter.='>'.$this->optionValue($opt, $obj->$opt).'</option>';
			}
			$this->db->free($resql);
		}

	    $moreforfilter.='</select>';
	    $moreforfilter.='<style>#s2id_select_'.dol_escape_htmltag($name).'{ width: 100% !important;}</style>';
	    return $moreforfilter;
	}

	public function select_user($selected=0,$name='select_',$showempty=1,$val="rowid",$opt="label",$id=''){
	    global $conf;
	    $moreforfilter = '';
	    $nodatarole = '';
	    $id = (!empty($id)) ? $id : $name;
	    
	    $objet = "label";
	    // column names are taken from an allow-list, ids are letters only
	    if (!in_array($val, array('rowid', 'login', 'lastname', 'firstname'), true)) $val = 'rowid';
	    if (!in_array($opt, array('rowid', 'login', 'lastname', 'firstname'), true)) $opt = 'login';
	    $id = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $id);
	    $name = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $name);

	    $moreforfilter.='<select class="flat" id="'.dol_escape_htmltag($id).'" name="'.dol_escape_htmltag($name).'" '.$nodatarole.'>';
	    if ($showempty) $moreforfilter.='<option value="0">&nbsp;</option>';

    	$sql = "SELECT * FROM ".MAIN_DB_PREFIX."user";
		// Multi-company: internal users of the entities visible from the current one
		$sql .= " WHERE entity IN (".getEntity('user').")";
		$sql .= $this->db->order('lastname', 'ASC');
    	$resql = $this->db->query($sql);
		if ($resql) {
			$num = $this->db->num_rows($resql);

			while ($obj = $this->db->fetch_object($resql)) {
				$moreforfilter.='<option value="'.$this->optionValue($val, $obj->$val).'" data-ref="'.$this->optionValue($opt, $obj->$opt).'"';
	            if ($obj->$val == $selected) $moreforfilter.=' selected';
	            $moreforfilter.='>'.dol_escape_htmltag($obj->lastname.' '.$obj->firstname).'</option>';
			}
			$this->db->free($resql);
		}

	    $moreforfilter.='</select>';
	    $moreforfilter.='<style>#s2id_select_'.dol_escape_htmltag($name).'{ width: 100% !important;}</style>';
	    return $moreforfilter;
	}

    public function getNomUrl($withpicto=0, $option='', $get_params='', $notooltip=0, $save_lastsearch_value=-1){
        global $langs, $conf, $user;

        if (! empty($conf->dol_no_mouse_hover)) $notooltip=1;   // Force disable tooltips

        $result='';
        $label='';
        $url='';

        // if ($user->rights->propal->lire){}

        $linkclose='';
        if (empty($notooltip))
        {
            $linkclose.= ' title="'.dol_escape_htmltag($label, 1).'"';
            $linkclose.=' class="classfortooltip"';
        }
        $linkstart = "";
        $linkend = "";
        $result = "";

        if ($this->ref) {
            $linkstart = '<a href="'.$url.'"';
            $linkstart.=$linkclose.'>';
            $linkend='</a>';

            $result .= $linkstart;
            if ($withpicto) 
                $result.= '<img height="16" src="'.DOL_URL_ROOT.'/sghr/employeedocs/img/object_docsemployes.png" >&nbsp;';
            if ($withpicto != 2) $result.= $this->ref;
        }

        $result .= $linkend;

        return $result;
    }

    public function getcountrows(){
	    global $conf;
        $tot = 0;
        $sql = "SELECT COUNT(rowid) as tot FROM ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= ' WHERE entity='.(int) $conf->entity;
        $resql = $this->db->query($sql);

        if($resql){
            while ($obj = $this->db->fetch_object($resql)) 
            {
                $tot = $obj->tot;
            }
        }
        return $tot;
    }

    public function getdateformat($date,$time=true){
        $d = explode(' ', $date);
        $date = explode('-', $d[0]);
        $d2 = explode(':', $d[1]);
        $result = $date[2]."/".$date[1]."/".$date[0];
        if ($time) {
            $result .= " ".$d2[0].":".$d2[1];
        }
        return $result;
    }

    public function getYears($debut="debut"){
	    global $conf;
        // $debut must be a column name of llx_docsemployes
        if (!in_array($debut, array('issuedate', 'expirydate', 'date_notification'), true)) $debut = 'issuedate';
        $sql = 'SELECT YEAR('.$debut.') as years FROM ' . MAIN_DB_PREFIX.$this->table_element;
		$sql .= ' WHERE entity='.(int) $conf->entity;
        $resql = $this->db->query($sql);
        $years = array();
        if ($resql) {
            $num = $this->db->num_rows($resql);
            while ($obj = $this->db->fetch_object($resql)) {
                $years[$obj->years] = $obj->years;
            }
            $this->db->free($resql);
        }

        return $years;
    }

    public function getmonth($year){
	    global $conf;
        // 'debut' is not a column of llx_docsemployes: the issue date is used instead
        $sql = 'SELECT MONTH(issuedate) as years FROM ' . MAIN_DB_PREFIX.$this->table_element.' WHERE YEAR(issuedate) = '.(int) $year;
		$sql .= ' AND entity='.(int) $conf->entity;
        $resql  = $this->db->query($sql);
        $years = array();
        if ($resql) {
            $num = $this->db->num_rows($resql);
            while ($obj = $this->db->fetch_object($resql)) {
                $years[$obj->years] = $obj->years;
            }
            $this->db->free($resql);
        }

        return $years;
    }

    public function get_type_document($id){
	    global $conf;
    	$type='';
    	$id = (int) $id;
    	$sql ='SELECT name AS type FROM ' . MAIN_DB_PREFIX.'type_document WHERE rowid = '.$id;
		$sql .= ' AND entity='.(int) $conf->entity;
    	$exsql=$this->db->query($sql);
    	if($exsql){
    		$obj = $this->db->fetch_object($exsql);
    		if ($obj) $type = $obj->type;
    		$this->db->free($exsql);
    	}
    	if ($type === '') return '';
    	return '<a href="'.dol_buildpath('/sghr/employeedocs/type_document/card.php?id='.$id,2).'">'.dol_escape_htmltag($type).'</a>';
    }

    public function get_employe($id){
	    global $conf;
    	$name='';
    	$obj = null;
    	$id = (int) $id;
    	$sql ='SELECT login AS name FROM ' . MAIN_DB_PREFIX.'user WHERE rowid = '.$id;
		// Multi-company: the user must belong to the entities visible from the current one
		$sql .= " AND entity IN (".getEntity('user').")";
    	$exsql=$this->db->query($sql);
    	if($exsql){
    		$obj = $this->db->fetch_object($exsql);
    		if ($obj) $name = $obj->name;
    		$this->db->free($exsql);
    	}
    	if (!$obj) return '';
    	return '<a href="'.dol_buildpath('/user/card.php?id='.$id,2).'">'.dol_escape_htmltag($name).'</a>';
    }

    public function logo_user($id){
	    global $conf;
    	$logo="";
    	$id = (int) $id;
    	$sql ='SELECT logo  FROM ' . MAIN_DB_PREFIX.'user WHERE rowid = '.$id;
		// Multi-company: the user must belong to the entities visible from the current one
		$sql .= " AND entity IN (".getEntity('user').")";
    	$exsql=$this->db->query($sql);
    	if($exsql){
    		$logo = $this->db->fetch_object($exsql);
    		$this->db->free($exsql);
    	}
    	return $logo;
    }

	// ---- Files stored for a document record: <data dir of the module>/<record id>/files|pictures/<name> ----

	/**
	 * File extensions a visitor may upload, by storage subdirectory (lower case, without the dot).
	 * Scripts, html, svg and archives are deliberately absent: files are stored under their original name.
	 *
	 * @return array array('pictures' => array(...), 'files' => array(...))
	 */
	public static function getAllowedUploadExtensions()
	{
		return array(
			'pictures' => array('jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff'),
			'files' => array('pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'rtf', 'odt', 'ods', 'odp')
		);
	}

	/**
	 * Storage subdirectory allowed for a file name ('pictures' or 'files'), decided by its final extension only.
	 *
	 * @param  string $filename File name (only its last path part is considered)
	 * @return string           'pictures', 'files', or '' when refused
	 */
	public static function getAllowedUploadDir($filename)
	{
		$filename = self::stripPath($filename);
		if ($filename === '' || substr($filename, 0, 1) === '.') {
			return '';
		}
		// a script or executable name is refused whatever its final extension (file.php.jpg, .htaccess.png)
		if (preg_match('/\.(php\d?|phtml|phar|phps|htaccess|htpasswd|cgi|pl|sh|bash|exe|cmd|bat|scr|com|msi|js|mjs|html?|svgz?|xml)(\.|$)/i', $filename)) {
			return '';
		}
		$pos = strrpos($filename, '.');
		$ext = ($pos === false) ? '' : strtolower(substr($filename, $pos + 1));
		foreach (self::getAllowedUploadExtensions() as $dir => $exts) {
			if (in_array($ext, $exts, true)) {
				return $dir;
			}
		}
		return '';
	}

	/**
	 * Last path part of a file name, whatever the separator used ('/' or '\').
	 *
	 * @param  string $path Path or file name
	 * @return string       File name without any directory
	 */
	private static function stripPath($path)
	{
		return preg_replace('/^.*[\/\\\\]/', '', (string) $path);
	}

	/**
	 * Name under which an uploaded file is stored: file name without path, core file name sanitizing,
	 * no control character, no leading dot, no quote.
	 *
	 * @param  string $original Name sent by the browser
	 * @return string           Safe file name, '' when nothing is left
	 */
	public static function sanitizeStoredFileName($original)
	{
		$name = self::stripPath($original);
		$name = preg_replace('/[\x00-\x1f\x7f]/', '', $name);
		$name = dol_sanitizeFileName($name, '_', 0, 1);   // 4th argument: quotes are replaced too (never a ' in a stored name)
		$name = trim($name, '.');
		return $name;
	}

	/**
	 * Real path of a file stored for a document record, or '' when it can not be trusted.
	 * Only a regular file directly inside the directory of the record, under the given data root, is accepted.
	 *
	 * @param  int    $recordId Id of the document record (llx_docsemployes.rowid)
	 * @param  string $basedir  Data directory of the module for the current entity
	 * @param  string $subdir   'pictures' or 'files'
	 * @param  string $filename Requested file name
	 * @return string           Real path, or ''
	 */
	public static function getStoredFile($recordId, $basedir, $subdir, $filename)
	{
		$recordId = (int) $recordId;
		$subdir = ($subdir === 'pictures') ? 'pictures' : 'files';
		$filename = self::stripPath($filename);
		if ($recordId <= 0 || $filename === '' || substr($filename, 0, 1) === '.' || preg_match('/[\x00-\x1f]/', $filename)) {
			return '';
		}
		$dir = rtrim((string) $basedir, '/\\').'/'.$recordId.'/'.$subdir;
		$realdir = realpath($dir);
		$realfile = realpath($dir.'/'.$filename);
		if (!$realdir || !$realfile || dirname($realfile) !== $realdir || !is_file($realfile)) {
			return '';
		}
		return $realfile;
	}

	/**
	 * Content type announced when a stored file is sent to the browser (by extension, never by browser mime).
	 *
	 * @param  string $filename File name
	 * @return string           Mime type
	 */
	public static function getContentType($filename)
	{
		$pos = strrpos($filename, '.');
		$ext = ($pos === false) ? '' : strtolower(substr($filename, $pos + 1));
		$types = array(
			'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'jpe' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
			'webp' => 'image/webp', 'bmp' => 'image/bmp', 'tif' => 'image/tiff', 'tiff' => 'image/tiff',
			'pdf' => 'application/pdf', 'txt' => 'text/plain'
		);
		return isset($types[$ext]) ? $types[$ext] : 'application/octet-stream';
	}

	/**
	 * Send a stored file to the browser. To call only after the access gate of the calling script.
	 *
	 * @param  int    $recordId Id of the document record
	 * @param  string $basedir  Data directory of the module for the current entity
	 * @param  string $subdir   'pictures' or 'files'
	 * @param  string $filename Requested file name
	 * @param  bool   $inline   true = show inside the page (pictures only), false = download
	 * @return bool             false when nothing was sent (file unknown or not displayable this way)
	 */
	public static function outputStoredFile($recordId, $basedir, $subdir, $filename, $inline = false)
	{
		$realfile = self::getStoredFile($recordId, $basedir, $subdir, $filename);
		$filename = self::stripPath($filename);
		$contenttype = self::getContentType($filename);
		if (!$realfile || ($inline && substr($contenttype, 0, 6) !== 'image/')) {
			return false;
		}

		// discard anything already buffered so the headers are accepted
		while (ob_get_level() > 0) {
			@ob_end_clean();
		}

		$safename = preg_replace('/[^A-Za-z0-9._\-]/', '_', $filename);
		header('Content-Type: '.$contenttype);
		header('Content-Length: '.(string) filesize($realfile));
		header('Content-Disposition: '.($inline ? 'inline' : 'attachment').'; filename="'.$safename.'"; filename*=UTF-8\'\''.rawurlencode($filename));
		header('X-Content-Type-Options: nosniff');
		header('Cache-Control: no-store, no-cache, must-revalidate');
		header('Pragma: no-cache');
		readfile($realfile);
		return true;
	}

	/**
	 * Delete stored files of a document record, from a comma separated list of names.
	 * Names outside the directory of the record, unknown or not deletable are skipped.
	 *
	 * @param  int    $recordId Id of the document record
	 * @param  string $basedir  Data directory of the module for the current entity
	 * @param  string $subdir   'pictures' or 'files'
	 * @param  string $list     Comma separated file names
	 * @return int              Number of files deleted
	 */
	public static function deleteStoredFiles($recordId, $basedir, $subdir, $list)
	{
		$count = 0;
		foreach (explode(',', (string) $list) as $filename) {
			$filename = trim($filename);
			$realfile = ($filename === '') ? '' : self::getStoredFile($recordId, $basedir, $subdir, $filename);
			if ($realfile && @unlink($realfile)) {
				$count++;
			}
		}
		return $count;
	}

	/**
	 * Delete every file of a document record (files/ and pictures/ subdirectories), then the empty directories.
	 *
	 * @param  int    $recordId Id of the document record
	 * @param  string $basedir  Data directory of the module for the current entity
	 * @return int              Number of files deleted
	 */
	public static function deleteAllStoredFiles($recordId, $basedir)
	{
		$recordId = (int) $recordId;
		$count = 0;
		if ($recordId <= 0) {
			return 0;
		}
		$root = rtrim((string) $basedir, '/\\').'/'.$recordId;
		foreach (array('files', 'pictures') as $subdir) {
			$realdir = realpath($root.'/'.$subdir);
			if (!$realdir) {
				continue;
			}
			$handle = @opendir($realdir);
			if ($handle) {
				while (($entry = readdir($handle)) !== false) {
					$realpath = realpath($realdir.'/'.$entry);
					// regular file directly inside the directory: no link, no subdirectory
					if ($realpath && dirname($realpath) === $realdir && is_file($realpath) && !is_link($realdir.'/'.$entry) && @unlink($realpath)) {
						$count++;
					}
				}
				closedir($handle);
			}
			@rmdir($realdir);
		}
		@rmdir($root);
		return $count;
	}

	/**
	 * Lang key matching a PHP upload error code.
	 *
	 * @param  int    $code Value of $_FILES['field']['error']
	 * @return string       Lang key
	 */
	private static function getUploadErrorKey($code)
	{
		$keys = array(
			UPLOAD_ERR_INI_SIZE => 'ErrorFileSizeTooLarge', UPLOAD_ERR_FORM_SIZE => 'ErrorFileSizeTooLarge',
			UPLOAD_ERR_PARTIAL => 'ErrorPartialFile', UPLOAD_ERR_NO_TMP_DIR => 'ErrorNoTmpDir',
			UPLOAD_ERR_CANT_WRITE => 'ErrorFailedToWriteInDir', UPLOAD_ERR_EXTENSION => 'ErrorUploadBlockedByAddon'
		);
		return isset($keys[$code]) ? $keys[$code] : 'ErrorFailedToWriteInDir';
	}

	/**
	 * Message of a refused upload, as HTML safe text.
	 *
	 * @param  int|string $result   Lang key returned by dol_move_uploaded_file(), or its negative code
	 * @param  string     $filename Original name of the file
	 * @return string               Translated message
	 */
	private static function getUploadErrorMessage($result, $filename)
	{
		global $langs;
		$safename = dol_escape_htmltag($filename);
		if (is_string($result)) {
			// 'ErrorFileIsInfectedWithAVirus: <detail>' -> keep the lang key only
			$key = preg_replace('/[^A-Za-z0-9_]/', '', preg_replace('/:.*$/s', '', $result));
			if ($key === 'ErrorDirWithFileNameAlreadyExists') {
				$key = 'ErrorFileAlreadyExists'; // no core translation for the former
			}
			$msg = ($key === '') ? '' : $langs->trans($key, $safename);
			if ($msg !== '' && $msg !== $key) {
				return $msg;
			}
		}
		return $langs->trans('ErrorFailedToWriteInDir', $safename);
	}

	/**
	 * Store the files posted by an input named $field for a document record (files/ or pictures/ by extension).
	 * Refused files are reported as translated messages (HTML safe), one entry per file.
	 *
	 * @param  int    $recordId Id of the document record (must already exist)
	 * @param  string $basedir  Data directory of the module for the current entity
	 * @param  string $field    Key of $_FILES (single or multiple file input)
	 * @param  array  $errors   Receives the messages of the refused files
	 * @return int              Number of files stored
	 */
	public static function storeUploadedFiles($recordId, $basedir, $field, &$errors)
	{
		global $langs, $hookmanager;
		$errors = array();
		$recordId = (int) $recordId;
		if ($recordId <= 0 || empty($_FILES[$field]) || !is_array($_FILES[$field])) {
			return 0;
		}
		$files = $_FILES[$field];
		if (!is_array($files['name'])) {
			// single file input: work on a list of one
			$files = array('name' => array($files['name']), 'tmp_name' => array($files['tmp_name']), 'error' => array($files['error']));
		}
		$langs->load('errors');
		$stored = 0;
		$count = count($files['name']);
		for ($i = 0; $i < $count; $i++) {
			$original = self::stripPath(isset($files['name'][$i]) ? $files['name'][$i] : '');
			$uploaderror = isset($files['error'][$i]) ? (int) $files['error'][$i] : 0;
			// PHP sets UPLOAD_ERR_NO_FILE on an empty slot of a multiple file input: nothing to report
			if ($uploaderror === UPLOAD_ERR_NO_FILE || (!isset($files['tmp_name'][$i]) && $uploaderror === UPLOAD_ERR_OK)) {
				continue;
			}
			// a refused upload (too large, partial...) has no temporary file: it is reported before anything else
			if ($uploaderror !== UPLOAD_ERR_OK) {
				$errors[] = self::getUploadErrorMessage(self::getUploadErrorKey($uploaderror), $original);
				continue;
			}
			if ($files['tmp_name'][$i] === '') {
				continue;
			}
			$filename = self::sanitizeStoredFileName($original);
			$subdir = ($filename === '') ? '' : self::getAllowedUploadDir($filename);
			if ($subdir === '') {
				$errors[] = $langs->trans('ErrorFilenameExtensionNotAllowed', dol_escape_htmltag($original));
				continue;
			}
			$uploaddir = rtrim((string) $basedir, '/\\').'/'.$recordId.'/'.$subdir;
			if (dol_mkdir($uploaddir) < 0) {
				$errors[] = $langs->trans('ErrorFailedToWriteInDir', dol_escape_htmltag($filename));
				continue;
			}
			$result = dol_move_uploaded_file($files['tmp_name'][$i], $uploaddir.'/'.$filename, 0, 0, 0, (is_object($hookmanager) ? 0 : 1), $field, $uploaddir);
			if ($result !== 1 && $result !== 2) {
				$errors[] = self::getUploadErrorMessage($result, $original);
				continue;
			}
			$stored++;
		}
		return $stored;
	}

	/**
	 * SQL date ('YYYY-MM-DD') of a date posted as dd/mm/yyyy, or '' when the value is not a valid date.
	 *
	 * @param  string $dmyposted Posted value
	 * @return string
	 */
	public static function dateToSql($dmyposted)
	{
		$parts = explode('/', trim((string) $dmyposted));
		if (count($parts) !== 3) {
			return '';
		}
		$day = (int) $parts[0];
		$month = (int) $parts[1];
		$year = (int) $parts[2];
		if (!checkdate($month, $day, $year)) {
			return '';
		}
		return sprintf('%04d-%02d-%02d', $year, $month, $day);
	}

	/**
	 * dd/mm/yyyy of an SQL date, or '' when the date is empty.
	 *
	 * @param  string $sqldate Date stored in the database
	 * @return string
	 */
	public static function sqlDateToDmy($sqldate)
	{
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $sqldate, $m) && $m[1] !== '0000') {
			return $m[3].'/'.$m[2].'/'.$m[1];
		}
		return '';
	}

	/**
	 * True when a loaded user belongs to one of the entities the current user may see (multi-company).
	 *
	 * @param  User $employee User already fetched, or a fetch() result <= 0 (false)
	 * @return bool
	 */
	public static function isUserVisible($employee)
	{
		if (!is_object($employee) || empty($employee->id)) {
			return false;
		}
		return in_array((int) $employee->entity, array_map('intval', explode(',', getEntity('user'))), true);
	}

	/**
	 * Employee (llx_user) of a document record, when it exists and is visible from the current entity.
	 *
	 * @param  int $fk_user Id of the employee
	 * @return User|null    null when the id is empty, unknown or belongs to another entity
	 */
	public static function fetchVisibleUser($fk_user)
	{
		global $db;
		$fk_user = (int) $fk_user;
		if ($fk_user <= 0) {
			return null;
		}
		$employee = new User($db);
		$result = $employee->fetch($fk_user);
		if ($result <= 0 || !self::isUserVisible($employee)) {
			return null;
		}
		return $employee;
	}

	/**
	 * True when a document type (llx_type_document) exists in the current entity.
	 *
	 * @param  int $fk_type_document Id of the type
	 * @return bool
	 */
	public static function typeDocumentExists($fk_type_document)
	{
		global $db, $conf;
		$fk_type_document = (int) $fk_type_document;
		if ($fk_type_document <= 0) {
			return false;
		}
		$sql = 'SELECT rowid FROM '.MAIN_DB_PREFIX.'type_document WHERE rowid = '.$fk_type_document.' AND entity = '.(int) $conf->entity;
		$resql = $db->query($sql);
		if (!$resql) {
			return false;
		}
		$found = ($db->num_rows($resql) > 0);
		$db->free($resql);
		return $found;
	}

	/**
	 * Name of a document type (llx_type_document), '' when the id is empty, unknown or unreadable.
	 * Used to tell whether a record of the vault is payroll data (a type naming a payslip / an IR8A).
	 *
	 * @param  int $fk_type_document Id of the type
	 * @return string                Name of the type, '' when unknown
	 */
	public static function fetchTypeName($fk_type_document)
	{
		global $db;
		$fk_type_document = (int) $fk_type_document;
		if ($fk_type_document <= 0) {
			return '';
		}
		$resql = $db->query('SELECT name FROM '.MAIN_DB_PREFIX.'type_document WHERE rowid = '.$fk_type_document);
		if (!$resql) {
			return '';
		}
		$name = '';
		if ($obj = $db->fetch_object($resql)) {
			$name = (string) $obj->name;
		}
		$db->free($resql);
		return $name;
	}

	/**
	 * Names of the files stored for a document record, read in its "pictures" and "files" directories.
	 * The base does not record them: they are needed to tell whether a record is payroll data.
	 *
	 * @param  int    $recordId Id of the record (llx_docsemployes.rowid)
	 * @param  string $basedir  Data directory of the module for the current entity (sghr_legacy_data_dir())
	 * @return string[]         Stored file names without path, hidden entries excluded
	 */
	public static function storedFileNames($recordId, $basedir)
	{
		$names = array();
		$recordId = (int) $recordId;
		if ($recordId <= 0) {
			return $names;
		}
		foreach (array('pictures', 'files') as $subdir) {
			$dir = rtrim((string) $basedir, '/\\').'/'.$recordId.'/'.$subdir;
			if (!is_dir($dir)) {
				continue;
			}
			$entries = scandir($dir);
			if (!is_array($entries)) {
				continue;
			}
			foreach ($entries as $entry) {
				if (substr($entry, 0, 1) !== '.') {
					$names[] = $entry;
				}
			}
		}
		return $names;
	}

    public function send_mail($email,$name,$subject,$title="Expiration de document"){

    	dol_include_once('/sghr/employeedocs/notifications/PHPMailer/src/SMTP.php');
		dol_include_once('/sghr/employeedocs/notifications/PHPMailer/src/PHPMailer.php');
    	global $conf;
		// ini_set( 'display_errors', 1 );
		// error_reporting( E_ALL );
		$smtp = dolibarr_get_const($this->db,'MAIN_MAIL_SMTP_SERVER',$conf->entity);
		$smtp_id = dolibarr_get_const($this->db,'MAIN_MAIL_SMTPS_ID',$conf->entity);
		$smtp_pw = dolibarr_get_const($this->db,'MAIN_MAIL_SMTPS_PW',$conf->entity);

		$mail = new PHPMailer(true);
		//Send mail using gmail
		$mail->IsSMTP(); // telling the class to use SMTP
		$mail->SMTPAuth = true; // enable SMTP authentication
		$mail->SMTPSecure = "ssl"; // sets the prefix to the servier
		$mail->Host = $smtp; // sets GMAIL as the SMTP server
		$mail->Port = 465; // set the SMTP port for the GMAIL server
		$mail->Username = $smtp_id; // GMAIL username
		$mail->Password = $smtp_pw; // GMAIL password
		$mail->isHTML(true);
		//Typical mail data (simple data or attached data)
		$mail->AddAddress($email, $name);
		// print_r($conf->global);
		$soc = "Société";
		if($conf->global->MAIN_INFO_SOCIETE_MAIL && !empty($conf->global->MAIN_INFO_SOCIETE_MAIL))
			$soc = $conf->global->MAIN_INFO_SOCIETE_MAIL;
		else{
			setEventMessages('Module Documents d\'employés: Veuillez remplir le mail de votre Société/Organisation', null, 'warnings');
			return 0;
		}

		$mail->SetFrom($soc,$conf->global->MAIN_INFO_SOCIETE_NOM);
		$mail->Subject = $title;
		// $mail->Body = $subject;
		$mail->Body = html_entity_decode($subject);


		try{
		    $mail->Send();
		     // echo "Success!";
		    return 1;
		} catch(Exception $e){
		    //Something went bad
		    // echo "Fail - " . $mail->ErrorInfo;
		    return 0;
		}
    }

    public function get_document_user()
    {
    	global $conf;

    	$parameters = array(3 => 3, 5 => 5, 10 => 10);

    	// Documents of the current entity only, filed for an employee, with an expiry date
    	$sql1 = 'SELECT rowid, fk_user, expirydate, number, date_notification FROM '.MAIN_DB_PREFIX.$this->table_element;
    	$sql1 .= ' WHERE entity = '.(int) $conf->entity.' AND fk_user > 0 AND expirydate IS NOT NULL';
    	$resql1 = $this->db->query($sql1);
    	$docs = array();
    	$message = array();
    	if ($resql1) {
    		while ($obj = $this->db->fetch_object($resql1)) {
    			$docs[(int) $obj->fk_user][(int) $obj->rowid] = $obj;
    		}
    		$this->db->free($resql1);
    	}
    	if (empty($docs)) {
    		return;
    	}

    	// The users of the listed documents are loaded in ONE query (no fetch() in the loops below)
    	$docUserIds = array_map('intval', array_keys($docs));
    	$userRows = array();
    	$sqlUser = 'SELECT rowid, email, firstname, lastname FROM '.MAIN_DB_PREFIX.'user';
    	$sqlUser .= ' WHERE rowid IN ('.implode(',', $docUserIds).') AND entity IN (0, '.(int) $conf->entity.')';
    	$resqlUser = $this->db->query($sqlUser);
    	if ($resqlUser) {
    		while ($objUser = $this->db->fetch_object($resqlUser)) {
    			$userRows[(int) $objUser->rowid] = $objUser;
    		}
    		$this->db->free($resqlUser);
    	}

    	$date = date('Y-m-d');
    	foreach ($docs as $user_ => $doc) {
    		$user_ = (int) $user_;
    		if (!isset($userRows[$user_]) || empty($userRows[$user_]->email)) {
    			continue;
    		}
    		$message[$user_]['mail'] = $userRows[$user_]->email;
    		$message[$user_]['name'] = trim($userRows[$user_]->lastname.' '.$userRows[$user_]->firstname);

    		foreach ($doc as $key => $value) {
    			$dateexp = (string) $value->expirydate;
    			$dateExpObj = date_create($dateexp);
    			if (!$dateExpObj) {
    				continue;	// unreadable expiry date: never notified
    			}
    			$docNumber = dol_escape_htmltag((string) $value->number);
    			$docMsg = '';

    			$dif = date_diff(date_create($date), $dateExpObj);
    			$jour = $dif->format("%a");

    			$datenot = $value->date_notification;
    			$dateNotObj = empty($datenot) ? false : date_create((string) $datenot);
    			$diff_notification = $dateNotObj ? date_diff(date_create($date), $dateNotObj)->format("%a") : 0;

    			if ($dateexp < $date) {
    				if (isset($parameters[$jour])) {
    					if ($diff_notification != 0 || empty($datenot)) {
    						$docMsg .= 'Le document '.$docNumber.' est expiré ça fait '.$jour.' jours ('.$dateexp.')<br>Veuillez le renouveler.';
    					}
    				}
    			} elseif ($dateexp > $date) {
    				if ($diff_notification != 0 || empty($datenot)) {
    					if (isset($parameters[$jour])) {
    						$docMsg .= 'Le document : '.$docNumber.' va bientôt expirer le '.$dateexp.' ('.$jour.' jours).<br>Veuillez le renouveler avant la date d\'expiration.';
    					}
    				}
    			} elseif ($jour == 0) {
    				$docMsg .= 'Le document : '.$docNumber.' est expiré aujourd\'hui<br>Veuillez le renouveler.';
    			}

    			// A document is listed only when it has a message (no empty entry)
    			if ($docMsg !== '') {
    				$message[$user_]['documents'][$key]['message'] = $docMsg;
    			}
    		}
    	}

    	if ($message) {
    		foreach ($message as $id_user => $documents) {
    			if (isset($documents['documents'])) {
    				// The name and the document numbers are personal / user-entered data: escaped in the HTML body
    				$msguser = 'Bonjour '.dol_escape_htmltag($documents['name']).'<br><br>';
    				foreach ($documents['documents'] as $id_doc => $msg) {
    					$msguser .= $msg['message'].'<br>';
    				}
    				$result = $this->send_mail($documents['mail'], $documents['name'], $msguser);
    				if ($result) {
    					// One UPDATE for all the documents of this user (no query in a loop)
    					$notifiedIds = array_map('intval', array_keys($documents['documents']));
    					$sqlUpd = 'UPDATE '.MAIN_DB_PREFIX.$this->table_element.' SET date_notification = \''.$this->db->escape($date).'\'';
    					$sqlUpd .= ' WHERE rowid IN ('.implode(',', $notifiedIds).') AND entity = '.(int) $conf->entity;
    					$this->db->query($sqlUpd);
    				}
    			}
    		}
    	}
    }
    public function docsemployespermissionto($source){
	    if(is_dir($source)) {
	    	@chmod($source, 0775);
	        $dir_handle=opendir($source);
	        while($file=readdir($dir_handle)){
	            if($file!="." && $file!=".."){
	                if(is_dir($source."/".$file)){
	                    @chmod($source."/".$file, 0775);
	                    $this->docsemployespermissionto($source."/".$file);
	                } else {
	                    @chmod($source."/".$file, 0664);
	                }
	            }
	        }
	        closedir($dir_handle);
	    } else {
	        @chmod($source, 0664);
	    }
	}

	// Config Email
	public function checkDocsMails()
	{
		global $conf, $langs;

		$langs->load('employeedocs@sghr');

		$nbrtotal = $this->fetchAll();

		$datenow = date('Y-m-d');
		$diffday = 0;

		$nbd = 7;
	    if(!empty($conf->global->DOCSEMPLOYES_EMAIL_DAYS_BEFORE)) 
	        $nbd = $conf->global->DOCSEMPLOYES_EMAIL_DAYS_BEFORE;

	    if(!empty($conf->global->DOCSEMPLOYES_SEND_EMAIL)){

		    $societename = '';
		    if(!empty($conf->global->MAIN_INFO_SOCIETE_NOM))
		    	$societename = $conf->global->MAIN_INFO_SOCIETE_NOM;

		    if(isModEnabled('sghr')){

		    	$body = '';
		    	$frlng = 0;
		    	$lgs = explode("_", $conf->global->MAIN_LANG_DEFAULT);
		    	if (isset($lgs[0]) && $lgs[0] == 'fr'){
		    		$frlng = 1;
		    	}

		    	

				// $title = html_entity_decode($langs->trans("Expiration_of_documents"));
				$title = html_entity_decode("Expiration of documents");
		    	if($frlng) $title = html_entity_decode("Expiration des documents");

			    // Sender fallback (company email not defined): email of the employee of each document,
			    // loaded in one query for all rows, limited to the users visible from the current entity
			    $this->user_emails = array();
			    if (empty($conf->global->MAIN_INFO_SOCIETE_MAIL)) {
			    	$userids = array();
			    	foreach ($this->rows as $row) {
			    		if (!empty($row->sendmail) && !empty($row->expirydate) && (int) $row->fk_user > 0) $userids[(int) $row->fk_user] = (int) $row->fk_user;
			    	}
			    	if (count($userids)) {
			    		$sqlu = 'SELECT rowid, email FROM '.MAIN_DB_PREFIX.'user WHERE rowid IN ('.implode(',', $userids).')';
			    		$sqlu .= ' AND entity IN ('.getEntity('user').')';
			    		$resqlu = $this->db->query($sqlu);
			    		if ($resqlu) {
			    			while ($obju = $this->db->fetch_object($resqlu)) {
			    				$this->user_emails[(int) $obju->rowid] = $obju->email;
			    			}
			    			$this->db->free($resqlu);
			    		}
			    	}
			    }

			    if (count($this->rows) > 0) {
					for ($i=0; $i < count($this->rows) ; $i++) {
						$item = $this->rows[$i];

						if(!empty($item->expirydate)){

							$dateexpired = '';
							$date2= explode('-', $item->expirydate);
					        $dateexpired=$date2[2].'/'.$date2[1].'/'.$date2[0];

							// $vehicules = new vehiculeparc($this->db);
							// $vehicules->fetch($item->vehicule);
							
							if(!empty($item->sendmail)){

								$diffday = $this->calculateDatesBetween($item->expirydate, $datenow);
								$diffday = $diffday * 1;

								// echo "diffday : ".$diffday."<br>";
								// die;
								if(($diffday < 0 && $diffday == (-1*$nbd)) || (!empty($conf->global->DOCSEMPLOYES_SEND_EMAIL_EVRYDAY_BEFORE) && $diffday < 0 && $diffday > (-1*$nbd)) ){
									$body = "Hello,<br><br>";
									$body .= "We inform you that there are only <b>__RESTEDAYS__</b> __NBRDAYS__ left before the expiration date (__EXPIRATEDAY__) of document number <b>__REFOFDOCS__</b>.<br><br>";
									$body .= "Best regards,<br>";
									
							    	if($frlng){
										$body = "Bonjour,<br><br>";
										$body .= "Nous vous informons qu'il ne reste que <b>__RESTEDAYS__</b> __NBRDAYS__ avant la date d'expiration (__EXPIRATEDAY__) du document numéro <b>__REFOFDOCS__</b>.<br><br>";
										$body .= "Bien Cordialement,<br>";
							    	}

									// echo $body."<br>";
							    	if(!empty($societename)) $body .= $societename."<br>";

									

									$item->substitutionarray['__RESTEDAYS__'] = ($diffday*-1);

									if(($diffday*-1) > 1) $dayors = "days"; else  $dayors = "day";
									if($frlng){
										if(($diffday*-1) > 1) $dayors = "jours"; else  $dayors = "jour";
									}

									$item->substitutionarray['__NBRDAYS__'] = $dayors;
									$item->substitutionarray['__EXPIRATEDAY__'] = $dateexpired;
									$item->substitutionarray['__REFOFDOCS__'] = '<a href="'.dol_buildpath('/sghr/employeedocs/card.php?id='.((int) $item->rowid),2).'" target="_blank">#'.dol_escape_htmltag($item->number).'</a> ';
									// $item->substitutionarray['__VEHICULEINFO__'] = '<a href="'.dol_buildpath('/sghr/employeedocs/card.php?id='.$item->vehicule,2).'" >'.$vehicules->get_nom($item->vehicule,1).'</a> ';

									$mail = $this->sendMailToAdmin($item,$title,$body);

								}
								elseif($diffday > 0 && !empty($conf->global->DOCSEMPLOYES_SEND_EMAIL_EVRYDAY_AFTER)){
									$body = "Hello,<br><br>";
									$body .= "We inform you that the expiration date (__EXPIRATEDAY__) of document number <b>__REFOFDOCS__</b>  has expired <b>__RESTEDAYS__</b> __NBRDAYS__ ago.<br><br>";
									$body .= "Best regards,<br>";

							    	if ($frlng){
										$body = "Bonjour,<br><br>";
										$body .= "Nous vous informons que la date d'expiration (__EXPIRATEDAY__) du document numéro <b>__REFOFDOCS__</b> est expiré depuis <b>__RESTEDAYS__</b> __NBRDAYS__.<br><br>";
										$body .= "Bien Cordialement,<br>";
							    	}
							    	// echo $body."<br>";
							    	if(!empty($societename)) $body .= $societename."<br>";

									

									$item->substitutionarray['__RESTEDAYS__'] = ($diffday*1);

									if(($diffday*1) > 1) $dayors = "days"; else  $dayors = "day";
									if($frlng){
										if(($diffday*1) > 1) $dayors = "jours"; else  $dayors = "jour";
									}

									$item->substitutionarray['__NBRDAYS__'] = $dayors;
									$item->substitutionarray['__EXPIRATEDAY__'] = $dateexpired;
									$item->substitutionarray['__REFOFDOCS__'] = '<a href="'.dol_buildpath('/sghr/employeedocs/card.php?id='.((int) $item->rowid),2).'" target="_blank">#'.dol_escape_htmltag($item->number).'</a> ';
									// $item->substitutionarray['__VEHICULEINFO__'] = '<a href="'.dol_buildpath('/sghr/employeedocs/card.php?id='.$item->vehicule,2).'" >'.$vehicules->get_nom($item->vehicule,1).'</a> ';


									$mail = $this->sendMailToAdmin($item,$title,$body);

			
								}
								elseif($diffday == 0){
									$body = "Hello,<br><br>";
									$body .= "We inform you that the expiration day (__EXPIRATEDAY__) of document number <b>__REFOFDOCS__</b> has been reached.<br><br>";
									$body .= "Best regards,<br>";

							    	if ($frlng){
										$body = "Bonjour,<br><br>";
										$body .= "Nous vous informons que le jour d'expiration (__EXPIRATEDAY__) du document numéro <b>__REFOFDOCS__</b> est atteint.<br><br>";
										$body .= "Bien Cordialement,<br>";
							    	}
							    	// echo $body."<br>";
							    	if(!empty($societename)) $body .= $societename."<br>";

							    	// echo $body;die;
									

									$item->substitutionarray['__EXPIRATEDAY__'] = $dateexpired;
									$item->substitutionarray['__REFOFDOCS__'] = '<a href="'.dol_buildpath('/sghr/employeedocs/card.php?id='.((int) $item->rowid),2).'" target="_blank">#'.dol_escape_htmltag($item->number).'</a> ';
									// $item->substitutionarray['__VEHICULEINFO__'] = '<a href="'.dol_buildpath('/sghr/employeedocs/card.php?id='.$item->vehicule,2).'" >'.$vehicules->get_nom($item->vehicule,1).'</a> ';


									$mail = $this->sendMailToAdmin($item,$title,$body);

								}
							}
							
						}

					}
				}
		    }
	    }
		
		
		return 0;
    }

    public function sendMailToAdmin($object, $title="", $body=""){

    	global $langs, $conf;

    	$langs->load('employeedocs@sghr');

    	$object->sujet = $title;
    	$object->body = $body;

    	$socemail = "";


		if($conf->global->DOCSEMPLOYES_SENDTOMAIL)
			$socemail = $conf->global->DOCSEMPLOYES_SENDTOMAIL;

		// if($conf->global->MAIN_INFO_SOCIETE_MAIL)

		$sendfrom = $conf->global->MAIN_INFO_SOCIETE_MAIL;


		if(!empty($socemail)){

	    	$mailsendt = $socemail;
	    	// if($object->destination){
	    	// 	$mailsendt = $object->destination;
	    	// }
	    	if(!$sendfrom){
	    		// email of the employee of the document, preloaded by checkDocsMails() (never a user of another entity)
	    		$fk_user = (int) $object->fk_user;
	    		$sendfrom = isset($this->user_emails[$fk_user]) ? $this->user_emails[$fk_user] : '';
	    	}

	    	$object->email_from = $sendfrom;
	    	$object->sendto = $mailsendt;


	    	// Le message est-il en html
			$msgishtml = -1; // Inconnu par defaut
			if (preg_match('/[\s\t]*<html>/i', $object->body)) $msgishtml = 1;

			// other are set at begin of page
			$object->substitutionarray['__EMAIL__'] = $object->sendto;
			$object->substitutionarray['__MAILTOEMAIL__'] = '<a href="mailto:'.$object->sendto.'">'.$object->sendto.'</a>';

			// Pratique les substitutions sur le sujet et message
	        complete_substitutions_array($object->substitutionarray, $langs);
			$tmpsujet = make_substitutions($object->sujet, $object->substitutionarray);
			$tmpbody = make_substitutions($object->body, $object->substitutionarray);

			$arr_file = array();
			$arr_mime = array();
			$arr_name = array();
			$arr_css  = array();

	        // Ajout CSS
	        // if (!empty($object->bgcolor)) $arr_css['bgcolor'] = (preg_match('/^#/', $object->bgcolor) ? '' : '#').$object->bgcolor;
	        // if (!empty($object->bgimage)) $arr_css['bgimage'] = $object->bgimage;

	        $trackid = 'emailingtest';
	        $addr_bcc = '';
	        $addr_cc = '';
			$mailfile = new CMailFile($tmpsujet, $object->sendto, $object->email_from, $tmpbody, $arr_file, $arr_mime, $arr_name, $addr_cc, $addr_bcc, 0, $msgishtml, $object->email_errorsto, $arr_css, $trackid, '', 'emailing');

			$result = $mailfile->sendfile();

			if ($result)
			{
				// $date=date('Y-m-d');
	   //      	$data =  array('date_notification'=> $date);
	   //      	$isvalid = $this->update($object->rowid, $data);
				setEventMessages($langs->trans("MailSuccessfulySent", $mailfile->getValidAddress($object->email_from, 2), $mailfile->getValidAddress($object->sendto, 2)), null, 'mesgs');
				return 'MailSuccessfulySent';
			}
			else
			{
				setEventMessages($langs->trans("ResultKo").'<br>'.$mailfile->error.' '.$result, null, 'errors');
				return 'ResultKo';
			}
		}else{

			return 'AddEmailToYourSociete';

		}
    }
    
	public function calculateDatesBetween($start, $end)
	{
		$date1 = date_create($start);
		$date2 = date_create($end);
		$diff = date_diff($date1,$date2);
		
		$diffday = $diff->format("%R%a");
		return $diffday;
    }


	public function upgradeModuleDocsEmpl()
	{
		// SLY 2026-10: retired - see upgradeModuleEcv note.
		return true;
	}
	public function upgradeModuleDocsEmplLegacy()
    {
        global $conf, $langs;

        dol_include_once('/sghr/employeedocs/core/modules/modEmployeeDocs.class.php');
        $modcore = new moddocsemployes($this->db);
        
        $lastversion    = $modcore->version;
        $currentversion = dolibarr_get_const($this->db, 'DOCSEMPL_LAST_VERSION_OF_MODULE', $conf->entity);
        if (!$currentversion || ($currentversion && $lastversion != $currentversion)){
            $res = $this->InitDocsEmpl();
            if($res)
                dolibarr_set_const($this->db, 'DOCSEMPL_LAST_VERSION_OF_MODULE', $lastversion, 'chaine', 0, '', $conf->entity);
            return 1;
        }
        return 0;
    }



	public function InitDocsEmpl()
	{
		global $conf;

		if (!dolibarr_get_const($this->db,'DOCSEMPLOYES_CHECKDOCSFORMAIL',$conf->entity))
			dolibarr_set_const($this->db,'DOCSEMPLOYES_CHECKDOCSFORMAIL',0,'chaine',0,'',$conf->entity);
		if (!dolibarr_get_const($this->db,'DOCSEMPLOYES_NUMBEROFDAYSBEFORETOSENDMAIL',$conf->entity))
			dolibarr_set_const($this->db,'DOCSEMPLOYES_NUMBEROFDAYSBEFORETOSENDMAIL',0,'chaine',0,'',$conf->entity);

		dol_include_once('/sghr/employeedocs/core/modules/modEmployeeDocs.class.php');
        $modcore = new moddocsemployes($this->db);

		$modcore->cronjobs[0]['entity']  	    = $conf->entity;
        $modcore->cronjobs[0]['label']  	    = 'docsemployescheckMails';
        $modcore->cronjobs[0]['jobtype']  	    = 'method';
        $modcore->cronjobs[0]['class']  	    = 'employeedocs/class/EmployeeDocs.class.php';
        $modcore->cronjobs[0]['objectname']    = 'docsemployes';
        $modcore->cronjobs[0]['method'] 	    = 'checkDocsMails';
        $modcore->cronjobs[0]['frequency']     = 1;
        $modcore->cronjobs[0]['unitfrequency'] = 86400;
        $modcore->cronjobs[0]['priority'] 	    = 10;
        $modcore->cronjobs[0]['datestart']     = date('Y-m-d H:i:s');
        $modcore->cronjobs[0]['status'] 		= 1;
        $modcore->cronjobs[0]['test'] 			= '$conf->global->DOCSEMPLOYES_SEND_EMAIL';
        $modcore->cronjobs[0]['note'] 			= 'docsemployescheckDocsMails';


        $modcore->insert_cronjobs();

        $sql2 = "UPDATE " . MAIN_DB_PREFIX. "cronjob SET status = 1 WHERE module_name = 'docsemployes' AND classesname = 'employeedocs/class/EmployeeDocs.class.php' AND objectname = 'docsemployes' AND methodename = 'checkDocsMails'";
        $resql = $this->db->query($sql2);

		
		$sql = "CREATE TABLE IF NOT EXISTS `".MAIN_DB_PREFIX."docsemployes` (
		    `rowid` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
		    `number` varchar(50) DEFAULT NULL,
		    `issuedate` date DEFAULT NULL,
		    `expirydate` date DEFAULT NULL,
		    `date_notification` date DEFAULT NULL,
		    `file` varchar(100) DEFAULT NULL,
		    `fk_user` int(11) DEFAULT NULL,
		    `fk_type_document` int(11) DEFAULT NULL,
		    `sendmail` boolean DEFAULT NULL,
		    `description` text DEFAULT NULL,
		    `destinataire` text DEFAULT NULL, 
	  		`entity` int(11) NOT NULL DEFAULT ".$conf->entity."
		);";
		$resql = $this->db->query($sql);
		
		$resql = $this->db->query("ALTER TABLE `".MAIN_DB_PREFIX."docsemployes` ADD `entity` int(11) NOT NULL DEFAULT ".$conf->entity);
		
		
		$sql = "CREATE TABLE IF NOT EXISTS `".MAIN_DB_PREFIX."type_document` (
			`rowid` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
			`name` varchar(50) DEFAULT NULL,
	  		`entity` int(11) NOT NULL DEFAULT ".$conf->entity."
		);";
		$resql = $this->db->query($sql);

		$resql = $this->db->query("ALTER TABLE `".MAIN_DB_PREFIX."type_document` ADD `entity` int(11) NOT NULL DEFAULT ".$conf->entity);

		$sql = "ALTER table `".MAIN_DB_PREFIX."docsemployes` add sendmail boolean NULL DEFAULT 0";
		$resql = $this->db->query($sql);
		
		$sql = "ALTER table `".MAIN_DB_PREFIX."docsemployes` add destinataire text NULL DEFAULT NULL";
		$resql = $this->db->query($sql);
		
		return 1;
	}
    
} 
?>