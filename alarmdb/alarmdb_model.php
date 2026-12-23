<?php
if (!defined('YS_ALARMDB_REQUEST')) { http_response_code(403); exit; }
/*
 * AlarmDB <https://github.com/automatikas/AlarmDB-EasyIO>
 * AlarmDB for EasyIO FS32 (firmware V3.0b64-s1) · API controller models
 *
 * @author     Andrius Jasiulionis <automatikas@gmail.com>
 * @copyright  Copyright (c) 2017, Andrius Jasiulionis
 * @license    MIT
 * @version    2.10.0
 */

//ini_set('display_errors',1); error_reporting(E_ALL);

$table_check = new UI_model();
$table_check->tableExists();

class AlarmDBConn {
	private static $instance = NULL;
	private $user_db = NULL;
	public function user_db() {
        if (!isset($this->user_db)) {
            $path = __DIR__ . '/alarm.db';
            if (!is_writable(__DIR__) || is_link($path) ||
                (file_exists($path) && (!is_file($path) || !is_readable($path) || !is_writable($path)))) {
                throw new RuntimeException('Check AlarmDB storage permissions');
            }
            if (!file_exists($path)) $this->createStorage();
            clearstatcache(true, $path);
            if (is_link($path) || !is_file($path) || (lstat($path)['nlink'] ?? 0) !== 1) {
                throw new RuntimeException('Invalid AlarmDB file');
            }
            $db = new PDO('sqlite:' . $path);
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $db->exec('PRAGMA busy_timeout=3000');
            $db->exec('PRAGMA trusted_schema=OFF');
            $this->user_db = $db;
        }
        return $this->user_db;
    }

    // Only the request that creates the file can set its initial ownership.
    private function createStorage() {
        $path = __DIR__ . '/alarm.db';
        $dir = stat(__DIR__);
        if (!$dir) throw new RuntimeException('Cannot read AlarmDB directory metadata');
        $mask = umask(0007);
        try {
            $handle = @fopen($path, 'x+b');
        } finally {
            umask($mask);
        }
        if (!$handle) {
            clearstatcache(true, $path);
            if (is_file($path) && !is_link($path)) return; // Concurrent first request.
            throw new RuntimeException('Cannot create AlarmDB file');
        }
        try {
            $file = fstat($handle);
            clearstatcache(true, $path);
            $entry = lstat($path);
            if (!$file || !$entry || $entry['nlink'] !== 1 || $entry['dev'] !== $file['dev'] ||
                $entry['ino'] !== $file['ino'] || is_link($path)) {
                throw new RuntimeException('AlarmDB file changed during creation');
            }
            if (($file['gid'] !== $dir['gid'] && (!function_exists('lchgrp') || !@lchgrp($path, $dir['gid']))) ||
                (($file['mode'] & 07777) !== 0660 && !@chmod($path, 0660)) ||
                ($file['uid'] !== $dir['uid'] && (!function_exists('lchown') || !@lchown($path, $dir['uid'])))) {
                throw new RuntimeException('Cannot set AlarmDB file permissions');
            }
            $actual = fstat($handle);
            if (!$actual || $actual['uid'] !== $dir['uid'] || $actual['gid'] !== $dir['gid'] ||
                ($actual['mode'] & 07777) !== 0660) {
                throw new RuntimeException('AlarmDB file permissions did not match');
            }
        } finally {
            fclose($handle);
        }
    }

    public static function instance() {
		if (self::$instance === NULL) {
	      self::$instance = new self();
	    }
	    return self::$instance;
	}
}

class UI_model {
    // Older AlarmDB responses use false for an absent optional payload.
    private function decodeOptionalField($value) {
        if ($value === null || $value === '') {
            return false;
        }
        return unserialize($value, array('allowed_classes'=>false));
    }


	public $id=0;
	public $ids;
	public $date;
	public $dateFrom;
	public $dateTo;
	public $activeAlarmFilter;
	public $priority;
	public $value;
	public $text;
	public $tags;
	public $ackn;
	public $ackn_user;
	public $adate;

	public function setDate($date){
		$this->date=$date;
		return true;
	}

