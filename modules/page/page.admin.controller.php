<?php
/* Copyright (C) XEHub <https://www.xehub.io> */
/**
 * @class  pageAdminController
 * @author XEHub (developers@xpressengine.com)
 * @brief page of the module admin controller class
 */
class pageAdminController extends page
{
	/**
	 * @brief Initialization
	 */
	function init()
	{
	}

	/**
	 * @brief Add a Page
	 */
	function procPageAdminInsert()
	{
		return $this->savePage(false);
	}

	/** Insert and update have different authorization and immutable fields. */
	protected function savePage($update)
	{
		// Create model/controller object of the module module
		$oModuleController = getController('module');
		$oModuleModel = getModel('module');
		// Set board module
		$args = Context::getRequestVars();
		$allowed = array('module_srl', 'module_category_srl', 'site_srl', 'page_type',
			'page_name', 'browser_title', 'description', 'layout_srl', 'mlayout_srl',
			'use_mobile', 'skin', 'mskin', 'path', 'mpath', 'opage_proc_php',
			'opage_proc_tpl', 'page_caching_interval');
		foreach($args as $key => $value)
		{
			if(trim($key) !== (string)$key) return new BaseObject(-1, 'msg_invalid_request');
			if(!in_array($key, $allowed, true)) unset($args->{$key});
			else if(!is_scalar($value) && $value !== null) return new BaseObject(-1, 'msg_invalid_request');
		}
		$logged_info = Context::get('logged_info');
		if(!Context::get('is_logged') || empty($logged_info->member_srl)) return new BaseObject(-1, 'msg_not_permitted');
		if($update)
		{
			if(!isset($args->module_srl) || !is_scalar($args->module_srl) || !preg_match('/^[1-9][0-9]*$/D', (string)$args->module_srl)) return new BaseObject(-1, 'msg_invalid_request');
			$module_info = $oModuleModel->getModuleInfoByModuleSrl($args->module_srl);
			if(!$module_info || $module_info->module !== 'page') return new BaseObject(-1, 'msg_invalid_request');
			if(!empty($this->origin_module_info->module_srl) && (string)$this->origin_module_info->module_srl !== (string)$module_info->module_srl) return new BaseObject(-1, 'msg_invalid_request');
			$grant = $oModuleModel->getGrant($module_info, $logged_info);
			if(empty($grant->access) || empty($grant->manager)) return new BaseObject(-1, 'msg_not_permitted');
			if($logged_info->is_admin !== 'Y' && !$this->_isPageSourceKept($args, $module_info)) return new BaseObject(-1, 'msg_not_permitted');
			$args->page_type = $module_info->page_type;
			if($logged_info->is_admin !== 'Y')
			{
				$args->page_name = $module_info->mid;
				foreach(array('path', 'mpath', 'opage_proc_php', 'opage_proc_tpl') as $field)
				{
					$args->{$field} = isset($module_info->{$field}) ? $module_info->{$field} : '';
				}
			}
		}
		else
		{
			if(!empty($args->module_srl)) return new BaseObject(-1, 'msg_invalid_request');
			$site_info = Context::get('site_module_info');
			$site_srl = isset($site_info->site_srl) ? $site_info->site_srl : 0;
			if($logged_info->is_admin !== 'Y')
			{
				if(!$oModuleModel->isSiteAdmin($logged_info, $site_srl)) return new BaseObject(-1, 'msg_not_permitted');
				$args->site_srl = $site_srl;
				if(!$this->_isPageSourceKept($args, new stdClass())) return new BaseObject(-1, 'msg_not_permitted');
			}
			unset($args->module_srl);
		}
		if(empty($args->page_type)) $args->page_type = 'WIDGET';
		if(!in_array($args->page_type, array('WIDGET', 'ARTICLE', 'OUTSIDE'), true)) return new BaseObject(-1, 'msg_invalid_request');
		if(!isset($args->page_name) || !is_scalar($args->page_name)) return new BaseObject(-1, 'msg_invalid_request');
		foreach(array('browser_title', 'description') as $field)
		{
			if(isset($args->{$field}))
			{
				if(!is_scalar($args->{$field})) return new BaseObject(-1, 'msg_invalid_request');
				$args->{$field} = htmlspecialchars((string)$args->{$field}, ENT_QUOTES, 'UTF-8', false);
			}
		}
		// Extra-variable storage trims field names. Only accept the names checked here.
		foreach($args as $key => $val)
		{
			if(trim($key) !== (string)$key) return new BaseObject(-1, 'msg_invalid_request');
		}
		$args->module = 'page';
		$args->mid = $args->page_name;	//because if mid is empty in context, set start page mid
		$args->path = isset($args->path) ? $args->path : '';
		$args->mpath = isset($args->mpath) ? $args->mpath : '';
		$args->opage_proc_php = isset($args->opage_proc_php) ? $args->opage_proc_php : 'N';
		$args->opage_proc_tpl = isset($args->opage_proc_tpl) ? $args->opage_proc_tpl : 'N';
		if ($args->opage_proc_tpl === 'Y')
		{
			$args->opage_proc_php = 'Y';
		}
		unset($args->page_name);

		if($args->use_mobile != 'Y') $args->use_mobile = '';
		if($update)
		{
			foreach($args as $key=>$val)
			{
				if(!in_array($key, array('module', 'module_srl', 'site_srl', 'page_type'), true)) $module_info->{$key} = $val;
			}
			$args = $module_info;
		}

		if(empty($args->page_type)) $args->page_type = 'WIDGET';
		if(!in_array($args->page_type, array('WIDGET', 'ARTICLE', 'OUTSIDE'), true)) return new BaseObject(-1, 'msg_invalid_request');
		switch ($args->page_type)
		{
			case 'WIDGET' :
				{
					unset($args->skin);
					unset($args->mskin);
					unset($args->path);
					unset($args->mpath);
					break;
				}
			case 'ARTICLE' :
				{
					unset($args->page_caching_interval);
					unset($args->path);
					unset($args->mpath);
					break;
				}
			case 'OUTSIDE' :
				{
					if (!self::_isAllowedExternalPath($args->path))
					{
						$this->setError(-1);
						$this->setMessage('msg_invalid_opage_pc_path');
						$this->setRedirectUrl(Context::get('success_return_url'));
						return;
					}
					if (!self::_isAllowedExternalPath($args->mpath))
					{
						$this->setError(-1);
						$this->setMessage('msg_invalid_opage_mobile_path');
						$this->setRedirectUrl(Context::get('success_return_url'));
						return;
					}
					unset($args->skin);
					unset($args->mskin);
					break;
				}
		}
		// Insert/update depending on module_srl
		if(!$update)
		{
			$output = $oModuleController->insertModule($args);
			$msg_code = 'success_registed';
		}
		else
		{
			$output = $oModuleController->updateModule($args);
			$msg_code = 'success_updated';
		}

		if(!$output->toBool()) return $output;
		if($update && $args->page_type === 'OUTSIDE')
		{
			$pattern = FileHandler::getRealPath(sprintf('./files/cache/opage/%d.*.php', $args->module_srl));
			foreach((array)glob($pattern) as $cache_file)
			{
				if($cache_file) FileHandler::removeFile($cache_file);
			}
		}

		$this->add("page", Context::get('page'));
		$this->add('module_srl',$output->get('module_srl'));
		$this->setMessage($msg_code);

		$returnUrl = Context::get('success_return_url') ? Context::get('success_return_url') : getNotEncodedUrl('', 'module', 'admin', 'module_srl', $output->get('module_srl'), 'act', 'dispPageAdminInfo');
		$this->setRedirectUrl($returnUrl);
	}

