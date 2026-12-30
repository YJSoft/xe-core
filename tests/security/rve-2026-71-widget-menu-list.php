<?php
// RVE-2026-71: widget source grants, menu image names, and list response fields.
require_once _XE_PATH_ . 'modules/widget/widget.admin.view.php';
require_once _XE_PATH_ . 'modules/menu/menu.class.php';
require_once _XE_PATH_ . 'modules/menu/menu.admin.controller.php';

class Rve71Document
{
    public $document_srl = 123;
    public $variables;
    public $content_reads = 0;
    function __construct()
    {
        $this->variables = array(
            'document_srl' => 123, 'module_srl' => 100, 'member_srl' => 1,
            'title' => '<b>Title</b>', 'nick_name' => '<img src=x>',
            'status' => 'PUBLIC', 'email_address' => 'private@example.test',
            'password' => 'password-hash', 'content' => 'private content'
        );
    }
    function get($key) { return isset($this->variables[$key]) ? $this->variables[$key] : null; }
    function isGranted() { return true; }
    function isExists() { return true; }
    function isAccessible($strict = false) { return false; }
    function getContent() { $this->content_reads++; return 'private content'; }
}
class Rve71DocumentModel
{
    public $document;
    public $columns;
    public $reads = 0;
    function __construct() { $this->document = new Rve71Document(); }
    function getDocuments($ids, $is_admin, $extra, $columns) { $this->columns = $columns; return array($this->document); }
    function getDocument($id) { $this->reads++; return $this->document; }
}
class Rve71Comment
{
    public $comment_srl = 456;
    public $variables;
    function __construct()
    {
        $this->variables = array('comment_srl' => 456, 'document_srl' => 123,
            'module_srl' => 100, 'member_srl' => 1, 'content' => '<b>Comment</b>',
            'nick_name' => '<img src=x>', 'is_secret' => 'N', 'status' => 1,
            'email_address' => 'private@example.test', 'password' => 'password-hash');
    }
    function get($key) { return isset($this->variables[$key]) ? $this->variables[$key] : null; }
    function isGranted() { return true; }
}
class Rve71CommentModel
{
    public $columns;
    function getComments($ids, $columns) { $this->columns = $columns; return array(new Rve71Comment()); }
}
class Rve71ModuleModel
{
    public $manager = false;
    function getModuleInfoByModuleSrl($srl, $columns = array()) { return (object)array('module_srl' => $srl, 'module' => 'page', 'mid' => 'page'); }
    function getGrant($module, $member) { return (object)array('manager' => $this->manager); }
}
class Rve71WidgetView extends widgetAdminView
{
    function stop($message) { return new BaseObject(-1, $message); }
}
class Rve71MenuModel
{
    public $name;
    function getMenuItemNames($name, $site_srl) { return array('en' => $this->name); }
}
$old_models = $GLOBALS['models'];
$old_context = Context::$values;
$document_model = new Rve71DocumentModel();
$GLOBALS['models']['document'] = $document_model;
$GLOBALS['models']['comment'] = new Rve71CommentModel();
Context::$values = array('is_logged' => true, 'document_srls' => '123', 'comment_srls' => '456');
$documents = new documentController();
$documents->grant = (object)array('is_admin' => false);
$documents->procDocumentGetList();
$list = $documents->get('document_list');
$item = reset($list);
check($item->document_srl == 123 && $item->variables['document_srl'] == 123 && $item->variables['title'] === '&lt;b&gt;Title&lt;/b&gt;',
    'Document list retains required display fields');
check(!isset($item->variables['email_address']) && !isset($item->variables['password']) && !isset($item->variables['content']),
    'Document list excludes cached private fields');
$comments = new commentController();
$comments->procCommentGetList();
$list = $comments->get('comment_list');
$item = reset($list);
check($item->document_srl == 123 && $item->variables['document_srl'] == 123 &&
    $item->content === 'Comment' && $item->nick_name === '&lt;img src=x&gt;',
    'Comment list retains escaped display fields');
check(!isset($item->email_address) && !isset($item->password) &&
    !isset($item->variables['email_address']) && !isset($item->variables['password']),
    'Comment list retains parent identifiers without exposing private fields');
check(!in_array('password', $GLOBALS['models']['comment']->columns),
    'Comment query selects only required columns');
require_once _XE_PATH_ . 'classes/display/XMLDisplayHandler.php';
$list_display = new XMLDisplayHandler();
$document_xml = $list_display->toDoc($documents);
$comment_xml = $list_display->toDoc($comments);
check(substr_count($document_xml, '<document_srl>123</document_srl>') >= 2 &&
    substr_count($comment_xml, '<document_srl>123</document_srl>') >= 2,
    'Serialized list responses retain top-level and nested parent document IDs');
check(strpos($document_xml, 'private@example.test') === false &&
    strpos($comment_xml, 'private@example.test') === false &&
    strpos($document_xml, 'password-hash') === false &&
    strpos($comment_xml, 'password-hash') === false,
    'Serialized list responses omit private contact and password fields');

$widget = new widgetController();
$args = (object)array('document_srl' => 123, 'style' => '',
    'widget_padding_left' => 0, 'widget_padding_right' => 0,
    'widget_padding_top' => 0, 'widget_padding_bottom' => 0);
check($widget->execute('widgetContent', clone $args, false) === '', 'Normal widget rendering rejects inaccessible documents');
check($widget->execute('widgetContent', clone $args, true) === '', 'Editor widget rendering rejects inaccessible documents');
check($document_model->document->content_reads === 0, 'Denied widget content is never read');
$module_model = new Rve71ModuleModel();
$GLOBALS['models']['module'] = $module_model;
Context::$values['module_srl'] = '100';
Context::$values['logged_info'] = (object)array('member_srl' => 9, 'is_admin' => 'N');
$view = new Rve71WidgetView();
$result = $view->dispWidgetAdminAddContent();
check($result instanceof BaseObject && !$result->toBool() && $document_model->reads === 2,
    'Unrelated module manager cannot open a page content editor');

$menu_model = new Rve71MenuModel();
$menu_model->name = 'Photo" onerror="alert(1)';
$GLOBALS['models']['menu_admin'] = $menu_model;
$node = (object)array('menu_item_srl' => 5, 'parent_srl' => 0, 'name' => 'Photo',
    'url' => 'https://example.test/', 'desc' => '', 'is_shortcut' => '',
    'open_window' => '', 'normal_btn' => './files/attach/menu_button/5.png',
    'hover_btn' => '', 'active_btn' => '', 'group_srls' => '', 'expand' => '');
$menu = new menuAdminController();
$generated = $menu->getPhpCacheCode(array(5 => $node), array(), 0, '');
$lang_type = 'en';
$is_admin = true;
$is_logged = true;
$group_srls = array();
$_menu_names = array();
$code = $generated['name'] . ' return array(' . $generated['buff'] . ');';
$items = eval($code);
$html = $items[5]['link'];
check(strpos($html, 'onerror="alert(1)"') === false && strpos($html, '&quot; onerror=&quot;') !== false,
    'Menu image alt text cannot add an HTML event attribute');
$GLOBALS['models'] = $old_models;
Context::$values = $old_context;
