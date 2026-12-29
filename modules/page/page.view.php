<?php
/* Copyright (C) XEHub <https://www.xehub.io> */
/**
 * @class  pageView
 * @author XEHub (developers@xpressengine.com)
 * @brief page view class of the module
 */
class pageView extends page
{
	public $module_srl = 0;
	public $list_count = 20;
	public $page_count = 10;
	public $cache_file = null;
	public $interval = 0;
	public $path = '';
	public $proc_php = false;
	public $proc_tpl = false;

	/**
	 * @brief Initialization
	 */
	function init()
	{
		// Get a template path (page in the administrative template tpl putting together)
		$this->setTemplatePath($this->module_path.'tpl');

		if ($this->module_info->page_type === 'WIDGET')
		{
			$this->interval = (int)(isset($this->module_info->page_caching_interval) ? $this->module_info->page_caching_interval : 0);
			$this->cache_file = vsprintf('%sfiles/cache/page/%d.%s.%s.%s.cache.php', array(
				_XE_PATH_,
				$this->module_info->module_srl,
				Context::getLangType(),
				Context::getSslStatus(),
				$this instanceof pageMobile ? 'm' : 'pc',
			));
		}

		if ($this->module_info->module === 'page' && $this->module_info->page_type === 'OUTSIDE')
		{		
			$this->interval = (int)(isset($this->module_info->page_caching_interval) ? $this->module_info->page_caching_interval : 0);
			$source = $this instanceof pageMobile ? 'mpath' : 'path';
			$this->path = isset($this->module_info->{$source}) ? $this->module_info->{$source} : '';
			$this->proc_php = (isset($this->module_info->opage_proc_php) && $this->module_info->opage_proc_php === 'N') ? false : true;
			$this->proc_tpl = (isset($this->module_info->opage_proc_tpl) && $this->module_info->opage_proc_tpl === 'Y') ? true : false;
			$this->cache_file = vsprintf('%sfiles/cache/opage/%d.%s.%s.%s.%s.cache.php', array(
				_XE_PATH_,
				$this->module_info->module_srl,
				Context::getSslStatus(),
				$this->proc_php ? 'php' : 'nophp',
				$this->proc_tpl ? 'tpl' : 'notpl',
				$this instanceof pageMobile ? 'm' : 'pc',
			));
		}
	}

	/**
	 * @brief General request output
	 */
	function dispPageIndex()
	{
		// Variables used in the template Context:: set()
		if ($this->module_srl)
		{
			Context::set('module_srl', $this->module_srl);
		}

		// Kick out anyone who tries to exploit RVE-2022-2.
		foreach (Context::getRequestVars() as $key => $val)
		{
			if (preg_match('/[\{\}\(\)<>\$\'"]/', $key) || preg_match('/[\{\}\(\)<>\$\'"]/', $val))
			{
				return new BaseObject(-1, 'msg_invalid_request');
			}
		}

		// Get page content according to page type.
		$page_type_name = strtolower($this->module_info->page_type);
		if (!in_array($page_type_name, array('widget', 'article', 'outside')))
		{
			$page_type_name = 'widget';
		}
		$method = '_get' . ucfirst($page_type_name) . 'Content';
		$page_content = $this->{$method}();

		Context::set('module_info', $this->module_info);
		Context::set('page_content', $page_content);

		$this->setTemplatePath($this->module_path . 'tpl');
		$this->setTemplateFile($this instanceof pageMobile ? 'mobile' : 'content');
	}

	function _getWidgetContent()
	{
		if ($this instanceof pageMobile)
		{
			$page_content = $this->module_info->mcontent ?: $this->module_info->content;
		}
		else
		{
			$page_content = $this->module_info->content;
		}

		if ($this->interval > 0)
		{
			if (!file_exists($this->cache_file) || !filesize($this->cache_file))
			{
				$mtime = 0;
			}
			else
			{
				$mtime = filemtime($this->cache_file);
			}

			if($mtime && $mtime + ($this->interval * 60) > $_SERVER['REQUEST_TIME'])
			{
				$page_content = FileHandler::readFile($this->cache_file); 
				$page_content = str_replace('<!--#Meta:', '<!--Meta:', $page_content);
			}
			else
			{
				$oWidgetController = getController('widget');
				$page_content = $oWidgetController->transWidgetCode($page_content);
				FileHandler::writeFile($this->cache_file, $page_content);
			}
		}
		else
		{
			if (file_exists($this->cache_file))
			{
				FileHandler::removeFile($this->cache_file);
			}
		}

		return $page_content;
	}

