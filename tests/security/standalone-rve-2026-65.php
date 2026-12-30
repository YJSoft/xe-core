<?php
// RVE-2026-65: nickname output and language-code encoding.
if(PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT & ~E_NOTICE);
define('_XE_PATH_', dirname(dirname(dirname(__FILE__))) . '/');
class Context
{
    public static function getLang($key) { return $key; }
}
function check($condition, $message)
{
    if(!$condition) { fwrite(STDERR, "FAIL: " . $message . "\n"); exit(1); }
}
function cut_str($value, $length, $tail = '...') { return substr($value, 0, $length); }
require _XE_PATH_ . 'classes/object/BaseObject.class.php';
require _XE_PATH_ . 'classes/widget/WidgetHandler.class.php';
require _XE_PATH_ . 'classes/security/Security.class.php';
require _XE_PATH_ . 'widgets/content/content.class.php';
require _XE_PATH_ . 'widgets/mcontent/mcontent.class.php';

$valid = '$user_lang->safe_code_123';
$security = new Security($valid);
check($security->encodeHTML() === $valid, 'Valid language code remains intact');
foreach(array(
    '$user_lang-><iframe/onload=confirm(1)>',
    '$user_lang->safe<img src=x onerror=alert(1)>',
    '$user_lang->safe' . "\n" . '<img src=x>',
    '$user_lang->'
) as $invalid)
{
    $security = new Security($invalid);
    check($security->encodeHTML() === htmlspecialchars($invalid, ENT_COMPAT | ENT_HTML401, 'UTF-8', false),
        'Malformed language code is escaped');
}
$name = 'Alice & Bob <img src=x onerror=alert(1)>';
$expected = htmlspecialchars($name, ENT_COMPAT | ENT_HTML401, 'UTF-8', false);
foreach(array(new contentItem(), new mcontentItem()) as $item)
{
    $item->add('nick_name', $name);
    check($item->getNickName() === $expected, get_class($item) . ' escapes an unsafe nickname');
    $item->add('nick_name', $expected);
    check($item->getNickName() === $expected, get_class($item) . ' preserves escaped nickname entities');
}
echo "PASS RVE-2026-65 nickname and language-code escaping\n";
