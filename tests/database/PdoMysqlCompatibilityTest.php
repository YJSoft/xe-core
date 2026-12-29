<?php
require_once _XE_PATH_ . 'tests/_support/CompatibilityTestCase.php';
require_once _XE_PATH_ . 'tests/_support/PdoMysqlContract.php';

/** @group compatibility */
class PdoMysqlCompatibilityTest extends CompatibilityTestCase
{
	public static function drivers()
	{
		return array(array('DBPdo_mysql', false), array('DBPdo_mysql', true), array('DBPdo_mysql_innodb', false), array('DBPdo_mysql_innodb', true));
	}

	private function connectionSettings()
	{
		$config = $this->getModule('Db')->_getConfig();
		preg_match('/(?:^|;)host=([^;]+)/', substr($config['dsn'], 6), $host);
		preg_match('/(?:^|;)dbname=([^;]+)/', substr($config['dsn'], 6), $database);
		preg_match('/(?:^|;)port=([^;]+)/', substr($config['dsn'], 6), $port);
		return array('db_hostname' => $host[1], 'db_port' => isset($port[1]) ? (int)$port[1] : 3306, 'db_database' => $database[1], 'db_userid' => $config['user'], 'db_password' => $config['password'], 'db_table_prefix' => 'xe_');
	}

	/** @dataProvider drivers */
	public function testRealPdoDriverContract($driver, $prepared)
	{
		$self = $this;
		PdoMysqlContract::run($this->connectionSettings(), $driver, $prepared, function($condition, $message) use ($self) { $self->assertTrue($condition, $message); });
	}

	public function testInnoDbAttachmentDeletionFollowsTheOuterTransaction()
	{
		$settings = $this->connectionSettings();
		$settings['db_type'] = 'pdo_mysql_innodb';
		Context::setDBInfo((object)array('master_db' => $settings, 'slave_db' => array($settings), 'use_prepared_statements' => 'Y'));
		$db = DB::getInstance();
		$pdo = $db->master_db['resource'];
		$pdo->exec('CREATE TEMPORARY TABLE xe_files (file_srl int primary key, upload_target_srl int, source_filename text, uploaded_filename text) ENGINE=InnoDB');
		$pdo->exec('CREATE TEMPORARY TABLE xe_documents (document_srl int primary key, uploaded_count int) ENGINE=InnoDB');
		$pdo->exec('INSERT INTO xe_documents VALUES (41, 1)');
		$path = $this->fixture('sample.png', 'old');
		$pdo->exec("INSERT INTO xe_files VALUES (51, 41, 'sample.png', " . $pdo->quote($path) . ")");
		$this->useModuleFixture('module', new PdoAttachmentModuleModel());
		$controller = getController('file');

		$db->begin();
		$db->begin();
		$this->assertTrue($controller->deleteFile(51)->toBool());
		$db->commit();
		$this->assertSame(0, (int)$pdo->query('SELECT uploaded_count FROM xe_documents')->fetchColumn());
		$this->assertTrue(is_file($path));
		$db->rollback();
		$this->assertSame('old', file_get_contents($path));
		$this->assertSame(1, (int)$pdo->query('SELECT uploaded_count FROM xe_documents')->fetchColumn());

		$db->begin();
		$read = $db->executeQuery('file.getFile', (object)array('file_srl' => 51), null, 'master_for_update');
		$this->assertNotFalse(strpos($read->get('_query'), ' FOR UPDATE'));
		$this->assertSame($path, $read->data->uploaded_filename);
		$this->assertTrue($controller->deleteFile(51)->toBool());
		$this->assertTrue(is_file($path));
		$db->commit();
		$this->assertFalse(file_exists($path));
		$this->assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM xe_files')->fetchColumn());
		$db->close();
	}
}

class PdoAttachmentModuleModel
{
	public function getTriggers($name, $position) { return array(); }
}
