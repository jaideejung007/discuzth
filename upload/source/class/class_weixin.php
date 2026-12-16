<?php

/**
 * [Discuz!] (C)2001-2099 Discuz! Team
 * This is NOT a freeware, use is subject to license terms
 * https://license.discuz.vip
 */



if(!defined('IN_DISCUZ')) {
	exit('Access Denied');
}

class weixin {

	
	public static function in_event() {
		return isset($_SERVER['HTTP_USER_AGENT']) &&
			(strpos($_SERVER['HTTP_USER_AGENT'], 'MMWEBSDK') || strpos($_SERVER['HTTP_USER_AGENT'], 'MicroMessenger')) &&
			!strpos($_SERVER['HTTP_USER_AGENT'], 'wxwork');
	}

	
	public static function get_access_token($appid, $appsecret) {
		static $runtimeCache = [];
		$key = $appid.':'.$appsecret;
		if(isset($runtimeCache[$key])) {
			return $runtimeCache[$key];
		}

		$cache = self::load_syscache('weixin_token');
		$slot = $cache[$key] ?? [];
		$token = $slot['token'] ?? '';
		$expire = intval($slot['expire'] ?? 0);

		
		if($token && $expire > TIMESTAMP + 300) {
			$runtimeCache[$key] = $token;
			return $token;
		}

		if(!self::refresh_lock('token')) {
			
			if($token) {
				$runtimeCache[$key] = $token;
				return $token;
			}
			return false;
		}

		try {
			
			$cache = self::load_syscache('weixin_token');
			$slot = $cache[$key] ?? [];
			if(!empty($slot['token']) && intval($slot['expire'] ?? 0) > TIMESTAMP + 300) {
				return $runtimeCache[$key] = $slot['token'];
			}

			$api = 'https://api.weixin.qq.com/cgi-bin/token?grant_type=client_credential&appid='.urlencode($appid).'&secret='.urlencode($appsecret);
			$resp = dfsockopen($api, 0, '', '', false, '', 15, true);
			$data = @json_decode($resp, true);
			if(empty($data['access_token'])) {
				return false;
			}

			$newExpire = TIMESTAMP + intval($data['expires_in'] ?: 7000);
			$cache[$key] = ['token' => $data['access_token'], 'expire' => $newExpire];
			self::save_syscache('weixin_token', $cache);
			return $runtimeCache[$key] = $data['access_token'];
		} finally {
			self::refresh_unlock('token');
		}
	}

	
	public static function get_jsapi_ticket($appid, $appsecret) {
		static $runtimeCache = [];
		$key = $appid.':'.$appsecret;
		if(isset($runtimeCache[$key])) {
			return $runtimeCache[$key];
		}

		$cache = self::load_syscache('weixin_jsapi_ticket');
		$slot = $cache[$key] ?? [];
		$ticket = $slot['ticket'] ?? '';
		$expire = intval($slot['expire'] ?? 0);

		if($ticket && $expire > TIMESTAMP + 300) {
			$runtimeCache[$key] = $ticket;
			return $ticket;
		}

		if(!self::refresh_lock('ticket')) {
			if($ticket) {
				$runtimeCache[$key] = $ticket;
				return $ticket;
			}
			return false;
		}

		try {
			$cache = self::load_syscache('weixin_jsapi_ticket');
			$slot = $cache[$key] ?? [];
			if(!empty($slot['ticket']) && intval($slot['expire'] ?? 0) > TIMESTAMP + 300) {
				return $runtimeCache[$key] = $slot['ticket'];
			}

			$accessToken = self::get_access_token($appid, $appsecret);
			if($accessToken === false) {
				return false;
			}
			$api = 'https://api.weixin.qq.com/cgi-bin/ticket/getticket?access_token='.urlencode($accessToken).'&type=jsapi';
			$resp = dfsockopen($api, 0, '', '', false, '', 15, true);
			$data = @json_decode($resp, true);
			if(empty($data['ticket'])) {
				return false;
			}

			$newExpire = TIMESTAMP + intval($data['expires_in'] ?: 7000);
			$cache[$key] = ['ticket' => $data['ticket'], 'expire' => $newExpire];
			self::save_syscache('weixin_jsapi_ticket', $cache);
			return $runtimeCache[$key] = $data['ticket'];
		} finally {
			self::refresh_unlock('ticket');
		}
	}

	
	public static function jssdk_sign($url = '') {
		global $_G;

		$wx = !empty($_G['setting']['wxshare']) ? $_G['setting']['wxshare'] : [];
		$wechat = !empty($_G['setting']['wechat']) ? $_G['setting']['wechat'] : [];

		$appid = !empty($wx['appid']) ? $wx['appid'] : ($wechat['appId'] ?? '');
		$appsecret = !empty($wx['appsecret']) ? $wx['appsecret'] : ($wechat['appSecret'] ?? '');
		if(empty($appid) || empty($appsecret)) {
			return false;
		}

		$ticket = self::get_jsapi_ticket($appid, $appsecret);
		if($ticket === false) {
			return false;
		}

		if(empty($url)) {
			$url = self::current_url();
		}

		$nonceStr = self::random_str(16);
		$timestamp = TIMESTAMP;
		$string = 'jsapi_ticket='.$ticket.'&noncestr='.$nonceStr.'&timestamp='.$timestamp.'&url='.$url;
		$signature = sha1($string);

		return [
			'appId' => $appid,
			'nonceStr' => $nonceStr,
			'timestamp' => $timestamp,
			'signature' => $signature,
			'url' => $url,
		];
	}

	
	public static function current_url() {
		
		
		
		$isHttps = false;
		if(!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
			$isHttps = true;
		} elseif(!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
			$isHttps = true;
		} elseif(!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') {
			$isHttps = true;
		} elseif(!empty($_SERVER['HTTP_CF_VISITED_SCHEME']) && strtolower($_SERVER['HTTP_CF_VISITED_SCHEME']) === 'https') {
			$isHttps = true;
		} elseif(($_SERVER['SERVER_PORT'] ?? '') == '443') {
			$isHttps = true;
		}

		$protocol = $isHttps ? 'https://' : 'http://';
		$host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? '');
		$request = $_SERVER['REQUEST_URI'] ?? '';
		$request = preg_replace('/#.*$/i', '', $request);
		return $protocol.$host.$request;
	}

	
	public static function random_str($len = 16) {
		$chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
		$max = strlen($chars) - 1;
		$str = '';
		for($i = 0; $i < $len; $i++) {
			$str .= $chars[mt_rand(0, $max)];
		}
		return $str;
	}

	
	public static function load_syscache($name) {
		global $_G;

		loadcache($name);
		$data = $_G['cache'][$name] ?? [];
		return is_array($data) ? $data : [];
	}

	
	public static function save_syscache($name, $data) {
		savecache($name, $data);
	}

	
	public static function refresh_lock($type) {
		$file = DISCUZ_DATA.'./wxlock_'.$type;
		$fp = @fopen($file, 'c');
		if($fp === false) {
			return true; 
		}
		
		if(!@flock($fp, LOCK_EX | LOCK_NB)) {
			@fclose($fp);
			return false;
		}
		$GLOBALS['_wxlock'][$type] = $fp;
		return true;
	}

	
	public static function refresh_unlock($type) {
		if(isset($GLOBALS['_wxlock'][$type])) {
			@flock($GLOBALS['_wxlock'][$type], LOCK_UN);
			@fclose($GLOBALS['_wxlock'][$type]);
			unset($GLOBALS['_wxlock'][$type]);
		}
	}

	
	public static function js_share() {
		global $_G, $navtitle;

		if(!self::in_event()) {
			return '';
		}

		$wx = !empty($_G['setting']['wxshare']) ? $_G['setting']['wxshare'] : [];
		if(empty($wx['enable'])) {
			return '';
		}

		$sign = self::jssdk_sign();
		if($sign === false) {
			return '';
		}

		$siteurl = rtrim($_G['setting']['siteurl'] ?? '', '/');
		$defaultLink = self::current_url() ?? $wx['link'];

		$share = [
			'title' => $_G['wxsharedata']['title'] ?? ($navtitle ?? $wx['title']),
			'desc' => $_G['wxsharedata']['desc'] ?? ($wx['desc'] ?? ''),
			'link' => $_G['wxsharedata']['link'] ?? $defaultLink,
			'imgUrl' => $_G['wxsharedata']['imgUrl'] ?? ($_G['wxsharedata']['img'] ?? ($wx['img'] ?? '')),
		];

		if($share['link'] && strpos($share['link'], 'http') !== 0 && $siteurl) {
			$share['link'] = $siteurl.'/'.ltrim($share['link'], '/');
		}
		if($share['imgUrl'] && strpos($share['imgUrl'], 'http') !== 0 && $siteurl) {
			$share['imgUrl'] = $siteurl.'/'.ltrim($share['imgUrl'], '/');
		}

		$config = [
			'debug' => !empty($wx['debug']),
			'appId' => $sign['appId'],
			'timestamp' => $sign['timestamp'],
			'nonceStr' => $sign['nonceStr'],
			'signature' => $sign['signature'],
			'jsApiList' => ['updateAppMessageShareData', 'updateTimelineShareData', 'onMenuShareAppMessage', 'onMenuShareTimeline'],
		];

		$configJson = json_encode($config, JSON_UNESCAPED_UNICODE);
		$shareJson = json_encode($share, JSON_UNESCAPED_UNICODE);

		
		$html = '<script>'."\n".
			'window.__wxshareData='.$shareJson.';'."\n".
			'window.__wxshareApply=function(){'."\n".
			'if(typeof wx==="undefined"){return;}'."\n".
			'var s=window.__wxshareData;'."\n".
			's.success=function(){if(window.console){console.log("[wxshare] jweixin apply OK");}};'."\n".
			's.fail=function(e){if(window.console){console.log("[wxshare] jweixin apply FAIL", JSON.stringify(e));}};'."\n".
			'try{'."\n".
			'if(wx.updateAppMessageShareData){wx.updateAppMessageShareData(s);}'."\n".
			'if(wx.updateTimelineShareData){wx.updateTimelineShareData(s);}'."\n".
			'if(wx.onMenuShareAppMessage){wx.onMenuShareAppMessage(s);}'."\n".
			'if(wx.onMenuShareTimeline){wx.onMenuShareTimeline(s);}'."\n".
			'}catch(e){if(window.console){console.log("[wxshare] jweixin apply EXCEPTION", e&&e.message);}}'."\n".
			'};'."\n".
			'window.__wxshareStart=function(){'."\n".
			'if(typeof wx==="undefined"){if(window.console){console.log("[wxshare] wx undefined, abort");}return;}'."\n".
			'wx.error(function(res){if(window.console){console.log("[wxshare] CONFIG ERROR", JSON.stringify(res));}});'."\n".
			'wx.config('.$configJson.');'."\n".
			'wx.ready(function(){if(window.console){console.log("[wxshare] ready fired");}window.__wxshareApply();});'."\n".
			'setTimeout(window.__wxshareApply,800);'."\n".
			'setTimeout(window.__wxshareApply,1800);'."\n".
			'};'."\n".
			'window.__wxshareBridge=function(){'."\n".
			'if(typeof WeixinJSBridge==="undefined"){return;}'."\n".
			'var s=window.__wxshareData;'."\n".
			'try{'."\n".
			'WeixinJSBridge.on("menu:share:appmessage",function(){WeixinJSBridge.invoke("sendAppMessage",{title:s.title,desc:s.desc,link:s.link,img_url:s.imgUrl,img_width:"200",img_height:"200"},function(){});});'."\n".
			'WeixinJSBridge.on("menu:share:timeline",function(){WeixinJSBridge.invoke("shareTimeline",{title:s.title,desc:s.desc,link:s.link,img_url:s.imgUrl,img_width:"200",img_height:"200"},function(){});});'."\n".
			'if(window.console){console.log("[wxshare] legacy bridge handlers registered");}'."\n".
			'}catch(e){if(window.console){console.log("[wxshare] bridge EXCEPTION", e&&e.message);}}'."\n".
			'};'."\n".
			'if(typeof WeixinJSBridge!=="undefined"){window.__wxshareBridge();}else{document.addEventListener("WeixinJSBridgeReady",window.__wxshareBridge,false);}'."\n".
			'if(typeof wx!=="undefined"&&typeof wx.updateAppMessageShareData==="function"){window.__wxshareStart();}'."\n".
			'else{var __s=document.createElement("script");__s.src="https://res.wx.qq.com/open/js/jweixin-1.6.0.js";__s.onload=window.__wxshareStart;document.head.appendChild(__s);}'."\n".
			'</script>'."\n";

		return $html;
	}

}
