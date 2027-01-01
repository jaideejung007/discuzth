<?php

/**
 * [Discuz!] (C)2001-2099 Discuz! Team
 * This is NOT a freeware, use is subject to license terms
 * https://license.discuz.vip
 */

if(!defined('IN_DISCUZ')) {
	exit('Access Denied');
}

class table_home_docomment extends discuz_table {
	public static function t() {
		static $_instance;
		if(!isset($_instance)) {
			$_instance = new self();
		}
		return $_instance;
	}

	public function __construct() {

		$this->_table = 'home_docomment';
		$this->_pk = 'id';

		parent::__construct();
	}

	public function delete_by_doid_uid($doids = null, $uids = null) {
		$sql = [];
		$doids && $sql[] = DB::field('doid', $doids);
		$uids && $sql[] = DB::field('uid', $uids);
		if($sql) {
			return DB::query('DELETE FROM %t WHERE %i', [$this->_table, implode(' OR ', $sql)]);
		} else {
			return false;
		}
	}

	public function fetch_all_by_doid($doids) {
		if(empty($doids)) {
			return [];
		}
		return DB::fetch_all('SELECT * FROM %t WHERE '.DB::field('doid', $doids).' ORDER BY dateline', [$this->_table]);
	}
	
	public function count_top_by_doid($doid) {
		if(empty($doid)) {
			return 0;
		}
		return intval(DB::result_first("SELECT COUNT(*) FROM %t WHERE doid=%d AND upid=0 AND uid>0 AND message!=''", [$this->_table, $doid]));
	}
	
	public function fetch_top_by_doid($doid, $limit = 0) {
		if(empty($doid)) {
			return [];
		}
		
		$doid = intval($doid);
		$limit = intval($limit);
		
		return DB::fetch_all("SELECT * FROM %t WHERE doid=%d AND upid=0 AND uid>0 AND message!='' ORDER BY dateline DESC ".DB::limit(0, $limit), [$this->_table, $doid]);
	}
	
	public function fetch_all_top_by_doid($doid, $start = 0, $limit = 0) {
		if(empty($doid)) {
			return [];
		}
		
		$doid = intval($doid);
		$start = intval($start);
		$limit = intval($limit);
		
		return DB::fetch_all("SELECT * FROM %t WHERE doid=%d AND upid=0 AND uid>0 AND message!='' ORDER BY dateline DESC ".DB::limit($start, $limit), [$this->_table, $doid]);
	}
	
	public function update_recommendnum_by_id($docid, $recommends) {
		return DB::query('UPDATE %t SET recomends=%d WHERE id=%d', [$this->_table, intval($recommends), intval($docid)]);
	}

	public function fetch_all_child_by_doid($doid) {
		if(empty($doid)) {
			return [];
		}
		return DB::fetch_all("SELECT * FROM %t WHERE doid=%d AND upid>0 AND uid>0 AND message!='' ORDER BY dateline", [$this->_table, $doid]);
	}

	
	
	public function fetch_hot_top_by_doids($doids, $limit = 3) {
		$doids = array_filter(array_map('intval', (array)$doids));
		if(empty($doids)) {
			return [];
		}
		$limit = max(1, intval($limit));
		$result = [];
		foreach($doids as $doid) {
			$rows = DB::fetch_all("SELECT * FROM %t WHERE doid=%d AND upid=0 AND uid>0 AND message!='' ORDER BY replynum DESC, recomends DESC, dateline DESC ".DB::limit(0, $limit), [$this->_table, $doid]);
			foreach($rows as $row) {
				$result[] = $row;
			}
		}
		return $result;
	}

	
	public function count_top_by_doids($doids) {
		if(empty($doids)) {
			return [];
		}
		$w = DB::field('doid', $doids);
		return DB::fetch_all("SELECT doid, COUNT(*) AS cnt FROM %t WHERE $w AND upid=0 AND uid>0 AND message!='' GROUP BY doid", [$this->_table]);
	}

	
	
	public function fetch_debate_stat_by_doids($doids, $uid = 0) {
		$doids = array_filter(array_map('intval', (array)$doids));
		if(empty($doids)) {
			return [];
		}
		$uid = intval($uid);
		$rows = DB::fetch_all('SELECT doid, uid, recomends, fields FROM %t WHERE '.DB::field('doid', $doids)
			." AND upid=0 AND uid>0 AND message!='' ORDER BY dateline DESC", [$this->_table]);
		$stat = [];
		foreach($rows as $row) {
			$fields = json_decode($row['fields'] ?? '', true) ?: [];
			$side = isset($fields['side']) && in_array($fields['side'], ['pro', 'con'], true) ? $fields['side'] : '';
			if($side === '') {
				continue;
			}
			$doid = intval($row['doid']);
			if(!isset($stat[$doid])) {
				$stat[$doid] = ['pro' => ['score' => 0, 'count' => 0], 'con' => ['score' => 0, 'count' => 0], 'mystance' => ''];
			}
			$stat[$doid][$side]['score'] += max(0, intval($row['recomends']));
			$stat[$doid][$side]['count']++;
			
			if($uid && intval($row['uid']) === $uid && $stat[$doid]['mystance'] === '') {
				$stat[$doid]['mystance'] = $side;
			}
		}
		return $stat;
	}

}

