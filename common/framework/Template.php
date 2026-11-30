<?php
/* Adapted for XE and PHP 5.3 on 2026-11-29 from rhymix/rhymix@57157b24f.
 * Copyright the original XE and Rhymix contributors. GPL-2.0-or-later; see COPYRIGHT.
 */

namespace Rhymix\Framework;

/**
 * The template class.
 */
class Template
{
	/**
	 * Properties for convenience
	 */
	public $user;
	public $request;

	/**
	 * Properties for configuration
	 */
	public $config;
	public $source_type;
	public $source_name;
	public $parent;
	public $vars;

	/**
	 * Properties for path manipulation
	 */
	public $absolute_dirname;
	public $relative_dirname;
	public $filename;
	public $extension;
	public $exists;
	public $absolute_path;
	public $relative_path;

	/**
	 * Properties for caching
	 */
	public $cache_enabled = true;
	public $cache_path;
	private $external_directory;

	/**
	 * Properties for backward compatibility
	 */
	public $path;
	public $web_path;

	/**
	 * Properties for state management during compilation/execution
	 */
	protected $_fragments = array();
	protected static $_loopvars = array();
	protected static $_stacks = array();

	/**
	 * Properties for optimization
	 */
	protected static $_mtime;
	protected static $_json_options;
	protected static $_json_options2;

	/**
	 * Provided for compatibility with old TemplateHandler.
	 *
	 * @return self
	 */
	public static function getInstance()
	{
		return new self();
	}

	/**
	 * You can also call the constructor directly.
	 *
	 * @param ?string $dirname
	 * @param ?string $filename
	 * @param ?string $extension
	 * @return void
	 */
	public function __construct($dirname = null, $filename = null, $extension = null)
	{
		// Initialize configuration.
		$this->_initConfig();

		// Set user and current request information.
		$this->user = new TemplateUser(\Context::get('logged_info'));
		$this->request = new TemplateRequest();

		// Populate static properties for optimization.
		if (self::$_json_options === null)
		{
			self::$_json_options = \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT | (defined('JSON_UNESCAPED_UNICODE') ? JSON_UNESCAPED_UNICODE : 0);
		}
		if (self::$_json_options2 === null)
		{
			self::$_json_options2 = \JSON_HEX_TAG | \JSON_HEX_QUOT | (defined('JSON_UNESCAPED_UNICODE') ? JSON_UNESCAPED_UNICODE : 0) | (defined('JSON_UNESCAPED_SLASHES') ? JSON_UNESCAPED_SLASHES : 0);
		}

		// If paths were provided, initialize immediately.
		if ($dirname !== null && $filename !== null)
		{
			$this->_setSourcePath($dirname, $filename, (isset($extension) ? $extension : 'auto'));
		}
	}

	public static function getCompilerMtime()
	{
		if (self::$_mtime === null)
		{
			self::$_mtime = max(filemtime(__FILE__),
				filemtime(dirname(__FILE__) . '/parsers/template/TemplateParser_v1.php'),
				filemtime(dirname(__FILE__) . '/parsers/template/TemplateParser_v2.php'));
		}
		return self::$_mtime;
	}

	/** Keep external pages and their relative includes within the page module's path policy. */
	public static function forExternalPage($path)
	{
		$path = \page::resolveExternalPath($path);
		if (!$path || preg_match('!^https?://!i', $path)) throw new \RuntimeException('Invalid external page template.');
		$directory = dirname($path);
		$template = new self(self::relativeDirectory($directory), basename($path));
		if (realpath($template->absolute_path) !== $path) throw new \RuntimeException('External template path does not match the selected file.');
		$template->external_directory = rtrim(str_replace('\\', '/', $directory), '/') . '/';
		$template->setCachePath();
		return $template;
	}

	private static function relativeDirectory($directory)
	{
		$directory = str_replace('\\', '/', $directory);
		$root = explode('/', trim(\_XE_PATH_, '/'));
		$parts = explode('/', trim($directory, '/'));
		while ($root && $parts && $root[0] === $parts[0])
		{
			array_shift($root);
			array_shift($parts);
		}
		return str_repeat('../', count($root)) . implode('/', $parts);
	}

	/**
	 * Initialize the configuration object.
	 *
	 * @return void
	 */
	protected function _initConfig()
	{
		$this->config = new \stdClass;
		$this->config->version = 1;
		$this->config->autoescape = false;
		$this->config->context = 'HTML';
	}

