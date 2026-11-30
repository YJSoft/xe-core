<?php
/* Copyright (C) XEHub <https://www.xehub.io> */

/** Xnaru entry points for the Rhymix template runtime. */
class TemplateHandler extends Rhymix\Framework\Template
{
	public static function &getInstance()
	{
		if (__DEBUG__ == 3)
		{
			if (!isset($GLOBALS['__TemplateHandlerCalled__'])) $GLOBALS['__TemplateHandlerCalled__'] = 0;
			$GLOBALS['__TemplateHandlerCalled__']++;
		}
		$template = new self;
		return $template;
	}

	public function renderLayoutPreview($path, $filename, $source)
	{
		$template = new self($path, $filename);
		if (!self::isInstalledTemplate($template->absolute_path)) return '';
		return $template->execute($template->parse($source));
	}

	/** XE extensions include the returned PHP in their own scope, sometimes with a local Context. */
	public function compileDirect($dirname, $filename)
	{
		$template = new self($dirname, $filename);
		if (!$template->exists()) return parent::compileDirect($dirname, $filename);
		$compiled = $template->parse(file_get_contents($template->absolute_path));
		return '<?php if (!defined("__XE__")) exit(); echo TemplateHandler::renderCompiled('
			. var_export($template->relative_dirname, true) . ', ' . var_export($template->filename, true) . ', '
			. var_export($compiled, true) . ', isset($__Context) ? $__Context : null); ?>';
	}

	public static function renderCompiled($dirname, $filename, $compiled, $context)
	{
		$template = new self($dirname, $filename);
		$template->vars = $context;
		return $template->execute($compiled);
	}

	public function isAutoescape()
	{
		return self::isBundledTemplatePath($this->path);
	}

	public function setAutoescape($val = true)
	{
		$this->config->autoescape = (bool)$val;
	}

	public static function isBundledTemplatePath($path)
	{
		$absPath = str_replace(_XE_PATH_, '', $path);
		$dirTpl = '(addon|admin|adminlogging|board|comment|communication|counter|document|editor|file|importer|install|integration_search|krzip|layout|member|menu|message|module|page|point|poll|rss|seo|session|spamfilter|syndication|tag|trash|widget)';
		$dirSkins = '(layouts\/default|layouts\/user_layout|layouts\/xedition|layouts\/xedition\/demo|m\.layouts\/colorCode|m\.layouts\/default|m\.layouts\/simpleGray|modules\/board\/m\.skins\/default|modules\/board\/m\.skins\/simpleGray|modules\/board\/skins\/default|modules\/board\/skins\/xedition|modules\/communication\/m\.skins\/default|modules\/communication\/skins\/default|modules\/editor\/skins\/ckeditor|modules\/editor\/skins\/xpresseditor|modules\/integration_search\/skins\/default|modules\/layout\/faceoff|modules\/member\/m\.skins\/default|modules\/member\/skins\/default|modules\/message\/m\.skins\/default|modules\/message\/skins\/default|modules\/message\/skins\/xedition|modules\/page\/m\.skins\/default|modules\/page\/skins\/default|modules\/poll\/skins\/default|modules\/poll\/skins\/simple|widgets\/content\/skins\/default|widgets\/counter_status\/skins\/default|widgets\/language_select\/skins\/default|widgets\/login_info\/skins\/default|widgets\/mcontent\/skins\/default|widgetstyles\/simple)';

		// 'tpl'
		if(preg_match('/^(\.\/)?(modules\/' . $dirTpl . '|common)\/tpl\//', $absPath))
		{
			return true;
		}

		// skin, layout
		if(preg_match('/^(\.\/)?' . $dirSkins . '\//', $absPath))
		{
			return true;
		}

		return false;
	}

}