	/**
	 * @brief Check that the request keeps the type and the paths of the page. A new page has no path
	 */
	private function _isPageSourceKept($args, $module_info)
	{
		foreach($args as $key => $val)
		{
			// Names are trimmed when they are saved, and some databases cut them at a character they do not know
			if(preg_match('/[^\x21-\x7e]/', $key)) return FALSE;

			$name = strtolower($key);
			if(!in_array($name, array('path', 'mpath', 'opage_proc_php', 'opage_proc_tpl'), true)
				&& ($name != 'page_type' || empty($module_info->module_srl))) continue;
			$stored = isset($module_info->{$name}) ? (string)$module_info->{$name} : '';
			if(in_array($name, array('opage_proc_php', 'opage_proc_tpl'), true) && $stored === '') $stored = 'N';
			if($key !== $name || !is_scalar($val) || trim($val) !== $stored) return FALSE;
		}
		return TRUE;
	}

	/**
	 * @brief Page Modify
	 */
	function procPageAdminUpdate()
	{
		return $this->savePage(true);
	}

	function putDocumentsInPageToArray($target, &$array)
	{
		if(!$target) return;
		preg_match_all('!<img hasContent="true" ([^>]+)!is', $target, $matches);
		$pattern = '!document_srl="(\d+)"!';
		foreach($matches[1] as $match)
		{
			$match2 = null;
			preg_match($pattern, $match, $match2);
			if(count($match2))
			{
				$array[(int)$match2[1]] = 1;
			}
		}
	}

