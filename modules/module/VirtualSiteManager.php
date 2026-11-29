<?php
/* Copyright (C) YJSoft. Distributed under the XE core license. */
require_once dirname(__FILE__) . '/VirtualSite.php';

class VirtualSiteManager
{
	private static function rows($query, $args)
	{
		$r = executeQueryArray($query, $args);
		if(!$r->toBool()) throw new RuntimeException($r->message);
		return (array)$r->data;
	}

	/** Optional extension tables can survive an uninstall. Keep those sites protected. */
	private static function owners($ids = null)
	{
		$args = new stdClass();
		if($ids !== null)
		{
			if(!$ids) return array();
			$args->site_ids = $ids;
		}
		$db = DB::getInstance();
		$owners = array();
		if($db->isTableExists('homepages'))
		{
			foreach(self::rows('module.getVirtualCafeOwners', $args) as $r)
				if($r->site_srl) $owners[$r->site_srl] = array(is_file(_XE_PATH_.'modules/homepage/homepage.class.php') ? 'homepage' : 'unknown', 0);
		}
		$blogs = self::rows('module.getVirtualBlogModules', $args);
		$registered = $numbers = array();
		foreach($blogs as $r) $numbers[] = $r->module_srl;
		if($numbers && $db->isTableExists('upgletyle'))
		{
			foreach(self::rows('module.getVirtualBlogOwners', (object)array('module_srls'=>$numbers)) as $r)
				$registered[$r->module_srl] = true;
		}
		foreach($blogs as $r)
		{
			if(!$r->site_srl) continue;
			$owner = isset($registered[$r->module_srl]) && $r->module_srl == $r->index_module_srl && is_file(_XE_PATH_.'modules/upgletyle/upgletyle.class.php') && !isset($owners[$r->site_srl]) ? 'upgletyle' : 'unknown';
			$owners[$r->site_srl] = array($owner, $r->module_srl);
		}
		return $owners;
	}

	private static function decorate($site, $owners, $addresses)
	{
		$owner = isset($owners[$site->site_srl]) ? $owners[$site->site_srl] : array('ordinary', 0);
		$site->owner = !$site->site_srl ? 'default' : $owner[0];
		$site->manage_url = '';
		if($site->owner === 'homepage' || $site->owner === 'upgletyle')
		{
			if(!is_file(_XE_PATH_ . 'modules/' . $site->owner . '/' . $site->owner . '.class.php')
				|| ($site->owner === 'upgletyle' && $site->index_module_srl != $owner[1])) $site->owner = 'unknown';
			else $site->manage_url = $site->owner === 'homepage' ?
				getNotEncodedUrl('', 'module','admin','act','dispHomepageAdminSetup','site_srl',$site->site_srl) :
				getNotEncodedUrl('', 'module','admin','act','dispUpgletyleAdminInsert','module_srl',$owner[1]);
		}
		$site->state = !$site->index_module_srl ? 'empty' : (!empty($site->mid) && (int)$site->home_site_srl === (int)$site->site_srl ? 'ready' : 'broken');
		$key = VirtualSite::address($site->domain);
		if($key === false || (isset($addresses[$key]) && count($addresses[$key]) > 1)) $site->state = 'broken';
		$site->public_url = $site->state === 'ready' ? VirtualSite::publicUrl($site) : '';
		if($site->state === 'ready' && !$site->public_url) $site->state = 'broken';
		return $site;
	}

	public static function listing($page, $keyword, $filter)
	{
		$args = (object)array('page'=>max(1,(int)$page), 'list_count'=>20);
		if(is_string($keyword) && trim($keyword) !== '') $args->keyword = substr(trim($keyword),0,255);
		$owners = null;
		if($filter === 'default') $args->site_srl = 0;
		elseif(in_array($filter,array('ordinary','homepage','upgletyle','unknown'),true))
		{
			$owners = self::owners();
			$include = array();
			foreach($owners as $id=>$owner) if($owner[0] === $filter) $include[] = $id;
			if($filter === 'ordinary') $args->exclude_sites = array_merge(array(0),array_keys($owners));
			else $args->include_sites = $include ? $include : array(-1);
		}
		$r = executeQueryArray('module.getVirtualSiteList', $args);
		if(!$r->toBool()) return $r;
		$ids = array();
		foreach((array)$r->data as $site) $ids[] = $site->site_srl;
		if($owners === null) $owners = self::owners($ids);
		$domains = array();
		foreach((array)$r->data as $site) $domains[] = $site->domain;
		$addresses = VirtualSite::addressRows($domains);
		foreach((array)$r->data as $site) self::decorate($site,$owners,$addresses);
		return $r;
	}

	public static function detail($id)
	{
		if(!VirtualSite::validNumber($id)) return null;
		$r = executeQueryArray('module.getVirtualSiteList', (object)array('site_srl'=>(int)$id,'list_count'=>1));
		if(!$r->toBool() || empty($r->data)) return null;
		$site = reset($r->data);
		self::decorate($site, self::owners(array((int)$id)), VirtualSite::addressRows(array($site->domain)));
		$args = (object)array('site_srl'=>(int)$id);
		$site->modules = self::rows('module.getMidList',$args);
		$ids = array();
		foreach($site->modules as $m) $ids[] = (int)$m->module_srl;
		sort($ids, SORT_NUMERIC);
		$site->documents = $site->files = 0;
		if($ids)
		{
			foreach(array('Documents'=>'documents','Files'=>'files') as $suffix=>$field)
			{
				$counts = self::rows('module.countVirtualSite'.$suffix,(object)array('module_srls'=>$ids));
				$site->$field = (int)$counts[0]->total;
			}
		}
		$site->trusted = VirtualSite::trust($site);
		$site->revision = hash('sha256', serialize(array($site->site_srl,$site->domain,$site->default_language,$site->index_module_srl,
			$site->owner,$site->state,$site->trusted,$ids,$site->documents,$site->files)));
		return $site;
	}

