<?php
// RVE-2026-57: poll access follows the containing document or comment.
require_once _XE_PATH_ . 'modules/poll/poll.class.php';
require_once _XE_PATH_ . 'modules/poll/poll.model.php';
require_once _XE_PATH_ . 'modules/poll/poll.controller.php';

class Rve57Target
{
	var $exists;
	var $accessible;
	function __construct($exists, $accessible)
	{
		$this->exists = $exists;
		$this->accessible = $accessible;
	}
	function isExists() { return $this->exists; }
	function isAccessible($strict = false) { return $strict && $this->accessible; }
}
class Rve57DocumentModel
{
	var $target;
	function getDocument($srl) { return $this->target; }
}
class Rve57CommentModel
{
	var $target;
	function getComment($srl) { return $this->target; }
}

$rve57_old_models = $GLOBALS['models'];
$rve57_old_context = Context::$values;
$rve57_old_query_data = isset($GLOBALS['query_data']) ? $GLOBALS['query_data'] : array();
$rve57_old_query_log = $GLOBALS['query_log'];
$rve57_documents = new Rve57DocumentModel();
$rve57_comments = new Rve57CommentModel();
$rve57_poll_model = new pollModel();
$GLOBALS['models']['document'] = $rve57_documents;
$GLOBALS['models']['comment'] = $rve57_comments;
$GLOBALS['models']['poll'] = $rve57_poll_model;

$rve57_documents->target = new Rve57Target(true, false);
$rve57_comments->target = new Rve57Target(false, true);
check(!$rve57_poll_model->isPollAccessible(200), 'Polls in unreadable documents are inaccessible');
$rve57_documents->target = new Rve57Target(false, true);
$rve57_comments->target = new Rve57Target(true, false);
check(!$rve57_poll_model->isPollAccessible(300), 'Polls in unreadable comments are inaccessible');
$rve57_comments->target = new Rve57Target(false, true);
check($rve57_poll_model->isPollAccessible(400), 'Unattached third-party polls preserve legacy access');

$rve57_documents->target = new Rve57Target(true, false);
$GLOBALS['query_data']['poll.getPoll'] = (object)array('upload_target_srl' => 200);
Context::$values = array('poll_srl' => 10, 'poll_srl_indexes' => '11');
$GLOBALS['query_log'] = array();
$rve57_controller = new pollController();
$rve57_result = $rve57_controller->procPoll();
check($rve57_result instanceof BaseObject && !$rve57_result->toBool(), 'Voting requires access to the containing post');
check(count($GLOBALS['query_log']) === 1 && $GLOBALS['query_log'][0][0] === 'poll.getPoll', 'Denied voting stops before poll counters or logs change');
$GLOBALS['query_log'] = array();
$rve57_result = $rve57_controller->procPollViewResult();
check($rve57_result instanceof BaseObject && !$rve57_result->toBool(), 'Viewing poll results requires access to the containing post');
check(count($GLOBALS['query_log']) === 1 && $GLOBALS['query_log'][0][0] === 'poll.getPoll', 'Denied result views stop before poll data is rendered');

$GLOBALS['models'] = $rve57_old_models;
Context::$values = $rve57_old_context;
$GLOBALS['query_data'] = $rve57_old_query_data;
$GLOBALS['query_log'] = $rve57_old_query_log;
