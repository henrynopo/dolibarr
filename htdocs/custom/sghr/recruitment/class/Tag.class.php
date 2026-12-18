<?php 
require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php'; 
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT .'/product/stock/class/mouvementstock.class.php';
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');
 
class Tag extends Commonobject{ 

	public $errors = array();
	public $rowid;
	public $label;
	public $color;
	

	public $element='Tag';
	public $table_element='Tag';
	
	public function __construct($db){ 
		$this->db = $db;
		return 1;
    }

	public function create($echo_sql = 0, $insert = null)
	{
		$sql_column = '';
		$sql_value = '';

		$sql  = "INSERT INTO " . MAIN_DB_PREFIX .get_class($this)." ( ";

		if (!is_array($insert)) $insert = array();
		foreach ($insert as $column => $value) {
			if (!preg_match('/^[A-Za-z0-9_]+$/', $column)) continue;
			if($value !== '' && $value !== null){
				$sql_column .= " , `".$column."`";
				$sql_value .= " , ".recrutement_sql_value($value);
			}
		}

		if ($sql_column === '') return 0;
		$sql .= substr($sql_column, 2)." ) VALUES ( ".substr($sql_value, 2)." )";
    	// print_r($sql);die();
		$resql = $this->db->query($sql);

		if (!$resql) {
			$this->db->rollback();
			$this->errors[] = 'Error '.get_class($this).' '. $this->db->lasterror();
			dol_syslog(__METHOD__.' '.join(',', $this->errors), LOG_ERR);
			
			return 0;
		} 
		// return $this->db->db->insert_id;
		return $this->db->last_insert_id(MAIN_DB_PREFIX.get_class($this));
	}

	public function update($id, array $data, $echo_sql = 0)
	{
		dol_syslog(__METHOD__, LOG_DEBUG);
		global $conf;

		$id = (int) $id;
		if (!$id || $id <= 0)
			return false;

        $sql = 'UPDATE ' . MAIN_DB_PREFIX .get_class($this). ' SET ';
        $set = '';

        if (count($data) && is_array($data))
            foreach ($data as $key => $val) {
                if (!preg_match('/^[A-Za-z0-9_]+$/', $key)) continue;
                $set .= '`'. $key. '` = '. recrutement_sql_value($val) .',';
            }

        if ($set === '') return false;
        $sql .= substr($set, 0, -1);
        $sql .= ' WHERE rowid = ' . $id;
        $sql .= ' AND entity = '.(int) $conf->entity;
        // die($sql);

        $resql = $this->db->query($sql);

		if (!$resql) {
			$this->db->rollback();
			$this->errors[] = 'Error '.get_class($this).' : '. $this->db->lasterror();
			dol_syslog(__METHOD__.' '.join(',', $this->errors), LOG_ERR);

			return -1;
		} 
		return 1;
	}

	public function delete($echo_sql=0)
	{
		dol_syslog(__METHOD__, LOG_DEBUG);
		global $conf;

		$sql 	= 'DELETE FROM ' . MAIN_DB_PREFIX .get_class($this).' WHERE rowid = ' . (int) $this->rowid.' AND entity = '.(int) $conf->entity;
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
		$sql .= MAIN_DB_PREFIX .get_class($this);
		$sql .= ' WHERE entity = '.(int) $conf->entity;


		if (!empty($filter)) {
			$sql .= " ".$filter;
		}
		
		if (!empty($sortfield)) {
			$sql .= $this->db->order($sortfield, $sortorder);
		}

		if (!empty($limit)) {
			if($offset==1)
				$sql .= " limit ".(int) $limit;
			else
				$sql .= " limit ".(int) $offset.",".(int) $limit;				
		}

		$this->rows = array();
		$resql = $this->db->query($sql);

		if ($resql) {
			$num = $this->db->num_rows($resql);

			while ($obj = $this->db->fetch_object($resql)) {
				$line = new stdClass;
                $line->id    		 =  $obj->rowid;
				$line->rowid 		 =  $obj->rowid;
				$line->label 		 =  $obj->label;
				$line->color 		 =  $obj->color;
				$line->entity 		 =  $obj->entity;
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


	public function fetch($id)
	{
		global $conf;
		dol_syslog(__METHOD__, LOG_DEBUG);

		$id = (int) $id;
		$sql = 'SELECT * FROM ' . MAIN_DB_PREFIX .get_class($this). ' WHERE rowid = ' . (int) $id;
		$sql .= ' AND entity = '.(int) $conf->entity;

		$resql = $this->db->query($sql);
		if ($resql) {
			$numrows = $this->db->num_rows($resql);
			
			if ($numrows) {
				$obj 		   = $this->db->fetch_object($resql);
                $this->id      = $obj->rowid;
                $this->rowid   = $obj->rowid;
                $this->label   = $obj->label;
                $this->color   = $obj->color;
                $this->entity   = $obj->entity;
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

	    $attr = preg_replace('/[<>]/', '', $attr);
	    $val = preg_replace('/[^a-zA-Z0-9_]/', '', $val);
	    $opt = preg_replace('/[^a-zA-Z0-9_, ]/', '', $opt);
	    $name = preg_replace('/[^a-zA-Z0-9_]/', '', $name);
	    $moreforfilter.='<select width="100%" '.$attr.' class="flat" id="select_'.dol_escape_htmltag($id).'" name="'.dol_escape_htmltag($name).'">';
	    if ($showempty) $moreforfilter.='<option value="0">&nbsp;</option>';

    	$sql = "SELECT ".$val.",".$opt." FROM ".MAIN_DB_PREFIX.get_class($this);
		$sql .= ' WHERE entity = '.(int) $conf->entity;

		//echo $sql."<br>";
    	$resql = $this->db->query($sql);

		if ($resql) {
			$num = $this->db->num_rows($resql);

			while ($obj = $this->db->fetch_object($resql)) {
				$moreforfilter.='<option value="'.(int) $obj->$val.'"';
	            if ($obj->$val == $selected) $moreforfilter.=' selected';
	            $moreforfilter.='>'.dol_escape_htmltag($obj->$opt).'</option>';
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
        if(!empty($this->ref)){
        	$ref=dol_escape_htmltag($this->ref);
        }else
        	$ref=(int) $this->rowid;
        if ($ref) {
            $linkstart = '<a href="'.$url.'"';
            $linkstart.=$linkclose.'>';
            $linkend='</a>';

            $result .= $linkstart;
            if ($withpicto) 
                $result.= '<img height="16" src="'.DOL_URL_ROOT.'/JobPosition/img/object_postes.png" >&nbsp;';
            if ($withpicto != 2) $result.= $ref;
        }

        $result .= $linkend;

        return $result;
    }

    public function getEtiquetteByRowid(){
        global $conf;
        $tot = 0;
        $sql = "SELECT * FROM ".MAIN_DB_PREFIX.get_class($this);
        $sql .= " WHERE entity = ".(int) $conf->entity;
        $resql = $this->db->query($sql);
        $results = array();
        if($resql){
            while ($obj = $this->db->fetch_object($resql)) 
            {
                $results[$obj->rowid]['label'] = $obj->label;
                $results[$obj->rowid]['color'] = $obj->color;
            }
        }
        return $results;
    }

   
	
} 


?>