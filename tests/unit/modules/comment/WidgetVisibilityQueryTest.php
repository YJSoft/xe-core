<?php
require_once _XE_PATH_ . 'tests/_support/CompatibilityTestCase.php';

class WidgetVisibilityQueryTest extends CompatibilityTestCase
{
	private function selectIds($db, $module, $name, $args)
	{
		$file = $this->fixture($name . '.php', '');
		$parser = new XmlQueryParser();
		$parser->parse_xml_query($module . '.' . $name, _XE_PATH_ . 'modules/' . $module . '/queries/' . $name . '.xml', $file);
		$query = include $file;
		$this->assertTrue($query instanceof Query);
		$sql = 'SELECT ' . $query->getSelectString() . ' FROM ' . $query->getFromString() . ' WHERE ' . $query->getWhereString();
		if($query->getGroupByString()) $sql .= ' GROUP BY ' . $query->getGroupByString();
		$sql .= ' ORDER BY ' . $query->getOrderByString() . ' LIMIT ' . $query->getLimitString();
		return array_map('intval', $db->query($sql)->fetchAll(PDO::FETCH_COLUMN));
	}

	public function testWidgetsFilterCommentsAndImagesBeforeTheListLimit()
	{
		if(!extension_loaded('pdo_sqlite')) $this->markTestSkipped('Requires PDO SQLite for in-memory query fixtures.');
		$this->useQueryFixture();
		$GLOBALS['__DB__']['compatibility'] = new WidgetVisibilityQueryDB();
		$db = new PDO('sqlite::memory:');
		$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$db->exec("CREATE TABLE xe_modules (module_srl INTEGER);
			INSERT INTO xe_modules VALUES (10), (20), (30);
			CREATE TABLE xe_documents (document_srl INTEGER, module_srl INTEGER, status TEXT, list_order INTEGER);
			INSERT INTO xe_documents VALUES (1,10,'PUBLIC',9), (2,10,'SECRET',1), (3,20,'TEMP',2), (4,20,'PUBLIC',8), (5,30,'PUBLIC',3);
			CREATE TABLE xe_comments (comment_srl INTEGER, module_srl INTEGER, document_srl INTEGER, is_secret TEXT, status INTEGER, list_order INTEGER);
			INSERT INTO xe_comments VALUES (1,10,1,'Y',1,1), (2,10,2,'N',1,2), (3,20,3,'N',1,3),
				(4,20,4,'N',0,4), (5,20,999,'N',1,5), (6,20,1,'N',1,6), (7,30,5,'N',1,7), (8,20,4,'N',1,8), (9,10,1,'N',1,9);
			CREATE TABLE xe_files (module_srl INTEGER, upload_target_srl INTEGER, direct_download TEXT, isvalid TEXT);
			INSERT INTO xe_files VALUES (10,2,'Y','Y'), (20,3,'Y','Y'), (10,1,'Y','Y'), (20,4,'Y','Y'), (30,5,'Y','Y');");

		// The public comment on document 2 must be hidden along with the secret comment on document 1.
		$comments = (object)array('module_srl' => '10,20', 'list_count' => 5);
		$images = (object)array('module_srls' => '10,20', 'direct_download' => 'Y', 'isvalid' => 'Y', 'statusList' => array('PUBLIC'), 'list_count' => 5);
		$this->assertSame(array(8, 9), $this->selectIds($db, 'comment', 'getNewestPublicCommentList', $comments));
		$this->assertSame(array(4, 1), $this->selectIds($db, 'file', 'getOneFileInDocument', $images));
		$comments->list_count = $images->list_count = 1;
		$this->assertSame(array(8), $this->selectIds($db, 'comment', 'getNewestPublicCommentList', $comments));
		$this->assertSame(array(4), $this->selectIds($db, 'file', 'getOneFileInDocument', $images));
	}
}

class WidgetVisibilityQueryDB extends CompatibilityQueryDB
{
	public function addQuotes($value) { return str_replace("'", "''", $value); }
}
