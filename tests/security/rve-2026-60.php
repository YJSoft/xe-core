<?php
// RVE-2026-60: no token mutation before a scoped lookup succeeds.
class Rve60Member extends RveMemberController
{
	function stop($message) { return new BaseObject(-1, $message); }
}
function ztime($date) { return isset($GLOBALS['rve_test_ztime']) ? $GLOBALS['rve_test_ztime'] : $_SERVER['REQUEST_TIME']; }
function zgap() { return 0; }

function checkRve60()
{
	$context = Context::$values;
	$session = $_SESSION;
	$cookies = $_COOKIE;
	$queries = $GLOBALS['query_log'];
	$controller = new Rve60Member();
	$key = str_repeat('a', 40);
	$lookup = 'member.getAuthMail';
	$_SERVER['REQUEST_TIME'] = time();
	foreach(array('procMemberAuthAccount', 'procMemberAuthEmailAddress') as $action)
	{
		$GLOBALS['query_log'] = array();
		foreach(array(null, '', 0, -1, '10,20', array(''), array(10), array(array(10))) as $invalid)
		{
			Context::$values = array('member_srl' => $invalid, 'auth_key' => $key);
			check(!$controller->$action()->toBool() && !$GLOBALS['query_log'], $action . ' requires one positive member ID');
		}
		foreach(array(null, '  ', array($key), array(array(''))) as $invalid)
		{
			Context::$values = array('member_srl' => 10, 'auth_key' => $invalid);
			check(!$controller->$action()->toBool() && !$GLOBALS['query_log'], $action . ' requires a nonempty key string');
		}
		Context::$values = array('member_srl' => '10', 'auth_key' => $key);
		foreach(array(null, (object)array('auth_key' => 'other')) as $missing)
		{
			$GLOBALS['query_data'][$lookup] = $missing;
			$GLOBALS['query_log'] = array();
			check(!$controller->$action()->toBool() && count($GLOBALS['query_log']) === 1 && $GLOBALS['query_log'][0][0] === $lookup, $action . ' leaves unverified mail intact');
		}
		$GLOBALS['query_log'] = array();
		$mail = (object)array('auth_key' => $key, 'member_srl' => 10, 'user_id' => 'member@example.org', 'is_register' => 'Y', 'new_password' => 'existing-password-hash', 'regdate' => '20261201000000');
		if($action === 'procMemberAuthEmailAddress')
		{
			$mail->is_register = 'N';
			$mail->new_password = 'XE_change_emaill_address';
		}
		$GLOBALS['query_data'][$lookup] = $mail;
		$controller->$action();
		$delete = $action === 'procMemberAuthAccount' ? 'member.deleteAuthMail' : 'member.deleteAuthChangeEmailAddress';
		check(count($GLOBALS['query_log']) === 3 && $GLOBALS['query_log'][2][0] === $delete && $GLOBALS['query_log'][2][1]->member_srl === '10', $action . ' clears verified mail for its member only');
	}
	unset($GLOBALS['query_data'][$lookup]);
	$GLOBALS['query_log'] = array();
	Context::set('logged_info', null);
	foreach(array(array(''), array('value'), '', 'short') as $invalid)
	{
		$_COOKIE['xeak'] = $invalid;
		$_SESSION = array('fixture' => true);
		$controller->doAutologin();
		$controller->destroySessionInfo();
		check(!$GLOBALS['query_log'], 'Malformed guest cookies do not reach token queries');
	}
	$_SESSION = array('fixture' => true);
	$_COOKIE['xeak'] = str_repeat('a', 64);
	$controller->destroySessionInfo();
	$entry = array_pop($GLOBALS['query_log']);
	check($entry[0] === 'member.deleteAutologin' && $entry[1]->autologin_key === $_COOKIE['xeak'], 'Guest logout retains the valid cookie condition');
	Context::set('logged_info', (object)array('member_srl' => 10));
	$_SESSION = array('fixture' => true);
	$_COOKIE['xeak'] = array('');
	$controller->destroySessionInfo();
	$entry = array_pop($GLOBALS['query_log']);
	check($entry[0] === 'member.deleteAutologin' && $entry[1]->member_srl === 10 && $entry[1]->autologin_key === null, 'Member logout uses the session ID when the cookie is malformed');
	Context::$values = $context;
	$_SESSION = $session;
	$_COOKIE = $cookies;
	$GLOBALS['query_log'] = $queries;
}
checkRve60();