	/**
	 * Initialize and normalize paths.
	 *
	 * @param string $dirname
	 * @param string $filename
	 * @param string $extension
	 * @return void
	 */
	protected function _setSourcePath($dirname, $filename, $extension = 'auto')
	{
		$this->exists = $this->extension = null;
		$this->source_type = $this->source_name = null;

		// Normalize the template path. Result will look like 'modules/foo/views/'
		$dirname = trim(preg_replace('@^(' . preg_quote(\_XE_PATH_, '@') . '|\./)@', '', strtr($dirname, array('\\' => '/', '//' => '/'))), '/') . '/';
		$dirname = preg_replace('/[\{\}\(\)\[\]<>\$\'"]/', '', $dirname);
		if ($dirname === '/') $dirname = '';
		$this->absolute_dirname = \_XE_PATH_ . $dirname;
		$this->relative_dirname = $dirname;

		// Normalize the filename. Result will look like 'bar/example.html'
		$filename = trim(strtr($filename, array('\\' => '/', '//' => '/')), '/');
		$filename = preg_replace('/[\{\}\(\)\[\]<>\$\'"]/', '', $filename);

		// If the filename doesn't have a typical extension and doesn't exist, try adding common extensions.
		if (!preg_match('/\.(?:html?|php)$/', $filename) && !is_file($this->absolute_dirname . $filename))
		{
			if ($extension !== 'auto')
			{
				$filename .= '.' . $extension;
				$this->extension = $extension;
			}
			elseif (is_file($this->absolute_dirname . $filename . '.html'))
			{
				$filename .= '.html';
				$this->extension = 'html';
				$this->exists = true;
			}
			elseif (is_file($this->absolute_dirname . $filename . '.blade.php'))
			{
				$filename .= '.blade.php';
				$this->extension = 'blade.php';
				$this->exists = true;
			}
			else
			{
				$filename .= '.html';
				$this->extension = 'html';
			}
		}

		// Set the remainder of properties.
		$this->filename = $filename;
		$this->absolute_path = $this->absolute_dirname . $filename;
		$this->relative_path = $this->relative_dirname . $filename;
		if ($this->extension === null)
		{
			$this->extension = preg_match('/\.(blade\.php|[a-z]+)$/i', $filename, $m) ? $m[1] : '';
		}
		if ($this->exists === null)
		{
			$this->exists = is_file($this->absolute_path);
		}
		if ($this->exists && $this->extension === 'blade.php')
		{
			$this->config->version = 2;
			$this->config->autoescape = true;
		}
		if (preg_match('!^(addons|common|(?:m\.)?layouts|modules|plugins|themes|widgets|widgetstyles)/(\w+)!', $this->relative_dirname, $match))
		{
			$this->source_type = $match[1];
			$this->source_name = $match[2];
		}
		$this->path = $this->absolute_dirname;
		$this->web_path = \getScriptPath() . $this->relative_dirname;
		$this->setCachePath();
	}

	/**
	 * Set the path for the cache file.
	 *
	 * @param ?string $cache_path
	 * @return void
	 */
	public function setCachePath($cache_path = null)
	{
		$relative = $this->external_directory ? 'external-pages/' . sha1(realpath($this->absolute_path)) : $this->relative_path;
		$this->cache_path = isset($cache_path) ? $cache_path : self::compiledPath(\_XE_PATH_, $relative);
	}

	private static function compiledPath($root, $relative)
	{
		return rtrim($root, '/') . '/files/cache/template/' . str_replace('../', '__parentdir/', $relative) . '.compiled.php';
	}

	/** Remove compiled templates, including caches created before the engine migration. */
	public static function invalidateFile($root, $relative)
	{
		if (strncmp($relative, './', 2) === 0) $relative = substr($relative, 2);
		$paths = array(self::compiledPath($root, $relative));
		$source = rtrim($root, '/') . '/' . $relative;
		$paths[] = self::compiledPath($root, 'external-pages/' . sha1(is_file($source) ? realpath($source) : $source));
		foreach (array($relative, './' . $relative) as $legacy)
		{
			$paths[] = rtrim($root, '/') . '/files/cache/template_compiled/' . md5($legacy . \__XE_VERSION__) . '.compiled.php';
			if (rtrim($root, '/') === rtrim(\_XE_PATH_, '/'))
			{
				$cache = \CacheHandler::getInstance('template');
				if ($cache->isSupport()) $cache->delete('template:' . $legacy);
			}
		}
		foreach ($paths as $file)
		{
			if (!is_file($file)) continue;
			\FileHandler::invalidateOpcache($file);
			unlink($file);
		}
	}

	/**
	 * Disable caching.
	 *
	 * @return void
	 */
	public function disableCache()
	{
		$this->cache_enabled = false;
	}

