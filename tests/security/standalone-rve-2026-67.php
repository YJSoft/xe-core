<?php
// RVE-2026-67: render the actual trash view with untrusted archived content.
if(PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT & ~E_NOTICE & ~E_WARNING);
require dirname(dirname(__FILE__)) . '/_bootstrap.php';
$GLOBALS['_time_zone'] = '+0000';

class Rve67Trash
{
    function getRemoverSrl() { return 7; }
    function getRegdate() { return '20261230000000'; }
    function getDescription() { return 'Removed'; }
    function getTrashSrl() { return 9; }
    function getOriginModule() { return 'document'; }
}
function checkRve67($condition, $message)
{
    if(!$condition) { fwrite(STDERR, "FAIL: " . $message . "\n"); exit(1); }
}
$attack = '<img src=x onerror=alert(1)>';
Context::set('oTrashVO', new Rve67Trash());
Context::set('oOrigin', (object)array(
    'module_srl' => 1, 'title' => 'Archived title', 'member_srl' => 8,
    'user_id' => 'writer', 'regdate' => '20261230000000', 'ipaddress' => '127.0.0.1',
    'content' => $attack,
));
Context::set('oOriginExtraVars', array((object)array('name' => 'Text', 'value' => $attack)));
Context::set('remover_info', (object)array('nick_name' => 'Moderator', 'user_id' => 'moderator'));
Context::set('module_info', (object)array('browser_title' => 'Board', 'mid' => 'board'));
Context::set('page', 1);
$html = TemplateHandler::getInstance()->compile('modules/trash/tpl', 'trash_view');
checkRve67(strpos($html, $attack) === false, 'Archived HTML is not emitted as executable markup');
checkRve67(substr_count($html, '&lt;img src=x onerror=alert(1)&gt;') >= 2,
    'Archived body and free-form extra value remain visible as escaped text');
echo "PASS RVE-2026-67 trash view escaping\n";
