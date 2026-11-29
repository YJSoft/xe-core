<?php
/* Copyright (C) YJSoft. Distributed under the XE core license. */
require_once dirname(__FILE__) . '/VirtualSite.php';

class VirtualSiteSso
{
	private static function token($value)
	{
		return is_string($value) && preg_match('/^[a-f0-9]{64}$/D',$value);
	}

	private static function redirect($url)
	{
		header('Cache-Control: no-store');
		header('Referrer-Policy: no-referrer');
		header('Location: ' . $url);
		return false;
	}

	private static function invalid()
	{
		header('HTTP/1.1 400 Bad Request');
		echo htmlspecialchars(Context::getLang('msg_invalid_request'),ENT_QUOTES,'UTF-8');
		return false;
	}

	/** A new random primary key claims the row even on DB drivers without affected-row counts. */
	public static function consume($site, $ticket, $challenge)
	{
		if(!self::token($ticket) || !self::token($challenge) || !($claim = Security::getRandomToken())) return false;
		$args = (object)array('site_srl'=>$site,'ticket'=>hash('sha256',$ticket),'claim'=>$claim,'challenge'=>$challenge,'now'=>time());
		$r = executeQuery('module.claimSiteSsoTicket',$args);
		if(!$r->toBool()) return false;
		$args->ticket = $claim;
		$r = executeQuery('module.getSiteSsoTicket',$args);
		if(!$r->toBool() || empty($r->data->session_value)) return false;
		$deleted = executeQuery('module.deleteSiteSsoTicket',$args);
		return $deleted->toBool() ? $r->data->session_value : false;
	}

	public static function check()
	{
		$base = rtrim((string)Context::getDefaultUrl(),'/') . '/';
		$here = Context::getRequestUri();
		$default = VirtualSite::address($base,'domain');
		$address = VirtualSite::address($here,'domain');
		if(!$default || !$address) return true;
		$step = isset($_GET['xe_site_sso']) ? $_GET['xe_site_sso'] : '';
		if($default === $address && Security::isSameOrigin($base,$here))
		{
			if($step !== 'issue') return true;
			$id = isset($_GET['site']) ? $_GET['site'] : null;
			$nonce = isset($_GET['challenge']) ? $_GET['challenge'] : null;
			$expires = isset($_GET['expires']) ? $_GET['expires'] : null;
			$sig = isset($_GET['sig']) ? $_GET['sig'] : null;
			$site = VirtualSite::lookup($id);
			if(!VirtualSite::trust($site) || !self::token($nonce) || !VirtualSite::validNumber($expires)
				|| $expires < time() || $expires > time()+120 || !is_string($sig)
				|| !Password::checkSignature('virtual-site:'.$id.':'.$site->domain.':'.$nonce.':'.$expires,$sig)) return self::invalid();
			$ticket = Security::getRandomToken();
			if(!$ticket || !session_id()) return self::invalid();
			executeQuery('module.purgeSiteSsoTickets',(object)array('now'=>time()));
			$r = executeQuery('module.insertSiteSsoTicket',(object)array('ticket'=>hash('sha256',$ticket),'challenge'=>$nonce,
				'site_srl'=>$id,'session_value'=>session_id(),'expires'=>(int)$expires));
			if(!$r->toBool()) return self::invalid();
			return self::redirect(VirtualSite::publicUrl($site).'index.php?xe_site_sso=receive&ticket='.$ticket);
		}
		$site = VirtualSite::resolve($address);
		if(!VirtualSite::trust($site) || !Security::isSameOrigin(VirtualSite::publicUrl($site), $here))
			return $step === '' ? true : self::invalid();
		if($step === 'receive')
		{
			$pending = isset($_SESSION['XE_SITE_SSO_PENDING']) ? $_SESSION['XE_SITE_SSO_PENDING'] : null;
			unset($_SESSION['XE_SITE_SSO_PENDING']);
			if(!$pending || $pending['site'] != $site->site_srl || $pending['expires'] < time()) return self::invalid();
			$sid = self::consume($site->site_srl,isset($_GET['ticket']) ? $_GET['ticket'] : null,$pending['nonce']);
			if(!$sid) return self::invalid();
			$params = session_get_cookie_params();
			setcookie(session_name(),$sid,0,$params['path'],$params['domain'],$params['secure'] || stripos($here,'https:') === 0,true);
			setcookie('xe_site_sso',sha1($address),0,$params['path'],'',stripos($here,'https:') === 0,true);
			return self::redirect($pending['return']);
		}
		if($step !== '' || (isset($_COOKIE['xe_site_sso']) && $_COOKIE['xe_site_sso'] === sha1($address))) return true;
		$uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
		if(!preg_match('~^/(?!/)~',$uri) || preg_match('~[\x00-\x20\x7f\\\\]~',$uri)) return true;
		$nonce = Security::getRandomToken();
		if(!$nonce) return true;
		$expires = time()+120;
		$_SESSION['XE_SITE_SSO_PENDING'] = array('site'=>$site->site_srl,'nonce'=>$nonce,'expires'=>$expires,'return'=>$uri);
		$args = array('xe_site_sso'=>'issue','site'=>$site->site_srl,'challenge'=>$nonce,'expires'=>$expires,
			'sig'=>Password::createSignature('virtual-site:'.$site->site_srl.':'.$site->domain.':'.$nonce.':'.$expires));
		return self::redirect($base.'index.php?'.http_build_query($args,'','&'));
	}
}
