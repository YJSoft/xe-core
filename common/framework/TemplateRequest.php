<?php

namespace Rhymix\Framework;

/** Read the current Xnaru request through the Rhymix template API. */
class TemplateRequest
{
	public $args, $method, $compat_method, $hostname, $protocol, $url;
	public $module, $mid, $act, $callback_function;
	private $fullUrl;

	public function __construct()
	{
		$this->args = (array)\Context::getRequestVars();
		$this->method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'CLI';
		$this->compat_method = \Context::getRequestMethod();
		$this->hostname = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
		$this->protocol = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
		$base = \getScriptPath();
		$uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : $base;
		$this->fullUrl = $this->protocol . '://' . $this->hostname . $uri;
		$this->url = substr($uri, 0, strlen($base)) === $base ? substr($uri, strlen($base)) : $uri;
		$this->module = \Context::get('module');
		$this->mid = \Context::get('mid');
		$this->act = \Context::get('act');
		$this->callback_function = \Context::get('js_callback_func');
	}

	public function get($name, $type = '')
	{
		$value = isset($this->args[$name]) ? $this->args[$name] : null;
		switch ($type)
		{
			case 'int': return (int)$value;
			case 'float': return (float)$value;
			case 'bool': return Template::toBool($value);
			default: return $value;
		}
	}

	public function getAll() { return (object)$this->args; }
	public function getMethod() { return $this->method; }
	public function getFullUrl() { return $this->fullUrl; }
	public function getCallbackFunction() { return $this->callback_function; }
}
