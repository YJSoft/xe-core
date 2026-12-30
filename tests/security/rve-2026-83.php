<?php
// RVE-2026-83: imported XML takes the same HTML filtering path as normal posts.
require_once _XE_PATH_ . 'modules/importer/importer.class.php';
require_once _XE_PATH_ . 'modules/importer/importer.admin.controller.php';
require_once _XE_PATH_ . 'modules/importer/ttimport.class.php';

class Rve83DocumentModel
{
	function getCategoryList($module_srl) { return array(); }
	function getConfigStatus($status) { return $status; }
}
class Rve83DocumentController
{
	function updateCategoryCount($module_srl, $category_srl) {}
}
class Rve83MemberModel
{
	function getMemberInfoByUserID($id)
	{
		return (object)array('member_srl' => 1, 'nick_name' => 'Admin', 'user_name' => 'Admin',
			'user_id' => 'admin', 'email_address' => 'admin@example.org', 'homepage' => '');
	}
}
function rve83Field($name, $value)
{
	return '<' . $name . '>' . base64_encode($value) . '</' . $name . ">\n";
}
function rve83LastInsert($query)
{
	foreach(array_reverse($GLOBALS['query_log']) as $entry) if($entry[0] === $query) return $entry[1];
	return null;
}

$rve83_models = $GLOBALS['models'];
$rve83_queries = $GLOBALS['query_log'];
$rve83_data = isset($GLOBALS['query_data']) ? $GLOBALS['query_data'] : array();
$rve83_error = $GLOBALS['query_error'];
$GLOBALS['query_error'] = false;
$GLOBALS['models']['document'] = new Rve83DocumentModel();
$GLOBALS['models']['document_controller'] = new Rve83DocumentController();
unset($GLOBALS['query_data']['document.getDocumentExtraKeys']);

$rve83_post = $GLOBALS['fixture_dir'] . 'import-post.xml';
$rve83_index = $GLOBALS['fixture_dir'] . 'import-index';
$rve83_xml = "<post>\n";
$rve83_xml .= rve83Field('title', '<img src=x onerror=alert(1)>');
$rve83_xml .= rve83Field('content', '<p>Safe</p><script>alert(1)</script>');
$rve83_xml .= rve83Field('nick_name', '<svg onload=alert(1)>');
$rve83_xml .= "<comments>\n<comment>\n";
$rve83_xml .= rve83Field('content', '<b>Reply</b><img src=x onerror=alert(1)>');
$rve83_xml .= rve83Field('nick_name', '<img src=x onerror=alert(1)>');
$rve83_xml .= "</comment>\n</comments>\n</post>\n";
$rve83_extra = "<extra_vars>\n<key>\n";
$rve83_extra .= rve83Field('var_idx', '1') . rve83Field('lang_code', 'en');
$rve83_extra .= rve83Field('value', '<img src=x onerror=alert(1)>') . rve83Field('eid', 'title_en');
$rve83_extra .= "</key>\n<key>\n";
$rve83_extra .= rve83Field('var_idx', '2') . rve83Field('lang_code', 'en');
$rve83_extra .= rve83Field('value', '<p>Safe</p><script>alert(1)</script>') . rve83Field('eid', 'content_en');
$rve83_extra .= "</key>\n</extra_vars>\n";
$rve83_xml = str_replace("</post>\n", $rve83_extra . "</post>\n", $rve83_xml);
file_put_contents($rve83_post, $rve83_xml);
file_put_contents($rve83_index, $rve83_post . "\n");
$GLOBALS['query_log'] = array();
$rve83_importer = new importerAdminController();
$rve83_importer->unit_count = 1;
$rve83_importer->importModule('fixture', 0, $rve83_index, 10);
$rve83_document = rve83LastInsert('document.insertDocument');
$rve83_comment = rve83LastInsert('comment.insertComment');
check($rve83_document && strpos($rve83_document->title, '<img') === false, 'Imported document title is plain text');
check(strpos($rve83_document->content, '<script') === false && strpos($rve83_document->content, '<p>Safe</p>') !== false, 'Imported document content is purified while safe markup remains');
check(strpos($rve83_document->nick_name, '<svg') === false, 'Imported document author name is escaped');
check($rve83_comment && strpos($rve83_comment->content, 'onerror=') === false, 'Imported comment content is purified');
check(strpos($rve83_comment->nick_name, '<img') === false, 'Imported comment author name is escaped');
$rve83_extra_values = array();
foreach($GLOBALS['query_log'] as $entry) if($entry[0] === 'document.insertDocumentExtraVar') $rve83_extra_values[$entry[1]->eid] = $entry[1]->value;
check(isset($rve83_extra_values['title_en']) && strpos($rve83_extra_values['title_en'], '<img') === false, 'Imported translated title is escaped');
check(isset($rve83_extra_values['content_en']) && strpos($rve83_extra_values['content_en'], '<script') === false, 'Imported translated body is purified');

