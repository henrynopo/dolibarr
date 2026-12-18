<?php 
require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php'; 
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT .'/product/stock/class/mouvementstock.class.php';
dol_include_once('/sghr/recruitment/lib/recrutement.lib.php');
 
class cv_recrutement extends Commonobject{ 

	public $errors = array();
	public $rowid;
	public $nom;
	public $type;
	public $fichier;
	public $date;
	public $poste;
	public $candidature;
	

	public $element='cv_recrutement';
	public $table_element='cv_recrutement';
	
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
		$sql .= substr($sql_column, 2)." ) VALUES ( ".substr($sql_value, 2)." ) ";
    	// print_r($sql);die();
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->db->rollback();
			$this->errors[] = 'Error '.get_class($this).' '. $this->db->lasterror();
			dol_syslog(__METHOD__.' '.join(',', $this->errors), LOG_ERR);

			return 0;
		} 
		// return $this->db->db->insert_id;
		return $this->db->last_insert_id(MAIN_DB_PREFIX.'cv_recrutement');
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
                $line->rowid    		 =  $obj->rowid;
				$line->nom 		 =  $obj->nom;
				$line->type 		 =  $obj->type;
				$line->date 		 =  $obj->date;
				$line->fichier 		 =  $obj->fichier;
				$line->poste 		 =  $obj->poste;
				$line->candidature 	 =  $obj->candidature;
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
				$obj 			  	  = $this->db->fetch_object($resql);
                $this->id         	  = $obj->rowid;
                $this->rowid      	  = $obj->rowid;
                $this->nom        	  = $obj->nom;
                $this->type        	  = $obj->type;
                $this->date        	  = $obj->date;
                $this->fichier        	  = $obj->fichier;
                $this->poste       	  = $obj->poste;
                $this->candidature    = $obj->candidature;
                $this->entity    = $obj->entity;
			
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

    public function getcountrows(){
		global $conf;

        $tot = 0;
        $sql = "SELECT COUNT(rowid) as tot FROM ".MAIN_DB_PREFIX.get_class($this);
        $sql .= ' WHERE entity = '.(int) $conf->entity;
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

    public function getYears($debut="debut")
    {
    	global $conf;
        $debut = preg_replace('/[^a-z0-9_]/', '', $debut);
        if (!preg_match('/^[a-z0-9_]+$/', $debut)) $debut = 'date';
        $sql = 'SELECT YEAR('.$debut.') as years FROM ' . MAIN_DB_PREFIX.get_class($this);
        $sql .= ' WHERE entity = '.(int) $conf->entity;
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

    public function getmonth($year)
    {
    	global $conf;
        $year = (int) $year;
        $sql = 'SELECT MONTH(date) as years FROM ' . MAIN_DB_PREFIX.get_class($this).' WHERE YEAR(date) = '.$year;
        $sql .= ' AND entity = '.(int) $conf->entity;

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


	public function select_user($selected=0,$name='select_',$showempty=1,$val="rowid",$opt="label",$id=''){
	    global $conf;
	    $moreforfilter = '';
	    $nodatarole = '';
	    $id = (!empty($id)) ? $id : $name;
	    
	    $objet = "label";
	    $id = preg_replace('/[^a-zA-Z0-9_]/', '', $id);
	    $name = preg_replace('/[^a-zA-Z0-9_]/', '', $name);
	    $val = ($val === 'rowid') ? 'rowid' : preg_replace('/[^a-zA-Z0-9_]/', '', $val);
	    $moreforfilter.='<select class="flat" id="'.dol_escape_htmltag($id).'" name="'.dol_escape_htmltag($name).'" '.$nodatarole.'>';
	    if ($showempty) $moreforfilter.='<option value="0">&nbsp;</option>';

    	$sql= "SELECT * FROM ".MAIN_DB_PREFIX."user";
        $sql .= ' WHERE entity IN ('.getEntity('user').')';


    	$resql = $this->db->query($sql);
		if ($resql) {
			$num = $this->db->num_rows($resql);
			
			while ($obj = $this->db->fetch_object($resql)) {
				$moreforfilter.='<option value="'.(int) $obj->$val.'"';
	            if ($obj->$val == $selected) $moreforfilter.=' selected';
	            $moreforfilter.='>'.dol_escape_htmltag($obj->lastname.' '.$obj->firstname).'</option>';
			}
			$this->db->free($resql);
		}

	    $moreforfilter.='</select>';
	    $moreforfilter.='<style>#s2id_select_'.dol_escape_htmltag($name).'{ width: 100% !important;}</style>';
	    return $moreforfilter;
	}


	public function select_product($selected=0,$name='product')
	{
		global $conf;
	    $id = (!empty($id)) ? $id : $name;

	    $select = '';
		// $select.='<select class="flat" id="'.$id.'" name="'.$name.'" >';
	    $select.='<option value="0">&nbsp;</option>';
		global $conf;
    	$sql = "SELECT rowid ,ref,entity,label FROM ".MAIN_DB_PREFIX."product WHERE fk_product_type = 0";
    	$sql .= ' AND entity IN ('.getEntity('product').')';
		//echo $sql."<br>";
    	$resql = $this->db->query($sql);
    	$select.='<option value="0"></option>'; 
		if ($resql) {
			$num = $this->db->num_rows($resql);
			while ($obj = $this->db->fetch_object($resql)) {
				$select.='<option value="'.(int) $obj->rowid.'"';
	            if ($obj->rowid == $selected) $select.='selected';
	            $select.='>'.dol_escape_htmltag($obj->label).'</option>';
			}
			$this->db->free($resql);
		}

		// $select.='</select>';
		// $select.='<script>$(function(){$("#'.$id.'").select2()})</script>';
	    return $select;
	}


	public function modifier_stock($prod,$qte,$id_entrepot,$movement)
	{
		global $user;
		$msg='';
        $mouvementstock = new MouvementStock($this->db);
        $product = new Product($this->db);
        $product->fetch($prod);
        $q = $movement.trim($qte);
        $type=0;
        if($movement=="+"){
        	$type=1;
        }
        
        if($id_entrepot){
            $t=$mouvementstock->_create($user,$prod,$id_entrepot,$q,$type,0,'','');
        }
        else{
            $msg.='La quantité demandée de '.$product->label.' n\'est pas disponible <br>';
        }
        return $msg;
	}

	public function select_postes($selected=0,$name='JobPosition')
	{
		global $conf;
		$id = (!empty($id)) ? $id : $name;

		$JobPosition = $this->fetchAll();
		$nb=count($this->rows);
		$select = '<select class="flat" id="select_'.dol_escape_htmltag($id).'" name="'.dol_escape_htmltag($name).'" >';
	    	$select.='<option value="0">&nbsp;</option>';
			for ($i=0; $i < $nb; $i++) { 
				$item=$this->rows[$i];
				$select.='<option value="'.(int) $item->rowid.'"';
	            if ($item->rowid == $selected) $select.='selected';
	            $select.='>'.dol_escape_htmltag($item->ref).'</option>';
			}
    	
		$select.='</select>';
		$select.='<script>$(function(){$("#select_'.dol_escape_htmltag($id).'").select2()})</script>';
	    return $select;
	}
	public function select_disponibl($value='',$name='')
	{
		$name = preg_replace('/[^a-zA-Z0-9_]/', '', $name);
		$select = '<select name="'.dol_escape_htmltag($name).'" id="'.dol_escape_htmltag($name).'" >';
			$select.='<option value=""></option>';
			$select.='<option value="En attent">En attent</option>';
			$select.='<option value="Partiellement disponible">Partiellement disponible</option>';
			$select.='<option value="Disponible">Disponible</option>';
		$select .= '</select>';
		
		return $select;
	}
	
} 


?>