<?php
// RVE-2026-82: a result request must identify exactly one poll before querying.
require_once _XE_PATH_ . 'modules/poll/poll.class.php';
require_once _XE_PATH_ . 'modules/poll/poll.controller.php';

$rve82_context = Context::$values;
$rve82_queries = $GLOBALS['query_log'];
$rve82_controller = new pollController();
foreach(array(null, '', 0, '0', -1, '1,2', array(1), '1.0') as $poll_srl)
{
	Context::$values = array('poll_srl' => $poll_srl);
	$GLOBALS['query_log'] = array();
	$result = $rve82_controller->procPollViewResult();
	check($result instanceof BaseObject && !$result->toBool(), 'Missing or malformed poll ID is rejected');
	check(!$GLOBALS['query_log'], 'Invalid poll ID cannot run the unfiltered poll query');
}
Context::$values = $rve82_context;
$GLOBALS['query_log'] = $rve82_queries;
