<?php
/* Copyright (C) XEHub <https://www.xehub.io> */

/**
 * adminAdminController class
 * admin controller class of admin module
 * @author XEHub (developers@xpressengine.com)
 * @package /modules/admin
 * @version 0.1
 */
class adminAdminController extends admin
{
	function procAdminSaveVirtualSite()
	{
		if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_invalid_request');
		if(!isset($_POST['operation']) || !in_array($_POST['operation'],array('create','edit','trust'),true)) return new BaseObject(-1,'msg_invalid_request');
		$id = Context::get('site_srl');
		if($_POST['operation'] === 'create' ? $id !== null && $id !== '' : !VirtualSite::validNumber($id) || !$id) return new BaseObject(-1,'msg_invalid_request');
		$trust = Context::get('trust_domain') === 'Y';
		if($_POST['operation'] === 'trust')
		{
			$guard = VirtualSite::lockNames();
			if(!$guard->toBool()) return $guard;
			$db = DB::getInstance(); $db->begin();
			$r = executeQuery('module.lockSiteNames');
			$site = $r->toBool() ? VirtualSiteManager::detail($id) : null;
			if(!$site || !in_array($site->owner,array('homepage','upgletyle','ordinary'),true) || ($trust && $site->state !== 'ready') || $site->revision !== Context::get('revision') || isSiteID($site->domain)) { $db->rollback(); return new BaseObject(-1,'msg_invalid_request'); }
			$r = VirtualSite::setTrust($site,$trust);
			if($r->toBool()) $db->commit(); else $db->rollback();
			VirtualSite::audit($id,'trust',$r->toBool() ? 'ok' : 'failed');
		}
		else
		{
			$r = VirtualSiteManager::save($_POST['operation'] === 'create' ? null : $id,Context::get('revision'),Context::get('address_type'),
				Context::get('address'),Context::get('language'),Context::get('index_module_srl'),Context::get('home_title'),$trust);
		}
		if(!$r->toBool()) return $r;
		$this->setRedirectUrl(getNotEncodedUrl('','module','admin','act','dispAdminVirtualSite','site_srl',$id ? $id : $r->get('site_srl')));
		$this->setMessage('success_saved');
	}

	function procAdminDeleteVirtualSite()
	{
		if(!VirtualSite::administrator(true) || Context::get('confirm_delete') !== 'Y') return new BaseObject(-1,'msg_invalid_request');
		$r = VirtualSiteManager::remove(Context::get('site_srl'),'ordinary',Context::get('revision'));
		if(!$r->toBool()) return $r;
		$this->setRedirectUrl(getNotEncodedUrl('','module','admin','act','dispAdminVirtualSites'));
		$this->setMessage('success_deleted');
	}

	/** Apply the bundled manifest after the administrator reviews the list. */
	function procAdminCleanupFiles()
	{
		$logged_info = getModel('member')->getLoggedInfo();
		if(!isset($logged_info->is_admin) || $logged_info->is_admin !== 'Y') return new BaseObject(-1, 'msg_is_not_administrator');
		if(!Security::checkCSRFRequest()) return new BaseObject(-1, 'msg_invalid_request');

		require_once dirname(__FILE__) . '/ObsoleteFileCleanup.php';
		$cleanup = new ObsoleteFileCleanup(_XE_PATH_);
		$remaining = $cleanup->deleteFiles();
		$_SESSION['admin_cleanup_failed'] = array_keys($remaining, 'failed', true);
		$this->setRedirectUrl(getNotEncodedUrl('', 'module', 'admin', 'act', 'dispAdminCleanupList'));
		$this->setMessage($remaining ? 'cleanup_remaining' : 'cleanup_complete');
	}

	/** Apply the ncenterlite security release from the administrator dashboard. */
	function procAdminUpdateNcenterlite()
	{
		$logged_info = getModel('member')->getLoggedInfo();
		if(!isset($logged_info->is_admin) || $logged_info->is_admin !== 'Y') return new BaseObject(-1, 'msg_is_not_administrator');
		if(!Security::checkCSRFRequest()) return new BaseObject(-1, 'msg_invalid_request');

		require_once _XE_PATH_ . 'modules/admin/NcenterliteReleaseInstaller.php';
		$installer = new NcenterliteReleaseInstaller();
		$this->setRedirectUrl(getNotEncodedUrl('', 'module', 'admin'));
		return $installer->install();
	}

