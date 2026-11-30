<?php
/* Copyright (C) YJSoft. Distributed under the XE core license. */
class VirtualSite
{
	/** MyISAM cannot hold the default site's row lock through the MID/VID uniqueness check. */
	public static function lockNames()
	{
		$db = DB::getInstance();
		if(!in_array(strtolower(get_class($db)), array('dbmysql','dbmysqli','dbpdo_mysql'),true)) return new BaseObject();
		return VirtualSiteNameLock::acquire();
	}

	public static function validNumber($value)
	{
		return (is_int($value) || is_string($value)) && preg_match('/^(0|[1-9][0-9]{0,9})$/D', (string)$value) && (string)(int)$value === (string)$value;
	}

	/** The sites table stores host[:port][/installation] or a VID, without a scheme. */
	public static function address($input, $type = null)
	{
		if(!is_string($input)) return false;
		$value = trim($input);
		if($value === '' || strlen($value) > 255 || preg_match('~[\x00-\x20\x7f\\\\?#@]~', $value)) return false;
		if($type === 'vid' || ($type === null && isSiteID($value)))
			return preg_match('/^[a-z][a-z0-9_]+$/iD', $value) ? strtolower($value) : false;

		$url = preg_match('~^https?://~i', $value) ? $value : 'http://' . $value;
		$parts = parse_url($url);
		if(!$parts || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) return false;
		$host = strtolower(rtrim($parts['host'], '.'));
		if(strpos($host, ':') !== false)
		{
			if(substr($host, 0, 1) !== '[' || substr($host, -1) !== ']' || !filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) return false;
		}
		elseif(!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $host)
			&& !($host === 'localhost' && (isset($parts['port']) || !empty($parts['path']) || $type === 'domain'))) return false;
		if(isset($parts['port']) && ($parts['port'] < 1 || $parts['port'] > 65535)) return false;
		$port = isset($parts['port']) && $parts['port'] != (strtolower($parts['scheme']) === 'https' ? 443 : 80) ? ':' . $parts['port'] : '';
		$path = isset($parts['path']) ? rtrim($parts['path'], '/') : '';
		if($path !== '' && !preg_match('#^(?:/[A-Za-z0-9._~-]+)+$#D', $path)) return false;
		if(preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $path)) return false;
		return $host . $port . $path;
	}

	/** Read historical spellings in one indexed query and compare case-sensitive installation paths in PHP. */
	public static function addressRows($domains)
	{
		$variants = array();
		foreach($domains as $input)
		{
			$key = self::address($input);
			if($key === false || isset($variants[$key])) continue;
			$variants[$key] = true;
			if(isSiteID($key)) continue;
			$parts = parse_url('http://' . $key);
			$path = isset($parts['path']) ? $parts['path'] : '';
			foreach(array('', 'http://', 'https://') as $scheme)
			{
				$ports = isset($parts['port']) ? array(':'.$parts['port']) : array('', $scheme === 'https://' ? ':443' : ':80');
				foreach($ports as $port) foreach(array('', '.') as $dot)
				{
					$address = $scheme.$parts['host'].$dot.$port.$path;
					$variants[$address] = $variants[$address.'/'] = true;
				}
			}
		}
		if(!$variants) return array();
		$r = executeQueryArray('module.getVirtualSiteAddresses', (object)array('domains'=>array_keys($variants)));
		if(!$r->toBool()) throw new RuntimeException($r->message);
		$result = array();
		foreach((array)$r->data as $site) $result[self::address($site->domain)][] = $site;
		return $result;
	}

	public static function resolve($domain)
	{
		$key = self::address($domain);
		if($key === false) return null;
		$rows = self::addressRows(array($key));
		return isset($rows[$key]) && count($rows[$key]) === 1 ? $rows[$key][0] : null;
	}

	public static function publicUrl($site)
	{
		if(!$site->site_srl) return Context::getDefaultUrl();
		$domain = self::address($site->domain);
		if($domain === false) return '';
		$base = rtrim(Context::getDefaultUrl(), '/') . '/';
		if(isSiteID($domain)) return $base . 'index.php?vid=' . rawurlencode($domain);
		return (stripos($base, 'https://') === 0 ? 'https://' : 'http://') . $domain . '/';
	}

	public static function administrator($write = false)
	{
		$user = Context::get('logged_info');
		if(empty($user->member_srl) || $user->is_admin !== 'Y') return false;
		return !$write || Security::checkManagementRequest();
	}

	/** Enable token submission by classic module forms and Xnaru's AJAX helpers. */
	public static function enableManagementForms()
	{
		$user = Context::get('logged_info');
		if(empty($user->member_srl)) return;
		Context::addHtmlHeader('<meta name="xe-management-token" content="' . Security::getTemplateFormToken() . '" />');
		Context::addJsFile('./modules/module/tpl/js/virtual_site_forms.js');
	}

	public static function clearCache()
	{
		$cache = CacheHandler::getInstance('object', null, true);
		if($cache->isSupport())
		{
			$cache->invalidateGroupKey('site_and_module');
			$cache->invalidateGroupKey('member');
		}
	}

	public static function lookup($id)
	{
		if(!self::validNumber($id)) return null;
		$result = executeQuery('module.getSite', (object)array('site_srl' => (int)$id));
		return $result->toBool() ? $result->data : null;
	}

	public static function addressAvailable($domain, $except = null)
	{
		$rows = self::addressRows(array($domain));
		if(isset($rows[$domain])) foreach($rows[$domain] as $existing)
			if((string)$existing->site_srl !== (string)$except) return false;
		if($except !== 0 && self::address(rtrim((string)Context::getDefaultUrl(), '/'), 'domain') === $domain) return false;
		if(!isSiteID($domain)) return true;
		$names = array_map('strtolower', FileHandler::readDir(_XE_PATH_));
		if(in_array($domain, array_merge($names, array('rss','atom','api')), true)) return false;
		$mid = executeQuery('module.isExistsModuleName', (object)array('site_srl' => 0, 'mid' => $domain));
		return $mid->toBool() && !$mid->data->count;
	}

	public static function trust($site)
	{
		if(!$site || !$site->site_srl || isSiteID($site->domain) || !DB::getInstance()->isTableExists('site_sso_domains')) return false;
		$r = executeQuery('module.getSiteSsoDomain', $site);
		return $r->toBool() && !empty($r->data) && $r->data->domain === $site->domain;
	}

	public static function setTrust($site, $allow)
	{
		$db = DB::getInstance();
		if(!$db->isTableExists('site_sso_domains')) return $allow ? new BaseObject(-1,'msg_invalid_request') : new BaseObject();
		$r = executeQuery('module.deleteVirtualSiteTrust', $site);
		if(!$r->toBool() || !$allow) return $r;
		if(!$site->site_srl || isSiteID($site->domain)) return new BaseObject(-1,'msg_invalid_request');
		return executeQuery('module.insertSiteSsoDomain', $site);
	}

	public static function audit($site, $operation, $result)
	{
		$user = Context::get('logged_info');
		if(DB::getInstance()->isTableExists('site_management_log'))
			executeQuery('module.insertSiteManagementLog', (object)array('log_srl'=>getNextSequence(), 'site_srl'=>(int)$site,
				'member_srl'=>isset($user->member_srl) ? (int)$user->member_srl : 0, 'operation'=>$operation, 'result'=>$result));
	}
}

/** Hold the existing Xnaru module lock through nested extension and core calls. */
class VirtualSiteNameLock extends BaseObject
{
	private static $holders = 0;
	private static $deadline;
	private $held = false;

	public static function acquire()
	{
		if(!self::$holders)
		{
			$r = getController('module')->lock('virtual_site_names', 600);
			if(!$r->toBool()) return $r;
			self::$deadline = $r->get('deadline');
		}
		$guard = new self();
		$guard->held = true;
		self::$holders++;
		return $guard;
	}

	public function __destruct()
	{
		if($this->held && --self::$holders === 0) getController('module')->unlock('virtual_site_names',self::$deadline);
	}
}
