<?php
require_once _XE_PATH_ . 'tests/_support/CompatibilityTestCase.php';

/** @group compatibility */
class CoreCompatibilityTest extends CompatibilityTestCase
{
	public function testContextReturnsNullForMissingKeysAndPreservesStoredValues()
	{
		$this->assertNull(Context::get('missing'));

		foreach(array(null, '', false, 0, '0') as $value)
		{
			Context::set('value', $value, false);
			$this->assertSame($value, Context::get('value'));
		}
	}

	public function testInputErrorSessionUsesAStringUntilAFieldIsStored()
	{
		ModuleHandler::_clearErrorSession();
		$this->assertSame('', $_SESSION['INPUT_ERROR']);
		Context::set('subject', 'Example', true);
		ModuleHandler::_setInputValueToSession();
		$this->assertSame('Example', $_SESSION['INPUT_ERROR']['subject']);
	}

	public function testValidUtf8AliasesDoNotProbeOtherEncodings()
	{
		$this->failOnPhpWarnings(E_DEPRECATED);
		$this->assertSame('article', Context::convertEncodingStr('article'));
		$this->assertSame('게시글', Context::convertEncodingStr('게시글'));
		$this->assertNull(Context::convertEncodingStr(''));
		$this->assertNull(Context::convertEncodingStr('0'));
	}

	public function testEscapeHandlesNullAndMarkup()
	{
		$this->assertSame('', escape(null));
		$this->assertSame('&lt;test&gt;', escape('<test>'));
	}

	public function testContextWithoutDatabaseAndUnknownLanguageCode()
	{
		$this->failOnPhpWarnings();
		$this->assertNull(Context::getSslStatus());
		$this->assertNull(Context::getDefaultUrl());
		$this->assertSame('unknown_language_code', Context::getLang('unknown_language_code'));
	}

	public function testCssOrderRespectsRegistrationOrderAndExplicitPriorities()
	{
		$handler = new FrontEndFileHandler();
		foreach(array('addons' => 0, 'layouts' => 0, 'common' => 0, 'widgets' => -1, 'modules' => 2) as $dir => $index)
		{
			$handler->loadFile(array('./' . $dir . '/' . $dir . '.css', 'all', '', $index));
		}
		$files = array();
		foreach($handler->getCssFileList() as $css) $files[] = basename($css['file']);
		$this->assertSame(array('widgets.css', 'addons.css', 'layouts.css', 'common.css', 'modules.css'), $files);
	}

	public function testParentRelativeAssetPathsRemainRelative()
	{
		$handler = new FrontEndFileHandler();
		$this->assertSame('../shared', $handler->_getAbsFileUrl('../shared'));
		$this->assertSame('../../shared', $handler->_getAbsFileUrl('../../shared'));
		$this->assertSame('/xe/common', $handler->_getAbsFileUrl('./common'));
	}

	public function testFrontendFileMetadataDoesNotReadUndefinedUrlKeys()
	{
		$handler = new FrontEndFileHandler();
		$method = new ReflectionMethod('FrontEndFileHandler', 'getFileInfo');
		$method->setAccessible(true);
		$this->failOnPhpWarnings();
		$local = $method->invoke($handler, './common/css/xe.css', '', 'screen');
		$this->assertNull($local->query);
		$local->index = 40;
		$second = $method->invoke($handler, './common/css/xe.css', '', 'screen');
		$this->assertFalse(property_exists($second, 'index'));
		$this->assertFalse($local->external);
		$external = $method->invoke($handler, 'https://example.com/style.css?v=1', '', 'print');
		$this->assertTrue($external->external);
		$this->assertSame('v=1', $external->query);
	}

	public function testDatabaseSessionReadAcceptsSelectedColumnsOnPhp71AndLater()
	{
		$db = $this->useQueryFixture();
		$session = new sessionModel();
		$session->session_started = true;
		$db->responses['session.getSession'] = null;
		$this->assertSame('', $session->read('session-key'));
		$db->responses['session.getSession'] = (object)array('session_key' => 'session-key', 'val' => 'member_srl|i:42;');
		$this->assertSame('member_srl|i:42;', $session->read('session-key'));
	}

	public function testStaticFactoriesAndFileCacheRoundTrip()
	{
		class_exists('CacheHandler');
		require_once _XE_PATH_ . 'classes/cache/CacheFile.class.php';
		$GLOBALS['__CacheFile__'] = null;
		$cache = CacheFile::getInstance();
		$cache->cache_dir = $this->fixtureDir . 'cache/';
		$this->assertSame($cache, CacheFile::getInstance());
		$key = $this->fixtureName . ':quoted';
		$this->trackGeneratedFile($cache->getCacheFileName($key));
		$value = (object)array('text' => "한글 'quoted' \\ path", 'items' => array(1, false, null));
		$cache->put($key, $value);
		$this->assertEquals($value, $cache->get($key));
		$cache->put($key, 'updated');
		$this->assertSame('updated', $cache->get($key));
		$cache->delete($key);
		$this->assertFalse($cache->get($key));
		$factory = new ReflectionMethod('ExtraVar', 'getInstance');
		$this->assertTrue($factory->returnsReference());
		$extra = &ExtraVar::getInstance(123);
		$this->assertNotSame($extra, ExtraVar::getInstance(123));
		$this->assertInstanceOf('ExtraVar', $extra);
		$this->assertSame(123, $extra->module_srl);
	}

	public function testQueryArrayNormalizesSingleObjectAndPreservesEmptyResults()
	{
		$db = $this->useQueryFixture();
		$row = (object)array('id' => 42);
		foreach(array(null, array(), $row, array($row), false, 0, '0', '', 1) as $data)
		{
			$db->responses['fixture.rows'] = $data;
			$output = executeQueryArray('fixture.rows');
			$this->assertSame(is_array($data) || $data === null ? $data : array($data), $output->data);
		}
	}

	public function testModuleLoaderWithoutExtensionConfiguration()
	{
		unset($GLOBALS['__MODULE_EXTEND__']);
		$model = getModel('document');
		$this->assertInstanceOf('documentModel', $model);
		$this->assertSame($model, getModel('document'));
		$this->assertNull(getModel('compatibility_missing_module'));
	}

	public function testScriptPathWithoutDeprecatedStringFilter()
	{
		$source = 'define("__XE__", true); require ' . var_export(_XE_PATH_ . 'config/config.inc.php', true) . ';'
			. '$_SERVER["SCRIPT_NAME"] = "/xe/<b>site</b>" . chr(39) . chr(34) . "/tools/index.php";'
			. 'set_error_handler(function($level, $message) { throw new Exception($message); });'
			. 'echo getScriptPath();';
		$this->assertSame('/xe/site&#39;&#34;/', $this->runPhp($source));
	}

	public function testLegacyObjectAliasIsOnlyRegisteredBeforePhp72()
	{
		$object = new BaseObject(-1, 'error');
		if(version_compare(PHP_VERSION, '7.2', '<'))
		{
			$this->assertTrue(is_a($object, 'Object'));
		}
		else
		{
			$this->assertFalse(class_exists('Object', false));
		}
	}
}