	/** Only installed template source files may be selected by a view or an include. */
	public static function isInstalledTemplate($path)
	{
		$real = realpath($path);
		if (!$real || !is_file($real)) return false;
		$real = str_replace('\\', '/', $real);
		if (strpos($real, \_XE_PATH_) !== 0) return false;
		return (bool)preg_match('!^(?:addons|common/tpl|(?:m\.)?layouts|modules|themes|widgets|widgetstyles)/.+\.(?:html?|blade\.php)$!D', substr($real, strlen(\_XE_PATH_)));
	}

	/** Check if the resolved template file exists. */
	public function exists()
	{
		return $this->exists ? true : false;
	}

	/**
	 * Get the parent template.
	 *
	 * @return ?self
	 */
	public function getParent()
	{
		return $this->parent;
	}

	/**
	 * Set the parent template.
	 *
	 * @param ?self $parent
	 * @return void
	 */
	public function setParent(self $parent)
	{
		$this->parent = $parent;
		if ($parent->external_directory)
		{
			$this->external_directory = $parent->external_directory;
			$this->setCachePath();
		}
	}

	/**
	 * Get vars.
	 *
	 * @return ?object
	 */
	public function getVars()
	{
		return $this->vars;
	}

	/**
	 * Set vars.
	 *
	 * @param array|object $vars
	 * @return void
	 */
	public function setVars($vars)
	{
		if (is_array($vars))
		{
			$this->vars = (object)$vars;
		}
		elseif (is_object($vars))
		{
			$this->vars = clone $vars;
		}
		else
		{
			throw new \RuntimeException('Template vars must be an array or object');
		}
	}

	/**
	 * Add vars.
	 *
	 * @param array|object $vars
	 * @return void
	 */
	public function addVars($vars)
	{
		if (!isset($this->vars))
		{
			$this->vars = new \stdClass;
		}

		foreach (is_object($vars) ? get_object_vars($vars) : $vars as $key => $val)
		{
			$this->vars->$key = $val;
		}
	}