	public function setPriority($priority){
		$this->priority=$priority;
		return true;
	}

	public function setValue($value){
		$this->value=$value;
		return true;
	}

	public function setText($text){
		$this->text=$text;
		return true;
	}

	public function setTags($tags){
		$this->tags=$tags;
		return true;
	}

	public function setAckn($ackn){
		$this->ackn=$ackn;
		return true;
	}

	public function setAckn_user($ackn_user){
		$this->ackn_user=$ackn_user;
		return true;
	}

	public function setAdate($adate){
		$this->adate=$adate;
		return true;
	}

	public function setDateFrom($dateFrom){
		$this->dateFrom=$dateFrom;
		return true;
	}

	public function setDateTo($dateTo){
		$this->dateTo=$dateTo;
		return true;
	}

	public function setActiveAlarmFilter($activeAlarmFilter){
		$this->activeAlarmFilter=$activeAlarmFilter;
		return true;
	}

	public function setIds($ids){
		$this->ids=$ids;
		return true;
	}

	/**
	 * This loads a alarms based on its IDs
	 */
	public function getAlarm($id){
		if($id!==''){
			$db = AlarmDBConn::instance()->user_db();
			$getIdArray = array();
			$wrongIdArray = array();
			$getIdArray = explode(',', $id);
			$limit = 10000;
			foreach($getIdArray as $value){
				$stmt = $db->prepare('SELECT * FROM alarms WHERE id=:value LIMIT :limit');
				$stmt ->bindValue(':value', $value);
				$stmt ->bindValue(':limit', $limit);
				$stmt->execute();
				$stmt->setFetchMode(PDO::FETCH_ASSOC);
				$row = $stmt->fetch();
				if(isset($row['id']) && $row['id']!==''){
					$alarm=array();
					$alarm['id']=$row['id'];
					$alarm['date']=$row['date'];
					$alarm['priority']=$row['priority'];
					$alarm['value']=$row['value'];
					$alarm['text']=$row['text'];
					$alarm['tags']=$row['tags'];
					$alarm['ackn']=$row['ackn'];
					$alarm['ackn_user']=$row['ackn_user'];
					$alarm['adate']=$row['adate'];
					$alarm['attr']=$this->decodeOptionalField($row['attr']);
					$alarm['attachment']=$this->decodeOptionalField($row['attachment']);
					$notes = $this->loadAllNotes($row['id']);
					if(isset($notes['notes'])) {
						$alarm['notes']=$notes['notes'][$row['id']];
					}
					$allAlarms[]=$alarm;
				} else {
					array_push($wrongIdArray,$value);
				}
			}
			if (count($wrongIdArray) > 0) {
				$responseArray['warning'] = $wrongIdArray;
			}
			$responseArray['alarms'] = $allAlarms ?? array();
			return $responseArray;
		} else {
			return false;
		}
	}