	function _getArticleContent()
	{
		$oTemplate = &TemplateHandler::getInstance();

		$oDocumentModel = getModel('document');
		$oDocument = $oDocumentModel->getDocument(0, true);

		if($this->module_info->document_srl)
		{
			$document_srl = $this->module_info->document_srl;
			$oDocument->setDocument($document_srl);
			Context::set('document_srl', $document_srl);
		}
		Context::set('oDocument', $oDocument);

		if ($this->module_info->skin)
		{
			$templatePath = (sprintf($this->module_path.'skins/%s', $this->module_info->skin));
		}
		else
		{
			$templatePath = ($this->module_path.'skins/default');
		}

		$page_content = $oTemplate->compile($templatePath, 'content');

		return $page_content;
	}

	function _getOutsideContent()
	{
		$path = self::resolveExternalPath($this->path);
		if($path === false || $path === '') return '';
		if(preg_match('!^https?://!i', $path)) return $this->getHtmlPage($path, $this->interval, $this->cache_file);
		return $this->executeFile($path, $this->interval, $this->cache_file);
	}

	/**
	 * @brief Save the file and return if a file is requested by http
	 */
	function getHtmlPage($path, $caching_interval, $cache_file)
	{
		// Only reuse a successful response for this exact source and page variant.
		$cache_file = FileHandler::getRealPath($cache_file);
		$directory = dirname($cache_file);
		$slot = basename($cache_file, '.cache.php');
		$cache_file = $directory . '/' . $slot . '.remote.' . hash('sha256', $path) . '.cache.php';
		$content = $this->readRemotePage($cache_file, $caching_interval);

		if($content === FALSE)
		{
			// A single writer per page variant. Never wait for another HTTP request.
			$lock = FileHandler::makeDir($directory) ? @fopen($directory . '/remote.' . $slot . '.lock', 'c') : FALSE;
			$busy = 0;
			$writer = $lock && @flock($lock, LOCK_EX | LOCK_NB, $busy);
			if($writer || $busy)
			{
				// Recheck freshness after locking. Only a competing reader may reuse expired content here.
				FileHandler::clearStatCache($cache_file);
				$content = $this->readRemotePage($cache_file, $caching_interval, $busy);
			}
			if($content === FALSE)
			{
				$content = FileHandler::getRemoteResource($path);
				if(!is_string($content))
				{
					$content = $this->readRemotePage($cache_file, $caching_interval, TRUE);
				}
				elseif($writer)
				{
					$this->savePageCache($cache_file, $content);
				}
			}
			if($lock)
			{
				fclose($lock);
			}
			if($content === FALSE)
			{
				return htmlspecialchars(Context::getLang('msg_external_page_unavailable'), ENT_COMPAT, 'UTF-8');
			}
		}

		// Create opage controller
		$oPageController = getController('page');
		// change url of image, css, javascript and so on if the page is from external server
		$content = $oPageController->replaceSrc($content, $path);

		// Change the document to utf-8 format
		$buff = new stdClass;
		$buff->content = $content;
		$buff = Context::convertEncoding($buff);
		$content = $buff->content;
		// Extract a title
		$title = $oPageController->getTitle($content);
		if($title) Context::setBrowserTitle($title);
		// Extract header script
		$head_script = $oPageController->getHeadScript($content);
		if($head_script) Context::addHtmlHeader($head_script);
		// Extract content from the body
		$body_script = $oPageController->getBodyScript($content);
		if(!$body_script) $body_script = $content;

		return $content;
	}

	/**
	 * Read a successful response for this source only when caching is enabled.
	 */
	private function readRemotePage($cache_file, $caching_interval, $allow_expired = FALSE)
	{
		if($caching_interval <= 0 || !is_file($cache_file))
		{
			return FALSE;
		}
		if(!$allow_expired && @filemtime($cache_file) + $caching_interval * 60 <= $_SERVER['REQUEST_TIME'])
		{
			return FALSE;
		}
		$stored = @file_get_contents($cache_file);
		$header = '<?php exit; ?>';
		if($stored === FALSE || strncmp($stored, $header, strlen($header)) !== 0) return FALSE;
		return base64_decode(substr($stored, strlen($header)), TRUE);
	}

	/**
	 * Replace the previous response only after a complete write on the same filesystem.
	 */
	private function savePageCache($cache_file, $content)
	{
		$directory = dirname($cache_file);
		$temp = @tempnam($directory, 'opage');
		if($temp === FALSE)
		{
			return;
		}

		// tempnam() can fall back to the system temporary directory.
		$stored = '<?php exit; ?>' . base64_encode($content);
		if(realpath(dirname($temp)) !== realpath($directory)
			|| @file_put_contents($temp, $stored) !== strlen($stored)
			|| !@chmod($temp, 0644)
			|| !FileHandler::rename($temp, $cache_file))
		{
			FileHandler::removeFile($temp);
		}
	}

