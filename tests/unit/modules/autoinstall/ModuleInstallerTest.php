<?php
require_once _XE_PATH_ . 'classes/file/FileHandler.class.php';
require_once _XE_PATH_ . 'modules/autoinstall/autoinstall.lib.php';
require_once _XE_PATH_ . 'modules/autoinstall/autoinstall.class.php';
require_once _XE_PATH_ . 'modules/autoinstall/autoinstall.admin.controller.php';

class UnchangedCatalogDB extends DB
{
	public function executeQuery($query_id, $args = null, $column_list = null, $source = null)
	{
		$output = new BaseObject();
		$output->data = array((object)array('category_srl' => '7', 'parent_srl' => '0', 'title' => 'Existing', 'list_order' => 0));
		return $output;
	}
}

class ModuleInstallerTest extends \Codeception\TestCase\Test
{
	public function testUnchangedCatalogCategoryReturnsSuccess()
	{
		$previous_info = Context::getDBInfo();
		$previous_db = isset($GLOBALS['__DB__']['unchanged_catalog']) ? $GLOBALS['__DB__']['unchanged_catalog'] : null;
		Context::setDBInfo((object)array('master_db' => array('db_type' => 'unchanged_catalog')));
		$GLOBALS['__DB__']['unchanged_catalog'] = new UnchangedCatalogDB();

		$item = (object)array(
			'category_srl' => (object)array('body' => '7'),
			'parent_srl' => (object)array('body' => '0'),
			'title' => (object)array('body' => 'Existing')
		);
		$catalog = (object)array('response' => (object)array('categorylist' => (object)array('item' => $item)));
		$controller = new autoinstallAdminController();
		$result = $controller->updateCategory($catalog);

		Context::setDBInfo($previous_info);
		if($previous_db === null) unset($GLOBALS['__DB__']['unchanged_catalog']);
		else $GLOBALS['__DB__']['unchanged_catalog'] = $previous_db;
		$this->assertTrue($result->toBool());
	}

	public function testArchivePathValidation()
	{
		$installer = new ModuleInstaller();

		$valid_paths = array(
			'./modules/example/example.class.php',
			'modules/example/conf/info.xml',
			'directory/.../file.php',
		);
		foreach($valid_paths as $path)
		{
			$this->assertTrue($installer->_isSafeArchivePath($path), $path);
		}

		$invalid_paths = array(
			'../../index.php',
			'directory/../../../index.php',
			'..\\..\\index.php',
			'/var/www/index.php',
			'\\\\server\\share\\index.php',
			'C:\\var\\www\\index.php',
			"file.php\0.jpg",
			'',
		);
		foreach($invalid_paths as $path)
		{
			$this->assertFalse($installer->_isSafeArchivePath($path), $path);
		}
	}
}