	/** Save a trusted administrator's patch confirmation for one registered advisory. */
	function procAdminConfirmSecurityPatch()
	{
		$oMemberModel = getModel('member');
		$logged_info = $oMemberModel->getLoggedInfo();
		if(!is_object($logged_info) || !isset($logged_info->is_admin, $logged_info->member_srl) || $logged_info->is_admin !== 'Y' || !preg_match('/\A[1-9][0-9]*\z/', (string)$logged_info->member_srl))
		{
			return new BaseObject(-1, 'msg_is_not_administrator');
		}
		if(!Security::checkCSRFRequest() || Context::get('patch_confirmed') !== 'Y')
		{
			return new BaseObject(-1, 'msg_invalid_request');
		}

		$oAdminAdminModel = getAdminModel('admin');
		$advisory_id = Context::get('security_advisory_id');
		$advisory = $oAdminAdminModel->getSecurityPatchAdvisory($advisory_id);
		if(!$advisory || !$oAdminAdminModel->canConfirmSecurityPatch($advisory_id) || Context::get('php_version') !== PHP_VERSION || Context::get('security_advisory_revision') !== (string)$advisory['revision'])
		{
			return new BaseObject(-1, 'msg_invalid_request');
		}
		$record = array(
			'schema_version' => 1,
			'advisory_id' => $advisory_id,
			'revision' => $advisory['revision'],
			'cves' => $advisory['cves'],
			'php_version' => PHP_VERSION,
			'php_sapi' => PHP_SAPI,
			'confirmed_at' => time(),
			'confirmed_by' => (string)$logged_info->member_srl,
		);
		$json = json_encode($record);
		if(!is_string($json)) return new BaseObject(-1, 'msg_security_patch_confirmation_failed');
		$path = $oAdminAdminModel->getSecurityPatchConfirmationPath($advisory_id);
		if(!$path) return new BaseObject(-1, 'msg_invalid_request');
		FileHandler::writeFile($path, $json . "\n");
		// writeFile() has no return value; verify persistence before reporting success.
		if(FileHandler::readFile($path) !== $json . "\n")
		{
			return new BaseObject(-1, 'msg_security_patch_confirmation_failed');
		}
		$this->setMessage('security_patch_confirmation_saved', 'info');
		$this->setRedirectUrl(getNotEncodedUrl('', 'module', 'admin'));
	}

	/**
	 * initialization
	 * @return void
	 */
	function init()
	{
		// forbit access if the user is not an administrator
		$oMemberModel = getModel('member');
		$logged_info = $oMemberModel->getLoggedInfo();
		if($logged_info->is_admin != 'Y')
		{
			return $this->stop("msg_is_not_administrator");
		}
	}

	/**
	 * Admin menu reset
	 * @return void
	 */
	function procAdminMenuReset()
	{
		$menuSrl = Context::get('menu_srl');
		if(!$menuSrl)
		{
			return $this->stop('msg_invalid_request');
		}

		$oMenuAdminController = getAdminController('menu');
		$oCacheHandler = CacheHandler::getInstance('object', null, true);
		if($oCacheHandler->isSupport())
		{
			$cache_key = 'admin_menu_langs:' . Context::getLangType();
			$oCacheHandler->delete($cache_key);
		}
		$output = $oMenuAdminController->deleteMenu($menuSrl);
		if(!$output->toBool())
		{
			return $output;
		}

		FileHandler::removeDir('./files/cache/menu/admin_lang/');

		$this->setRedirectUrl(Context::get('error_return_url'));
	}