	/**
	 * This loads all alarms from database
	 */
	public function loadAllAlarms(){
		$db = AlarmDBConn::instance()->user_db();
		$dateFrom = $this->dateFrom;
		$dateTo = $this->dateTo;
		$stmt = $db->prepare('SELECT * FROM alarms WHERE date BETWEEN :dateFrom AND :dateTo ORDER BY date DESC LIMIT :limit');
		$limit = 10000;
		$stmt->bindValue(':limit', $limit);
		$stmt->bindValue(':dateFrom', $dateFrom);
		$stmt->bindValue(':dateTo', $dateTo);
		$alarms=array();
		$stmt->execute();
		$stmt->setFetchMode(PDO::FETCH_ASSOC);
		while($row = $stmt->fetch()){
			$alarm=array();
			$alarm['id']=$row['id'];
			$alarm['date']=$row['date'];
			$alarm['priority']=$row['priority'];
			$alarm['value']=$row['value'];
			$alarm['text']=$row['text'];
			$alarm['tags']=$row['tags'];
			$alarm['ackn']=$row['ackn'];
			$alarm['ackn_user']=$row['ackn_user'];
			$alarm['adate']=$row['adate'];
			$alarm['attr']=$this->decodeOptionalField($row['attr']);
			$alarm['attachment']=$this->decodeOptionalField($row['attachment']);
			$notes = $this->loadAllNotes($row['id']);
			if(isset($notes['notes'])) {
				$alarm['notes']=$notes['notes'][$row['id']];
			}
			$alarms['alarms'][]=$alarm;
		}

		$activeAlarmFilter = $this->activeAlarmFilter;
		if($activeAlarmFilter) {
			$stmt = $db->prepare('SELECT * FROM alarms WHERE ackn IS NOT :value AND date BETWEEN :dateFrom AND :dateTo ORDER BY date DESC LIMIT :limit');
			$stmt->bindValue(':dateFrom', $dateFrom);
			$stmt->bindValue(':dateTo', $dateTo);
		} else {
			$stmt = $db->prepare('SELECT * FROM alarms WHERE ackn IS NOT :value ORDER BY date DESC LIMIT :limit');
		}
		$stmt->bindValue(':value', 'true');
		$stmt->bindValue(':limit', $limit);
		$stmt->execute();
		$stmt->setFetchMode(PDO::FETCH_ASSOC);
		$activeAlarms = array();
		while($row = $stmt->fetch()){
			$alarm=array();
			$alarm['id']=$row['id'];
			$alarm['date']=$row['date'];
			$alarm['priority']=$row['priority'];
			$alarm['value']=$row['value'];
			$alarm['text']=$row['text'];
			$alarm['tags']=$row['tags'];
			$alarm['ackn']=$row['ackn'];
			$alarm['ackn_user']=$row['ackn_user'];
			$alarm['adate']=$row['adate'];
			$alarm['attr']=$this->decodeOptionalField($row['attr']);
			$alarm['attachment']=$this->decodeOptionalField($row['attachment']);
			$notes = $this->loadAllNotes($row['id']);
			if(isset($notes['notes'])) {
				$alarm['notes']=$notes['notes'][$row['id']];
			}
			$activeAlarms[]=$alarm;
		}
		if(!empty($activeAlarms)) {
			$alarms['active_alarms'] = $activeAlarms;
		}
		if(empty($alarms['alarms']) && empty($alarms['active_alarms'])) {
			$alarms['info'] = 'No alarms found in this period';
		}
		$totals = $this->readTotal();
		if(!empty($totals)) {
			$alarms['totals'] = $totals;
		}
		return $alarms;
	}

	/**
	 * This loads only active (not acknowledged) alarms from database
	 */
	public function loadActiveAlarms(){
		$db = AlarmDBConn::instance()->user_db();
		$limit = 10000;
		$stmt = $db->prepare('SELECT * FROM alarms WHERE ackn IS NOT :value ORDER BY date DESC LIMIT :limit');
		$stmt ->bindValue(':value', 'true');
		$stmt ->bindValue(':limit', $limit);
		$stmt->execute();
		$stmt->setFetchMode(PDO::FETCH_ASSOC);
		$alarms=array();
		while($row = $stmt->fetch()){
			$alarm=array();
			$alarm['id']=$row['id'];
			$alarm['date']=$row['date'];
			$alarm['priority']=$row['priority'];
			$alarm['value']=$row['value'];
			$alarm['text']=$row['text'];
			$alarm['tags']=$row['tags'];
			$alarm['ackn']=$row['ackn'];
			$alarm['ackn_user']=$row['ackn_user'];
			$alarm['adate']=$row['adate'];
			$alarm['attr']=$this->decodeOptionalField($row['attr']);
			$alarm['attachment']=$this->decodeOptionalField($row['attachment']);
			$notes = $this->loadAllNotes($row['id']);
			if(isset($notes['notes'])) {
				$alarm['notes']=$notes['notes'][$row['id']];
			}
			$alarms['alarms'][]=$alarm;
		}
		return $alarms;
	}

