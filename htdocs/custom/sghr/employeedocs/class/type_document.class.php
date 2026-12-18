<?php 
require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php'; 

// dol_include_once('/type_document/class/type_document.class.php');
 
class type_document extends Commonobject{ 

	public $errors = array();
	public $rowid;
	public $name;

	public $element='type_document';
	public $table_element='type_document';
	
	public function __construct($db){ 
		$this->db = $db;
		return 1;
    }

	// columns of llx_type_document a create()/update() may write: 'int' => integer, 'text' => escaped string
	private static function getWritableColumns()
	{
		return array('name' => 'text', 'entity' => 'int');
	}

	// SQL literal of a raw value for a writable column (never pre-escaped by the caller), NULL for an unknown column
	private function getSqlLiteral($column, $value)
	{
		$columns = self::getWritableColumns();
		if (!isset($columns[$column])) {
			return 'NULL';
		}
		if ($columns[$column] == 'int') {
			return (string) (int) $value;
		}
		return "'".$this->db->escape((string) $value)."'";
	}

	public function create($echo_sql = 0, $insert = array())
	{
		$sql  = "INSERT INTO " . MAIN_DB_PREFIX .$this->table_element." ( ";

		$sql_column = '';
		$sql_value = '';
		$columns = self::getWritableColumns();
		foreach ($insert as $column => $value) {
			if (!is_string($column) || !isset($columns[$column])) continue;
			$sql_column .= " , `".$column."`";
			$sql_value .= " , ".$this->getSqlLiteral($column, $value);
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

        $sql = 'UPDATE ' . MAIN_DB_PREFIX .$this->table_element. ' SET ';

        $sets = array();
        if (count($data) && is_array($data))
            foreach ($data as $key => $val) {
				// only the writable columns, each value escaped; the row stays in its entity
				if (!is_string($key) || $key == 'entity' || !isset(self::getWritableColumns()[$key])) continue;
                $sets[] = '`'. $key. '` = '.$this->getSqlLiteral($key, $val);
            }
		if (empty($sets)) return false;
		$sql .= implode(', ', $sets);
        $sql .= ' WHERE rowid = ' . $id.' AND entity = '.(int) $conf->entity;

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

		// die($sql);
		$this->rows = array();
		$resql = $this->db->query($sql);

		if ($resql) {
			$num = $this->db->num_rows($resql);

			while ($obj = $this->db->fetch_object($resql)) {
				$line = new stdClass;
                $line->id    = $obj->rowid;
				$line->rowid 	= $obj->rowid;
				$line->name 	=  $obj->name;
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
				$this->name 	=  $obj->name;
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

	public function select_with_filter($selected=0,$name='select_',$showempty=1,$val="rowid",$opt="label",$id='',$attr=''){

	    global $conf;

	    $moreforfilter = '';
	    $nodatarole = '';
	    $id = (!empty($id)) ? $id : $name;

	    // only these columns may be read and displayed
	    $allowedcolumns = array('rowid', 'name', 'entity');
	    if (!in_array($val, $allowedcolumns, true)) $val = 'rowid';
	    if (!in_array($opt, $allowedcolumns, true)) $opt = 'name';

	    // ids are letters only, $attr keeps its boolean attributes only (the name is also used in the css selector below)
	    $id = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $id);
	    $name = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $name);
	    $attrhtml = '';
	    foreach (array('disabled', 'readonly', 'required', 'multiple') as $flag) {
	    	if (preg_match('/\b'.$flag.'\b/i', (string) $attr)) $attrhtml .= ' '.$flag;
	    }

	    $moreforfilter.='<select width="100%"'.$attrhtml.' class="flat" id="select_'.dol_escape_htmltag($id).'" name="'.dol_escape_htmltag($name).'">';
	    if ($showempty) $moreforfilter.='<option value="0">&nbsp;</option>';

    	$sql = "SELECT ".$val.",".$opt." FROM ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= ' WHERE entity='.(int) $conf->entity;
		//echo $sql."<br>";
    	$resql = $this->db->query($sql);

		if ($resql) {
			$num = $this->db->num_rows($resql);

			while ($obj = $this->db->fetch_object($resql)) {
				$optionvalue = ($val == 'rowid' || $val == 'entity') ? (string) (int) $obj->$val : (string) $obj->$val;
				$moreforfilter.='<option value="'.dol_escape_htmltag($optionvalue).'"';
	            if ($optionvalue === (string) $selected) $moreforfilter.=' selected';
	            $moreforfilter.='>'.dol_escape_htmltag((string) $obj->$opt).'</option>';
			}
			$this->db->free($resql);
		}

	    $moreforfilter.='</select>';
	    $moreforfilter.='<style>#s2id_select_'.dol_escape_htmltag($name).'{ width: 100% !important;}</style>';
	    return $moreforfilter;
	}

    function getNomUrl($withpicto=0, $option='', $get_params='', $notooltip=0, $save_lastsearch_value=-1)
    {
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

        if ($this->name) {
            $linkstart = '<a href="'.$url.'"';
            $linkstart.=$linkclose.'>';
            $linkend='</a>';

            $result .= $linkstart;
            if ($withpicto) 
                $result.= '<img height="16" src="'.DOL_URL_ROOT.'/type_document/img/object_type_document.png" >&nbsp;';
            if ($withpicto != 2) $result.= dol_escape_htmltag($this->name);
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
            if ($obj = $this->db->fetch_object($resql))
            {
                $tot = (int) $obj->tot;
            }
            $this->db->free($resql);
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

    public function getYears($debut="debut")
    {
        // llx_type_document has no date column (rowid, name, entity): there is no year to list,
        // and no caller value is put into SQL any more
        return array();
    }


    public function getmonth($year)
    {
        // llx_type_document has no date column (rowid, name, entity): there is no month to list
        return array();
    }
} 


?>