	/**
	 * Regenerate all cache files
	 * @return void
	 */
	function procAdminRecompileCacheFile()
	{
		// rename cache dir
		$temp_cache_dir = './files/cache_' . $_SERVER['REQUEST_TIME'];
		FileHandler::rename('./files/cache', $temp_cache_dir);
		FileHandler::makeDir('./files/cache');

		// remove module extend cache
		FileHandler::removeFile(_XE_PATH_ . 'files/config/module_extend.php');

		// remove debug files
		FileHandler::removeFile(_XE_PATH_ . 'files/_debug_message.php');
		FileHandler::removeFile(_XE_PATH_ . 'files/_debug_db_query.php');
		FileHandler::removeFile(_XE_PATH_ . 'files/_slowlog_query.php');
		FileHandler::removeFile(_XE_PATH_ . 'files/_slowlog_trigger.php');
		FileHandler::removeFile(_XE_PATH_ . 'files/_slowlog_addon.php');
		FileHandler::removeFile(_XE_PATH_ . 'files/_slowlog_widget.php');

		$oModuleModel = getModel('module');
		$module_list = $oModuleModel->getModuleList();

		// call recompileCache for each module
		foreach($module_list as $module)
		{
			$oModule = NULL;
			$oModule = getClass($module->module);
			if(method_exists($oModule, 'recompileCache'))
			{
				$oModule->recompileCache();
			}
		}

		// remove cache
		$truncated = array();
		$oObjectCacheHandler = CacheHandler::getInstance('object');
		$oTemplateCacheHandler = CacheHandler::getInstance('template');

		if($oObjectCacheHandler->isSupport())
		{
			$truncated[] = $oObjectCacheHandler->truncate();
		}

		if($oTemplateCacheHandler->isSupport())
		{
			$truncated[] = $oTemplateCacheHandler->truncate();
		}

		if(count($truncated) && in_array(FALSE, $truncated))
		{
			return new BaseObject(-1, 'msg_self_restart_cache_engine');
		}

		// remove cache dir
		$tmp_cache_list = FileHandler::readDir('./files', '/(^cache_[0-9]+)/');
		if($tmp_cache_list)
		{
			foreach($tmp_cache_list as $tmp_dir)
			{
				if($tmp_dir)
				{
					FileHandler::removeDir('./files/' . $tmp_dir);
				}
			}
		}

		// remove duplicate indexes (only for CUBRID)
		$db_type = Context::getDBType();
		if($db_type == 'cubrid')
		{
			$db = DB::getInstance();
			$db->deleteDuplicateIndexes();
		}

		$this->setMessage('success_updated');
	}

	/**
	 * Logout
	 * @return void
	 */
	function procAdminLogout()
	{
		if(!Security::checkLogoutRequest()) return $this->showLogoutConfirmation('procAdminLogout');
		$oMemberController = getController('member');
		$output = $oMemberController->procMemberLogout();
		if(!$output->toBool()) return $output;

		header('Location: ' . getNotEncodedUrl('', 'module', 'admin'));
	}

	public function procAdminInsertDefaultDesignInfo()
	{
		$vars = Context::getRequestVars();
		if(!$vars->site_srl)
		{
			$vars->site_srl = 0;
		}

		// create a DesignInfo file
		$output = $this->updateDefaultDesignInfo($vars);
		return $this->setRedirectUrl(Context::get('error_return_url'), $output);
	}

	public function updateDefaultDesignInfo($vars)
	{
		$siteDesignPath = _XE_PATH_ . 'files/site_design/';

		$vars->module_skin = json_decode($vars->module_skin);
		$oModuleModel = getModel('module');

		if(!is_dir($siteDesignPath))
		{
			FileHandler::makeDir($siteDesignPath);
		}

		$siteDesignFile = _XE_PATH_ . 'files/site_design/design_' . $vars->site_srl . '.php';

		$layoutTarget = 'layout_srl';
		$skinTarget = 'skin';

		if($vars->target_type == 'M')
		{
			$layoutTarget = 'mlayout_srl';
			$skinTarget = 'mskin';
		}

		if(is_readable($siteDesignFile))
		{
			include($siteDesignFile);
		}
		else
		{
			$designInfo = new stdClass();
		}

		$layoutSrl = (!$vars->layout_srl) ? 0 : $vars->layout_srl;

		$designInfo->{$layoutTarget} = $layoutSrl;

		foreach($vars->module_skin as $moduleName => $skinName)
		{
			// Site Design also submits the page defaults for these two types without skins.
			if($moduleName === 'WIDGET' || $moduleName === 'OUTSIDE')
			{
				continue;
			}
			if($moduleName == 'ARTICLE')
			{
				$moduleName = 'page';
			}

			if($skinName === NULL || $skinName === '') continue;
			if(!$oModuleModel->isModuleSkin($moduleName, $skinName, $vars->target_type))
			{
				return new BaseObject(-1, 'msg_invalid_request');
			}
			if(!isset($designInfo->module->{$moduleName})) $designInfo->module->{$moduleName} = new stdClass();
			$designInfo->module->{$moduleName}->{$skinTarget} = $skinName;
		}

		$this->makeDefaultDesignFile($designInfo, $vars->site_srl);

		return new BaseObject();
	}

