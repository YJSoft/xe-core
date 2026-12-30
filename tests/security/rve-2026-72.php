<?php
// RVE-2026-72: consultation and secret metadata stay behind document access checks.
require_once _XE_PATH_ . 'modules/board/board.api.php';
class Rve72MemberController extends memberController
{
	function __construct() {}
}
class Rve72BoardAPI extends boardAPI
{
	function __construct() {}
}
if(!function_exists('getView'))
{
	function getView($name) { return null; }
}

$rve72_models = $GLOBALS['models'];
$rve72_context = Context::$values;
$rve72_queries = $GLOBALS['query_log'];
$rve72_modules = new RveModuleModel();
$rve72_documents = new RveDocumentModel();
$rve72_modules->modules[100] = (object)array('module_srl' => 100, 'module' => 'board', 'consultation' => 'Y');
$rve72_modules->grants[100] = (object)array('access' => true, 'list' => true, 'view' => true,
	'manager' => false, 'consultation_read' => false);
$rve72_document = new RveDocument(200, 100);
$rve72_document->add('tags', 'private-tag');
$rve72_document->add('extra_vars', 'private-data');
$rve72_documents->documents[200] = $rve72_document;
$GLOBALS['models']['module'] = $rve72_modules;
$GLOBALS['models']['document'] = $rve72_documents;
Context::$values = array('is_logged' => true, 'logged_info' => (object)array('member_srl' => 10, 'is_admin' => 'N'),
	'document_srl' => 200);
$GLOBALS['query_log'] = array();

$rve72_member = new Rve72MemberController();
$rve72_result = $rve72_member->procMemberScrapDocument();
check($rve72_result instanceof BaseObject && !$rve72_result->toBool(), 'Other users cannot scrap consultation posts');
check(!$GLOBALS['query_log'], 'Rejected scrap does not look up or store copied post metadata');

$rve72_board = new RveBoardView();
$rve72_board->module_srl = 100;
$rve72_board->grant = $rve72_modules->grants[100];
$rve72_board->consultation = true;
$rve72_result = $rve72_board->dispBoardTagList();
check($rve72_result instanceof BaseObject && !$rve72_result->toBool(), 'Consultation tag cloud is unavailable to other members');
check(!$GLOBALS['query_log'], 'Rejected tag cloud does not query private tags');

$rve72_api = new Rve72BoardAPI();
$rve72_item = $rve72_api->arrangeContent($rve72_document, false);
check(!isset($rve72_item->tags) && !isset($rve72_item->extra_vars) && !isset($rve72_item->thumbnail_src),
	'Unreadable board API entries do not expose tags, extra fields or thumbnails');

$GLOBALS['models'] = $rve72_models;
Context::$values = $rve72_context;
$GLOBALS['query_log'] = $rve72_queries;
