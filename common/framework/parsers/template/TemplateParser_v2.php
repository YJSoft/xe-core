<?php
/* Adapted for XE and PHP 5.3 on 2026-11-29 from rhymix/rhymix@57157b24f.
 * Copyright the original XE and Rhymix contributors. GPL-2.0-or-later; see COPYRIGHT.
 */

namespace Rhymix\Framework\Parsers\Template;

use Rhymix\Framework\Template;

/**
 * Template parser v2
 *
 * This is a new template engine, rewritten from scratch to act as a bridge
 * between legacy XE-style templates and new Blade-style templates.
 *
 * It supports not only Blade directives but also a number of v1 features,
 * such as automatic path conversion and centralized asset management,
 * which are especially important given the modular structure of Rhymix.
 *
 * Commonly used elements of the v1 template language are also supported
 * for ease of migration, while some of the older and/or more bug-prone parts
 * of v1 have been dropped.
 */
class TemplateParser_v2
{
	/**
	 * Cache template path info here.
	 */
	public $template;

	/**
	 * Properties for internal bookkeeping.
	 */
	protected $_aliases = array();
	protected $_stack = array();
	protected $_uniq_order = 1;

	/**
	 * Definitions of loop and condition directives.
	 *
	 * This is not the exhaustive list of Blade-style directives
	 * supported by TemplateParser v2. Other directives may be handled
	 * by individual conversion methods, such as _convertIncludes().
	 *
	 * %s         : Full PHP code passed to the directive in parentheses.
	 * %array     : The array used in a foreach/forelse loop.
	 * %remainder : The remainder of the foreach/forelse loop ($key => $val)
	 * %uniq      : A random string that identifies a specific loop or condition.
	 */
	protected static $_directives = array(
		'if' => array('if (%s):', 'endif;'),
		'unless' => array('if (!(%s)):', 'endif;'),
		'for' => array('for (%s):', 'endfor;'),
		'while' => array('while (%s):', 'endwhile;'),
		'switch' => array('switch (%s):', 'endswitch;'),
		'foreach' => array(
			'$__tmp_%uniq = %array; $__loop_%uniq = $this->_v2_initLoopVar("%uniq", $__tmp_%uniq); foreach ($__tmp_%uniq as %remainder):',
			'$this->_v2_incrLoopVar($__loop_%uniq); endforeach; $this->_v2_removeLoopVar($__loop_%uniq); unset($__loop_%uniq);',
		),
		'forelse' => array(
			'$__tmp_%uniq = %array; if($__tmp_%uniq): $__loop_%uniq = $this->_v2_initLoopVar("%uniq", $__tmp_%uniq); foreach ($__tmp_%uniq as %remainder):',
			'$this->_v2_incrLoopVar($__loop_%uniq); endforeach; $this->_v2_removeLoopVar($__loop_%uniq); unset($__loop_%uniq); else:',
			'endif;',
		),
		'once' => array(
			"if (!isset(\$GLOBALS['tplv2_once']['%uniq'])):",
			"\$GLOBALS['tplv2_once']['%uniq'] = true; endif;",
		),
		'fragment' => array(
			'ob_start(); $__fragment_%uniq = %s;',
			'$this->_fragments[$__fragment_%uniq] = ob_get_flush();',
		),
		'error' => array(
			'if ($this->_v2_errorExists(%s)):',
			'endif;',
		),
		'push' => array(
			'ob_start(); if (!isset(self::$_stacks[%s])): self::$_stacks[%s] = array(); endif;',
			'array_push(self::$_stacks[%s], trim(ob_get_clean()));',
		),
		'pushif' => array(
			'list($__stack_cond, $__stack_name) = array(%s); if ($__stack_cond): ob_start(); if (!isset(self::$_stacks[$__stack_name])): self::$_stacks[$__stack_name] = array(); endif;',
			'array_push(self::$_stacks[$__stack_name], trim(ob_get_clean())); endif;',
		),
		'pushonce' => array(
			'ob_start(); if (!isset(self::$_stacks[%s])): self::$_stacks[%s] = array(); endif;',
			'$__tmp_%uniq = trim(ob_get_clean()); if (!in_array($__tmp_%uniq, self::$_stacks[%s])): array_push(self::$_stacks[%s], $__tmp_%uniq); endif;',
		),
		'prepend' => array(
			'ob_start(); if (!isset(self::$_stacks[%s])): self::$_stacks[%s] = array(); endif;',
			'array_unshift(self::$_stacks[%s], trim(ob_get_clean()));',
		),
		'prependif' => array(
			'list($__stack_cond, $__stack_name) = array(%s); if ($__stack_cond): ob_start(); if (!isset(self::$_stacks[$__stack_name])): self::$_stacks[$__stack_name] = array(); endif;',
			'array_unshift(self::$_stacks[$__stack_name], trim(ob_get_clean())); endif;',
		),
		'prependonce' => array(
			'ob_start(); if (!isset(self::$_stacks[%s])): self::$_stacks[%s] = array(); endif;',
			'$__tmp_%uniq = trim(ob_get_clean()); if (!in_array($__tmp_%uniq, self::$_stacks[%s])): array_unshift(self::$_stacks[%s], $__tmp_%uniq); endif;',
		),
		'isset' => array('if (isset(%s)):', 'endif;'),
		'unset' => array('if (!isset(%s)):', 'endif;'),
		'empty' => array('if (empty(%s)):', 'endif;'),
		'admin' => array('if ($this->_v2_checkAuth("admin")):', 'endif;'),
		'auth' => array('if ($this->_v2_checkAuth(%s)):', 'endif;'),
		'can' => array('if ($this->_v2_checkCapability(1, %s)):', 'endif;'),
		'cannot' => array('if ($this->_v2_checkCapability(2, %s)):', 'endif;'),
		'canany' => array('if ($this->_v2_checkCapability(3, %s)):', 'endif;'),
		'guest' => array('if (!$this->_v2_checkAuth("member")):', 'endif;'),
		'desktop' => array('if (!$this->_v2_isMobile()):', 'endif;'),
		'mobile' => array('if ($this->_v2_isMobile()):', 'endif;'),
		'env' => array('if (!empty($_ENV[%s])):', 'endif;'),
		'else' => array('else:'),
		'elseif' => array('elseif (%s):'),
		'case' => array('case %s:'),
		'default' => array('default:'),
		'continue' => array('continue;'),
		'break' => array('break;'),
	);

