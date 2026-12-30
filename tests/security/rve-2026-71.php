<?php
// RVE-2026-71 target authorization regressions.
require_once _XE_PATH_ . 'modules/board/board.admin.controller.php';
require_once _XE_PATH_ . 'modules/page/page.admin.view.php';
require_once _XE_PATH_ . 'modules/document/document.model.php';
class Rve71Board extends boardAdminController
{
	public function __construct() {}
}
class Rve71TargetModuleModel
{
	public $modules = array();
	public $grants = array();
	public function getModuleInfoByModuleSrl($srl, $columns = array())
	{
		return isset($this->modules[$srl]) ? clone $this->modules[$srl] : null;
	}
	public function getGrant($module, $member)
	{
		return isset($this->grants[$module->module_srl]) ? $this->grants[$module->module_srl] : (object)array('access' => false, 'manager' => false);
	}
	public function isSiteAdmin($member, $site = 0) { return false; }
}
class Rve71ModuleWriter
{
	public $updated = array();
	public function updateModule($args)
	{
		$this->updated[] = clone $args;
		$out = new BaseObject();
		$out->add('module_srl', $args->module_srl);
		return $out;
	}
	public function insertModulePartConfig($module, $srl, $config) {}
}
class Rve71TargetDocumentModel
{
	public function getExtraKeys($srl) { return array(); }
}
function checkRve71()
{
	$models = $GLOBALS['models'];
	$context = Context::$values;
	$model = new Rve71TargetModuleModel();
	$model->modules[101] = (object)array('module_srl' => 101, 'module' => 'board', 'site_srl' => 0, 'mid' => 'board');
	$model->modules[102] = (object)array('module_srl' => 102, 'module' => 'page', 'site_srl' => 0, 'mid' => 'page', 'page_type' => 'ARTICLE');
	$model->grants[101] = (object)array('access' => true, 'manager' => false);
	$model->grants[102] = (object)array('access' => true, 'manager' => false);
	$GLOBALS['models']['module'] = $model;
	Context::$values = array('is_logged' => true, 'logged_info' => (object)array('member_srl' => 10, 'is_admin' => 'N'), 'module_srl' => 102, 'board_name' => 'board');
	$board = new Rve71Board();
	check(!$board->procBoardAdminInsertBoard()->toBool(), 'A page cannot be converted to a board');
	Context::set('module_srl', array(101, 101));
	check(!$board->procBoardAdminInsertBoard()->toBool(), 'Array board targets cannot create a new board');
	Context::set('module_srl', 101);
	check(!$board->procBoardAdminInsertBoard()->toBool(), 'Board writes check the target board grant');
	Context::set('module_srl', null);
	check(!$board->procBoardAdminInsertBoard()->toBool(), 'A delegated manager cannot create a board');
	$writer = new Rve71ModuleWriter();
	$GLOBALS['models']['module_controller'] = $writer;
	$GLOBALS['models']['document'] = new Rve71TargetDocumentModel();
	$model->grants[101]->manager = true;
	$model->modules[101]->hide_category = 'N';
	Context::set('module_srl', 101);
	Context::set('board_name', 'hijacked');
	Context::set('browser_title', '<img src=x>');
	Context::set('foreign_setting', '<script>alert(1)</script>');
	$board->order_target = array('list_order');
	$board->procBoardAdminInsertBoard();
	check(count($writer->updated) === 1 && $writer->updated[0]->mid === 'board'
		&& !isset($writer->updated[0]->foreign_setting)
		&& strpos($writer->updated[0]->browser_title, '<img') === false,
		'A board manager can update safe settings without changing identity or injecting HTML');
	$model->grants[102]->manager = true;
	Context::$values = array('is_logged' => true, 'logged_info' => (object)array('member_srl' => 10, 'is_admin' => 'N'),
		'module_srl' => 102, 'page_name' => 'hijacked', 'page_type' => 'ARTICLE',
		'browser_title' => '<img src=x>', 'content' => 'foreign', 'extra_vars' => 'unsafe');
	$page = new pageAdminController();
	$page->procPageAdminUpdate();
	check(count($writer->updated) === 2 && $writer->updated[1]->mid === 'page'
		&& !isset($writer->updated[1]->content) && !isset($writer->updated[1]->extra_vars)
		&& strpos($writer->updated[1]->browser_title, '<img') === false,
		'Page settings cannot change identity or insert document data');
	$model->grants[102]->manager = false;
	Context::set('module_srl', 102);
	$view = new pageAdminView();
	check(!$view->dispPageAdminContentModify()->toBool(), 'Page editor checks the requested page grant');
	$document_model = new documentModel();
	check(!$document_model->getDocumentCategories()->toBool(), 'Category list checks the requested module grant');
	$GLOBALS['models'] = $models;
	Context::$values = $context;
}
checkRve71();