	/**
	 * @brief Save page edits
	 */
	function procPageAdminInsertContent()
	{
		$module_srl = Context::get('module_srl');
		$content = Context::get('content');
		$mcontent = Context::get('mcontent');
		$type = Context::get('type');
		$module_info = $this->getManagedPageInfo($module_srl);
		if($module_info instanceof BaseObject) return $module_info;
		if($module_info->page_type !== 'WIDGET' || ($content !== null && !is_string($content)) || ($mcontent !== null && !is_string($mcontent)))
		{
			return new BaseObject(-1, 'msg_invalid_request');
		}
		if($type == "mobile")
		{
			if(!$mcontent) $mcontent = '';
			$module_info->mcontent = $mcontent;
		}
		else
		{
			if(!isset($content)) $content ='';
			$module_info->content = $content;
		}

		$document_srls = array();
		$this->putDocumentsInPageToArray($module_info->content, $document_srls);
		$this->putDocumentsInPageToArray($module_info->mcontent, $document_srls);

		$oDocumentModel = getModel('document');
		$oDocumentController = getController('document');
		$obj = new stdClass();
		$obj->module_srl = $module_srl;
		$obj->list_count = 99999999;
		$output = $oDocumentModel->getDocumentList($obj);
		if(!empty($output->data))
		{
			foreach($output->data as $document)
			{
				if($document_srls[$document->document_srl]) continue;
				$oDocumentController->deleteDocument($document->document_srl, true);
			}
		}
		// Creates an object of the controller module module
		$oModuleController = getController('module');
		// Save
		$output = $oModuleController->updateModule($module_info);
		if(!$output->toBool()) return $output;
		// On the page, change the validity status of the attached file
		$oFileController = getController('file');
		$oFileController->setFilesValid($module_info->module_srl);

		$this->add("module_srl", $module_info->module_srl);
		$this->add("page", Context::get('page'));
		$this->add("mid", $module_info->mid);
		$this->setMessage($msg_code);

		// Create cache file
		$this->procPageAdminRemoveWidgetCache();
	}

	/**
	 * @brief Delete page
	 */
	function procPageAdminDelete()
	{
		$module_srl = Context::get('module_srl');
		$module_info = $this->getManagedPageInfo($module_srl);
		if($module_info instanceof BaseObject) return $module_info;
		// Get an original
		$oModuleController = getController('module');
		$output = $oModuleController->deleteModule($module_srl);
		if(!$output->toBool()) return $output;

		$this->add('module','page');
		$this->add('page',Context::get('page'));
		$this->setMessage('success_deleted');

		$returnUrl = Context::get('success_return_url') ? Context::get('success_return_url') : getNotEncodedUrl('', 'module', 'admin', 'act', 'dispPageAdminContent');
		$this->setRedirectUrl($returnUrl);
	}

	/**
	 * @brief Additional pages of basic information
	 */
	function procPageAdminInsertConfig()
	{
		// Get the basic information
		$args = Context::getRequestVars();
		// Insert by creating the module Controller object
		$oModuleController = getController('module');
		$output = $oModuleController->insertModuleConfig('page',$args);
		return $output;
	}

	/**
	 * @brief Upload attachments
	 */
	function procUploadFile()
	{
		// Basic variables setting
		$upload_target_srl = Context::get('upload_target_srl');
		$module_srl = Context::get('module_srl');
		// Create the controller object file class
		$oFileController = getController('file');
		$output = $oFileController->insertFile($module_srl, $upload_target_srl);
		// Attachment to the output of the list, java script
		$oFileController->printUploadedFileList($upload_target_srl);
	}

	/**
	 * @brief Delete the attachment
	 * Delete individual files in the editor using
	 */
	function procDeleteFile()
	{
		// Basic variable setting(upload_target_srl and module_srl set)
		$upload_target_srl = Context::get('upload_target_srl');
		$module_srl = Context::get('module_srl');
		$file_srl = Context::get('file_srl');
		// Create the controller object file class
		$oFileController = getController('file');
		if($file_srl) $output = $oFileController->deleteFile($file_srl, $this->grant->manager);
		// Attachment to the output of the list, java script
		$oFileController->printUploadedFileList($upload_target_srl);
	}