	function makeDefaultDesignFile($designInfo, $site_srl = 0)
	{
		$buff = array();
		$buff[] = '<?php if(!defined("__XE__")) exit();';
		$buff[] = '$designInfo = new stdClass;';

		if($designInfo->layout_srl)
		{
			$buff[] = sprintf('$designInfo->layout_srl = %s; ', $designInfo->layout_srl);
		}

		if($designInfo->mlayout_srl)
		{
			$buff[] = sprintf('$designInfo->mlayout_srl = %s;', $designInfo->mlayout_srl);
		}

		$buff[] = '$designInfo->module = new stdClass;';

		foreach($designInfo->module as $moduleName => $skinInfo)
		{
			$buff[] = sprintf('$designInfo->module->%s = new stdClass;', $moduleName);
			foreach($skinInfo as $target => $skinName)
			{
				$buff[] = sprintf('$designInfo->module->%s->%s = %s;', $moduleName, $target, var_export($skinName, true));
			}
		}

		$siteDesignFile = _XE_PATH_ . 'files/site_design/design_' . $site_srl . '.php';
		FileHandler::writeFile($siteDesignFile, implode(PHP_EOL, $buff));
	}

	/**
	 * Toggle favorite
	 * @return void
	 */
	function procAdminToggleFavorite()
	{
		$siteSrl = Context::get('site_srl');
		$moduleName = Context::get('module_name');

		// check favorite exists
		$oModel = getAdminModel('admin');
		$output = $oModel->isExistsFavorite($siteSrl, $moduleName);
		if(!$output->toBool())
		{
			return $output;
		}

		// if exists, delete favorite
		if($output->get('result'))
		{
			$favoriteSrl = $output->get('favoriteSrl');
			$output = $this->_deleteFavorite($favoriteSrl);
			$result = 'off';
		}
		// if not exists, insert favorite
		else
		{
			$output = $this->_insertFavorite($siteSrl, $moduleName);
			$result = 'on';
		}

		if(!$output->toBool())
		{
			return $output;
		}

		$this->add('result', $result);

		return $this->setRedirectUrl(Context::get('error_return_url'), $output);
	}

	/**
	 * Cleanning favorite
	 * @return BaseObject
	 */
	function cleanFavorite()
	{
		$oModel = getAdminModel('admin');
		$output = $oModel->getFavoriteList();
		if(!$output->toBool())
		{
			return $output;
		}

		$favoriteList = $output->get('favoriteList');
		if(!$favoriteList)
		{
			return new BaseObject();
		}

		$deleteTargets = array();
		foreach($favoriteList as $favorite)
		{
			if($favorite->type == 'module')
			{
				$modulePath = _XE_PATH_ . 'modules/' . $favorite->module;
				if(!is_dir($modulePath))
				{
					$deleteTargets[] = $favorite->admin_favorite_srl;
				}
			}
		}

		if(!count($deleteTargets))
		{
			return new BaseObject();
		}

		$args = new stdClass();
		$args->admin_favorite_srls = $deleteTargets;
		$output = executeQuery('admin.deleteFavorites', $args);
		if(!$output->toBool())
		{
			return $output;
		}

		return new BaseObject();
	}

