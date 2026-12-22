<?php
// RVE-2026-56: searchable columns must come from server configuration.
class Rve56ModuleModel
{
	function getModuleConfig($name)
	{
		return (object)array('signupForm' => array(
			(object)array('name' => 'user_id', 'title' => 'user_id', 'isPublic' => 'N'),
		));
	}
}
class Rve56BoardView extends boardView
{
	function __construct() {}
	function makeSearchableColumnList()
	{
		return $this->_makeSearchableColumnList();
	}
}
class Rve56DocumentModel
{
	var $args;
	function getDocumentList($args, $except_notice, $with_page, $column_list)
	{
		$this->args = clone $args;
		return (object)array('data' => array(), 'total_count' => 0, 'total_page' => 1, 'page' => 1, 'page_navigation' => null);
	}
}

$rve56_old_module_model = $GLOBALS['models']['module'];
$rve56_old_document_model = $GLOBALS['models']['document'];
$rve56_old_context = Context::$values;
$GLOBALS['models']['module'] = new Rve56ModuleModel();
$GLOBALS['models']['document'] = new Rve56DocumentModel();
Context::set('extra_keys', array((object)array('idx' => 7, 'name' => 'Public field', 'search' => 'Y')));
Context::set('search_option', array('ipaddress' => 'Attacker supplied'));
$rve56_board = new Rve56BoardView();
$rve56_searchable = $rve56_board->makeSearchableColumnList();
check(isset($rve56_searchable['title']) && isset($rve56_searchable['extra_vars7']), 'Configured document and extra columns remain searchable');
check(!isset($rve56_searchable['user_id']), 'Non-public member columns are removed from searchable columns');
check(!isset($rve56_searchable['ipaddress']), 'Request search_option cannot add a searchable column');

$rve56_board->module_srl = 100;
$rve56_board->module_info = (object)array('use_category' => 'N', 'order_target' => 'list_order', 'order_type' => 'asc', 'skin' => 'default', 'default_style' => 'list');
$rve56_board->grant = (object)array('list' => true, 'view' => true);
$rve56_board->list_count = 20;
$rve56_board->search_list_count = 20;
$rve56_board->page_count = 10;
$rve56_board->listConfig = array();
$rve56_board->columnList = array();
$rve56_board->except_notice = true;
$rve56_board->consultation = false;
$rve56_board->searchableList = array();
Context::set('search_target', 'ipaddress');
Context::set('search_keyword', '192.0.2.1');
$rve56_board->dispBoardContentList();
check($GLOBALS['models']['document']->args->search_target === '' && $GLOBALS['models']['document']->args->search_keyword === '', 'Direct API calls reject request-supplied private search columns');
Context::set('search_target', 'title');
Context::set('search_keyword', 'allowed');
$rve56_board->dispBoardContentList();
check($GLOBALS['models']['document']->args->search_target === 'title' && $GLOBALS['models']['document']->args->search_keyword === 'allowed', 'Direct API calls preserve configured public search columns');

$rve56_source = file_get_contents(_XE_PATH_ . 'modules/board/board.view.php');
check(strpos($rve56_source, "Context::get('search_option')") === false, 'Board list does not trust search_option from request Context');
$GLOBALS['models']['module'] = $rve56_old_module_model;
$GLOBALS['models']['document'] = $rve56_old_document_model;
Context::$values = $rve56_old_context;
