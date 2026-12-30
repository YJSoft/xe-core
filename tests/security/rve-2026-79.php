<?php
// RVE-2026-79: authentication keys are accepted only by their intended action.
$rve79_context = Context::$values;
$rve79_queries = $GLOBALS['query_log'];
$rve79_data = isset($GLOBALS['query_data']) ? $GLOBALS['query_data'] : array();
$rve79_time = isset($GLOBALS['rve_test_ztime']) ? $GLOBALS['rve_test_ztime'] : null;
$_SERVER['REQUEST_TIME'] = time();
$rve79_key = str_repeat('a', 40);
Context::$values = array('member_srl' => 10, 'auth_key' => $rve79_key);
$rve79_controller = new Rve60Member();

$GLOBALS['query_data']['member.getAuthMail'] = (object)array(
	'auth_key' => $rve79_key, 'member_srl' => 10, 'user_id' => 'new@example.org',
	'new_password' => 'XE_change_emaill_address', 'is_register' => 'N', 'regdate' => '20261230000000');
$GLOBALS['query_log'] = array();
$result = $rve79_controller->procMemberAuthAccount();
check($result instanceof BaseObject && !$result->toBool(), 'Email-change key cannot change the password');
check(count($GLOBALS['query_log']) === 1 && $GLOBALS['query_log'][0][0] === 'member.getAuthMail', 'Rejected key is not consumed or used to update a password');

$GLOBALS['query_data']['member.getAuthMail']->new_password = 'temporary-password';
$GLOBALS['query_log'] = array();
$result = $rve79_controller->procMemberAuthEmailAddress();
check($result instanceof BaseObject && !$result->toBool(), 'Password-reset key cannot change the email address');
check(count($GLOBALS['query_log']) === 1 && $GLOBALS['query_log'][0][0] === 'member.getAuthMail', 'Rejected reset key does not update email');

$GLOBALS['query_data']['member.getAuthMail']->new_password = 'XE_change_emaill_address';
$GLOBALS['rve_test_ztime'] = $_SERVER['REQUEST_TIME'] - 86401;
$GLOBALS['query_log'] = array();
$result = $rve79_controller->procMemberAuthEmailAddress();
check($result instanceof BaseObject && !$result->toBool(), 'Expired email-change key cannot update email');
check(count($GLOBALS['query_log']) === 2 && $GLOBALS['query_log'][1][0] === 'member.deleteAuthChangeEmailAddress', 'Expired email-change key is scoped and removed');

Context::$values = $rve79_context;
$GLOBALS['query_log'] = $rve79_queries;
$GLOBALS['query_data'] = $rve79_data;
if($rve79_time === null) unset($GLOBALS['rve_test_ztime']);
else $GLOBALS['rve_test_ztime'] = $rve79_time;