$rve83_message = $GLOBALS['fixture_dir'] . 'import-message.xml';
$rve83_message_index = $GLOBALS['fixture_dir'] . 'message-index';
$rve83_message_xml = "<message>\n";
$rve83_message_xml .= rve83Field('sender', 'sender');
$rve83_message_xml .= rve83Field('receiver', 'receiver');
$rve83_message_xml .= rve83Field('title', '<img src=x onerror=alert(1)>');
$rve83_message_xml .= rve83Field('content', '<b>Safe</b><script>alert(1)</script>');
$rve83_message_xml .= "</message>\n";
file_put_contents($rve83_message, $rve83_message_xml);
file_put_contents($rve83_message_index, $rve83_message . "\n");
$GLOBALS['query_data']['member.getMemberInfo'] = (object)array('member_srl' => 10);
$GLOBALS['query_log'] = array();
$rve83_importer->importMessage('fixture', 0, $rve83_message_index);
$rve83_sent = rve83LastInsert('communication.sendMessage');
check($rve83_sent && strpos($rve83_sent->title, '<img') === false, 'Imported message title is escaped');
check(strpos($rve83_sent->content, '<script') === false && strpos($rve83_sent->content, '<b>Safe</b>') !== false, 'Imported message content is purified');

$rve83_tt = new ttimport();
$rve83_val = (object)array(
	'secret' => (object)array('body' => '0'),
	'content' => (object)array('body' => '<b>Reply</b><script>alert(1)</script>'),
	'commenter' => (object)array('name' => (object)array('body' => '<img src=x onerror=alert(1)>'), 'ip' => (object)array('body' => '127.0.0.1')),
	'written' => (object)array('body' => time()));
$GLOBALS['query_log'] = array();
$rve83_tt->insertComment($rve83_val, 10, 20, new stdClass(), 0, 0);
$rve83_tt_comment = rve83LastInsert('comment.insertComment');
check($rve83_tt_comment && strpos($rve83_tt_comment->content, '<script') === false, 'Imported Tattertools comment content is purified');
check(strpos($rve83_tt_comment->nick_name, '<img') === false, 'Imported Tattertools author name is escaped');

$GLOBALS['models']['member'] = new Rve83MemberModel();
$rve83_tt_post = $GLOBALS['fixture_dir'] . 'tt-post.xml';
$rve83_tt_index = $GLOBALS['fixture_dir'] . 'tt-index';
$rve83_tt_xml = "<post>\n<title>&lt;img src=x onerror=alert(1)&gt;</title>\n";
$rve83_tt_xml .= "<content>&lt;p&gt;Safe&lt;/p&gt;&lt;script&gt;alert(1)&lt;/script&gt;</content>\n";
$rve83_tt_xml .= "<visibility>public</visibility>\n</post>\n";
file_put_contents($rve83_tt_post, $rve83_tt_xml);
file_put_contents($rve83_tt_index, $rve83_tt_post . "\n");
$GLOBALS['query_log'] = array();
$rve83_tt->importModule('fixture', 0, $rve83_tt_index, 1, 10, 0, 'admin', 'board');
$rve83_tt_document = rve83LastInsert('document.insertDocument');
check($rve83_tt_document && strpos($rve83_tt_document->title, '<img') === false, 'Imported Tattertools document title is escaped');
check(strpos($rve83_tt_document->content, '<script') === false && strpos($rve83_tt_document->content, '<p>Safe</p>') !== false, 'Imported Tattertools document content is purified');

$GLOBALS['models'] = $rve83_models;
$GLOBALS['query_log'] = $rve83_queries;
$GLOBALS['query_data'] = $rve83_data;
$GLOBALS['query_error'] = $rve83_error;