	/**
	 * This saves the alarms in database
	 */
	public function saveAlarm(){
		if($this->date!='' && $this->priority!='' && $this->value!='' && $this->text!=''){
			$db = AlarmDBConn::instance()->user_db();
			$alarm=array();
			$date=$this->date;
			$priority=$this->priority;
			$value=$this->value;
			$text=$this->text;
			$tags=$this->tags;
			$stmt = $db->prepare('INSERT INTO alarms (priority, date, value, text, tags) VALUES (:priority, :date, :value, :text, :tags)');
			$stmt ->bindValue(':priority', $priority);
			$stmt ->bindValue(':date', $date);
			$stmt ->bindValue(':value', $value);
			$stmt ->bindValue(':text', $text);
			$stmt ->bindValue(':tags', $tags);
			$rowDb = $stmt->execute();
			if(!$rowDb){
				return false;
				//echo $db->lastErrorMsg();
			}
			return true;
		} else {
			return false;
		}
	}

		/**
	 * This acknowledges the alarms in database
	 */
	public function acknAlarm($id,$ackn_user,$now){
		if($id!='' && $ackn_user!='' && $now!=''){
			$db = AlarmDBConn::instance()->user_db();
			$acknIdArray = explode(',', $id);
			$updateArray = array();
			$wrongIdArray = array();
			$returnArray = array();
			$limit = 10000;
			foreach($acknIdArray as $value){
				$stmt = $db->prepare('UPDATE alarms SET ackn=:ackn, ackn_user=:ackn_user, adate=:now WHERE id=:value');
				$stmt ->bindValue(':ackn', 'true');
				$stmt ->bindValue(':ackn_user', $ackn_user);
				$stmt ->bindValue(':now', $now);
				$stmt ->bindValue(':value', $value);
				$stmt->execute();
				$stmt = $db->prepare('SELECT * FROM alarms WHERE id=:value LIMIT :limit');
				$stmt ->bindValue(':value', $value);
				$stmt ->bindValue(':limit', $limit);
				$rowDb = $stmt->execute();
				$stmt->setFetchMode(PDO::FETCH_ASSOC);
				$row = $stmt->fetch();
				if($row['id']!='' || $row['id']!=null){
					$alarm=array();
					$alarm['id']=$row['id'];
					$alarm['date']=$row['date'];
					$alarm['priority']=$row['priority'];
					$alarm['value']=$row['value'];
					$alarm['text']=$row['text'];
					$alarm['tags']=$row['tags'];
					$alarm['ackn']=$row['ackn'];
					$alarm['ackn_user']=$row['ackn_user'];
					$alarm['adate']=$row['adate'];
					$alarm['attr']=$this->decodeOptionalField($row['attr']);
					$alarm['attachment']=$this->decodeOptionalField($row['attachment']);
					$notes = $this->loadAllNotes($row['id']);
					if(isset($notes['notes'])) {
						$alarm['notes']=$notes['notes'][$row['id']];
					}
					$allAlarms[]=$alarm;
				} else {
					array_push($wrongIdArray,$value);
				}
			}
			if (count($wrongIdArray) > 0) {
				$responseArray['warning'] = $wrongIdArray;
			}
			if(isset($allAlarms)) {
				$responseArray['alarms'] = $allAlarms;
			}
			$totals = $this->readTotal();
			if(!empty($totals)) {
				$responseArray['totals'] = $totals;
			}
			return $responseArray;
		} else {
				return false;
		}
	}

	/**
	 * Deletes alarms with a specific IDs from database
	 */
	public function deleteAlarm($id){
		if($id!=''){
			$db = AlarmDBConn::instance()->user_db();
			$deleteIdArray = explode(',', $id);
			$wrongIdArray = array();
			foreach($deleteIdArray as $value){
				$stmt = $db->prepare('DELETE FROM alarms WHERE id=:value');
				$stmt ->bindValue(':value', $value);
				$stmt->execute();
				//need check if deleted
				$stmt = $db->prepare('DELETE FROM notes WHERE alarm_id=:value');
				$stmt ->bindValue(':value', $value);
				$stmt->execute();
			}
			if (count($wrongIdArray) > 0) {
				$responseArray['warning'] = $wrongIdArray;
			}
			$totals = $this->readTotal();
			if(!empty($totals)) {
				$responseArray['totals'] = $totals;
			}
			if(!empty($responseArray)) {
				return $responseArray;
			}
			return true;
		} else {
				return false;
		}
	}

