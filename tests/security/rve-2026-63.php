<?php
// Both widgets use the public comment query, even for a single module.
require_once _XE_PATH_ . 'classes/widget/WidgetHandler.class.php';
require_once _XE_PATH_ . 'modules/comment/comment.model.php';
require_once _XE_PATH_ . 'widgets/content/content.class.php';
require_once _XE_PATH_ . 'widgets/mcontent/mcontent.class.php';

if(!function_exists('getUrl'))
{
	function getUrl() { return '/'; }
}
function stripEmbedTagForAdmin(&$content, $member_srl) {}
function cut_str($content, $size, $tail = '...') { return substr($content, 0, $size); }

class Rve63Documents
{
	function getDocuments($ids)
	{
		// Simulate a change of status between the two image queries.
		$document = new RveDocument(10, 100);
		$document->add('status', 'SECRET');
		return array($document);
	}
}

function checkRve63()
{
	$models = $GLOBALS['models'];
	$queries = $GLOBALS['query_log'];
	$data = $GLOBALS['query_data'];
	$GLOBALS['models']['document'] = new Rve63Documents();
	$GLOBALS['models']['comment'] = new commentModel();
	$args = (object)array(
		'module_srl' => '100', 'order_target' => 'list_order', 'list_count' => 5, 'page_count' => 2,
		'content_cut_size' => 80, 'thumbnail_width' => 80, 'thumbnail_height' => 80, 'thumbnail_type' => 'crop',
		'mid_lists' => array(100 => 'board'),
		'module_srls_info' => array(100 => (object)array('browser_title' => 'Board', 'domain' => 'example.org')),
	);
	$comment = (object)array('comment_srl' => 1, 'module_srl' => 100, 'document_srl' => 10,
		'member_srl' => 7, 'content' => '<b>Public</b>', 'is_secret' => 'N', 'status' => 1, 'uploaded_count' => 0);
	$query = 'comment.getNewestPublicCommentList';
	foreach(array(new content(), new mcontent()) as $widget)
	{
		$name = get_class($widget);
		$GLOBALS['query_data'][$query] = $comment;
		foreach(array('100', '100,200') as $modules)
		{
			$args->module_srl = $modules;
			$GLOBALS['query_log'] = array();
			$items = $widget->_getCommentItems($args);
			$log = $GLOBALS['query_log'];
			check(count($log) === 1 && $log[0][0] === $query && $log[0][1]->module_srl === $modules, $name . ' filters comments with their parents in one query');
			check($log[0][1]->list_count === ($name === 'content' ? 10 : 5), $name . ' keeps the configured result limit');
			check(count($items) === 1 && $items[0]->getContent() === 'Public', $name . ' passes the summary to the skin instead of the raw comment');
		}
		$GLOBALS['query_data'][$query] = null;
		check(!$widget->_getCommentItems($args), $name . ' accepts an empty public comment list');
		$GLOBALS['query_data']['file.getOneFileInDocument'] = array((object)array('document_srl' => 10));
		$GLOBALS['query_log'] = array();
		check(!$widget->_getImageItems($args), $name . ' omits documents that became secret after file selection');
		$log = $GLOBALS['query_log'];
		check($log[1][0] === 'file.getOneFileInDocument' && $log[1][1]->statusList === array('PUBLIC'), $name . ' limits image selection to public documents');
		$GLOBALS['query_data']['file.getOneFileInDocument'] = null;
		check(!$widget->_getImageItems($args), $name . ' accepts an empty image list');
	}
	getModel('comment')->getNewestCommentList($args);
	$last = array_pop($GLOBALS['query_log']);
	check($last[0] === 'comment.getNewestCommentList', 'Other comment list callers retain the original query');
	$GLOBALS['models'] = $models;
	$GLOBALS['query_log'] = $queries;
	$GLOBALS['query_data'] = $data;
}
checkRve63();