	/**
	 * Enviroment gathering agreement
	 * @return void
	 */
	function procAdminEnviromentGatheringAgreement()
	{
		$isAgree = Context::get('is_agree');
		if($isAgree == 'true')
		{
			$_SESSION['enviroment_gather'] = 'Y';
		}
		else
		{
			$_SESSION['enviroment_gather'] = 'N';
		}

		$redirectUrl = getNotEncodedUrl('', 'module', 'admin');
		$this->setRedirectUrl($redirectUrl);
	}

	/**
	 * Admin config update
	 * @return void
	 */
	function procAdminUpdateConfig()
	{
		$adminTitle = Context::get('adminTitle');
		$file = Context::get('adminLogo');

		$oModuleModel = getModel('module');
		$oAdminConfig = $oModuleModel->getModuleConfig('admin');

		if(!is_object($oAdminConfig))
		{
			$oAdminConfig = new stdClass();
		}

		if($file['tmp_name'])
		{
			$target_path = 'files/attach/images/admin/';
			FileHandler::makeDir($target_path);

			// Get file information
			list($width, $height, $type, $attrs) = @getimagesize($file['tmp_name']);
			if($type == 3)
			{
				$ext = 'png';
			}
			elseif($type == 2)
			{
				$ext = 'jpg';
			}
			else
			{
				$ext = 'gif';
			}

			$target_filename = sprintf('%s%s.%s.%s', $target_path, 'adminLogo', date('YmdHis'), $ext);
			@move_uploaded_file($file['tmp_name'], $target_filename);

			$oAdminConfig->adminLogo = $target_filename;
		}
		if($adminTitle)
		{
			$oAdminConfig->adminTitle = strip_tags($adminTitle);
		}
		else
		{
			unset($oAdminConfig->adminTitle);
		}

		if($oAdminConfig)
		{
			$oModuleController = getController('module');
			$oModuleController->insertModuleConfig('admin', $oAdminConfig);
		}

		$this->setMessage('success_updated', 'info');

		$returnUrl = Context::get('success_return_url') ? Context::get('success_return_url') : getNotEncodedUrl('', 'module', 'admin', 'act', 'dispAdminSetup');
		$this->setRedirectUrl($returnUrl);
	}

	/**
	 * Admin logo delete
	 * @return void
	 */
	function procAdminDeleteLogo()
	{
		$oModuleModel = getModel('module');
		$oAdminConfig = $oModuleModel->getModuleConfig('admin');

		FileHandler::removeFile(_XE_PATH_ . $oAdminConfig->adminLogo);
		unset($oAdminConfig->adminLogo);

		$oModuleController = getController('module');
		$oModuleController->insertModuleConfig('admin', $oAdminConfig);

		$this->setMessage('success_deleted', 'info');

		$returnUrl = Context::get('success_return_url') ? Context::get('success_return_url') : getNotEncodedUrl('', 'module', 'admin', 'act', 'dispAdminSetup');
		$this->setRedirectUrl($returnUrl);
	}

	/**
	 * Insert favorite
	 * @return object query result
	 */
	function _insertFavorite($siteSrl, $module, $type = 'module')
	{
		$args = new stdClass();
		$args->adminFavoriteSrl = getNextSequence();
		$args->site_srl = $siteSrl;
		$args->module = $module;
		$args->type = $type;
		$output = executeQuery('admin.insertFavorite', $args);
		return $output;
	}

	/**
	 * Delete favorite
	 * @return object query result
	 */
	function _deleteFavorite($favoriteSrl)
	{
		$args = new stdClass();
		$args->admin_favorite_srl = $favoriteSrl;
		$output = executeQuery('admin.deleteFavorite', $args);
		return $output;
	}

	/**
	 * Delete all favorite
	 * @return object query result
	 */
	function _deleteAllFavorite()
	{
		$args = new stdClass;
		$output = executeQuery('admin.deleteAllFavorite', $args);
		return $output;
	}