	/**
	 * Only the selected, PHP-free HTML source can be an XE template.
	 * A script's output is already rendered, including on cache hits.
	 */
	function executeFile($target_file, $caching_interval, $cache_file)
	{
		$real_target_file = FileHandler::getRealPath($target_file);
		if (!is_file($real_target_file) || !is_readable($real_target_file)){
			return;
		}

		$cache_allowed = $caching_interval > 0 && $cache_file;
		$header = '<?php exit; ?>';
		if($cache_allowed)
		{
			$cache_file = FileHandler::getRealPath($cache_file);
			$cache_file = dirname($cache_file) . '/' . basename($cache_file, '.cache.php') . '.local.' . hash('sha256', $real_target_file) . '.cache.php';
			$source_mtime = filemtime($real_target_file);
			if($this->proc_tpl) $source_mtime = max($source_mtime, filemtime(_XE_PATH_ . 'classes/template/TemplateHandler.class.php'));
			if(is_file($cache_file) && filemtime($cache_file) + $caching_interval * 60 > $_SERVER['REQUEST_TIME'] && filemtime($cache_file) >= $source_mtime)
			{
				$stored = @file_get_contents($cache_file);
				if($stored !== FALSE && strncmp($stored, $header, strlen($header)) === 0)
				{
					$content = base64_decode(substr($stored, strlen($header)), TRUE);
					if($content !== FALSE) return $content;
				}
			}
		}

		// Parse as template if enabled.
		if ($this->proc_tpl){
			// Store compiled template in a temporary file.
			$oTemplate = &TemplateHandler::getInstance();
			$real_target_dir = dirname($real_target_file);
			$tmp_cache_file = preg_replace('/\.cache\.php$/', '.compiled.php', $cache_file);
			$content = $oTemplate->compileDirect($real_target_dir . '/', basename($real_target_file));
			FileHandler::writeFile($tmp_cache_file, $content);
			if(!file_exists($tmp_cache_file)) return;

			// Include template file in an isolated scope.
			$content = '';
			$include_path = get_include_path();
			$ob_level = ob_get_level();
			ob_start();
			set_include_path($real_target_dir . PATH_SEPARATOR . $include_path);
			call_user_func(function() use($real_target_dir, $tmp_cache_file) {
				$__Context = Context::getAll();
				$__Context->tpl_path = $real_target_dir;
				global $lang;
				include $tmp_cache_file;
			});
			set_include_path($include_path);
			while (ob_get_level() > $ob_level){
				$content .= ob_get_clean();
			}
		}

		// Parse as PHP if enabled.
		elseif ($this->proc_php){
			ob_start();
			call_user_func(function() use($real_target_file) {
				include $real_target_file;
			});
			$content = ob_get_clean();
		}

		// Otherwise, get the raw content of the file.
		else{
			$content = file_get_contents($real_target_file);
		}

		// Convert relative paths to absolute paths.
		$this->path = str_replace('\\', '/', dirname($real_target_file)) . '/';
		$content = preg_replace_callback('/\b(target=|src=|href=|url\()("|\')?([^"\'\)]+)("|\'\))?/is', array($this, '_replacePath'), $content);
		$content = preg_replace_callback('/(<!--%import\()(\")([^"]+)(\")/is', array($this, '_replacePath'), $content);

		if($cache_allowed)
		{
			if(FileHandler::makeDir(dirname($cache_file))) FileHandler::writeFile($cache_file, $header . base64_encode($content));
		}

		return $content;
	}

	function _replacePath($matches)
	{
		$val = trim($matches[3]);
		// Pass if the path is external or starts with /, #, { characters
		// /=absolute path, #=hash in a page, {=Template syntax
		if(strpos($val, '.') === FALSE || preg_match('@^((?:http|https|ftp|telnet|mms)://|(?:mailto|javascript):|[/#{])@i',$val))
		{
			return $matches[0];
			// In case of  .. , get a path
		}
		else if(strncasecmp('..', $val, 2) === 0)
		{
			$p = Context::pathToUrl($this->path);
			return sprintf("%s%s%s%s",$matches[1],$matches[2],$p.$val,$matches[4]);
		}

		if(strncasecmp('..', $val, 2) === 0) $val = substr($val,2);
		$p = Context::pathToUrl($this->path);
		$path = sprintf("%s%s%s%s",$matches[1],$matches[2],$p.$val,$matches[4]);

		return $path;
	}
}
/* End of file page.view.php */
/* Location: ./modules/page/page.view.php */