	/**
	 * @brief Clear widget cache files of the specified page
	 */
	function procPageAdminRemoveWidgetCache()
	{
		$module_srl = Context::get('module_srl');
		$module_info = $this->getManagedPageInfo($module_srl);
		if($module_info instanceof BaseObject) return $module_info;

		$content = $module_info->content;

		// widget controller re-run of the cache files
		$oWidgetController = getController('widget');
		$oWidgetController->recompileWidget($content);

		$expiry_failed = FALSE;
		if($module_info->page_type == 'WIDGET' || $module_info->page_type == 'OUTSIDE')
		{
			$path = _XE_PATH_ . 'files/cache/' . ($module_info->page_type == 'OUTSIDE' ? 'opage/' : 'page/');
			$prefix = (int)$module_info->module_srl . '.';
			foreach(FileHandler::readDir($path, '/^' . preg_quote($prefix, '/') . '/') as $suffix)
			{
				// Force a refresh but retain the last successful remote response on failure.
				if($module_info->page_type == 'OUTSIDE'
					&& preg_match('/\.remote\.[a-f0-9]{64}\.cache\.php$/', $suffix))
				{
					$file = $path . $prefix . $suffix;
					if(is_file($file) && !@touch($file, 1))
					{
						$expiry_failed = TRUE;
					}
					continue;
				}
				FileHandler::removeFile($path . $prefix . $suffix);
			}
		}

		$oCacheHandler = CacheHandler::getInstance('object', null, true);
		if($oCacheHandler->isSupport())
		{
			$object_key = 'mid_info:' . $module_info->module_srl;
			$cache_key = $oCacheHandler->getGroupKey('site_and_module', $object_key);
			$oCacheHandler->delete($cache_key);
		}

		if($expiry_failed)
		{
			return new BaseObject(-1, 'msg_external_page_expiry_failed');
		}
	}

	function procPageAdminArticleDocumentInsert()
	{
		$oDocumentModel = getModel('document');
		$oDocumentController = getController('document');

		$logged_info = Context::get('logged_info');

		$oModuleModel = getModel('module');
		$grant = $oModuleModel->getGrant($this->module_info, $logged_info);

		if(!$grant->manager)
		{
			return new BaseObject(-1, 'msg_not_permitted');
		}
		if($this->module_info->module !== 'page' || $this->module_info->page_type !== 'ARTICLE')
		{
			return new BaseObject(-1, 'msg_invalid_request');
		}

		$obj = Context::getRequestVars();
		$obj->module_srl = $this->module_info->module_srl;
		$obj->is_notice = 'N';
		unset($obj->extra_vars);

		settype($obj->title, "string");
		if($obj->title == '') $obj->title = cut_str(strip_tags($obj->content),20,'...');
		//그래도 없으면 Untitled
		if($obj->title == '') $obj->title = 'Untitled';

		$document_srl = $obj->document_srl;

		// 이미 존재하는 글인지 체크
		$oDocument = $oDocumentModel->getDocument($obj->document_srl);

		$bAnonymous = false;
		$target = ($obj->ismobile == 'Y') ? 'mdocument_srl' : 'document_srl';

		// 이미 존재하는 경우 수정
		if($oDocument->isExists() && $oDocument->document_srl == $obj->document_srl) 
		{
			if((string)$oDocument->get('module_srl') !== (string)$this->module_info->module_srl || !$oDocument->isGranted())
			{
				return new BaseObject(-1, 'msg_not_permitted');
			}
			$output = $oDocumentController->updateDocument($oDocument, $obj);
			$msg_code = 'success_updated';
		}
		else
		{
			// 그렇지 않으면 신규 등록
			$output = $oDocumentController->insertDocument($obj, $bAnonymous);
			$msg_code = 'success_registed';
			$document_srl = $output->get('document_srl');
		}

		if(!isset($this->module_info->{$target}) || (isset($this->module_info->{$target}) && $this->module_info->{$target} !== $document_srl))
		{
			$oModuleController = getController('module');
			// $this->module_info also has the skin settings, which must not be saved as the settings of the page
			$oModuleModel = getModel('module');
			$module_info = $oModuleModel->getModuleInfoByModuleSrl($this->module_info->module_srl);
			$module_info->{$target} = $document_srl;
			$oModuleController->updateModule($module_info);
		}

		// 오류 발생시 멈춤
		if(!$output->toBool()) return $output;

		// 결과를 리턴
		$this->add('mid', Context::get('mid'));
		$this->add('document_srl', $output->get('document_srl'));
		$this->add('is_mobile', $obj->ismobile);

		// 성공 메세지 등록
		$this->setMessage($msg_code);
	}

	protected static function _isAllowedExternalPath($path)
	{
		return self::resolveExternalPath($path) !== false;
	}
}
/* End of file page.admin.controller.php */
/* Location: ./modules/page/page.admin.controller.php */