	/**
	 * Compile and execute a template file.
	 *
	 * You don't need to pass any paths if you have already supplied them
	 * through the constructor. They exist for backward compatibility.
	 *
	 * $override_filename should be considered deprecated, as it is only
	 * used in faceOff (layout source editor).
	 *
	 * @param ?string $dirname
	 * @param ?string $filename
	 * @param ?string $override_filename
	 * @return string
	 */
	public function compile($dirname = null, $filename = null, $override_filename = null)
	{
		// If paths are given, initialize now.
		if ($dirname !== null && $filename !== null)
		{
			$this->_initConfig();
			$this->user = new TemplateUser(\Context::get('logged_info'));
			$this->request = new TemplateRequest();
			$this->_setSourcePath($dirname, $filename);
		}
		if ($this->extension === 'blade.php' && !$this->external_directory && !self::isInstalledTemplate($this->absolute_path))
		{
			return '';
		}
		if ($override_filename)
		{
			$override_filename = trim(preg_replace('@^' . preg_quote(\_XE_PATH_, '@') . '|\./@', '', strtr($override_filename, array('\\' => '/', '//' => '/'))), '/');
			$override_filename = preg_replace('/[\{\}\(\)\[\]<>\$\'"]/', '', $override_filename);
			$this->absolute_path = \_XE_PATH_ . $override_filename;
			$this->relative_path = $override_filename;
			$this->exists = file_exists($this->absolute_path);
			$this->setCachePath();
		}

		// Return error if the source file does not exist.
		if (!$this->exists)
		{
			$error_message = sprintf('Template not found: %s', $this->relative_path);
			trigger_error($error_message, \E_USER_WARNING);
			return escape($error_message);
		}

		if ($this->parent)
		{
			$real = str_replace('\\', '/', realpath($this->absolute_path));
			$localPartial = $this->external_directory && strpos($real, $this->external_directory) === 0
				&& preg_match('/\.(?:html?|blade\.php)$/iD', $real);
			if ((!$localPartial && !self::isInstalledTemplate($real)) || ($this->external_directory && !\page::resolveExternalPath($real)))
			{
				throw new \RuntimeException('Invalid included template.');
			}
		}

		// Find the latest mtime of the source template and the template parser.
		$latest_mtime = max(filemtime($this->absolute_path), self::getCompilerMtime());

		// If a cached result does not exist, or if it is stale, compile again.
		if (!file_exists($this->cache_path) || filemtime($this->cache_path) <= $latest_mtime || !$this->cache_enabled)
		{
			$content = $this->parse();
			$dir = dirname($this->cache_path);
			if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir))
			{
				throw new \RuntimeException('Cannot create template cache directory: ' . $dir);
			}
			$tmp = tempnam($dir, 'tpl-');
			if ($tmp === false || file_put_contents($tmp, $content) !== strlen($content) || !rename($tmp, $this->cache_path))
			{
				if ($tmp !== false && is_file($tmp)) unlink($tmp);
				throw new \RuntimeException('Cannot write template cache file: ' . $this->cache_path);
			}
			\FileHandler::invalidateOpcache($this->cache_path);
		}

		return $this->execute();
	}

	/**
	 * Compile a template and return the PHP code.
	 *
	 * @param string $dirname
	 * @param string $filename
	 * @return string
	 */
	public function compileDirect($dirname, $filename)
	{
		// Initialize paths. Return error if file does not exist.
		$this->_initConfig();
		$this->_setSourcePath($dirname, $filename);
		if (!$this->exists)
		{
			$error_message = sprintf('Template not found: %s', $this->relative_path);
			trigger_error($error_message, \E_USER_WARNING);
			return escape($error_message);
		}

		// Parse the template, but don't actually execute it.
		return $this->parse();
	}

	/**
	 * Convert template code to PHP using a version-specific parser.
	 *
	 * Directly passing $content as a string is not available as an
	 * official API. It only exists for unit testing.
	 *
	 * @return string
	 */
	public function parse($content = null)
	{
		// Read the source, or use the provided content.
		if ($content === null && $this->exists)
		{
			$content = file_get_contents($this->absolute_path);
			$content = trim($content) . PHP_EOL;
		}
		if ($content === null || $content === '' || $content === PHP_EOL)
		{
			return '';
		}

		// Remove UTF-8 BOM and convert CRLF to LF.
		$content = preg_replace(array('/^\xEF\xBB\xBF/', '/\r\n/'), array('', "\n"), $content);

		// Check the config tag: <config version="2" /> or <config autoescape="on" />
		$content = preg_replace_callback('!(?<=^|\n)<config\s+(\w+)="([^"]+)"\s*/?>!', array($this, 'readConfig'), $content);

		// Check the alternative version directive: @version(2)
		$content = preg_replace_callback('!(?<=^|\n)@version\s?\(([0-9]+)\)!', array($this, 'readVersion'), $content);

		// Call a version-specific parser to convert template code into PHP.
		if ($this->config->version === 2 && !$this->external_directory && !self::isInstalledTemplate($this->absolute_dirname . $this->filename))
		{
			$this->config->version = 1;
		}
		if ($this->config->version !== 1 && $this->config->version !== 2)
		{
			throw new \UnexpectedValueException('Unsupported template version: ' . $this->config->version);
		}
		if ($this->config->version === 1 && ($this->config->autoescape || \TemplateHandler::isBundledTemplatePath($this->relative_dirname))
			&& !preg_match('/^<\?php \$this->config->autoescape = /m', $content))
		{
			$content = '<?php $this->config->autoescape = true; ?>' . $content;
		}
		$class_name = '\Rhymix\Framework\Parsers\Template\TemplateParser_v' . $this->config->version;
		$parser = new $class_name;
		$content = $parser->convert($content, $this);

		return $content;
	}

	/** Only variables, properties and literal array offsets can be guarded with isset() on PHP 5.3. */
	public static function isVariablePath($expression)
	{
		return (bool)preg_match('/^\$[a-zA-Z_]\w*(?:->[a-zA-Z_]\w*|\[(?:[0-9]+|\'[\w-]*\'|"[\w-]*")\])*$/D', $expression);
	}

	public static function contains($string, $part)
	{
		return $part === '' || strpos($string, $part) !== false;
	}

	public static function startsWith($string, $part)
	{
		return strncmp($string, $part, strlen($part)) === 0;
	}

	public static function shortenNumber($number, $significant_digits = 2)
	{
		$number = abs(intval($number));
		$length = strlen($number);
		switch ($length)
		{
			case 0: case 1: case 2: case 3: return strval(intval($number));
			case 4: return number_format($number / 1000, max(0, $significant_digits - 1)) . 'K';
			case 5: return number_format($number / 1000, max(0, $significant_digits - 2)) . 'K';
			case 6: return number_format($number / 1000, max(0, $significant_digits - 3)) . 'K';
			case 7: return number_format($number / 1000000, max(0, $significant_digits - 1)) . 'M';
			case 8: return number_format($number / 1000000, max(0, $significant_digits - 2)) . 'M';
			case 9: return number_format($number / 1000000, max(0, $significant_digits - 3)) . 'M';
			case 10: return number_format($number / 1000000000, max(0, $significant_digits - 1)) . 'G';
			case 11: return number_format($number / 1000000000, max(0, $significant_digits - 2)) . 'G';
			case 12: return number_format($number / 1000000000, max(0, $significant_digits - 3)) . 'G';
			case 13: return number_format($number / 1000000000000, max(0, $significant_digits - 1)) . 'T';
			case 14: return number_format($number / 1000000000000, max(0, $significant_digits - 2)) . 'T';
			case 15: return number_format($number / 1000000000000, max(0, $significant_digits - 3)) . 'T';
			default: return floor($number / 1000000000000) . 'T';
		}
	}

	public static function toBool($input)
	{
		if (is_scalar($input))
		{
			if (preg_match('/^(?:1|[ty].*|on|ok.*|oui|si|vrai|aye)$/i', $input)) return true;
			if (preg_match('/^(?:0|[fn].*|off|out)$/i', $input)) return false;
		}
		return (bool)$input;
	}

	private function readConfig($match)
	{
		$this->config->{$match[1]} = ($match[1] === 'version' ? intval($match[2]) : Template::toBool($match[2]));
		return sprintf('<?php $this->config->%s = %s; ?>', $match[1], var_export($this->config->{$match[1]}, true));
	}

	private function readVersion($match)
	{
		$this->config->version = intval($match[1]);
		return sprintf('<?php $this->config->version = %s; ?>', var_export($this->config->version, true));
	}

	/**
	 * Execute the converted template and return the output.
	 *
	 * @return string
	 */
	public function execute($compiledPreview = null)
	{
		// Import Context and lang as local variables.
		$__Context = $this->vars ?: \Context::getAll();
		global $lang;
		$hadPath = property_exists($__Context, 'tpl_path');
		$previousPath = $hadPath ? $__Context->tpl_path : null;
		$__Context->tpl_path = $this->relative_dirname;
		if ($this->external_directory)
		{
			$__Context->tpl_path = dirname(realpath($this->absolute_path));
			$includePath = get_include_path();
			set_include_path($__Context->tpl_path . PATH_SEPARATOR . $includePath);
		}

		$this->_fragments = array();
		$parentLoops = self::$_loopvars;
		$level = ob_get_level();
		ob_start();
		$error = null;
		try
		{
			if ($compiledPreview === null) include $this->cache_path;
			else eval('?>' . $compiledPreview);
		}
		catch (\Exception $e)
		{
			$error = $e;
		}
		catch (\Throwable $e)
		{
			$error = $e;
		}

		$content = '';
		while (ob_get_level() > $level) $content .= ob_get_clean();
		if (isset($includePath)) set_include_path($includePath);
		if ($hadPath) $__Context->tpl_path = $previousPath;
		else unset($__Context->tpl_path);
		self::$_loopvars = $parentLoops;
		if ($error)
		{
			$this->_fragments = array();
			throw $error;
		}

		// Insert comments for debugging.
		if(\__DEBUG__ == 3 && \Context::getResponseMethod() === 'HTML' && !preg_match('/^<(?:\!DOCTYPE|\?xml)/', $content))
		{
			$meta = '<!--Template%s:' . $this->relative_path . '-->' . "\n";
			$content = sprintf($meta, 'Start') . $content . sprintf($meta, 'End');
		}

		return $content;
	}

	/**
	 * Get a fragment of the executed output.
	 *
	 * @param string $name
	 * @return ?string
	 */
	public function getFragment($name)
	{
		if (isset($this->_fragments[$name]))
		{
			return $this->_fragments[$name];
		}
		else
		{
			return null;
		}
	}

	/**
	 * Get the contents of a stack.
	 *
	 * @param string $name
	 * @return ?array
	 */
	public function getStack($name)
	{
		if (isset(self::$_stacks[$name]))
		{
			return self::$_stacks[$name];
		}
		else
		{
			return null;
		}
	}

	/**
	 * Check if a path should be treated as relative to the path of the current template.
	 *
	 * @param string $path
	 * @return bool
	 */
	public function isRelativePath($path)
	{
		return !preg_match('#^((?:https?|file|data):|[\/\{\\\\<$\#@]|&\#x1B;)#i', $path);
	}

	/**
	 * Convert a relative path using the given basepath.
	 *
	 * @param string $path
	 * @param ?string $basepath
	 * @return string
	 */
	public function convertPath($path, $basepath = null)
	{
		// If basepath is not provided, use the relative dir of the current instance.
		if ($basepath === null)
		{
			$basepath = $this->relative_dirname;
		}

		// Path relative to the Rhymix installation directory?
		if (preg_match('#^\^/?(\w.+)$#s', $path, $match))
		{
			$path = \getScriptPath() . $match[1];
		}

		// Other paths will be relative to the given basepath.
		else
		{
			$path = preg_replace('#/\./#', '/', $basepath . $path);
		}

		// Normalize and return the path.
		return $this->normalizePath($path);
	}

	/**
	 * Normalize a path by removing extra slashes and parent directory references.
	 *
	 * @param string $path
	 * @return string
	 */
	public function normalizePath($path)
	{
		$path = preg_replace('#[\\\\/]+#', '/', $path);
		$path = preg_replace('#/\./#', '/', $path);
		while (($tmp = preg_replace('#(/|^)(?!\.\./)[^/]+/\.\.(/|$)#', '$1', $path)) !== $path)
		{
			$path = $tmp;
		}
		return $path;
	}

	/**
	 * =================== HELPER FUNCTIONS FOR TEMPLATE v2 ===================
	 */

	protected function _v1_include($directory, $filename)
	{
		if ($this->external_directory && substr($directory, 0, 1) === '/')
		{
			$directory = self::relativeDirectory($directory);
		}
		$template = new self($directory, $filename);
		$template->vars = $this->vars;
		$template->setParent($this);
		return $template->compile();
	}

	/** Render one included template per item, or the empty-state template. */
	protected function _v2_each($filename, $values, $name, $empty = null)
	{
		$output = '';
		if (!$values)
		{
			if (!$empty) return '';
			$filename = $empty;
			$values = array('');
		}
		foreach ($values as $value)
		{
			$output .= $this->_v2_include('include', $filename, array($name => $value));
		}
		return $output;
	}

	/**
	 * Include another template from v2 @include directive.
	 *
	 * Blade has several variations of the @include directive, and we need
	 * access to the actual PHP args in order to process them accurately.
	 * So we do this in the Template class, not in the converter.
	 *
	 * @param ...$args
	 * @return string
	 */
	protected function _v2_include()
	{
		$args = func_get_args();
		// Set some basic information.
		$directive = $args[0];
		$extension = $this->extension === 'blade.php' ? 'blade.php' : null;
		$isConditional = in_array($directive, array('includeWhen', 'includeUnless'));
		$basedir = $this->relative_dirname;
		$cond = $isConditional ? $args[1] : null;
		$path = $isConditional ? $args[2] : $args[1];
		$varsIndex = $isConditional ? 3 : 2;
		$vars = isset($args[$varsIndex]) ? $args[$varsIndex] : null;

		// If the conditions are not met, return.
		if ($isConditional && $directive === 'includeWhen' && !$cond)
		{
			return '';
		}
		if ($isConditional && $directive === 'includeUnless' && $cond)
		{
			return '';
		}

		// Handle paths relative to the Rhymix installation directory.
		if (preg_match('#^\^/?(\w.+)$#s', $path, $match))
		{
			$basedir = Template::contains($match[1], '/') ? dirname($match[1]) : \_XE_PATH_;
			$path = basename($match[1]);
		}

		// Convert relative paths embedded in the filename.
		if (preg_match('#^(.+)/([^/]+)$#', $path, $match))
		{
			$basedir = $this->normalizePath($basedir . $match[1] . '/');
			$path = $match[2];
		}

		// Create a new instance of TemplateHandler.
		$template = new self($basedir, $path, $extension);

		// If the directive is @includeIf and the template file does not exist, return.
		if ($directive === 'includeIf' && !$template->exists())
		{
			return '';
		}

		// Set variables.
		$template->setParent($this);
		if ($this->vars)
		{
			$template->setVars($this->vars);
		}
		if ($vars !== null)
		{
			$template->addVars($vars);
		}

		// Compile and return.
		return $template->compile();
	}

	/**
	 * Load a resource from v2 @load directive.
	 *
	 * The Blade-style syntax does not have named arguments, so we must rely
	 * on the position and format of each argument to guess what it is for.
	 * Fortunately, there are only a handful of valid options for the type,
	 * media, and index attributes.
	 *
	 * @param string $path
	 * @param string $media_type
	 * @param int $index
	 * @param array|object $vars
	 * @return void
	 */
	protected function _v2_loadResource($path, $media_type = null, $index = null, $vars = null)
	{
		// Assign the path.
		if (empty($path))
		{
			trigger_error('Resource loading directive used with no path', \E_USER_WARNING);
			return;
		}

		$path = $this->resourcePath($path);
		$external = !self::startsWith($path, './');

		// If any of the variables seems to be an array or object, it's $vars.
		if (!is_scalar((isset($media_type) ? $media_type : '')))
		{
			$vars = $media_type;
			$media_type = null;
		}
		if (!is_scalar((isset($index) ? $index : '')))
		{
			$vars = $index;
			$index = null;
		}
		if (is_int($media_type) || (is_string($media_type) && ctype_digit($media_type)))
		{
			$index = $media_type;
			$media_type = null;
		}

		// Split the media type if it has a colon in it.
		if (preg_match('#^(css|js):(.+)$#s', (isset($media_type) ? $media_type : ''), $match))
		{
			$media_type = trim($match[2]);
			$type = $match[1];
		}

		// Determine the type of resource.
		elseif (!$external && Template::startsWith($path, './common/js/plugins/'))
		{
			$type = 'jsplugin';
		}
		elseif (!$external && preg_match('#/lang(\.xml)?$#', $path))
		{
			$type = 'lang';
		}
		elseif (preg_match('#\.(css|js|scss|less)($|\?|/)#', $path, $match))
		{
			$type = $match[1];
		}
		elseif (preg_match('#/css\d?\?.+#', $path))
		{
			$type = 'css';
		}
		else
		{
			$type = 'unknown';
		}

		// Load the resource.
		if ($type === 'jsplugin')
		{
			if (preg_match('#/common/js/plugins/([^/]+)#', $path, $match))
			{
				$plugin_name = $match[1];
				\Context::loadJavascriptPlugin($plugin_name);
			}
			else
			{
				trigger_error("Unable to find JS plugin at $path", \E_USER_WARNING);
			}
		}
		elseif ($type === 'lang')
		{
			$lang_dir = preg_replace('#/lang\.xml$#', '', $path);
			\Context::loadLang($lang_dir);
		}
		elseif ($type === 'js' || $type === 'css' || $type === 'scss' || $type === 'less')
		{
			if ($type === 'scss' || $type === 'less')
			{
				// Xnaru serves the CSS built by the skin author.
				$css = preg_replace('/\.(?:scss|less)$/', '.css', $path);
				if ($external || $css === $path || !is_file(\FileHandler::getRealPath($css)) || $vars)
				{
					trigger_error('Load the compiled CSS for ' . $path, \E_USER_WARNING);
					return;
				}
				$path = $css;
				$type = 'css';
			}
			\Context::loadFile(array($path, (string)$media_type, '', (int)$index, 'extension' => $type));
		}
		else
		{
			trigger_error("Unable to determine type of resource at $path", \E_USER_WARNING);
		}
	}

	private function resourcePath($path)
	{
		if (self::startsWith($path, '^')) return './' . ltrim($path, '^/');
		return $this->isRelativePath($path) ? $this->convertPath($path, './' . $this->relative_dirname) : $path;
	}

	protected function _v2_unloadResource($path, $media = 'all')
	{
		$path = $this->resourcePath($path);
		if (self::startsWith($path, './')) $path = preg_replace('/\.(?:less|scss)$/', '.css', $path);
		// Explicitly typed endpoints may have no CSS or JS extension.
		foreach (array('css', 'js') as $extension)
		{
			\Context::unloadFile($path, '', $media, $extension);
		}
	}

	/**
	 * Initialize v2 loop variable.
	 *
	 * @param string $stack_id
	 * @param array|Traversable &$array
	 * @return object
	 */
	protected function _v2_initLoopVar($stack_id, &$array)
	{
		// Create the data structure.
		$loop = new \stdClass;
		$loop->index = 0;
		$loop->iteration = 1;
		$loop->count = is_array($array) || $array instanceof \Countable ? count($array) : count((array)$array);
		$loop->remaining = $loop->count - 1;
		$loop->first = true;
		$loop->last = ($loop->count === 1);
		$loop->even = false;
		$loop->odd = true;
		$loop->depth = count(self::$_loopvars) + 1;
		$loop->parent = count(self::$_loopvars) ? end(self::$_loopvars) : null;

		// Recursive includes can enter the same compiled loop more than once.
		self::$_loopvars[] = $loop;
		return $loop;
	}

	/**
	 * Increment v2 loop variable.
	 *
	 * @param object $loopvar
	 * @return void
	 */
	protected function _v2_incrLoopVar($loop)
	{
		// Update properties.
		$loop->index++;
		$loop->iteration++;
		$loop->remaining--;
		$loop->first = ($loop->count === 1);
		$loop->last = ($loop->iteration === $loop->count);
		$loop->even = ($loop->iteration % 2 === 0);
		$loop->odd = !$loop->even;
	}

	/**
	 * Remove v2 loop variable.
	 *
	 * @param object $loopvar
	 * @return void
	 */
	protected function _v2_removeLoopVar($loop)
	{
		// Remove from stack.
		if ($loop === end(self::$_loopvars))
		{
			array_pop(self::$_loopvars);
		}
	}

	/**
	 * Attribute builder for v2.
	 *
	 * @param string $attribute
	 * @param array $definition
	 * @return string
	 */
	protected function _v2_buildAttribute($attribute, array $definition = array())
	{
		$delimiters = array(
			'class' => ' ',
			'style' => '; ',
		);

		$values = array();
		foreach ($definition as $key => $val)
		{
			if (is_int($key) && !empty($val))
			{
				$values[] = $val;
			}
			elseif ($val)
			{
				$values[] = $key;
			}
		}

		if (count($values))
		{
			return sprintf(' %s="%s"', $attribute, escape(implode($delimiters[$attribute], $values), false));
		}
		else
		{
			return '';
		}
	}

	/**
	 * Auth checker for v2.
	 *
	 * @param string $type
	 * @return bool
	 */
	protected function _v2_checkAuth($type = 'member')
	{
		$grant = \Context::get('grant');
		switch ($type)
		{
			case 'admin': return $this->user->isAdmin();
			case 'manager': return (isset($grant->manager) ? $grant->manager : false);
			case 'member': return $this->user->isMember();
			default: return false;
		}
	}

	/**
	 * Capability checker for v2.
	 *
	 * @param int $check_type
	 * @param string|array $capability
	 * @return bool
	 */
	protected function _v2_checkCapability($check_type, $capability)
	{
		$grant = \Context::get('grant');
		if (!is_object($grant)) return false;
		if ($check_type === 3)
		{
			if (!is_array($capability)) return false;
			foreach ($capability as $name)
			{
				if (is_string($name) && isset($grant->{$name}) && $grant->{$name} === true) return true;
			}
			return false;
		}
		if (!is_string($capability)) return false;
		$allowed = isset($grant->{$capability}) && $grant->{$capability} === true;
		return $check_type === 2 ? !$allowed : $allowed;
	}

	/**
	 * Check if a validation error exists for v2.
	 *
	 * @param ...$args
	 * @return bool
	 */
	protected function _v2_errorExists()
	{
		$args = func_get_args();
		$validator_id = \Context::get('XE_VALIDATOR_ID');
		$validator_message = \Context::get('XE_VALIDATOR_MESSAGE');
		if (empty($validator_id) || empty($validator_message))
		{
			return false;
		}
		return count($args) ? in_array((string)$validator_id, $args, true) : true;
	}

	/**
	 * Check if the current visitor is using a mobile device for v2.
	 *
	 * @return bool
	 */
	protected function _v2_isMobile()
	{
		return \Mobile::isFromMobilePhone();
	}

	/**
	 * Contextual escape function for v2.
	 *
	 * @param string $str
	 * @return string
	 */
	protected function _v2_escape($str)
	{
		switch ($this->config->context)
		{
			case 'JS': return escape_js(strval($str));
			default: return escape(strval($str));
		}
	}

	/**
	 * Lang shortcut for v2.
	 *
	 * @param ...$args
	 * @return string
	 */
	protected function _v2_lang($key)
	{
		$args = func_get_args();
		array_shift($args);
		$parts = explode('.', $key);
		if (count($parts) === 1)
		{
			$value = \Context::getLang($key);
		}
		else
		{
			$scope = array_shift($parts);
			if ($scope === 'this')
			{
				$scope = $this->source_name;
				$directory = $this->source_type . '/' . $scope;
				$key = $scope . '.' . implode('.', $parts);
			}
			else
			{
				$directory = 'modules/' . $scope;
			}
			if (!is_string($scope) || !preg_match('/^[\w-]+$/D', $scope)) return $key;
			if ($scope === 'common' || $directory === 'common/tpl') $directory = 'common';
			$value = \Context::getTemplateLangDirectory('./' . $directory . '/lang');
			foreach ($parts as $part)
			{
				if (is_object($value) && isset($value->{$part})) $value = $value->{$part};
				elseif (is_array($value) && isset($value[$part])) $value = $value[$part];
				else return $key;
			}
		}
		if (!is_scalar($value)) return $key;
		if (count($args) === 1 && is_array($args[0])) $args = $args[0];
		return $args ? vsprintf($value, $args) : (string)$value;
	}

	protected function _v2_widget($name, $args = array())
	{
		if (!is_string($name) || !preg_match('/^[\w-]+$/D', $name)) return '';
		if (!is_array($args) && !is_object($args)) return '';
		return \getController('widget')->execute($name, (object)(array)$args, false, false);
	}
}
