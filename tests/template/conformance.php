<?php
/** Compare shipped Rhymix fixtures with the output and assets seen by Xnaru. */
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(dirname(__DIR__)));
$base = isset($argv[1]) && $argv[1] === 'root' ? '/' : '/xe/';
$_SERVER['SCRIPT_NAME'] = $base . 'index.php';
$_SERVER['REQUEST_URI'] = $base . 'notice';
$_SERVER['HTTP_HOST'] = 'template.example';
$_SERVER['REQUEST_METHOD'] = 'GET';
require 'tests/_bootstrap.php';

function expectTemplate($name, $expected, $actual)
{
	if ($actual !== $expected) throw new RuntimeException($name . "\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true));
}

function referenceHtml($html)
{
	// The upstream fixtures omit blank lines and leading/trailing indentation.
	$lines = array_map('trim', explode("\n", trim($html)));
	return implode("\n", array_filter($lines, 'strlen'));
}

function templateAsset($assets, $url)
{
	foreach ($assets as $asset)
	{
		if (strtok($asset['file'], '?') === $url) return $asset;
	}
	return null;
}

$dir = 'modules/' . uniqid('conformance_') . '/';
$ref = 'tests/reference/rhymix/tests/_data/template/';
register_shutdown_function(array('FileHandler', 'removeDir'), $dir);
register_shutdown_function(array('FileHandler', 'removeDir'), 'files/cache/template/' . $dir);
foreach (array('v2contextual.html', 'v2lang.html', 'v2varscope.html', 'v2example.html', 'incl/scopetest1.html', 'incl/scopetest2.html', 'incl/eachtest.html', 'incl/empty.html', 'css/style.scss', 'css/style.css', 'js/test.js') as $name)
{
	$source = file_get_contents($ref . $name);
	// Use long arrays in the include arguments written by the fixture author.
	$source = preg_replace("/\\['foobar' => ('Included #[123]')\\]/", "array('foobar' => $1)", $source);
	if ($name === 'v2example.html')
	{
		$source = str_replace(array('Rhymix\\Framework\\Push', '\\RX_BASEURL'), array('Rhymix\\Framework\\TemplateRequest', 'getScriptPath()'), $source);
	}
	FileHandler::writeFile($dir . $name, $source);
}

$template = new TemplateHandler($dir, 'v2contextual.html');
$template->setVars(array('var' => 'Hello <"world"> (\'string\') variable.jpg'));
expectTemplate('HTML, JS, CSS and JSON output', referenceHtml(file_get_contents($ref . 'v2contextual.executed.html')), referenceHtml($template->compile()));

$template = new TemplateHandler($dir, 'v2varscope.html');
expectTemplate('Variable scope across both include syntaxes', referenceHtml(file_get_contents($ref . 'v2varscope.executed.html')), referenceHtml($template->compile()));
expectTemplate('Scoped child registers its JavaScript', true, (bool)templateAsset(Context::getJsFile(), $base . $dir . 'js/test.js'));

foreach (array(1 => 'document', 2 => 'member') as $index => $module)
{
	$template = new TemplateHandler($dir, 'v2lang.html');
	$template->source_name = $module;
	expectTemplate('Module-scoped translation fallback', referenceHtml(file_get_contents($ref . 'v2lang.executed' . $index . '.html')), referenceHtml($template->compile()));
}

// This upstream example contains author-written PHP 7 return types.
if (PHP_VERSION_ID >= 70000)
{
	Mobile::setMobile(false);
	$template = new TemplateHandler($dir, 'v2example.html');
	$html = $template->compile();
	foreach (array('executed' => $html, 'fragment' => $template->getFragment('rhymix')) as $part => $output)
	{
		$expected = file_get_contents($ref . 'v2example.' . $part . '.html');
		$expected = str_replace(array('/rhymix/tests/_data/template/', '/rhymix/', 'Rhymix\\Framework\\Push', 'name="_rx_csrf_token" value=""'), array($base . $dir, $base, 'Rhymix\\Framework\\TemplateRequest', 'name="_rx_csrf_token" value="' . Security::getTemplateFormToken() . '"'), $expected);
		expectTemplate('Upstream general example ' . $part, referenceHtml($expected), referenceHtml($output));
	}
	expectTemplate('The plugin loads in the body', true, (bool)templateAsset(Context::getJsFile('body'), $base . 'common/js/plugins/ckeditor/ckeditor/ckeditor.js'));
	$style = templateAsset(Context::getCSSFile(), $base . $dir . 'css/style.css');
	expectTemplate('Stylesheet retains its media', 'print', $style['media']);
}

FileHandler::writeFile($dir . 'row.html', 'HTML');
FileHandler::writeFile($dir . 'row.blade.php', 'Blade');
FileHandler::writeFile($dir . 'conditions.html', "\xEF\xBB\xBF@version(2)\r\n" .
	'<include src="row" cond="0" /><include src="row" if="$visible" /><include src="row" unless="count($items) > 0" />' .
	"@includeUnless(false, 'row.blade.php')@empty(count(\$items))empty@endempty");
$template = new TemplateHandler($dir, 'conditions.html');
$template->setVars(array('visible' => true, 'items' => array()));
expectTemplate('BOM, CRLF, XML include guards and expression in @empty', "HTML\nHTML\nBlade\nempty", trim($template->compile()));

FileHandler::writeFile($dir . 'assets.html', '<load target="https://example.test/legacy.css" /><load target="https://example.test/old-ie.css" targetie="lte IE 8" />');
$template->compile($dir, 'assets.html');
$legacy = templateAsset(Context::getCSSFile(), 'https://example.test/legacy.css');
expectTemplate('v1 external CSS loads for every browser', '', $legacy['targetie']);
$legacy = templateAsset(Context::getCSSFile(), 'https://example.test/old-ie.css');
expectTemplate('v1 preserves an explicit IE condition', 'lte IE 8', $legacy['targetie']);

FileHandler::writeFile($dir . 'assets.blade.php', <<<'TPL'
@load('js/test.js', 'body')
<load src="css/style.css" media="print" />
@load('https://example.test/theme.css')
@load('https://fonts.example/css2?family=Example')
TPL
);
$template = new TemplateHandler($dir, 'assets.blade.php');
$template->compile();
$localStyle = templateAsset(Context::getCSSFile(), $base . $dir . 'css/style.css');
expectTemplate('XML load preserves the stylesheet media', 'print', $localStyle['media']);
$externalStyle = templateAsset(Context::getCSSFile(), 'https://example.test/theme.css');
expectTemplate('External CSS is visible to every browser', '', $externalStyle['targetie']);
expectTemplate('External CSS endpoint keeps its query', true, (bool)templateAsset(Context::getCSSFile(), 'https://fonts.example/css2'));
FileHandler::writeFile($dir . 'unload.blade.php', "<unload src=\"css/style.css\" media=\"print\" />@unload('js/test.js')@unload('https://fonts.example/css2?family=Example')");
$template->compile($dir, 'unload.blade.php');
expectTemplate('Remove print stylesheet', null, templateAsset(Context::getCSSFile(), $base . $dir . 'css/style.css'));
expectTemplate('Remove local script', null, templateAsset(Context::getJsFile('body'), $base . $dir . 'js/test.js'));
expectTemplate('Remove external endpoint', null, templateAsset(Context::getCSSFile(), 'https://fonts.example/css2'));

FileHandler::writeFile($dir . 'fragments.blade.php', '<fragment name="outer">A@fragment(\'inner\')B@endfragment<fragment name="last">C</fragment>D</fragment>');
$template = new TemplateHandler($dir, 'fragments.blade.php');
expectTemplate('Nested fragments in output', 'ABCD', trim($template->compile()));
foreach (array('outer' => 'ABCD', 'inner' => 'B', 'last' => 'C') as $name => $expected)
{
	expectTemplate('Captured fragment ' . $name, $expected, $template->getFragment($name));
}
$template->execute($template->parse('new render'));
expectTemplate('Fragments belong to the current render', null, $template->getFragment('outer'));

FileHandler::writeFile($dir . 'recurse.blade.php', <<<'TPL'
@foreach($items as $item){{ $loop->depth }}@if($nested)@include('recurse', array('items' => array(1), 'nested' => false))@endif{{ $loop->depth }}@endforeach
TPL
);
$template = new TemplateHandler($dir, 'recurse.blade.php');
$template->setVars(array('items' => array(1), 'nested' => true));
expectTemplate('Recursive include restores the parent loop', '1221', preg_replace('/\s+/', '', $template->compile()));

$display = new HTMLDisplayHandler();
Context::setResponseMethod('HTML');
Context::set('layout_info', (object)array('layout_srl' => 0));
Context::set('act', 'dispBoardContent');
Context::set('title', '<XE>', false);
Context::set('document_body', '<p>{{ $title }} {@ $title = "literal" }</p>', false);
foreach (array(false, true) as $mobile)
{
	Mobile::setMobile($mobile);
	$view = $mobile ? new boardMobile() : new boardView();
	$view->setTemplatePath($dir);
	$view->setLayoutPath($dir);
	FileHandler::writeFile($dir . 'plain.html', '{$document_body|noescape}');
	FileHandler::writeFile($dir . 'blade.blade.php', "@mobile
M@endmobile@desktop
P@enddesktop{!! \$document_body !!}");
	FileHandler::writeFile($dir . 'frame.blade.php', '<main>{!! $content !!}</main>');
	FileHandler::writeFile($dir . 'frame.html', '<main>{$content|noescape}</main>');
	$view->setTemplateFile('plain');
	$view->setLayoutFile('frame.blade.php');
	expectTemplate('v1 view in v2 layout', '<main>' . Context::get('document_body') . '</main>', trim(str_replace("\n", '', $display->toDoc($view))));
	$view->setTemplateFile('blade');
	$view->setLayoutFile('frame');
	expectTemplate('v2 view in v1 layout', '<main>' . ($mobile ? 'M' : 'P') . Context::get('document_body') . '</main>', trim(str_replace("\n", '', $display->toDoc($view))));
}

// Existing views can set their name before the skin path. Recheck the actual files on each selection.
$view = new boardMobile();
$view->module_info = (object)array('use_category' => 'N');
$view->dispBoardCategory();
$view->setTemplatePath($dir);
FileHandler::writeFile($dir . 'category.blade.php', 'Blade category');
expectTemplate('Mobile board finds a Blade-only category', 'category.blade.php', $view->getTemplateFile());
FileHandler::writeFile($dir . 'category.html', 'HTML category');
expectTemplate('Adding a same-name HTML skin takes precedence', 'category.html', $view->getTemplateFile());
FileHandler::removeFile($dir . 'category.html');
expectTemplate('Removing HTML selects the Blade skin again', 'category.blade.php', $view->getTemplateFile());

$member = new memberView();
$member->member_config = (object)array('identifier' => 'user_id');
$member->setTemplatePath($dir);
$_SESSION['is_logged'] = true;
Context::set('logged_info', (object)array('member_srl' => 42, 'user_id' => 'test'));
Context::set('site_module_info', (object)array('domain' => 'template.example'));
FileHandler::writeFile($dir . 'rechecked_password.blade.php', 'Password');
$member->dispMemberModifyInfoBefore();
expectTemplate('Password confirmation keeps the custom member skin', 'rechecked_password.blade.php', $member->getTemplateFile());

require_once _XE_PATH_ . 'widgets/language_select/language_select.class.php';
$widget = new language_select();
$widget->widget_path = $dir;
FileHandler::writeFile($dir . 'skins/example/language_select.blade.php', '{{ $colorset }}');
expectTemplate('Widget loads a Blade-only skin', 'blue', trim($widget->proc((object)array('skin' => 'example', 'colorset' => 'blue'))));

$template = new TemplateHandler($dir, 'row.blade.php');
expectTemplate('Cold cache', 'Blade', trim($template->compile()));
$cacheTime = time() + 10;
touch($template->cache_path, $cacheTime);
clearstatcache();
expectTemplate('Warm cache', 'Blade', trim($template->compile()));
expectTemplate('Warm render leaves the cache untouched', $cacheTime, filemtime($template->cache_path));
FileHandler::writeFile($dir . 'row.blade.php', 'Updated');
touch($dir . 'row.blade.php', $cacheTime + 1);
clearstatcache();
expectTemplate('Recompile edited source', 'Updated', trim($template->compile()));
Rhymix\Framework\Template::invalidateFile(_XE_PATH_, $dir . 'row.blade.php');
expectTemplate('Explicit cache invalidation removes compiled PHP', false, is_file($template->cache_path));
expectTemplate('Rebuild invalidated cache', 'Updated', trim($template->compile()));

// Render bundled templates with the data they normally receive from their views.
class TemplateConformanceDocument
{
	public $document_srl = 42;
	public $comment_page_navigation = null;

	public function getTitleText() { return 'Title with "quotes" & <tags>'; }
	public function getContent($preview) { return '<p>{{ literal }}</p>'; }
	public function __call($name, $args) { return false; }
}

$document = new TemplateConformanceDocument();
Context::set('oDocument', $document);
Context::set('module_info', (object)array('use_category' => 'N', 'display_author' => 'N'));
Context::set('grant', (object)array('write_comment' => false));
$template = new TemplateHandler('modules/board/skins/default', '_read');
$html = $template->compile();
expectTemplate('Board share title is valid JSON', 1, preg_match('/var sTitle = (.*);/', $html, $matches));
expectTemplate('Board share title round trip', $document->getTitleText(), json_decode($matches[1]));
expectTemplate('Board renders literal document content', true, strpos($html, $document->getContent(false)) !== false);

$template = new TemplateHandler('modules/editor/skins/ckeditor', 'editor');
$template->setVars(array('content_style_path' => 'modules/editor/styles/default', 'editor_height' => 240,
	'editor_sequence' => 17, 'enable_component' => true, 'component_list' => array('example' => (object)array('title' => 'Example'))));
$html = $template->compile();
expectTemplate('CKEditor receives its sequence', true, strpos($html, 'xe_editor_sequence: 17') !== false);
expectTemplate('CKEditor components are valid JSON', 1, preg_match('/xe_component_arrays = (.*);/', $html, $matches));
expectTemplate('CKEditor component labels', array('example' => 'Example'), json_decode($matches[1], true));

$template = new TemplateHandler('modules/admin/tpl', 'config_ftp');
$template->setVars(array('ftp_info' => (object)array('ftp_user' => 'A&B'), 'success_return_url' => '/admin'));
$html = $template->compile();
expectTemplate('Admin form retains the action', true, strpos($html, 'value="procInstallAdminSaveFTPInfo"') !== false);
expectTemplate('Admin input escapes its value', true, strpos($html, 'value="A&amp;B"') !== false);

echo 'Template conformance passed at ' . $base . ' on PHP ' . PHP_VERSION . PHP_EOL;
