<?php
/** Execute both Rhymix parsers and the PHP they generate on every supported interpreter. */
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(dirname(__DIR__)));
$_SERVER['SCRIPT_NAME'] = '/xe/index.php';
require 'tests/_bootstrap.php';
require_once 'common/framework/Template.php';
require_once 'common/framework/parsers/template/TemplateParser_v1.php';
require_once 'common/framework/parsers/template/TemplateParser_v2.php';

function checkTemplateResult($description, $expected, $actual)
{
	if ($expected !== $actual)
	{
		throw new RuntimeException($description . "\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true));
	}
}

$directory = 'tests/_output/template-' . uniqid() . '/';
FileHandler::makeDir($directory);
$cacheDirectory = 'files/cache/template/' . $directory;
register_shutdown_function(function() use ($directory, $cacheDirectory) {
	FileHandler::removeDir($directory);
	FileHandler::removeDir($cacheDirectory);
});

$vars = array('title' => '<XE>', 'rows' => array('A', 'B'));
Context::set('title', $vars['title'], false);
$cases = array(
	'list.html' => array('{$title}', '<XE>'),
	'list.blade.php' => array('{{ $title }}', '&lt;XE&gt;'),
	'config.html' => array('<config version="2" />' . "\n" . '{{ $title }}', '&lt;XE&gt;'),
	'directive.html' => array('@version(2)' . "\n" . '@foreach($rows as $row){{ $row }}@endforeach', 'AB'),
	'explicit.blade.php' => array('@version(1)' . "\n" . '<config autoescape="off" />' . "\n" . '{$title}', '<XE>'),
	'stack.blade.php' => array("@push('head')one@endpush\n@stack('head')", 'one'),
	'include.blade.php' => array("@include('list')", '&lt;XE&gt;'),
	'mixed.blade.php' => array("@include('list.html')", '<XE>'),
	'each.blade.php' => array("@each('list', \$rows, 'title')", 'AB'),
	'form.html' => array('<form no-return-url="true"></form>', '<form ><input type="hidden" name="act" value="" /><input type="hidden" name="mid" value="" /></form>'),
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
}

$legacy = TemplateHandler::getInstance();
foreach (array('{$title}' => '&lt;XE&gt;', '<config autoescape="off" />' . "\n" . '{$title}' => '<XE>') as $source => $expected)
{
	// Use the FaceOff override argument to exercise the actual bundled path policy.
	$file = $directory . md5($source) . '.html';
	FileHandler::writeFile($file, $source);
	$template = new Rhymix\Framework\Template();
	checkTemplateResult('XE bundled v1', $expected, trim($legacy->compile('common/tpl', 'default_layout.html', $file)));
	checkTemplateResult('Rhymix bundled v1', $expected, trim($template->compile('common/tpl', 'default_layout.html', $file)));
	$oldCache = _XE_PATH_ . 'files/cache/template_compiled/' . md5($file . __XE_VERSION__) . '.compiled.php';
	FileHandler::removeFile($oldCache);
}
echo 'Template rendering passed on PHP ' . PHP_VERSION . PHP_EOL;