	/**
	 * This loads all alarms from database into returned value
	 */
	public function loadUiAllAlarms(){
		$db = AlarmDBConn::instance()->user_db();
		$limit = 500;
		$stmt = $db->prepare('SELECT * FROM alarms ORDER BY date DESC LIMIT :limit');
		$stmt ->bindValue(':limit', $limit);
		$stmt->execute();
		$stmt->setFetchMode(PDO::FETCH_ASSOC);
		$responseArray=array();
		$activeAlarms=array();
		$allAlarms=array();
		while($row = $stmt->fetch()){
			$alarm=array();
			$alarm['id']=$row['id'];
			$alarm['date']=$row['date'];
			$alarm['priority']=$row['priority'];
			$alarm['value']=$row['value'];
			$alarm['text']=$row['text'];
			$alarm['tags']=$row['tags'];
			$alarm['ackn']=$row['ackn'];
			$alarm['ackn_user']=$row['ackn_user'];
			$alarm['adate']=$row['adate'];
			$alarm['attr']=$this->decodeOptionalField($row['attr']);
			$alarm['attachment']=$this->decodeOptionalField($row['attachment']);
			$notes = $this->loadAllNotes($row['id']);
			if(isset($notes['notes'])) {
				$alarm['notes']=$notes['notes'][$row['id']];
			}
			$allAlarms[]=$alarm;
		}
		$stmt = $db->prepare('SELECT * FROM alarms WHERE ackn IS NOT :value ORDER BY date DESC LIMIT :limit');
		$stmt ->bindValue(':value', 'true');
		$stmt ->bindValue(':limit', $limit);
		$stmt->execute();
		$stmt->setFetchMode(PDO::FETCH_ASSOC);
		$activeAlarms = array();
		while($row = $stmt->fetch()){
			$alarm=array();
			$alarm['id']=$row['id'];
			$alarm['date']=$row['date'];
			$alarm['priority']=$row['priority'];
			$alarm['value']=$row['value'];
			$alarm['text']=$row['text'];
			$alarm['tags']=$row['tags'];
			$alarm['ackn']=$row['ackn'];
			$alarm['ackn_user']=$row['ackn_user'];
			$alarm['adate']=$row['adate'];
			$alarm['attr']=$this->decodeOptionalField($row['attr']);
			$alarm['attachment']=$this->decodeOptionalField($row['attachment']);
			$notes = $this->loadAllNotes($row['id']);
			if(isset($notes['notes'])) {
				$alarm['notes']=$notes['notes'][$row['id']];
			}
			$activeAlarms[]=$alarm;
		}
		if(!empty($allAlarms)) {
			$responseArray['alarms'] = $allAlarms;
		} else {
			$responseArray['info'] = 'No alarms found';
		}
		if(!empty($activeAlarms)) {
			$responseArray['active_alarms'] = $activeAlarms;
		}
		$totals = $this->readTotal();
		if(!empty($totals)) {
			$responseArray['totals'] = $totals;
		}
		return $responseArray;
	}

	/**
	 * This loads a Notes based on alarm IDs
	 */
	public function loadAllNotes($id){
		if($id!==''){
			$db = AlarmDBConn::instance()->user_db();
			$limit = 1000;
			$getIdArray = explode(',', $id);
			$responseArray = array();
			foreach($getIdArray as $value){
				$stmt = $db->prepare('SELECT * FROM notes WHERE alarm_id=:value LIMIT :limit');
				$stmt ->bindValue(':value', $value);
				$stmt ->bindValue(':limit', $limit);
				$stmt->execute();
				$stmt->setFetchMode(PDO::FETCH_ASSOC);
				while($row = $stmt->fetch()){
					if($row['alarm_id']!=='' && !is_null($row['alarm_id'])){
						$note=array();
						$note['date']=$row['date'];
						$note['text']=$row['text'];
						$note['user']=$row['user'];
						$allNotes["$value"][]=$note;
					}
				}
			}
			if(!empty($allNotes)){
				$responseArray['notes'] = $allNotes;
			}
			return $responseArray;
		} else {
			return false;
		}
	}

