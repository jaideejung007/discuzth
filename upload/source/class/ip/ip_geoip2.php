<?php

/**
 * [Discuz!] (C)2001-2099 Discuz! Team
 * This is NOT a freeware, use is subject to license terms
 * https://license.discuz.vip
 *
 * Custom GeoLite2 IP Database Integration
 *
 * @package     Discuz!
 * @subpackage  IP
 * @author      jaideejung007 (Discuz! TH)
 * @version     v2.0 (R20270101)
 */

if (!defined('IN_DISCUZ')) {
	exit('Access Denied');
}

use GeoIp2\Database\Reader;
use GeoIp2\Exception\AddressNotFoundException;

class ip_geoip2 {

	private static ?self $instance = null;
	private static bool $initFailed = false;

	private ?Reader $reader = null;
	/** @var array<string, string> */
	private array $langDict = [];
	private string $currentLang = '';
	/** @var array<string, string> */
	private array $lookupCache = [];
	private int $maxCacheSize = 1000;

	public function __construct() {
		// GeoIP2 PHAR (v3.x) บังคับใช้งานบน PHP 8.1.0 ขึ้นไป
		if (PHP_VERSION_ID < 80100) {
			throw new \RuntimeException('GeoIP2 PHAR requires PHP 8.1.0 or higher.');
		}

		// โหลดไฟล์ geoip2.phar เมื่อยังไม่ได้โหลด พร้อมตรวจสอบว่าไฟล์มีอยู่จริง
		if (!class_exists(Reader::class, false)) {
			$pharPath = DISCUZ_ROOT . './source/data/ip/geoip2.phar';
			if (!is_file($pharPath)) {
				throw new \RuntimeException('GeoIP2 PHAR file not found.');
			}
			require_once $pharPath;
		}

		$dbPath = DISCUZ_ROOT . './source/data/ip/GeoLite2-City.mmdb';
		if (!is_file($dbPath)) {
			throw new \RuntimeException('GeoLite2-City.mmdb database file not found.');
		}

		// Initialize MaxMind Reader
		$this->reader = new Reader($dbPath);
	}

	public function __destruct() {
		if ($this->reader !== null) {
			try {
				$this->reader->close();
			} catch (\Throwable) {
				// ป้องกันกรณีที่ Reader ถูกปิดไปแล้วก่อนหน้านี้
			}
			$this->reader = null;
		}
	}

	public static function getInstance(): ?self {
		if (self::$instance === null && !self::$initFailed) {
			try {
				self::$instance = new self();
			} catch (\Throwable) {
				self::$initFailed = true;
				return null;
			}
		}
		return self::$instance;
	}

	private function loadLanguage(): void {
		// ป้องกันกรณีที่ระบบเรียกใช้คลาสก่อนที่ฟังก์ชันของระบบหลักจะถูกโหลด
		if (!function_exists('getglobal')) {
			return;
		}

		$sys_lang = (string)getglobal('i18n');

		// หากค่าไดนามิกว่างเปล่าหรือเป็น default ให้ Fallback กลับไปใช้ภาษาเริ่มต้นของระบบ
		if ($sys_lang === '' || $sys_lang === 'default') {
			$sys_lang = function_exists('currentlang') ? (string)currentlang() : '';
		}

		// หากยังว่างอยู่อีก ให้หยุดการทำงานเพื่อดึงภาษาอังกฤษดิบจากฐานข้อมูลมาแสดงแทน
		if ($sys_lang === '') {
			return;
		}

		// ถ้าโหลดภาษาเดิมไว้แล้ว ให้ข้ามไปเลยเพื่อประหยัดทรัพยากร
		if ($this->currentLang === $sys_lang) {
			return;
		}

		$this->currentLang = $sys_lang;
		$this->langDict = [];
		$this->lookupCache = []; // ล้าง cache เมื่อเปลี่ยนภาษา

		$langPath = DISCUZ_ROOT . './source/i18n/' . $sys_lang . '/lang_geoip2.php';
		if (is_file($langPath)) {
			include($langPath);
			if (isset($lang) && is_array($lang)) {
				$this->langDict = $lang;
			}
		}
	}

	private function translate(string $text): string {
		return $this->langDict[$text] ?? $text;
	}

	/**
	 * ฟังก์ชันหลักที่ระบบ Discuz! จะเรียกใช้เพื่อแปลง IP เป็นสถานที่ (แบบเต็ม)
	 */
	public function convert($ip): string {
		return $this->lookup((string)$ip, false);
	}

	/**
	 * ฟังก์ชันสำหรับแปลง IP เป็นสถานที่แบบย่อ (ใช้ในกระทู้/สเตตัสเมื่อเปิด showiplocation)
	 */
	public function convertSimple($ip): string {
		return $this->lookup((string)$ip, true);
	}

	private function lookup(string $ip, bool $simple): string {
		// ตรวจสอบว่า Reader พร้อมใช้งานหรือไม่
		if ($this->reader === null) {
			return 'Unknown';
		}

		$ip = trim($ip);
		if ($ip === '') {
			return 'ERR';
		}

		// โหลดชุดภาษา (Lazy Loading) ก่อนทำการแปล
		$this->loadLanguage();

		// ตรวจสอบผลลัพธ์ในแคชของ Request ปัจจุบัน
		$cacheKey = ($simple ? 'S:' : 'F:') . $ip;
		if (isset($this->lookupCache[$cacheKey])) {
			return $this->lookupCache[$cacheKey];
		}

		try {
			$record = $this->reader->city($ip);

			// ดึงข้อมูลประเทศ (หากไม่มีใน country ให้ fallback ไปใช้ registeredCountry เช่น IP Anycast)
			$countryName = $record->country->names['en'] ?? null;
			$countryIso = $record->country->isoCode;
			if ($countryName === null) {
				$countryName = $record->registeredCountry->names['en'] ?? null;
				$countryIso = $record->registeredCountry->isoCode;
			}

			$subdivisionName = $record->mostSpecificSubdivision->names['en'] ?? null;
			$cityName = $record->city->names['en'] ?? null;

			if ($simple) {
				// โหมดย่อ: ประเทศไทยแสดงเฉพาะจังหวัด (ถ้าไม่มีจังหวัดให้แสดงชื่อประเทศ), ต่างประเทศแสดงเฉพาะประเทศ
				if ($countryIso === 'TH' && $subdivisionName !== null) {
					$return = $this->translate($subdivisionName);
				} elseif ($countryName !== null) {
					$return = $this->translate($countryName);
				} else {
					$return = '';
				}
			} else {
				// โหมดเต็ม: เรียงลำดับจาก ใหญ่ ไป เล็ก (Country, Subdivision, City) พร้อมกรองค่าซ้ำ
				$locationParts = [];
				foreach ([$countryName, $subdivisionName, $cityName] as $rawPart) {
					if ($rawPart === null || $rawPart === '') {
						continue;
					}
					$translated = $this->translate($rawPart);
					if ($translated !== '' && !in_array($translated, $locationParts, true)) {
						$locationParts[] = $translated;
					}
				}
				$return = implode(', ', $locationParts);
			}
		} catch (AddressNotFoundException) {
			// IP address not found in the database.
			$return = 'Private Network';
		} catch (\Throwable) {
			// Other errors (e.g., invalid IP address, corrupt database, unsupported platform).
			$return = 'ERR';
		}

		if ($return === '') {
			$return = '??';
		}

		if (count($this->lookupCache) >= $this->maxCacheSize) {
			array_shift($this->lookupCache);
		}
		$this->lookupCache[$cacheKey] = $return;

		return $return;
	}
}