	/**
	 * Cache the compiled regexp for directives here.
	 */
	protected static $_directives_regexp;

	/**
	 * Convert template code into PHP.
	 *
	 * @param string $content
	 * @param Template $template
	 * @return string
	 */
	public function convert($content, Template $template)
	{
		// Store template info in instance property.
		$this->template = $template;

		// Preprocessing.
		$content = $this->_preprocess($content);

		// Apply conversions.
		$content = $this->_addContextSwitches($content);
		$content = $this->_removeComments($content);
		$content = $this->_convertVerbatimSections($content);
		$content = $this->_convertRelativePaths($content);
		$content = $this->_convertPHPSections($content);
		$content = $this->_convertFragments($content);
		$content = $this->_convertClassAliases($content);
		$content = $this->_convertIncludes($content);
		$content = $this->_convertResource($content);
		$content = $this->_convertLoopDirectives($content);
		$content = $this->_convertInlineDirectives($content);
		$content = $this->_convertMiscDirectives($content);
		$content = $this->_convertEchoStatements($content);
		$content = $this->_addDeprecationMessages($content);

		// Postprocessing.
		$content = $this->_postprocess($content);

		return $content;
	}

	/**
	 * Preprocessing.
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _preprocess($content)
	{
		// Remove trailing whitespace.
		$content = preg_replace('#[\x20\x09]+$#m', '', $content);

		return $content;
	}

	/**
	 * Insert context switch points (HTML <-> JS).
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _addContextSwitches($content)
	{
		$context_index = mt_rand(12000, 99000);

		// Inline styles.
		$content = preg_replace_callback('#(?<=\s)(style=")([^"]*?)"#i', function($match) {
			return $match[1] . '<?php $this->config->context = \'CSS\'; ?>' . $match[2] . '<?php $this->config->context = \'HTML\'; ?>"';
		}, $content);

		// Inline scripts.
		$content = preg_replace_callback('#(?<=\s)(href="javascript:|pattern="|on[a-z]+=")([^"]*?)"#i', function($match) use(&$context_index) {
			$context_index++;
			return $match[1] . '<?php $this->config->context = \'JS\'; /* !CTX' . $context_index . '! */?>' .
				$match[2] . '<?php $this->config->context = \'HTML\'; /* !CTX' . $context_index . '! */?>"';
		}, $content);

		// <style> tags.
		$content = preg_replace_callback('#(<style\b([^>]*)|</style)#i', function($match) {
			if (substr($match[1], 1, 1) === '/')
			{
				return '<?php $this->config->context = \'HTML\'; ?>' . $match[1];
			}
			else
			{
				return $match[1] . '<?php $this->config->context = \'CSS\'; ?>';
			}
		}, $content);

		// <script> tags that aren't links.
		$content = preg_replace_callback('#(<script\b([^>]*)|</script)#i', function($match) use(&$context_index) {
			if (substr($match[1], 1, 1) === '/')
			{
				return '<?php $this->config->context = \'HTML\'; /* !CTX' . $context_index . '! */?>' . $match[1];
			}
			elseif (!Template::contains((isset($match[2]) ? $match[2] : ''), 'src="'))
			{
				$context_index++;
				return $match[1] . '<?php $this->config->context = \'JS\'; /* !CTX' . $context_index . '! */?>';
			}
			else
			{
				return $match[0];
			}
		}, $content);

		// Remove nested context switches.
		if ($context_index > 0)
		{
			$content = preg_replace_callback('#(<\?php \$this->config->context = \'JS\'; /\* !CTX([0-9]+)! \*/\?>)(.*?)(<\?php \$this->config->context = \'HTML\'; /\* !CTX\2! \*/\?>)#s', function($match) {
				return preg_replace('#/\* !CTX\d+! \*/#', '', $match[1]) .
					preg_replace('#<\?php \$this->config->context = \'[A-Z]+\'; (?:/\* !CTX[0-9]+! \*/)?\?>#', '', $match[3]) .
					preg_replace('#/\* !CTX\d+! \*/#', '', $match[4]);
			}, $content);

			$content = preg_replace('#(<\?php \$this->config->context = \'[A-Z]+\'; )/\* !CTX[0-9]+! \*/(\?>)#', '$1$2', $content);
		}

		return $content;
	}

	/**
	 * Remove context switch points.
	 *
	 * @param string $content
	 * @return string
	 */
	protected static function _removeContextSwitches($content)
	{
		return preg_replace('#<\?php \$this->config->context = \'[A-Z]+\'; \?>#', '', $content);
	}

	/**
	 * Remove comments that should not be visible in the output.
	 *
	 * <!--// XE-style Comment -->
	 * {{-- Blade-style Comment --}}
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _removeComments($content)
	{
		return preg_replace(array(
			'#<!--//[^\n]+?-->#',
			'#\{\{--[^\n]+?--\}\}#',
		), '', $content);
	}

	/**
	 * Convert relative paths to absolute paths.
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _convertRelativePaths($content)
	{
		// Get the base path for this template.
		$template = $this->template;
		$basepath = \getScriptPath() . $template->relative_dirname;

		// Convert all src and srcset attributes.
		$regexp = '#(<(?:img|audio|video|script|input|source|link)\s[^>]*)(?<=\s)(src|srcset|poster)="([^"]+)"#';
		$content = preg_replace_callback($regexp, function($match) use ($basepath, $template) {
			if ($match[2] !== 'srcset')
			{
				$src = trim($match[3]);
				return $match[1] . sprintf('%s="%s"', $match[2], $template->isRelativePath($src) ? $template->convertPath($src, $basepath) : $src);
			}
			else
			{
				$srcset = array_map('trim', explode(',', $match[3]));
				$result = array_map(function($src) use($basepath, $template) {
					return $template->isRelativePath($src) ? $template->convertPath($src, $basepath) : $src;
				}, array_filter($srcset, function($src) {
					return !empty($src);
				}));
				return $match[1] . sprintf('srcset="%s"', implode(', ', $result));
			}
		}, $content);

		// Convert relative paths in CSS url() function.
		$regexp = array('#\b(style=")([^"]+)(")#', '#(<style\b)(.*?)(</style>)#s');
		$content = preg_replace_callback($regexp, function($match) use ($basepath, $template) {
			$regexp = '#\b(url\([\'"]?)([^\'"\(\)]+)([\'"]?\))#';
			$match[2] = preg_replace_callback($regexp, function($match) use ($basepath, $template) {
				if ($template->isRelativePath($match[2] = trim($match[2])))
				{
					$match[2] = $template->convertPath($match[2], $basepath);
				}
				return $match[1] . $match[2] . $match[3];
			}, $match[2]);
			return $match[1] . $match[2] . $match[3];
		}, $content);
		return $content;
	}

	/**
	 * Convert PHP sections.
	 *
	 * Unlike v1, all variables in all PHP code belong to the same scope.
	 *
	 * Supported syntaxes:
	 * <?php ... ?>
	 * <? ... ?>
	 * {@ ... }
	 * @php ... @endphp
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _convertPHPSections($content)
	{
		$callback = array($this, 'convertPhpBlock');

		$content = preg_replace_callback('#(<\?php|<\?=?)(.+?)(\?>)#s', $callback, $content);
		$content = preg_replace_callback('#(\{@)(.+?)(\})#s', $callback, $content);
		$content = preg_replace_callback('#(?<!@)(@php)\b(.+?)(?<!@)(@endphp)\b#s', $callback, $content);
		return $content;
	}

	private function convertPhpBlock($match)
	{
		if ($match[1] === '<?=')
		{
			$open = '<?php echo' . (preg_match('#^\s#', $match[2]) ? '' : ' ');
		}
		else
		{
			$open = '<?php' . (preg_match('#^\s#', $match[2]) ? '' : ' ');
		}
		$close = (preg_match('#\s$#', $match[2]) ? '' : ' ') . '?>';
		return $open . self::_convertVariableScope(self::_removeContextSwitches($match[2])) . $close;
	}

	/**
	 * Convert verbatim sections.
	 *
	 * Nothing inside a @verbatim ... @endverbatim section will be converted.
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _convertVerbatimSections($content)
	{
		$conversions = array(
			'#(?<!\{)\{(?!\s)([^{}]+?)\}#' => '&#x1B;&#x7B;$1&#x1B;&#x7D;',
			'#(?<!@)\{\{#' => '@{{',
			'#(?<!@)@([a-z]+)#' => '@@$1',
			'#\$#' => '&#x1B;&#x24;',
		);

		$content = preg_replace_callback('#(@verbatim)\b(.+?)(@endverbatim)\b#s', function($match) use($conversions) {
			return preg_replace(array_keys($conversions), array_values($conversions), $match[2]);
		}, $content);
		return $content;
	}

	/**
	 * Convert fragments.
	 *
	 * Sections delimited by <fragment name="name"> ... </fragment> (XE-style)
	 * or @fragment('name') ... @endfragment (Blade-style) are stored
	 * separately when executed, and can be accessed through getFragment()
	 * afterwards. They are, of course, also included in the primary output.
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _convertFragments($content)
	{
		// Use the same nesting stack as @fragment to pair opening and closing tags.
		$content = preg_replace_callback('#<fragment\s+name="([^"]+)"\s*/?>#', function($match) {
			return '<!--@fragment(' . var_export(trim($match[1]), true) . ')-->';
		}, $content);
		$content = str_replace('</fragment>', '<!--@endfragment-->', $content);
		return $content;
	}

	/**
	 * Convert class aliases.
	 *
	 * This makes it easier to reference classes in deeply nested namespaces
	 * without cluttering the template source code.
	 * It works much the same way as the native "use" statement,
	 * except that it does not actually import the class anywhere.
	 *
	 * XE-style syntax:
	 * <use class="Rhymix\Modules\Foobar\Models\HelloWorld" as="HelloWorldModel" />
	 *
	 * Blade-style syntax:
	 * @use('Rhymix\Modules\Foobar\Models\HelloWorld', 'HelloWorldModel')
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _convertClassAliases($content)
	{
		// Find all alias directives.
		$regexp = '#(?:<use\s+class="([^"]+)"\s+as="([^"]+)"\s*/?>|(?<!@)@use\x20?\([\'"]([^\'"]+)[\'"],\s*[\'"]([^\'"]+)[\'"]\))#';
		$content = preg_replace_callback($regexp, array($this, 'recordAlias'), $content);

		// Replace aliases.
		if (count($this->_aliases))
		{
			$regexp = implode('|', array_map(function($str) {
				return preg_quote($str, '#');
			}, array_keys($this->_aliases)));

			$content = preg_replace_callback('#\b(new\s+)?(' . $regexp . ')\b#', array($this, 'replaceAlias'), $content);
		}

		return $content;
	}

	private function recordAlias($match)
	{
		$class = isset($match[3]) ? $match[3] : $match[1];
		$alias = isset($match[4]) ? $match[4] : $match[2];
		$this->_aliases[$alias] = $class;
		return '';
	}

	private function replaceAlias($match)
	{
			return $match[1] . $this->_aliases[$match[2]];
		}

	/**
	 * Convert include directives.
	 *
	 * Templates can be included conditionally
	 * using the 'if', 'when', and 'unless' attributes.
	 *
	 * Templates can be included with an array of variables that will
	 * only be available in the included template.
	 * If variables are supplied, global variables will not be available
	 * inside of the included template.
	 *
	 * XE-style syntax:
	 * <include src="view" />
	 * <include src="view.html" if="$condition" vars="$vars" />
	 *
	 * Blade-style syntax:
	 * @include('view')
	 * @include('view.blade.php', $vars)
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _convertIncludes($content)
	{
		// Convert XE-style include directives.
		$regexp = '#(<include(?:\s+(?:target|src|if|when|cond|unless|vars)="(?:[^"]+)")+\s*/?>)#';
		$content = preg_replace_callback($regexp, array($this, 'convertIncludeTag'), $content);

		// Convert Blade-style include directives.
		$parentheses = self::_getRegexpForParentheses(2);
		$regexp = '#(?<!@)@(include(?:If|When|Unless)?)\x20?(' . $parentheses . ')#';
		$content = preg_replace_callback($regexp, array($this, 'convertIncludeDirective'), $content);

		// Handle the @each directive.
		$parentheses = self::_getRegexpForParentheses(1);
		$regexp = '#(?<!@)@each\x20?(' . $parentheses . ')#';
		$content = preg_replace_callback($regexp, array($this, 'convertEachDirective'), $content);

		return $content;
	}

	private function convertIncludeTag($match)
	{

		// Convert the path if necessary.
		$attrs = self::_getTagAttributes($match[1]);
		$path = (isset($attrs['src']) ? $attrs['src'] : ((isset($attrs['target']) ? $attrs['target'] : null)));
		if (!$path) return $match[0];
		$dir = '$this->relative_dirname';
		if (preg_match('#^\^/?(\w.+)$#s', $path, $m))
		{
			$dir = '"' . (Template::contains($m[1], '/') ? dirname($m[1]) : '') . '"';
			$path = basename($m[1]);
		}
		if (preg_match('#^(.+)/([^/]+)$#', $path, $match))
		{
			$dir = '$this->normalizePath(' . $dir . ' . "' . $match[1] . '")';
			$path = $match[2];
		}

		// Generate the code to create a new Template object and compile it.
		$tpl = '<?php $__tpl = new \Rhymix\Framework\Template(' . $dir . ', "' . $path . '", "' . ($this->template->extension ?: 'auto') . '"); ';
		$tpl .= '$__tpl->setParent($this); if ($this->vars): $__tpl->setVars($this->vars); endif; ';
		$tpl .= !empty($attrs['vars']) ? '$__tpl->addVars(' . self::_convertVariableScope($attrs['vars']) . '); ' : '';
		$tpl .= 'echo $__tpl->compile(); ?>';

		// Add conditions around the code.
		if (isset($attrs['if']) || isset($attrs['when']) || isset($attrs['cond']))
		{
			$condition = (isset($attrs['if']) ? $attrs['if'] : ((isset($attrs['when']) ? $attrs['when'] : $attrs['cond'])));
			$tpl = '<?php if(' . $this->includeCondition($condition) . '): ?>' . $tpl . '<?php endif; ?>';
		}
		if (isset($attrs['unless']))
		{
			$condition = $attrs['unless'];
			$tpl = '<?php if(!(' . $this->includeCondition($condition) . ')): ?>' . $tpl . '<?php endif; ?>';
		}
		return self::_escapeVars($tpl);
	}

	private function includeCondition($condition)
	{
		$condition = $this->_convertVariableScope($condition);
		// PHP before 5.5 only accepts a variable in empty().
		if (trim($condition) === '') return 'false';
		return Template::isVariablePath($condition) ? '!empty(' . $condition . ')' : $condition;
	}

	private function convertIncludeDirective($match)
	{
		$directive = trim($match[1]);
		$args = self::_convertVariableScope(substr($match[2], 1, -1));
		return sprintf("<?php echo \$this->_v2_include('%s', %s); ?>", $directive, $args);
	}

	private function convertEachDirective($match)
	{

		// Convert the path if necessary.
		$args = self::_convertVariableScope(substr($match[1], 1, -1));

		// Generate the loop code.
		$tpl = '<?php echo $this->_v2_each(' . $args . '); ?>';
		return self::_escapeVars($tpl);
	}

	/**
	 * Convert resource loading directives.
	 *
	 * This can be used to load nearly every kind of asset, from scripts
	 * and stylesheets to lang files to Rhymix core Javascript plugins.
	 *
	 * XE-style syntax:
	 * <load src="script.js" type="body" index="10" />
	 * <load src="^/common/js/plugins/ckedior/" />
	 * <load lang="./lang" />
	 *
	 * Blade-style syntax:
	 * @load('dir/script.js', 'body', 10)
	 * @load('^/common/js/plugins/ckeditor')
	 * @load('styles.scss', $vars)
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _convertResource($content)
	{
		// Convert XE-style load directives.
		$regexp = '#(<(load|unload)(?:\s+(?:target|src|type|media|index|vars)="(?:[^"]+)")+\s*/?>)#';
		$content = preg_replace_callback($regexp, array($this, 'convertResourceTag'), $content);

		// Convert Blade-style load directives.
		$parentheses = self::_getRegexpForParentheses(2);
		$regexp = '#(?<!@)@(load|unload)\x20?(' . $parentheses . ')#';
		$content = preg_replace_callback($regexp, array($this, 'convertResourceDirective'), $content);

		return $content;
	}

	private function convertResourceTag($match)
	{
		$attrs = self::_getTagAttributes($match[1]);
		if ($match[2] === 'load')
		{
			return vsprintf('<?php \$this->_v2_loadResource(%s, %s, %s, %s); ?>', array(
				var_export((isset($attrs['src']) ? $attrs['src'] : ((isset($attrs['target']) ? $attrs['target'] : ''))), true),
				var_export((isset($attrs['type']) ? $attrs['type'] : ((isset($attrs['media']) ? $attrs['media'] : ''))), true),
				var_export((isset($attrs['index']) ? $attrs['index'] : ''), true),
				self::_convertVariableScope((isset($attrs['vars']) ? $attrs['vars'] : '')) ?: 'array()',
			));
		}
		else
		{
			return vsprintf('<?php \$this->_v2_unloadResource(%s, %s); ?>', array(
				var_export(isset($attrs['src']) ? $attrs['src'] : $attrs['target'], true),
				var_export((isset($attrs['media']) ? $attrs['media'] : 'all'), true),
			));
		}
	}

	private function convertResourceDirective($match)
	{
		$args = self::_convertVariableScope(substr($match[2], 1, -1));
		if ($match[1] === 'load')
		{
			return sprintf('<?php \$this->_v2_loadResource(%s); ?>', $args);
		}
		else
		{
			return sprintf('<?php \$this->_v2_unloadResource(%s); ?>', $args);
		}
	}

	/**
	 * Convert loop and condition directives.
	 *
	 * Loops and conditions can be written inside HTML comments (XE-style)
	 * or without comments (Blade-style).
	 *
	 * It is highly recommended that ending directives match the starting
	 * directive, e.g. @if ... @endif. However, for compatibility with legacy
	 * templates, Rhymix will automatically find out which loop you are
	 * trying to close if you simply write @end. Either way, your loops must
	 * balance out or you will see 'unexpected end of file' errors.
	 *
	 * XE-style syntax:
	 * <!--@if($cond)-->
	 * <!--@end-->
	 *
	 * Blade-style syntax:
	 * @if ($cond)
	 * @endif
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _convertLoopDirectives($content)
	{
		// Generate the list of directives to match.
		if (self::$_directives_regexp === null)
		{
			foreach (self::$_directives as $directive => $def)
			{
				$directive = preg_replace(array('#(?<=\w)once$#', '#(?<=\w)if$#'), array('[Oo]nce', '[Ii]f'), $directive);
				$directives[] = $directive;

				if (count($def) > 1)
				{
					$directives[] = 'end[' . substr($directive, 0, 1) . strtoupper(substr($directive, 0, 1)) . ']' . substr($directive, 1);
				}
			}
			usort($directives, function($a, $b) { return strlen($b) - strlen($a); });
			self::$_directives_regexp = implode('|', $directives) . '|end';
		}

		// Convert both XE-style and Blade-style directives.
		$parentheses = self::_getRegexpForParentheses(2);
		$regexp = '#(?:<!--)?(?<!@)@(' . self::$_directives_regexp . ')\b\x20?(' . $parentheses . ')?(?:[\x20\x09]*-->)?#';
		$content = preg_replace_callback($regexp, array($this, 'convertLoopDirective'), $content);

		return $content;
	}

	private function convertLoopDirective($match)
	{

		// Collect the necessary information.
		$directive = strtolower($match[1]);
		$args = isset($match[2]) ? self::_convertVariableScope(substr($match[2], 1, -1)) : '';
		$stack = null;
		$code = null;

		// If this is an ending directive, find the loop information in the stack.
		if (preg_match('#^end(.*)$#', $directive, $m))
		{
			$stack = array_pop($this->_stack);
			$directive = $m[1] ?: ($stack ? $stack['directive'] : '');
		}

		// Handle intermediate directives first.
		$last = end($this->_stack);
		if ($directive === 'empty' && !$args && !$stack && $last && $last['directive'] === 'forelse')
		{
			$stack = end($this->_stack);
			$code = self::$_directives['forelse'][1];
			$code = strtr($code, array('%uniq' => $stack['uniq'], '%array' => $stack['array'], '%remainder' => $stack['remainder']));
		}

		// Single directives.
		elseif (isset(self::$_directives[$directive]) && count(self::$_directives[$directive]) === 1)
		{
			$code = self::$_directives[$directive][0];
			$code = Template::contains($code, '%s') ? sprintf($code, $args) : $code;
		}

		// Paired directives.
		elseif (isset(self::$_directives[$directive]))
		{
			// Starting directive.
			if (!$stack)
			{
				$uniq = substr(sha1($this->template->absolute_path . ':' . $this->_uniq_order++), 0, 14);
				$array = '';
				$remainder = '';
				if ($directive === 'foreach' || $directive === 'forelse')
				{
					if (preg_match('#^(.+?)\sas\s(.+)#is', $args, $m))
					{
						$array = trim($m[1]);
						$remainder = trim($m[2]);
					}
					else
					{
						$array = $args;
						$remainder = '';
					}
					if (Template::isVariablePath($array))
					{
						$array = "(isset($array) ? $array : array())";
					}
					else
					{
						// Expressions may have side effects; evaluate them once.
						$array = "(" . $array . " ?: array())";
					}
				}
				$code = self::$_directives[$directive][0];
				if ($directive === 'empty' && !Template::isVariablePath($args))
				{
					$code = 'if (!(%s)):';
				}
				$code = strtr($code, array('%s' => $args, '%uniq' => $uniq, '%array' => $array, '%remainder' => $remainder));
				$this->_stack[] = array(
					'directive' => $directive,
					'args' => $args,
					'uniq' => $uniq,
					'array' => $array,
					'remainder' => $remainder,
				);
			}

			// Ending directive.
			else
			{
				$code = end(self::$_directives[$directive]);
				$code = strtr($code, array('%s' => $stack['args'], '%uniq' => $stack['uniq'], '%array' => $stack['array'], '%remainder' => $stack['remainder']));
			}
		}
		else
		{
			return $match[0];
		}

		// Put together the PHP code.
		return self::_escapeVars("<?php $code ?>");

	}

	/**
	 * Convert inline directives.
	 *
	 * This helps display commonly used attributes conditionally,
	 * without littering the template with inline @if ... @endif directives.
	 * The 'cond' attribute usd in XE has been expanded to support
	 * the shorter 'if' notation, 'when', and 'unless'.
	 *
	 * XE-style syntax:
	 * <option selected="selected"|if="$cond">
	 *
	 * Blade-style syntax:
	 * <option @selected($cond)>
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _convertInlineDirectives($content)
	{
		// Convert XE-style inline directives.
		$regexp = '#\s*([a-zA-Z0-9_-]+)(?:="([^"]+)")?\|(if|when|cond|unless)="([^"]+)"#i';
		$content = preg_replace_callback($regexp, array($this, 'convertAttributeCondition'), $content);

		// Convert Blade-style inline directives.
		$parentheses = self::_getRegexpForParentheses(2);
		$regexp = '#\s*(?<!@)@(checked|selected|disabled|readonly|required)\x20?(' . $parentheses . ')#';
		$content = preg_replace_callback($regexp, array($this, 'convertAttributeDirective'), $content);

		// Convert Blade-style @class and @style conditions.
		$regexp = '#\s*(?<!@)@(class|style)\x20?(' . $parentheses . ')#';
		$content = preg_replace_callback($regexp, array($this, 'convertAttributeList'), $content);

		return $content;
	}

	private function convertAttributeCondition($match)
	{
		$condition = sprintf(($match[3] === 'unless') ? 'if (!(%s)):' : 'if (%s):', self::_convertVariableScope($match[4]));
		return sprintf('<?php %s ?> %s="%s"<?php endif; ?>', $condition, $match[1], $match[2] ?: $match[1]);
	}

	private function convertAttributeDirective($match)
	{
		$condition = self::_convertVariableScope($match[2]);
		return sprintf('<?php if %s: ?> %s="%s"<?php endif; ?>', $condition, $match[1], $match[1]);
	}

	private function convertAttributeList($match)
	{
		$attribute = trim($match[1]);
		$definitions = self::_convertVariableScope(substr($match[2], 1, -1));
		return sprintf("<?php echo \$this->_v2_buildAttribute('%s', %s); ?>", $attribute, $definitions);
	}

	/**
	 * Convert miscellaneous directives.
	 *
	 * @csrf
	 * @json($var)
	 * @lang('foo.bar')
	 * @dump($var, $var, ...)
	 * @dd($var, $var, ...)
	 * @stack('name')
	 * @url(['mid' => $mid, 'act' => $act])
	 * @widget('name', $args)
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _convertMiscDirectives($content)
	{
		// Insert CSRF tokens.
		$content = preg_replace_callback('#(?<!@)@csrf\b#', function($match) {
			return '<input type="hidden" name="_rx_csrf_token" value="<?php echo \Security::getTemplateFormToken(); ?>" />';
		}, $content);

		// Insert JSON, lang codes, and dumps.
		$parentheses = self::_getRegexpForParentheses(2);
		$content = preg_replace_callback('#(?<!@)@(json|lang|dump|dd|stack|url|widget)\x20?('. $parentheses . ')#', array($this, 'convertMiscDirective'), $content);

		return $content;
	}

	private function convertMiscDirective($match)
	{
		$args = self::_convertVariableScope(substr($match[2], 1, -1));
		switch ($match[1])
		{
			case 'json':
				return sprintf('<?php echo $this->config->context === \'JS\' ? ' .
					'json_encode(%s, self::$_json_options2) : ' .
					'htmlspecialchars(json_encode(%s, self::$_json_options), \ENT_QUOTES, \'UTF-8\', false); ?>', $args, $args);
			case 'lang':
				return sprintf('<?php echo $this->config->context === \'HTML\' ? $this->_v2_lang(%s) : $this->_v2_escape($this->_v2_lang(%s)); ?>', $args, $args);
			case 'dump':
				return sprintf('<?php ob_start(); var_dump(%s); \$__dump = ob_get_clean(); echo rtrim(\$__dump); ?>', $args);
			case 'dd':
				return sprintf('<?php while (ob_get_level()) ob_end_flush(); var_dump(%s); exit(); ?>', $args);
			case 'stack':
				return sprintf('<?php echo implode("\n", (isset(self::\$_stacks[%1$s]) ? self::\$_stacks[%1$s] : array())) . "\n"; ?>', $args);
			case 'url':
				return sprintf('<?php echo $this->config->context === \'HTML\' ? getUrl(%s) : $this->_v2_escape(getNotEncodedUrl(%s)); ?>', $args, $args);
			case 'widget':
				return sprintf('<?php echo $this->_v2_widget(%s); ?>', $args);
			default:
				return $match[0];
		}
	}

	/**
	 * Convert echo statements.
	 *
	 * XE-style syntax:
	 * {$var|filter}
	 *
	 * Blade-style syntax:
	 * {{ $var | filter }}
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _convertEchoStatements($content)
	{
		// Convert {{ double }} curly braces.
		$content = preg_replace_callback('#(?<!@)\{\{(.+?)\}\}#s', array($this, '_arrangeOutputFilters'), $content);

		// Convert {!! unescaped !!} curly braces.
		$content = preg_replace_callback('#(?<!@)\{!!(.+?)!!\}#s', array($this, 'convertRawEcho'), $content);

		// Exclude {single} curly braces in non-HTML contexts.
		$content = preg_replace_callback('#(<\?php \$this->config->context = \'(?:CSS|JS)\'; \?>)(.*?)(<\?php \$this->config->context = \'HTML\'; \?>)#s', function($match) {
			$match[2] = preg_replace_callback('#(?<!\{)\{(?!\s)([^{}]+?)\}#', function($m) {
				$warning = preg_match('#^\$\w#', $m[1]) ? '<?php trigger_error("Template v1 syntax not allowed in CSS/JS context", \E_USER_WARNING); ?>' : '';
				return '&#x1B;&#x7B;' . $warning . $m[1] . '&#x1B;&#x7D;';
			}, $match[2]);
			return $match[1] . $match[2] . $match[3];
		}, $content);

		// Convert {single} curly braces.
		$content = preg_replace_callback('#(?<!\{)\{(?!\s)([^{}]+?)\}#', array($this, '_arrangeOutputFilters'), $content);

		return $content;
	}

	private function convertRawEcho($match)
	{
		$match[1] .= '|noescape';
		return $this->_arrangeOutputFilters($match);
	}

	/**
	 * Subroutine for applying filters to an echo statement.
	 *
	 * @param array $match
	 * @return string
	 */
	protected function _arrangeOutputFilters(array $match)
	{
		// Split content into filters.
		$filters = array_map('trim', preg_split('#(?<![\\\\\|])\|(?![\|\'"])#', $match[1]));
		$str = strtr(array_shift($filters), array('\\|' => '|'));

		// Set default escape option.
		if (preg_match('/^\\$(?:user_)?lang->\\w+$/', $str))
		{
			$escape_option = 'autocontext_lang';
		}
		else
		{
			$escape_option = 'autocontext';
		}

		// Prevent null errors.
		if (Template::isVariablePath($str) && !Template::startsWith($str, '$lang->'))
		{
			$str = "(isset($str) ? $str : '')";
		}

		// Convert variable scope and escape any curly braces.
		$str = $this->_escapeCurly($str);
		$str = $this->_convertVariableScope($str);

		// Process the escape option first.
		foreach ($filters as $filter)
		{
			if (in_array($filter, array('autoescape', 'autolang', 'escape', 'noescape')))
			{
				$escape_option = $filter;
			}
		}

		// Apply other filters.
		foreach ($filters as $filter)
		{
			// Separate the filter option from the filter name.
			$filter_option = null;
			if (preg_match('#^([a-z0-9_-]+):(.+)$#', $filter, $m))
			{
				$filter = $m[1];
				$filter_option = strtr($m[2], array('\|' => '|'));
				if (!preg_match('#^\$#', $filter_option) && !preg_match('#^([\'"]).*\1$#', $filter_option))
				{
					$filter_option = "'" . escape_sqstr($filter_option) . "'";
				}
				else
				{
					$filter_option = self::_convertVariableScope($filter_option);
				}
			}

			// Apply filters.
			switch ($filter)
			{
				case 'autoescape':
				case 'autolang':
				case 'escape':
				case 'noescape':
					break;
				case 'escapejs':
				case 'js':
					$str = "escape_js({$str})";
					$escape_option = 'noescape';
					break;
				case 'json':
					$str = "json_encode({$str}, self::\$_json_options)";
					$escape_option = 'autocontext_json';
					break;
				case 'strip':
				case 'strip_tags':
					$str = $filter_option ? "strip_tags({$str}, {$filter_option})" : "strip_tags({$str})";
					break;
				case 'trim':
					$str = "trim({$str})";
					break;
				case 'urlencode':
					$str = "rawurlencode({$str})";
					break;
				case 'lower':
					$str = "strtolower({$str})";
					break;
				case 'upper':
					$str = "strtoupper({$str})";
					break;
				case 'nl2br':
					$str = self::_applyEscapeOption($str, $escape_option === 'autocontext' ? 'autoescape' : $escape_option);
					$str = "nl2br({$str})";
					$escape_option = 'noescape';
					break;
				case 'join':
					$str = $filter_option ? "implode({$filter_option}, {$str})" : "implode(', ', {$str})";
					break;
				case 'date':
					$str = $filter_option ? "zdate({$str}, {$filter_option}, false)" : "zdate({$str}, 'Y-m-d H:i:s', false)";
					break;
				case 'format':
				case 'number_format':
					$str = $filter_option ? "number_format({$str}, {$filter_option})" : "number_format({$str})";
					break;
				case 'shorten':
				case 'number_shorten':
					$str = $filter_option ? "\\Rhymix\\Framework\\Template::shortenNumber({$str}, {$filter_option})" : "\\Rhymix\\Framework\\Template::shortenNumber({$str})";
					break;
				case 'link':
					$str = self::_applyEscapeOption($str, $escape_option === 'autocontext' ? 'autoescape' : $escape_option);
					if ($filter_option)
					{
						$filter_option = self::_applyEscapeOption($filter_option, $escape_option === 'autocontext' ? 'autoescape' : $escape_option);
						$str = "'<a href=\"' . ($filter_option) . '\">' . ($str) . '</a>'";
					}
					else
					{
						$str = "'<a href=\"' . ($str) . '\">' . ($str) . '</a>'";
					}
					$escape_option = 'noescape';
					break;
				default:
					$filter = escape_sqstr($filter);
					$str = "'INVALID FILTER ({$filter})'";
			}
		}

		// Apply the escape option and return.
		return '<?php echo ' . self::_applyEscapeOption($str, $escape_option) . '; ?>';
	}

	/**
	 * Subroutine for applying escape options to an echo statement.
	 *
	 * @param string $str
	 * @param string $option
	 * @return string
	 */
	protected static function _applyEscapeOption($str, $option)
	{
		$str2 = strtr($str, array("\n" => ' '));
		switch($option)
		{
			case 'autocontext':
				return "\$this->config->context === 'HTML' ? htmlspecialchars({$str}, \ENT_QUOTES, 'UTF-8', false) : \$this->_v2_escape({$str2})";
			case 'autocontext_json':
				return "\$this->config->context === 'JS' ? {$str2} : htmlspecialchars({$str}, \ENT_QUOTES, 'UTF-8', false)";
			case 'autocontext_lang':
				return "\$this->config->context === 'HTML' ? ({$str}) : \$this->_v2_escape({$str2})";
			case 'autoescape':
				return "htmlspecialchars({$str}, \ENT_QUOTES, 'UTF-8', false)";
			case 'autolang':
				return "(preg_match('/^\\\\\$(?:user_)?lang->\\w+$/', {$str2}) ? ({$str}) : htmlspecialchars({$str}, \ENT_QUOTES, 'UTF-8', false))";
			case 'escape':
				return "htmlspecialchars({$str}, \ENT_QUOTES, 'UTF-8', true)";
			case 'noescape':
				return "{$str}";
			default:
				return "htmlspecialchars({$str}, \ENT_QUOTES, 'UTF-8', false)";
		}
	}

	/**
	 * Add an error message if any supported v1 syntax is found.
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _addDeprecationMessages($content)
	{
		// <!--#include-->, <!--%import-->, etc.
		$content = preg_replace_callback('#<!--(\#include|%import|%unload|%load_js_plugin)\s?\(.+?-->#', function($match) {
			return '<?php trigger_error("' . $match[1] . ' is not supported in template v2", \E_USER_WARNING); ?>';
		}, $content);

		// <block>
		$content = preg_replace_callback('#<block(?=\s)#', function($match) {
			return $match[0] . '<?php trigger_error("block element is not supported in template v2", \E_USER_WARNING); ?>';
		}, $content);

		// cond, loop
		$content = preg_replace_callback('#(?<=\s)(cond|loop)="([^"]+)"#', function($match) {
			if ($match[1] === 'loop' && ctype_alnum($match[2]))
			{
				return $match[0];
			}
			return '<?php trigger_error("' . $match[1] . ' attribute is not supported in template v2", \E_USER_WARNING); ?>';
		}, $content);

		return $content;
	}

	/**
	 * Postprocessing.
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _postprocess($content)
	{
		// Restore curly braces and escaped variables.
		$content = strtr($content, array(
			'&#x1B;&#x7B;' => '{',
			'&#x1B;&#x7D;' => '}',
			'&#x1B;&#x24;' => '$',
			'\\$' => '$',
		));

		// Restore escaped Blade-style directives.
		$content = preg_replace(array(
			'#@(@[a-z]{2,})#',
			'#@(\{\{)#',
		), '$1', $content);

		// Prepend the version number.
		if (!Template::contains($content, '$this->config->version'))
		{
			$content = '<?php $this->config->version = 2; ?>' . $content;
		}

		// Prepend constant check to block direct invocation of the cache file.
		$content = '<?php if (!defined("__XE__")) exit(); ?>' . $content;

		// Remove unnecessary spaces before and after PHP tags.
		$content = preg_replace(array(
			'#^[\x20\x09]+(<\?(?:php\b|=))#m',
			'#(\?>)[\x20\x09]+$#m',
		), '$1', $content);

		return $content;
	}

	/**
	 * Convert variable scope.
	 *
	 * @param string $content
	 * @return string
	 */
	protected function _convertVariableScope($content)
	{
		// Pre-escape function declarations and closures so that variables inside them are not converted.
		$used_vars = array();
		$function_regexp = '#\b(function(?:\s+[a-zA-Z_][a-zA-Z0-9_]*)?)' .
			'(\s*)(' . self::_getRegexpForParentheses(3) . ')' .
			'(\s*)(use\s*\([^()]+\))?' .
			'(\s*:\s*\w+)?' .
			'(\s*)(' . self::_getRegexpForCurlyBraces(8) . ')#';
		$content = preg_replace_callback($function_regexp, function($match) use (&$used_vars) {
			$fn = $match[1] . $match[2] . TemplateParser_v2::_escapeVars($match[3]) .
				$match[4] . TemplateParser_v2::_escapeVars($match[5]) .
				$match[6] . $match[7] . TemplateParser_v2::_escapeVars($match[8]);
			if (Template::startsWith($match[5], 'use'))
			{
				preg_match_all('#\$([a-zA-Z_][a-zA-Z0-9_]*)#', $match[5], $uses);
				foreach ($uses[1] as $var)
				{
					$used_vars[$var] = true;
				}
			}
			return $fn;
		}, $content);
		if (count($used_vars))
		{
			$prefix = ' ';
			foreach ($used_vars as $var => $unused)
			{
				$prefix .= self::_escapeVars('$' . $var) . ' = &$__Context->' . $var . '; ';
			}
			$content = $prefix . $content;
		}

		// Replace variables that need to be enclosed in curly braces, using temporary entities to prevent double-replacement.
		$content = preg_replace_callback('#(?<!\$__Context)->\$([a-zA-Z_][a-zA-Z0-9_]*)#', array($this, 'replaceDynamicProperty'), $content);

		// Replace all other variables with Context attributes.
		$content = preg_replace_callback('#(?<!::|\\\\|\$__Context->|\')\$([a-zA-Z_][a-zA-Z0-9_]*)#', function($match) {
			if (preg_match('/^(?:GLOBALS|_SERVER|_COOKIE|_ENV|_GET|_POST|_REQUEST|_SESSION|__Context|this)$/', $match[1]))
			{
				return '$' . $match[1];
			}
			elseif ($match[1] === 'loop')
			{
				return 'end(self::$_loopvars)';
			}
			else
			{
				return '$__Context->' . $match[1];
			}
		}, $content);

		return $content;
	}

	private function replaceDynamicProperty($match)
	{
		return '->' . self::_escapeCurly('{') . '$__Context->' . $match[1] . self::_escapeCurly('}');
	}

	/**
	 * Get attributes of an HTML tag as an associative array.
	 *
	 * @param string $html
	 * @return array
	 */
	protected static function _getTagAttributes($html)
	{
		$result = array();
		if (preg_match_all('#([a-zA-Z0-9_-]+)="([^"]*)"#', $html, $matches, \PREG_SET_ORDER))
		{
			foreach ($matches as $match)
			{
				$result[$match[1]] = $match[2];
			}
		}
		return $result;
	}

	/**
	 * Get a recursive regular expression to match (balanced (parentheses)).
	 *
	 * The (?R) in the example is replaced with the actual match position (?n)
	 * in order to allow this pattern to be used as part of a larger regexp.
	 *
	 * https://www.php.net/manual/en/regexp.reference.recursive.php
	 * https://stackoverflow.com/a/35271017
	 *
	 * @param int $position_in_regexp
	 * @return string
	 */
	protected static function _getRegexpForParentheses($position_in_regexp)
	{
		return '\([^)(]*+(?:(?' . $position_in_regexp . ')[^)(]*)*+\)';
	}

	/**
	 * Same as above, but for curly braces.
	 *
	 * @param int $position_in_regexp
	 * @return string
	 */
	protected static function _getRegexpForCurlyBraces($position_in_regexp)
	{
		return '\{[^}{]*+(?:(?' . $position_in_regexp . ')[^}{]*)*+\}';
	}

	/**
	 * Escape curly braces so that they will not be interpreted as echo statements.
	 *
	 * @param string $code
	 * @return string
	 */
	protected static function _escapeCurly($code)
	{
		return strtr($code, array(
			'{' => '&#x1B;&#x7B;',
			'}' => '&#x1B;&#x7D;',
		));
	}

	/**
	 * Escape the dollar sign in PHP code so that its scope will not be converted.
	 *
	 * @param string $code
	 * @return string
	 */
	public static function _escapeVars($code)
	{
		return strtr($code, array(
			'$' => '&#x1B;&#x24;',
		));
	}
}