	/**
	 * This saves the notes in database
	 */
	public function writeAllNotes($ids,$user,$text,$now){
		if($ids!='' && $user!='' && $text!='' && $now!=''){
			$db = AlarmDBConn::instance()->user_db();
			$limit = 1000;
			$getIdArray = explode(',', $ids);
			$responseArray = array();
			foreach($getIdArray as $value){
				$stmt = $db->prepare('INSERT INTO notes (alarm_id, user, date, text) VALUES (:value, :user, :now, :text)');
				$stmt ->bindValue(':value', $value);
				$stmt ->bindValue(':user', $user);
				$stmt ->bindValue(':now', $now);
				$stmt ->bindValue(':text', $text);
				$rowDb = $stmt->execute();
				if(!$rowDb){
					return false;
				}
			}

			foreach($getIdArray as $value){
				$stmt = $db->prepare('SELECT * FROM notes WHERE alarm_id=:value LIMIT :limit');
				$stmt ->bindValue(':value', $value);
				$stmt ->bindValue(':limit', $limit);
				$stmt->execute();
				$stmt->setFetchMode(PDO::FETCH_ASSOC);
				while($row = $stmt->fetch()){
					if($row['alarm_id']!=='' && !is_null($row['alarm_id'])){
						$note=array();
						$note['date']=$row['date'];
						$note['text']=$row['text'];
						$note['user']=$row['user'];
						$allNotes["$value"][]=$note;
					}
				}
			}
			if(!empty($allNotes)){
				$responseArray['notes'] = $allNotes;
			}
			$totals = $this->readTotal();
			if(!empty($totals)) {
				$responseArray['totals'] = $totals;
			}
			return $responseArray;
		} else {
			return false;
		}
	}

	/**
	 * This returns total count of records from DB
	 */
	public function readTotal(){
		$db = AlarmDBConn::instance()->user_db();
		$limit = 100000;
		$stmt = $db->prepare('SELECT ackn FROM alarms LIMIT :limit');
		$stmt ->bindValue(':limit', $limit);
		$stmt->execute();
		$stmt->setFetchMode(PDO::FETCH_ASSOC);
		$activeAlarms = array();
		$a = 0;
		$b = 0;
		while($row = $stmt->fetch()){
			if($row['ackn'] == 'true'){
				$b++;
			} else {
				$a++;
			}
		}
		$responseArray['active'] = $a;
		$responseArray['ackn'] = $b;

		$stmt = $db->prepare('SELECT date FROM notes LIMIT :limit');
		$stmt ->bindValue(':limit', $limit);
		$stmt->execute();
		$stmt->setFetchMode(PDO::FETCH_ASSOC);
		$activeAlarms = array();
		$c = 0;
		while($row = $stmt->fetch()){
			$c++;
		}
		$responseArray['notes'] = $c;
		return $responseArray;
	}

	/**
	 * This checks DB if AlarmDB tables ready/created if not creates new tables
	 */
	public function tableExists() {
        $db = AlarmDBConn::instance()->user_db();
        $tables = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        if ($tables && !in_array('alarms', $tables, true) && !in_array('notes', $tables, true)) {
            throw new RuntimeException('Unrecognized AlarmDB schema');
        }
        $init = !in_array('alarms', $tables, true) || !in_array('notes', $tables, true);
        if ($init) $db->beginTransaction();
        try {
            if ($init) {
                $db->exec("CREATE TABLE IF NOT EXISTS alarms (id INTEGER PRIMARY KEY AUTOINCREMENT, priority TEXT, date TEXT, value TEXT, text TEXT, tags TEXT, ackn TEXT, adate TEXT, ackn_user TEXT, attr TEXT, attachment TEXT)");
                $db->exec("CREATE TABLE IF NOT EXISTS notes (id INTEGER PRIMARY KEY AUTOINCREMENT, alarm_id TEXT, user TEXT, date TEXT, text TEXT)");
            }
            $db->query('SELECT id, priority, date, value, text, tags, ackn, adate, ackn_user, attr, attachment FROM alarms LIMIT 0')->closeCursor();
            $db->query('SELECT id, alarm_id, user, date, text FROM notes LIMIT 0')->closeCursor();
            if ($init) $db->commit();
        } catch (Throwable $e) {
            if ($init && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
        return true;
    }
}
