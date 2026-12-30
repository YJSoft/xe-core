<?php
require_once _XE_PATH_ . 'tests/_support/CompatibilityTestCase.php';
require_once _XE_PATH_ . 'modules/file/file.class.php';
require_once _XE_PATH_ . 'modules/file/file.admin.model.php';

class IntegratedSearchFileVisibilityQueryTest extends CompatibilityTestCase
{
	private function selectIds($db, $args)
	{
		$file = $this->fixture('getPublicFileList.php', '');
		$parser = new XmlQueryParser();
		$parser->parse_xml_query('file.getPublicFileList', _XE_PATH_ . 'modules/file/queries/getPublicFileList.xml', $file);
		$query = include $file;
		$this->assertTrue($query instanceof Query);
		$sql = 'SELECT ' . $query->getSelectString() . ' FROM ' . $query->getFromString() . ' WHERE ' . $query->getWhereString();
		$sql .= ' ORDER BY ' . $query->getOrderByString() . ' LIMIT ' . $query->getLimitString();
		return array_map('intval', $db->query($sql)->fetchAll(PDO::FETCH_COLUMN));
	}

	public function testOnlyPublicDocumentAndCommentAttachmentsReachSearchResults()
	{
		if(!extension_loaded('pdo_sqlite')) $this->markTestSkipped('Requires PDO SQLite.');
		$this->useQueryFixture();
		$GLOBALS['__DB__']['compatibility'] = new IntegratedSearchFileVisibilityDB();
		$db = new PDO('sqlite::memory:');
		$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$db->exec("CREATE TABLE xe_documents (document_srl INTEGER, module_srl INTEGER, status TEXT);
			INSERT INTO xe_documents VALUES (1,10,'PUBLIC'), (2,10,'SECRET'), (3,10,'PUBLIC'), (4,20,'PUBLIC');
			CREATE TABLE xe_comments (comment_srl INTEGER, module_srl INTEGER, document_srl INTEGER, is_secret TEXT, status INTEGER);
			INSERT INTO xe_comments VALUES (11,10,1,'N',1), (12,10,2,'N',1), (13,10,1,'Y',1), (14,10,1,'N',0), (15,20,1,'N',1);
			CREATE TABLE xe_files (file_srl INTEGER, module_srl INTEGER, upload_target_srl INTEGER, upload_target_type TEXT, isvalid TEXT, direct_download TEXT, source_filename TEXT);
			INSERT INTO xe_files VALUES (1,10,1,'doc','Y','Y','image.png'), (2,10,2,'doc','Y','Y','image.png'),
				(3,10,11,'com','Y','Y','image.png'), (4,10,12,'com','Y','Y','image.png'),
				(5,10,13,'com','Y','Y','image.png'), (6,10,14,'com','Y','Y','image.png'),
				(7,10,1,'mod','Y','Y','image.png'), (8,10,15,'com','Y','Y','image.png'),
				(9,10,3,'doc','Y','Y','image.png'), (10,20,4,'doc','Y','Y','image.png');");
		$args = (object)array('s_module_srl' => '10', 'isvalid' => 'Y', 'direct_download' => 'Y',
			's_filename' => 'image', 'list_count' => 20, 'page' => 1);
		$this->assertSame(array(9, 3, 1), $this->selectIds($db, $args));
		$args->list_count = 2;
		$this->assertSame(array(9, 3), $this->selectIds($db, $args));
	}

	public function testPublicSearchUsesDedicatedQueryBeforePagination()
	{
		$database = $this->useQueryFixture();
		$database->responses['file.getPublicFileList'] = array();
		$database->responses['file.getFileList'] = array();
		$model = new fileAdminModel();
		$model->getFileList((object)array('public_only' => true, 'search_target' => 'filename', 'search_keyword' => 'image'));
		$model->getFileList((object)array('search_target' => 'filename', 'search_keyword' => 'image'));
		$this->assertSame('file.getPublicFileList', $database->queries[0][0]);
		$this->assertSame('file.getFileList', $database->queries[1][0]);
	}
}

class IntegratedSearchFileVisibilityDB extends CompatibilityQueryDB
{
	public function addQuotes($value) { return str_replace("'", "''", $value); }
}
