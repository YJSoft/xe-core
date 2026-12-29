<?php
require_once _XE_PATH_ . 'tests/_support/CompatibilityTestCase.php';
require_once _XE_PATH_ . 'classes/db/DBMysqli_innodb.class.php';
require_once _XE_PATH_ . 'modules/file/file.class.php';
require_once _XE_PATH_ . 'modules/file/file.controller.php';
require_once _XE_PATH_ . 'modules/file/file.model.php';

class AttachmentTest extends CompatibilityTestCase
{
	private function attachment($path)
	{
		return (object)array('file_srl' => 51, 'module_srl' => 7, 'upload_target_srl' => 41,
			'uploaded_filename' => $path, 'source_filename' => 'sample.png', 'file_size' => 3,
			'direct_download' => 'Y', 'sid' => 'sid', 'cover_image' => 'N', 'isvalid' => 'N');
	}

	public function testLocalDeleteWaitsForCommitAndPreservesReplacementFiles()
	{
		$queries = $this->useQueryFixture();
		$db = new AttachmentTransactionDB($queries);
		$GLOBALS['__DB__']['compatibility'] = $db;
		$this->useModuleFixture('module', new AttachmentModuleModel());
		$controller = getController('file');
		$path = $this->fixture('image.png', 'old');
		$queries->responses['file.getFile'] = $this->attachment($path);
		$queries->responses['file.deleteFile'] = null;
		$queries->responses['file.getFilesCount'] = (object)array('count' => 0);
		$queries->responses['document.updateUploadedCount'] = null;
		$queries->responses['file.getFiles'] = array();

		$db->begin();
		$db->begin();
		$this->assertTrue($controller->deleteFile(51)->toBool());
		$db->commit();
		$this->assertTrue(is_file($path));
		$db->rollback();
		$this->assertSame('old', file_get_contents($path));

		$db->begin();
		$controller->deleteFile(51);
		file_put_contents($path, 'replacement');
		$db->commit();
		$this->assertSame('replacement', file_get_contents($path));

		$db->begin();
		$controller->deleteFile(51);
		$this->assertTrue(is_file($path));
		$db->commit();
		$this->assertFalse(file_exists($path));
	}

	public function testEditorRecountsAfterInterruptedDeleteWithoutRepeatingHooks()
	{
		$db = $this->useQueryFixture();
		$db->responses['file.getFile'] = $this->attachment('./files/attach/' . $this->fixtureName . '.png');
		$db->responses['file.getFiles'] = (object)array('file_srl' => 52, 'uploaded_filename' => './remaining.png');
		$db->responses['document.updateUploadedCount'] = null;
		$_SESSION['__XE_UPLOADING_FILES_INFO__'][51] = true;
		$controller = new InterruptedAttachmentController();
		$controller->setUploadInfo(8, 41, 7);
		Context::set('editor_sequence', 8);
		Context::set('file_srls', '51,51');
		$result = $controller->procFileDelete();
		$this->assertTrue($result instanceof BaseObject && $result->toBool());
		$this->assertSame(array(array(51)), $controller->calls);
		$this->assertSame('document.updateUploadedCount', $db->queries[3][0]);
		$this->assertSame(1, $db->queries[3][1]->uploaded_count);
	}

	public function testCoverImageUsesTheFileGrantWithinTheCurrentEditor()
	{
		$db = $this->useQueryFixture();
		$models = new AttachmentModuleModel();
		$this->useModuleFixture('module', $models);
		$this->useModuleFixture('document', $models);
		$file = $this->attachment('./pending.png');
		$file->member_srl = 23;
		$db->responses['file.getFile'] = $file;
		// Stop before thumbnail cleanup, which belongs to the live target directory.
		$db->responses['file.updateClearCoverImage'] = new BaseObject(-1, 'fixture_stop');
		$controller = getController('file');
		$controller->setUploadInfo(8, 41, 7);
		Context::set('editor_sequence', 8, true);
		Context::set('file_srl', 51, true);
		Context::set('logged_info', (object)array('member_srl' => 24, 'is_admin' => 'N'));
		$this->assertFalse($controller->procFileSetCoverImage()->toBool());
		$this->assertCount(1, $db->queries);
		Context::set('logged_info', (object)array('member_srl' => 23, 'is_admin' => 'N'));
		$controller->procFileSetCoverImage();
		$this->assertSame('file.updateClearCoverImage', $db->queries[2][0]);
	}

	public function testPendingAttachmentsUseTheEditorSessionWithoutASeparateSequence()
	{
		$db = $this->useQueryFixture();
		$db->responses['file.getFiles'] = array($this->attachment('./pending.png'));
		$models = new AttachmentModuleModel();
		$this->useModuleFixture('module', $models);
		$this->useModuleFixture('document', $models);
		$this->useModuleFixture('comment', $models);
		getController('file')->setUploadInfo(8, 41, 7);
		Context::set('editor_sequence', 8);
		Context::set('upload_target_srl', 99);
		$model = new AttachmentListModel();
		$model->getFileList();
		$this->assertSame(41, $model->get('upload_target_srl'));
		$this->assertCount(1, $model->get('files'));
		$this->assertSame(41, $db->queries[0][1]->upload_target_srl);
		$this->assertFalse(isset($db->queries[0][1]->isvalid));

		$db->responses['file.getFiles'] = array();
		$model->getFileList();
		$this->assertSame(array(), $model->get('files'));

		$_SESSION['upload_info'][8]->enabled = false;
		$model->getFileList();
		$this->assertSame(0, $model->get('upload_target_srl'));
		$this->assertCount(2, $db->queries);
	}
}

// Keep the actual DB transaction depth, savepoints and callbacks. Replace only SQL I/O.
class AttachmentTransactionDB extends DBMysqli_innodb
{
	private $queries;
	public function __construct($queries) { $this->queries = $queries; $this->master_db['is_connected'] = true; }
	public function _begin($transactionLevel = 0) { return true; }
	public function _commit() { return true; }
	public function _rollback($transactionLevel = 0) { return true; }
	public function executeQuery($query_id, $args = null, $arg_columns = null, $type = null)
	{
		return $this->queries->executeQuery($query_id, $args, $arg_columns, $type);
	}
}

class InterruptedAttachmentController extends fileController
{
	public $calls = array();
	public function deleteFile($file_srl) { $this->calls[] = $file_srl; return new BaseObject(-1); }
}

class AttachmentListModel extends fileModel
{
	public function getUploadConfig() { return (object)array('allowed_filesize' => 1, 'allowed_attach_size' => 2, 'allowed_filetypes' => '*.*'); }
}

class AttachmentModuleModel
{
	public function getTriggers($name, $position) { return array(); }
	public function getModuleInfoByModuleSrl($id) { return (object)array('module_srl' => $id); }
	public function getGrant($module, $member) { return (object)array('manager' => false); }
	public function getDocument($id) { return $this; }
	public function getComment($id) { return $this; }
	public function getConfigStatus($key) { return 'TEMP'; }
	public function get($key) { return null; }
	public function isExists() { return false; }
}
