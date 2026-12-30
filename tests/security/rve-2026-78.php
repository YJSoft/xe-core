<?php
// RVE-2026-78: a same-module upload session can come from a comment editor.
require_once _XE_PATH_ . 'modules/editor/editor.class.php';
require_once _XE_PATH_ . 'modules/editor/editor.model.php';
require_once _XE_PATH_ . 'modules/editor/editor.controller.php';

class Rve78EditorModel extends editorModel
{
	public $saved;
	public $config;
	function getSavedDoc($document_srl) { return $this->saved; }
	function getEditorConfig($module_srl = null) { return $this->config; }
}

$rve78_models = $GLOBALS['models'];
$rve78_context = Context::$values;
$rve78_session = $_SESSION;
$rve78_editor = new Rve78EditorModel();
$rve78_editor->saved = (object)array('module_srl' => 100, 'document_srl' => 301, 'title' => 'Draft', 'content' => 'Body');
$rve78_editor->config = (object)array('upload_file_grant' => array(7), 'comment_upload_file_grant' => array(8));
$rve78_file = new AdvisoryFileController();
$GLOBALS['models']['editor'] = $rve78_editor;
$GLOBALS['models']['file_controller'] = $rve78_file;
Context::$values = array('editor_sequence' => 9, 'primary_key' => 'document_srl',
	'logged_info' => (object)array('member_srl' => 41, 'is_admin' => 'N', 'group_list' => array(8 => true)));

check($rve78_editor->isFileUploadAllowed(100, 'comment') && !$rve78_editor->isFileUploadAllowed(100, 'document'), 'Comment and document upload grants are checked separately');
$rve78_file->setUploadInfo(9, 200, 100);
$reader = new editorController();
$reader->procEditorLoadSavedDocument();
check($_SESSION['upload_info'][9]->upload_target_srl === 200 && !$_SESSION['upload_info'][9]->enabled, 'A comment upload session cannot be retargeted to a document draft');
check($reader->get('document_srl') === 301, 'Denied retargeting still restores the draft text');

$rve78_user = Context::get('logged_info');
$rve78_user->group_list = array(7 => true);
$rve78_file->setUploadInfo(9, 200, 100);
$reader = new editorController();
$reader->procEditorLoadSavedDocument();
check($_SESSION['upload_info'][9]->enabled && $_SESSION['upload_info'][9]->upload_target_srl === 301, 'An authorized document editor may restore its attachment target');

$rve78_user->group_list = array(8 => true);
$reader = new editorController();
$reader->procEditorLoadSavedDocument();
check(!$_SESSION['upload_info'][9]->enabled, 'Revoking the document upload group disables a stale session on restore');

$rve78_user->is_admin = 'Y';
$rve78_file->setUploadInfo(9, 200, 100);
$reader = new editorController();
$reader->procEditorLoadSavedDocument();
check($_SESSION['upload_info'][9]->enabled && $_SESSION['upload_info'][9]->upload_target_srl === 301, 'An administrator may restore the document upload target');

$rve78_file->setUploadInfo(9, 200, 999);
$reader = new editorController();
$reader->procEditorLoadSavedDocument();
check($_SESSION['upload_info'][9]->module_srl === 999 && $_SESSION['upload_info'][9]->upload_target_srl === 200, 'A foreign-module upload session is never retargeted');

$GLOBALS['models'] = $rve78_models;
Context::$values = $rve78_context;
$_SESSION = $rve78_session;
