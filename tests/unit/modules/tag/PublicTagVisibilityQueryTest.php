<?php
require_once _XE_PATH_ . 'tests/_support/CompatibilityTestCase.php';

class PublicTagVisibilityQueryTest extends CompatibilityTestCase
{
	public function testTagCloudExcludesSecretTemporaryAndMismatchedDocuments()
	{
		if(!extension_loaded('pdo_sqlite')) $this->markTestSkipped('Requires PDO SQLite.');
		$this->useQueryFixture();
		$GLOBALS['__DB__']['compatibility'] = new PublicTagVisibilityDB();
		$file = $this->fixture('getTagList.php', '');
		$parser = new XmlQueryParser();
		$parser->parse_xml_query('tag.getTagList', _XE_PATH_ . 'modules/tag/queries/getTagList.xml', $file);
		$args = (object)array('module_srl' => 10, 'list_count' => 20);
		$query = include $file;
		$this->assertTrue($query instanceof Query);
		$sql = 'SELECT ' . $query->getSelectString() . ' FROM ' . $query->getFromString() . ' WHERE ' . $query->getWhereString();
		$sql .= ' GROUP BY ' . $query->getGroupByString() . ' ORDER BY ' . $query->getOrderByString() . ' LIMIT ' . $query->getLimitString();
		$db = new PDO('sqlite::memory:');
		$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$db->exec("CREATE TABLE xe_documents (document_srl INTEGER, module_srl INTEGER, status TEXT);
			INSERT INTO xe_documents VALUES (1,10,'PUBLIC'), (2,10,'SECRET'), (3,10,'TEMP'), (4,20,'PUBLIC');
			CREATE TABLE xe_tags (document_srl INTEGER, module_srl INTEGER, tag TEXT);
			INSERT INTO xe_tags VALUES (1,10,'public'), (2,10,'secret'), (3,10,'temporary'),
				(4,20,'other-board'), (4,10,'wrong-board');");
		$this->assertSame(array('public'), $db->query($sql)->fetchAll(PDO::FETCH_COLUMN));
	}
}

class PublicTagVisibilityDB extends CompatibilityQueryDB
{
	public function addQuotes($value) { return str_replace("'", "''", $value); }
}
