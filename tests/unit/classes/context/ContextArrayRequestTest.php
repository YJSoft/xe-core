<?php
require_once _XE_PATH_ . 'tests/_support/CompatibilityTestCase.php';

class ContextArrayRequestTest extends CompatibilityTestCase
{
	private function bootstrappedSource($source)
	{
		return str_replace('%BOOTSTRAP%', var_export(_XE_PATH_ . 'tests/_bootstrap.php', true), $source);
	}

	public function testArrayCallbacksAreDiscardedBeforeRequestParsing()
	{
		$source = <<<'PHP'
require %BOOTSTRAP%;
$_GET['xe_js_callback'] = array('unsafe');
$get = Context::getJSCallbackFunc();
$get_removed = !isset($_GET['xe_js_callback']);
$_POST['xe_js_callback'] = array('unsafe');
$post = Context::getJSCallbackFunc();
$post_removed = !isset($_POST['xe_js_callback']);
$_GET['xe_js_callback'] = 'Widget.done';
$valid = Context::getJSCallbackFunc();
echo json_encode(array($get, $get_removed, $post, $post_removed, $valid));
PHP;
		$this->assertSame('[null,true,null,true,"Widget.done"]', trim($this->runPhp($this->bootstrappedSource($source))));
	}

	public function testArrayLanguageCookieAndSessionParametersDoNotAbortInitialization()
	{
		$source = <<<'PHP'
require %BOOTSTRAP%;
$_SERVER['HTTP_HOST'] = 'example.com';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_TIME'] = time();
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_GET['l'] = array('en');
$_REQUEST['l'] = array('en');
$_COOKIE['lang_type'] = array('fr');
$_POST[session_name()] = array('invalid-session-id');
Context::getInstance()->init();
echo Context::getLangType();
PHP;
		$this->assertSame('en', trim($this->runPhp($this->bootstrappedSource($source))));
	}

	public function testScalarLanguageSelectionStillWorks()
	{
		$source = <<<'PHP'
require %BOOTSTRAP%;
$_SERVER['HTTP_HOST'] = 'example.com';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_TIME'] = time();
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_GET['l'] = 'ko';
$_REQUEST['l'] = 'ko';
$_COOKIE['lang_type'] = 'en';
Context::getInstance()->init();
echo Context::getLangType();
PHP;
		$this->assertSame('ko', trim($this->runPhp($this->bootstrappedSource($source))));
	}
}
