<?php

/**
 * [Discuz!] (C)2001-2099 Discuz! Team
 * This is NOT a freeware, use is subject to license terms
 * https://license.discuz.vip
 */

if(!defined('IN_DISCUZ') && !defined('MODE_STANDALONE')) {
	exit('Access Denied');
}


abstract class mode_data_handler {

	abstract public function type();

	abstract public function primary_key();

	
	abstract public function find($operation);

	
	abstract public function create($operation, $vars = []);

	
	abstract public function update($id, $operation, $vars = []);

	
	abstract public function restore($id, $row);

	
	public function deactivate($id) {
		return false;
	}

	
	abstract public function delete($id);

	
	abstract public function fetch($id);

	
	public function var_map($row, $operation) {
		return [];
	}

	public function id($row) {
		$key = $this->primary_key();
		return is_array($row) && isset($row[$key]) ? (int)$row[$key] : 0;
	}

	protected function filter_attrs($attrs, $allow) {
		$data = [];
		foreach($allow as $field) {
			if(is_array($attrs) && array_key_exists($field, $attrs)) {
				$data[$field] = $attrs[$field];
			}
		}
		return $data;
	}

	protected function match_where($match, $allow, &$args) {
		$where = [];
		$args = [];
		foreach($allow as $field) {
			if(is_array($match) && array_key_exists($field, $match)) {
				$where[] = $field.'=%s';
				$args[] = $match[$field];
			}
		}
		return $where;
	}

	protected function now() {
		return defined('TIMESTAMP') ? TIMESTAMP : time();
	}

	protected function current_uid() {
		return function_exists('getglobal') ? (int)getglobal('uid') : 0;
	}

	protected function current_username() {
		return function_exists('getglobal') ? (string)getglobal('username') : '';
	}
}
