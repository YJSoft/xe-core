<?php
/** Execute both Rhymix parsers and the PHP they generate on every supported interpreter. */
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(dirname(__DIR__)));
$_SERVER['SCRIPT_NAME'] = '/xe/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/xe/notice';
$_SERVER['HTTP_HOST'] = 'template.example';
$_SERVER['HTTP_USER_AGENT'] = 'XE template test';
require 'tests/_bootstrap.php';


function checkTemplateResult($description, $expected, $actual)
{
	if ($expected !== $actual)
	{
		throw new RuntimeException($description . "\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true));
	}
}

$directory = 'modules/template_test_' . uniqid() . '/';
FileHandler::makeDir($directory);
$cacheDirectory = 'files/cache/template/' . $directory;
register_shutdown_function(function() use ($directory, $cacheDirectory) {
	FileHandler::removeDir($directory);
	FileHandler::removeDir($cacheDirectory);
});

$vars = array('title' => '<XE>', 'rows' => array('A', 'B'), 'pager' => (object)array('page' => 3));
Context::set('title', $vars['title'], false);
$cases = array(
	'arithmetic.html' => array('<block cond="$pager->page-1">{$pager->page-1}</block>', '2'),
	'arithmetic.blade.php' => array('{{ $pager->page-1 }}', '2'),
	'list.html' => array('{$title}', '<XE>'),
	'list.blade.php' => array('{{ $title }}', '&lt;XE&gt;'),
	'config.html' => array('<config version="2" />' . "\n" . '{{ $title }}', '&lt;XE&gt;'),
	'directive.html' => array('@version(2)' . "\n" . '@foreach($rows as $row){{ $row }}@endforeach', 'AB'),
	'explicit.blade.php' => array('@version(1)' . "\n" . '<config autoescape="off" />' . "\n" . '{$title}', '<XE>'),
	'stack.blade.php' => array("@push('head')one@endpush\n@stack('head')", 'one'),
	'include.blade.php' => array("@include('list')", '&lt;XE&gt;'),
	'mixed.blade.php' => array("@include('list.html')", '<XE>'),
	'each.blade.php' => array("@each('list', \$rows, 'title')", 'AB'),
	'form.html' => array('<form no-return-url="true"></form>', '<form ><input type="hidden" name="act" value="" /><input type="hidden" name="mid" value="" /><input type="hidden" name="vid" value="" /></form>'),
);
foreach ($cases as $name => $case)
{
	FileHandler::writeFile($directory . $name, $case[0]);
	$template = new Rhymix\Framework\Template($directory, $name);
	$template->setVars($vars);
	checkTemplateResult($name, $case[1], trim($template->compile()));
}

foreach (array('list' => '<XE>', 'stack' => 'one' . "\n" . 'one') as $name => $expected)
{
	$template = new Rhymix\Framework\Template($directory, $name);
	$template->setVars($vars);
	checkTemplateResult('Extension lookup and warm cache for ' . $name, $expected, trim($template->compile()));
}

$upstream = 'tests/reference/rhymix/tests/_data/template/';
foreach (array('v2pushstack', 'v2validation', 'v2loops') as $fixture)
{
	$name = $fixture . '.html';
	$source = file_get_contents($upstream . $name);
	if ($fixture === 'v2loops')
	{
		// The sample initializes its data with PHP 5.4 array literals in an @php block.
		$source = str_replace(array("= ['", "'];"), array("= array('", "');"), $source);
	}
	FileHandler::writeFile($directory . $name, $source);
	$template = new Rhymix\Framework\Template($directory, $name);
	$expected = file_get_contents($upstream . $fixture . '.executed.html');
	// Like the upstream tests, ignore indentation and blank lines around directives.
	checkTemplateResult($fixture, preg_replace('/\s+/', ' ', trim($expected)),
		preg_replace('/\s+/', ' ', trim($template->compile())));
	if ($fixture === 'v2pushstack') checkTemplateResult('Registered stack entries', 4, count($template->getStack('cms')));
}

$handler = TemplateHandler::getInstance();
foreach (array('{$title}' => '&lt;XE&gt;', '<config autoescape="off" />' . "\n" . '{$title}' => '<XE>') as $source => $expected)
{
	// Use the FaceOff override argument to exercise the actual bundled path policy.
	$file = $directory . md5($source) . '.html';
	FileHandler::writeFile($file, $source);
	checkTemplateResult('XE bundled v1', $expected, trim($handler->compile('common/tpl', 'default_layout.html', $file)));
}
// Exercise selection through the same public entry points as a module view.
Context::set('layout', 'none');
Context::set('act', 'dispBoardContent');
Context::setResponseMethod('HTML');
$view = new ModuleObject;
$view->setTemplateFile('only');
$view->setTemplatePath($directory);
FileHandler::writeFile($directory . 'only.blade.php', '{{ $title }}');
$display = new HTMLDisplayHandler;
checkTemplateResult('Filename set before template path', 'only.blade.php', $view->getTemplateFile());
checkTemplateResult('Blade module view', '&lt;XE&gt;', trim($display->toDoc($view)));
$view->setTemplateFile('list');
checkTemplateResult('Prefer existing HTML', 'list.html', $view->getTemplateFile());
checkTemplateResult('Legacy HTML module view', '<XE>', trim($display->toDoc($view)));
$view->setTemplateFile('config.html');
checkTemplateResult('Versioned HTML module view', '&lt;XE&gt;', trim($display->toDoc($view)));
checkTemplateResult('Cached versioned HTML module view', '&lt;XE&gt;', trim($display->toDoc($view)));
$view->setTemplateFile('list.blade.php');
Context::set('layout', '');
Context::set('layout_info', (object)array('layout_srl' => 0));
$view->setLayoutFile('outer');
$view->setLayoutPath($directory);
FileHandler::writeFile($directory . 'outer.blade.php', '<main>{!! $content !!}</main>');
checkTemplateResult('Blade layout', '<main>&lt;XE&gt;</main>', trim($display->toDoc($view)));
// Layout discovery uses the same entry name on desktop and mobile.
$layoutName = basename($directory);
foreach (array('layouts' => 'P', 'm.layouts' => 'M') as $root => $device)
{
	$layoutDir = $root . '/' . $layoutName;
	FileHandler::writeFile($layoutDir . '/layout.blade.php', '<main>{{ $title }}</main>');
	register_shutdown_function(array('FileHandler', 'removeDir'), $layoutDir);
	checkTemplateResult('Discover Blade layout in ' . $root, true, getModel('layout')->isExistsLayoutFile($layoutName, $device));
}
Context::setLangType('en');
Context::setLang('board', 'current module meaning');
Context::setLang('greeting', 'Hello %s');
$guestTemplate = new Rhymix\Framework\Template;
checkTemplateResult('Guest context', false, $guestTemplate->user->isMember());
Context::set('logged_info', (object)array('member_srl' => 123, 'nick_name' => 'Pat', 'is_admin' => 'N'));
Context::set('grant', (object)array('read' => true, 'write' => false));
Context::set('page', '4', true);
FileHandler::writeFile($directory . 'lang/en.lang.php', '<?php $lang->template_test = "This module";');
$runtime = <<<'TEMPLATE'
@lang('greeting', 'Pat')|@lang('board.board')|@lang('board.unknown_key')|@lang('this.template_test')|
@auth()member@endauth@can('read')/read@endcan@cannot('write')/readonly@endcannot@canany(array('edit','read'))/any@endcanany|
{{ $this->request->get('page', 'int') }}|{{ $this->request->getMethod() }}|{{ $this->request->getFullUrl() }}|{{ $this->user->nick_name }}
TEMPLATE;
FileHandler::writeFile($directory . 'runtime.blade.php', $runtime);
$expected = "Hello Pat|Board|board.unknown_key|This module|\nmember/read/readonly/any|\n4|POST|http://template.example/xe/notice|Pat";
checkTemplateResult('XE language, grants, request and user', $expected, trim($handler->compile($directory, 'runtime.blade.php')));
checkTemplateResult('Scoped language leaves current module intact', 'current module meaning', Context::getLang('board'));

FileHandler::writeFile($directory . 'widget.blade.php', "@widget('widgetContent', array('body' => '" . base64_encode('XE widget body') . "'))");
checkTemplateResult('Widget directive invokes the XE controller', true, strpos($handler->compile($directory, 'widget.blade.php'), 'XE widget body') !== false);
checkTemplateResult('Preview uses Blade layout syntax', '<p>&lt;XE&gt;</p>', trim($handler->renderLayoutPreview($directory, 'outer', '<p>{{ $title }}</p>')));
checkTemplateResult('Preview does not replace the saved layout cache', '<main>&lt;XE&gt;</main>', trim($display->toDoc($view)));

FileHandler::writeFile($directory . 'form.blade.php', '<form method="post">@csrf</form>');
$form = $handler->compile($directory, 'form.blade.php');
checkTemplateResult('Token field', 1, preg_match('/name="_rx_csrf_token" value="([a-f0-9]{64})"/', $form, $match));
Context::set('site_module_info', (object)array('domain' => 'template.example'));
$_SERVER['HTTP_ORIGIN'] = 'http://template.example';
$_POST['_rx_csrf_token'] = $match[1];
checkTemplateResult('Session token and trusted origin', true, Security::checkCSRFRequest());
unset($_SESSION['XE_TEMPLATE_FORM_TOKEN']);
checkTemplateResult('Another session cannot submit the same token', false, Security::checkCSRFRequest());
$_SESSION['XE_TEMPLATE_FORM_TOKEN'] = $match[1];
$_POST['_rx_csrf_token'] = 'invalid';
checkTemplateResult('Invalid submitted token', false, Security::checkCSRFRequest());
unset($_POST['_rx_csrf_token']);
checkTemplateResult('Legacy form without token', true, Security::checkCSRFRequest());
checkTemplateResult('Personalized form is unsuitable for a shared cache', true, Security::containsTemplateFormToken($form));
// A configured local external page may be shared by Xnaru installations above the Xnaru root.
$outside = sys_get_temp_dir() . '/' . basename($directory) . '_page';
FileHandler::makeDir($outside);
register_shutdown_function(array('FileHandler', 'removeDir'), $outside);
$page = new pageView;
$page->proc_tpl = true;
$outputCache = $outside . '/result.cache.php';
$file = $outside . '/index.html';
$child = $outside . '/child.html';
FileHandler::writeFile($file, "@version(2)\n@include('child.html')");
FileHandler::writeFile($child, '<config autoescape="on" />{$title}<?php include "label.inc"; ?>');
FileHandler::writeFile($outside . '/label.inc', '<?php echo " external";');
foreach (array($file, $child) as $source)
{
	$external = Rhymix\Framework\Template::forExternalPage($source);
	register_shutdown_function(array('FileHandler', 'removeFile'), $external->cache_path);
}
$includePath = get_include_path();
Context::set('tpl_path', 'parent/');
checkTemplateResult('External page and relative includes', '&lt;XE&gt; external', trim($page->executeFile($file, 5, $outputCache)));
checkTemplateResult('External page restores the template path', 'parent/', Context::get('tpl_path'));
checkTemplateResult('External page restores the PHP include path', $includePath, get_include_path());
// executeFile() derives a source-specific filename from the requested cache path.
$sharedOutputs = glob($outside . '/result*.cache.php');
checkTemplateResult('External page creates one shared output', 1, count($sharedOutputs));
touch($sharedOutputs[0], time() + 5);
clearstatcache();
Context::set('title', 'Changed');
checkTemplateResult('External page reuses output during its interval', '&lt;XE&gt; external', trim($page->executeFile($file, 5, $outputCache)));
FileHandler::writeFile($file, "@version(2)\n<form>@csrf</form>");
touch($file, time() + 10);
clearstatcache();
checkTemplateResult('External source change replaces cached output', true, Security::containsTemplateFormToken($page->executeFile($file, 5, $outputCache)));
checkTemplateResult('Token-bearing external page clears its shared output', array(), glob($outside . '/result*.cache.php'));
FileHandler::writeFile($file, '<?php throw new Exception("external template test"); ?>');
touch($file, time() + 20);
clearstatcache();
$level = ob_get_level();
try
{
	$page->executeFile($file, 0, $outputCache);
	throw new RuntimeException('Expected external template exception');
}
catch (Exception $e)
{
	checkTemplateResult('Propagate external template exceptions', 'external template test', $e->getMessage());
}
checkTemplateResult('Restore include path after exception', $includePath, get_include_path());
checkTemplateResult('Restore context after exception', 'parent/', Context::get('tpl_path'));
checkTemplateResult('Restore output buffer after exception', $level, ob_get_level());
$page->proc_tpl = false;
FileHandler::writeFile($file, '<?php echo "PHP"; ?>{{ $title }}');
checkTemplateResult('Raw external page', '<?php echo "PHP"; ?>{{ $title }}', $page->executeFile($file, 0, $outputCache));
$page->proc_php = true;
checkTemplateResult('PHP-only external page', 'PHP{{ $title }}', $page->executeFile($file, 0, $outputCache));

echo 'Template rendering passed on PHP ' . PHP_VERSION . PHP_EOL;