	/**
	 * Remove admin icon
	 * @return object|void
	 */
	function procAdminRemoveIcons()
	{

		$site_info = Context::get('site_module_info');
		$virtual_site = '';
		if($site_info->site_srl) 
		{
			$virtual_site = $site_info->site_srl . '/';
		}

		$iconname = Context::get('iconname');
		$file_exist = FileHandler::readFile(_XE_PATH_ . 'files/attach/xeicon/' . $virtual_site . $iconname);
		if($file_exist)
		{
			@FileHandler::removeFile(_XE_PATH_ . 'files/attach/xeicon/' . $virtual_site . $iconname);
		}
		else
		{
			return new BaseObject(-1, 'fail_to_delete');
		}
		$this->setMessage('success_deleted');
	}

	function procAdminUpdateSitelock()
	{
		$vars = Context::getRequestVars();
		$oInstallController = getController('install');

		$db_info = Context::getDBInfo();

		$db_info->use_sitelock = ($vars->use_sitelock) ? $vars->use_sitelock : 'N';
		$db_info->sitelock_title = $vars->sitelock_title;
		$db_info->sitelock_message = $vars->sitelock_message;

		$whitelist = $vars->sitelock_whitelist;
		$whitelist = preg_replace("/[\r|\n|\r\n]+/",",",$whitelist);
		$whitelist = preg_replace("/\s+/","",$whitelist);
		if(preg_match('/(<\?|<\?php|\?>)/xsm', $whitelist))
		{
			$whitelist = '';
		}
		$whitelist .= ',127.0.0.1,' . $_SERVER['REMOTE_ADDR'];
		$whitelist = explode(',',trim($whitelist, ','));
		$whitelist = array_unique($whitelist);

		if(!IpFilter::validate($whitelist)) {
			return new BaseObject(-1, 'msg_invalid_ip');
		}

		$db_info->sitelock_whitelist = $whitelist;

		$oInstallController = getController('install');
		if(!$oInstallController->makeConfigFile())
		{
			return new BaseObject(-1, 'msg_invalid_request');
		}

		if(!in_array(Context::getRequestMethod(), array('XMLRPC','JSON')))
		{
			$returnUrl = Context::get('success_return_url');
			if(!$returnUrl) $returnUrl = getNotEncodedUrl('', 'act', 'dispAdminConfigGeneral');
			header('location:' . $returnUrl);
			return;
		}
	}

	function procAdminUpdateEmbedWhitelist()
	{
		$vars = Context::getRequestVars();

		$db_info = Context::getDBInfo();

		$white_object = $vars->embed_white_object;
		$white_object = preg_replace("/[\r\n|\r|\n]+/", '|@|', $white_object);
		$white_object = preg_replace("/[\s\'\"]+/", '', $white_object);
		$white_object = explode('|@|', $white_object);
		$white_object = array_unique($white_object);

		$white_iframe = $vars->embed_white_iframe;
		$white_iframe = preg_replace("/[\r\n|\r|\n]+/", '|@|', $white_iframe);
		$white_iframe = preg_replace("/[\s\'\"]+/", '', $white_iframe);
		$white_iframe = explode('|@|', $white_iframe);
		$white_iframe = array_unique($white_iframe);

		$whitelist = new stdClass;
		$whitelist->object = $white_object;
		$whitelist->iframe = $white_iframe;

		$db_info->embed_white_object = $white_object;
		$db_info->embed_white_iframe = $white_iframe;

		$oInstallController = getController('install');
		if(!$oInstallController->makeConfigFile())
		{
			return new BaseObject(-1, 'msg_invalid_request');
		}

		require_once(_XE_PATH_ . 'classes/security/EmbedFilter.class.php');
		$oEmbedFilter = EmbedFilter::getInstance();
		$oEmbedFilter->_makeWhiteDomainList($whitelist);

		if(!in_array(Context::getRequestMethod(), array('XMLRPC','JSON')))
		{
			$returnUrl = Context::get('success_return_url');
			if(!$returnUrl) $returnUrl = getNotEncodedUrl('', 'act', 'dispAdminConfigGeneral');
			header('location:' . $returnUrl);
			return;
		}
	}

}
/* End of file admin.admin.controller.php */
/* Location: ./modules/admin/admin.admin.controller.php */