	private static function homePage($id,$title)
	{
		if(!is_string($title) || trim(strip_tags($title)) === '' || strlen($title) > 250) return new BaseObject(-1,'msg_invalid_request');
		return getController('module')->insertModule((object)array('site_srl'=>$id,'module'=>'page','mid'=>'home','browser_title'=>trim($title),
			'page_type'=>'WIDGET','skin'=>'/USE_DEFAULT/','mskin'=>'/USE_DEFAULT/','isMenuCreate'=>false));
	}

	public static function save($id, $revision, $type, $address, $language, $index, $title, $trust)
	{
		$langs = Context::loadLangSupported();
		if(!is_string($language) || !isset($langs[$language]) || !in_array($type,array('vid','domain'),true) || !($domain = VirtualSite::address($address,$type)))
			return new BaseObject(-1,'msg_invalid_request');
		$guard = VirtualSite::lockNames();
		if(!$guard->toBool()) return $guard;
		$db = DB::getInstance();
		$db->begin();
		$r = executeQuery('module.lockSiteNames');
		$mc = getController('module');
		$new = $id === null;
		if($new && $r->toBool())
		{
			$r = $mc->insertSite($domain,0);
			if($r->toBool()) $id = $r->get('site_srl');
		}
		elseif($r->toBool())
		{
			$site = self::detail($id);
			if(!$site || !$id || $site->revision !== $revision || $site->owner !== 'ordinary') $r = new BaseObject(-1,'msg_invalid_request');
		}
		if($r->toBool() && ($new || $index === 'new'))
		{
			$r = self::homePage($id,$title);
			if($r->toBool()) $index = $r->get('module_srl');
		}
		if($r->toBool()) $r = $mc->updateSite((object)array('site_srl'=>$id,'domain'=>$domain,'default_language'=>$language,'index_module_srl'=>$index));
		if($r->toBool()) $r = VirtualSite::setTrust((object)array('site_srl'=>$id,'domain'=>$domain),$type === 'domain' && $trust);
		if(!$r->toBool()) { $db->rollback(); VirtualSite::clearCache();
			if($new && $id && ($partial = self::detail($id)) && $partial->owner === 'ordinary') self::remove($id,'ordinary',$partial->revision);
		}
		else { $db->commit(); VirtualSite::clearCache(); $r->add('site_srl',$id); }
		VirtualSite::audit($id,$new ? 'create' : 'edit',$r->toBool() ? 'ok' : 'failed');
		return $r;
	}

	/** The extension registry is removed after its modules and before the site row. */
	public static function remove($id, $expectedOwner, $revision)
	{
		if(!VirtualSite::validNumber($id) || !$id) return new BaseObject(-1,'msg_invalid_request');
		$guard = VirtualSite::lockNames();
		if(!$guard->toBool()) return $guard;
		$db = DB::getInstance();
		VirtualSite::audit($id,'delete','started');
		$db->begin();
		$r = executeQuery('module.lockSiteNames');
		$site = $r->toBool() ? self::detail($id) : null;
		if(!$site || $site->owner !== $expectedOwner || !in_array($expectedOwner,array('ordinary','homepage','upgletyle'),true) || $site->revision !== $revision)
		{ $db->rollback(); VirtualSite::audit($id,'delete','stale'); return new BaseObject(-1,'msg_invalid_request'); }
		$args = (object)array('site_srl'=>(int)$id);
		foreach($site->modules as $module)
		{
			$r = getController('module')->onlyDeleteModule($module->module_srl);
			if(!$r->toBool()) break;
		}
		if($r->toBool()) foreach(self::rows('menu.getMenus',$args) as $menu)
		{
			$r = getAdminController('menu')->deleteMenu($menu->menu_srl);
			if(!$r->toBool()) break;
		}
		if($r->toBool()) foreach(self::rows('module.getVirtualSiteLayouts',$args) as $layout)
		{
			$r = getAdminController('layout')->deleteLayout($layout->layout_srl);
			if(!$r->toBool()) break;
		}
		$queries = array('module.deleteSiteAdmin','member.deleteMemberGroup','member.deleteSiteGroup','module.deleteLangs',
			'counter.deleteSiteCounter','counter.deleteSiteCounterLog','addon.deleteSiteAddons','editor.deleteSiteComponent',
			'module.deleteVirtualSiteConfig','module.deleteVirtualSiteFavorites');
		if($db->isTableExists('site_sso_domains')) $queries[] = 'module.deleteVirtualSiteTrust';
		if($db->isTableExists('site_sso_tickets')) $queries[] = 'module.deleteVirtualSiteTickets';
		if($expectedOwner === 'homepage')
		{
			if($r->toBool()) $r = executeQuery('module.deleteModulePartConfig',(object)array('module'=>'homepage','module_srl'=>$id));
			$queries[] = 'homepage.deleteHomepage';
		}
		$queries[] = 'module.deleteSite';
		foreach($queries as $query)
		{
			if(!$r->toBool()) break;
			$r = executeQuery($query,$args);
		}
		if(!$r->toBool()) $db->rollback();
		else
		{
			$db->commit();
			foreach((array)glob(_XE_PATH_.'files/cache/lang_defined/'.(int)$id.'.*.php') as $file) FileHandler::removeFile($file);
		}
		VirtualSite::clearCache();
		VirtualSite::audit($id,'delete',$r->toBool() ? 'ok' : 'failed');
		return $r;
	}
}
