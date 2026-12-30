<?php
require_once _XE_PATH_ . 'tests/_support/CompatibilityTestCase.php';

/** @group compatibility */
class ModuleCompatibilityTest extends CompatibilityTestCase
{
	public function testFileSearchTrimsProvidedFiltersAndOmitsMissingOnes()
	{
		$model = new fileAdminModel();
		$options = (object)array('search_target' => null, 'search_keyword' => null);
		$args = new stdClass();
		$this->failOnPhpWarnings(E_DEPRECATED);

		$model->_makeSearchParam($options, $args);
		$this->assertSame(array(), get_object_vars($args));

		Context::set('search_target', ' filename ', false);
		Context::set('search_keyword', ' report 2026 ', false);
		$model->_makeSearchParam($options, $args);
		$this->assertSame('report%2026', $args->s_filename);
	}

	public function testMemberGroupsAreFetchedOnceForTheRequestedSite()
	{
		$db = $this->useQueryFixture();
		$GLOBALS['__ModuleConfig__'][0]['member'] = new stdClass();
		$model = new memberModel();
		$this->assertSame(array(), $model->getMembersGroups(array(), 42));
		$this->assertSame(array(), $db->queries);
		$db->responses['member.getMembersGroups'] = array(
			(object)array('member_srl' => 7, 'title' => 'Members'),
			(object)array('member_srl' => 7, 'title' => 'Editors'),
			(object)array('member_srl' => 9, 'title' => 'Members'),
		);
		$this->assertSame(array(7 => array('Members', 'Editors'), 9 => array('Members')), $model->getMembersGroups(array(7, 9), 42));
		$this->assertCount(1, $db->queries);
		$this->assertSame(42, $db->queries[0][1]->site_srl);
		$this->assertSame('7,9', $db->queries[0][1]->member_srls);
	}

	public function testSkinSettingsRenderWithAndWithoutOptionalFields()
	{
		$skin = (object)array('title' => 'Mobile test skin', 'date' => '20261130');
		Context::set('skin_info', $skin, false);
		Context::set('mode', 'M', false);
		Context::set('module_info', (object)array('module_srl' => 42), false);
		$template = TemplateHandler::getInstance();
		$html = $template->compile('modules/module/tpl', 'skin_config');
		$this->assertNotFalse(strpos($html, 'Mobile test skin'));
		$this->assertFalse(strpos($html, 'name="skin_option"'));
		$skin->extra_vars = array((object)array('name' => 'skin_option', 'type' => 'text', 'value' => 'Sample', 'title' => 'Optional field'));
		$html = $template->compile('modules/module/tpl', 'skin_config');
		$this->assertNotFalse(strpos($html, 'name="skin_option"'));
	}

	private function prepareModuleHandler()
	{
		// The Install suite leaves a configuration file, so the constructor can run hooks.
		Context::setDBInfo((object)array('default_url' => 'https://site.example/', 'use_mobile_view' => 'N'));
		$this->useModuleFixture('module', new CompatibilityNoTriggersModel());
		$this->useModuleFixture('addon', new CompatibilityNoAddonsController(), 'controller');
	}

	public function testModuleHandlerEntryExistsOnlyForAnAlias()
	{
		$this->prepareModuleHandler();
		$handler = new ModuleHandler();
		$this->assertFalse(property_exists($handler, 'entry'));
		$this->failOnPhpWarnings(E_DEPRECATED);
		if(Context::isInstalled())
		{
			Context::set('entry', 'article', false);
			$handler = new ModuleHandler();
		}
		else
		{
			$handler->entry = 'article';
		}
		$this->assertSame('article', $handler->entry);
	}

	public function testModuleInitializationAcceptsAbsentAndLocalReturnUrls()
	{
		$this->prepareModuleHandler();
		$this->assertInstanceOf('ModuleHandler', new ModuleHandler());
		Context::set('success_return_url', '/index.php', false);
		Context::set('error_return_url', '', false);
		$this->assertInstanceOf('ModuleHandler', new ModuleHandler());
	}

	public static function returnUrlParameters()
	{
		return array(
			array('GET', 'success_return_url'),
			array('GET', 'error_return_url'),
			array('POST', 'success_return_url'),
			array('POST', 'error_return_url'),
		);
	}

	/** @dataProvider returnUrlParameters */
	public function testExternalReturnUrlIsRejectedBeforeModuleInit($method, $parameter)
	{
		$_SERVER['REQUEST_METHOD'] = $method;
		Context::setRequestMethod($method);
		$this->prepareModuleHandler();
		Context::set($parameter, 'https://external.example/', true);

		try
		{
			new ModuleHandler();
		}
		catch(Exception $e)
		{
			$this->assertSame('msg_invalid_request', $e->getMessage());
			return;
		}
		$this->fail('An external return URL reached module initialization.');
	}

	public function testGetReturnUrlsAreDiscardedByRequestFilter()
	{
		foreach(array('success_return_url', 'error_return_url') as $parameter)
		{
			$this->assertNull(Context::_filterRequestVar($parameter, '/index.php?act=dispMemberInfo', false, true));
			$this->assertSame('/index.php?act=dispMemberInfo', Context::_filterRequestVar($parameter, '/index.php?act=dispMemberInfo', false, false));
		}
	}

	public function testNewestCommentsReturnNullForEmptyListsAndPreserveErrors()
	{
		$db = $this->useQueryFixture();
		$model = getModel('comment');
		$args = (object)array('mid' => null, 'module_srl' => '1,2', 'document_srl' => null, 'list_count' => 5);
		foreach(array(null, array(), (object)array('comment_srl' => 0)) as $data)
		{
			$db->responses['comment.getNewestCommentList'] = $data;
			$this->assertNull($model->getNewestCommentList($args));
		}
		$db->responses['comment.getNewestCommentList'] = new BaseObject(-1, 'failed');
		$this->assertSame(-1, $model->getNewestCommentList($args)->getError());
	}

	public function testCommentAttributesPopulateLegacySkinPropertiesFromAnObject()
	{
		$comment = new commentItem();
		$attributes = (object)array('comment_srl' => 42, 'content' => 'Comment', 'nick_name' => 'Author');
		$comment->setAttribute($attributes);
		$this->assertTrue($comment->isExists());
		$this->assertSame(42, $comment->comment_srl);
		$this->assertSame('Comment', $comment->get('content'));
		$this->assertSame('Comment', $comment->content);
		$this->assertSame('Author', $comment->nick_name);
		$comment->setAttribute((object)array('comment_srl' => 0));
		$this->assertFalse($comment->isExists());
	}

	public function testBoardListsNoticesByDocumentIdAndCanExcludeThemFromTheRegularList()
	{
		$db = $this->useQueryFixture();
		$db->responses['module.getTriggers'] = array();
		$view = new boardView();
		$view->module_srl = 77;
		$view->grant = (object)array('list' => true);
		$GLOBALS['XE_DOCUMENT_LIST'] = array();
		$GLOBALS['XE_EXTRA_KEYS'][77] = array();
		$db->responses['document.getDocumentExtraVars'] = array();
		$first = (object)array('document_srl' => 7702, 'module_srl' => 77, 'is_notice' => 'Y', 'lang_code' => 'en', 'title' => 'First notice');
		$second = clone $first;
		$second->document_srl = 7701;
		$db->responses['document.getNoticeList'] = $first;
		$view->dispBoardNoticeList();
		$notices = Context::get('notice_list');
		$this->assertSame(array(7702), array_keys($notices));
		$this->assertSame('First notice', $notices[7702]->get('title'));

		$db->responses['document.getNoticeList'] = array($first, $second);
		$view->dispBoardNoticeList();
		$both = Context::get('notice_list');
		$this->assertSame(array(7702, 7701), array_keys($both));
		$this->assertSame($notices[7702], $both[7702]);

		$args = (object)array('module_srl' => 77, 'sort_index' => 'list_order');
		$db->responses['document.getDocumentList'] = array(2 => $first, 1 => $second);
		$model = getModel('document');
		$this->assertFalse(property_exists($model->getDocumentList($args, true), 'data'));

		$db->responses['document.getNoticeList'] = null;
		$view->dispBoardNoticeList();
		$this->assertNull(Context::get('notice_list'));
	}

	public function testFeedActionsProduceXmlWithoutAnApiModule()
	{
		$db = $this->useQueryFixture();
		$db->responses['module.getTriggers'] = array();
		$db->responses['module.getConsultationModules'] = array((object)array('module_srl' => 8));
		$open = serialize((object)array('open_rss' => 'Y', 'open_total_feed' => 'Y'));
		$db->responses['module.getModulePartConfigs'] = array(
			(object)array('module_srl' => 7, 'config' => $open),
			(object)array('module_srl' => 8, 'config' => $open),
		);
		$db->responses['document.getDocumentList'] = array();
		$module = new CompatibilityModuleModel();
		$module->config = (object)array('feed_title' => 'Test feed', 'use_total_feed' => 'Y');
		$this->useModuleFixture('module', $module);
		Context::set('site_module_info', (object)array('site_srl' => 0, 'domain' => ''));
		$this->useModuleFixture('addon', new CompatibilityNoAddonsController(), 'controller');
		$view = getView('rss');
		$view->module_info = (object)array('module' => 'rss', 'module_type' => 'view', 'module_srl' => 0, 'is_skin_fix' => 'Y', 'is_mskin_fix' => 'Y');
		$view->xml_info = (object)array('action' => (object)array('rss' => true, 'atom' => true));

		foreach(array('rss' => 'rss', 'atom' => 'feed') as $action => $root)
		{
			$view->act = $action;
			$this->assertTrue($view->proc());
			$this->assertSame('XMLRPC', Context::getResponseMethod());
			$this->assertSame(array(7 => 'Y'), Context::get('open_rss_config'));
			$xml = new DOMDocument();
			$this->assertTrue($xml->loadXML(Context::get('content')));
			$this->assertSame($root, $xml->documentElement->localName);
			$this->assertSame('Test feed', $xml->getElementsByTagName('title')->item(0)->textContent);
		}
	}

	public function testDashboardWeeklyCounterReturnsVisitorAndPageViewTotals()
	{
		$db = $this->useQueryFixture();
		$db->responses['counter.getCounterStatus'] = (object)array('unique_visitor' => 2, 'pageview' => 5);
		$model = new counterModel();
		foreach(array('getWeeklyUniqueVisitor' => 2, 'getWeeklyPageView' => 5) as $action => $count)
		{
			$model->{$action}();
			foreach(array('last_week', 'this_week') as $week)
			{
				$status = $model->get($week);
				$this->assertSame(array_fill(0, 7, $count), array_values($status->list));
				$this->assertSame($count, $status->max);
				$this->assertSame(7 * $count, $status->sum);
			}
		}
	}

	public function testAddonSettingsKeepOriginalModuleCategoryKeys()
	{
		$db = $this->useQueryFixture();
		$this->useModuleFixture('addon', new CompatibilityAddonSettings(), 'model', 'admin');
		Context::set('site_module_info', (object)array('site_srl' => 0), false);
		Context::set('selected_addon', 'test', false);
		Context::set('module', 'admin', false);
		$db->responses['module.getModuleCategories'] = null;
		$db->responses['module.getMidList'] = null;
		$view = new addonAdminView();
		$view->dispAddonAdminSetup();
		$this->assertNull(Context::get('mid_list'));
		$db->responses['module.getMidList'] = array(
			(object)array('mid' => 'notice', 'module_category_srl' => 0),
			(object)array('mid' => 'board', 'module_category_srl' => 7),
		);
		$view->dispAddonAdminSetup();
		$categories = Context::get('mid_list');
		$this->assertSame(array(0, 7), array_keys($categories));
		$this->assertFalse(property_exists($categories[7], 'title'));
		$this->assertSame('board', $categories[7]->list['board']->mid);
	}

	public function testModuleMidListDoesNotAddASiteFilterToTheCaller()
	{
		$db = $this->useQueryFixture();
		$db->responses['module.getModuleMidList'] = array();
		$model = new moduleAdminModel();
		$args = (object)array('module' => 'board');
		$model->getModuleMidList($args);
		$this->assertFalse(property_exists($args, 'site_srl'));
		$args->site_srl = null;
		$model->getModuleMidList($args);
		$this->assertNull($args->site_srl);
		$args->site_srl = 7;
		$model->getModuleMidList($args);
		$this->assertSame(7, $db->queries[2][1]->site_srl);
	}

	public function testFriendPageHandlesEmptyListsAndResolvesGroupNames()
	{
		$db = $this->useQueryFixture();
		Context::set('is_logged', true, false);
		Context::set('logged_info', (object)array('member_srl' => 5), false);
		$page = new BaseObject();
		$page->data = null;
		$page->page = $page->total_page = 1;
		$page->total_count = 0;
		$page->page_navigation = new PageHandler(0, 1, 1, 10);
		$db->responses['communication.getFriends'] = $page;
		$db->responses['communication.getFriendGroups'] = null;

		$model = getModel('communication');
		$this->assertNull($model->getFriendGroups());
		$this->assertNull($model->getFriends()->data);
		$single = (object)array('friend_group_srl' => 0);
		$page->data = $single;
		$this->assertSame($single, $model->getFriends()->data);
		$page->data = null;
		$view = new communicationView();
		$view->dispCommunicationFriend();
		$this->assertNull(Context::get('friend_group_list'));
		$this->assertNull(Context::get('friend_list'));
		$this->assertSame($page->page_navigation, Context::get('page_navigation'));
		$this->assertSame('friends.html', $view->getTemplateFile());

		$page->data = $single;
		$view->dispCommunicationFriend();
		$this->assertSame($single, Context::get('friend_list'));
		$this->assertSame(Context::getLang('default_friend_group'), $single->group_title);

		$group = (object)array('friend_group_srl' => 7, 'title' => 'Colleagues');
		$db->responses['communication.getFriendGroups'] = $group;
		$page->total_count = 2;
		$page->data = array(2 => (object)array('friend_group_srl' => 7), 1 => (object)array('friend_group_srl' => 0));
		$page->page_navigation = new PageHandler(2, 1, 1, 10);
		$view->dispCommunicationFriend();
		$friends = Context::get('friend_list');
		$this->assertSame(array(7 => $group), Context::get('friend_group_list'));
		$this->assertSame('Colleagues', $friends[2]->group_title);
		$this->assertSame(Context::getLang('default_friend_group'), $friends[1]->group_title);
		$this->assertSame(2, Context::get('total_count'));
	}

	public function testNewMessageHandlesEmptyAndSingleRowResults()
	{
		$db = $this->useQueryFixture();
		Context::set('logged_info', (object)array('member_srl' => 5), false);
		$model = new communicationModel();
		$db->responses['communication.getNewMessage'] = null;
		$this->assertNull($model->getNewMessage());

		$message = (object)array('message_srl' => 12);
		$db->responses['communication.getNewMessage'] = $message;
		$db->responses['communication.setMessageReaded'] = null;
		$this->assertSame($message, $model->getNewMessage());
		$query = end($db->queries);
		$this->assertSame('communication.setMessageReaded', $query[0]);
		$this->assertSame(12, $query[1]->message_srl);
	}

	public function testCategoryArrangementAcceptsNullListsAndLeafChildren()
	{
		$model = new documentModel();
		$categories = array();
		$model->_arrangeCategory($categories, null, 0);
		$this->assertSame(array(), $categories);
		$leaf = array('mid' => 'board', 'module_srl' => 1, 'category_srl' => 2, 'parent_srl' => 1, 'text' => 'Child', 'description' => '', 'expand' => 'N', 'color' => '', 'document_count' => 3, 'grant' => true, 'list' => null);
		$parent = $leaf;
		$parent['category_srl'] = 1;
		$parent['parent_srl'] = 0;
		$parent['text'] = 'Parent';
		$parent['document_count'] = 2;
		$parent['list'] = array(2 => $leaf);
		$model->_arrangeCategory($categories, array(1 => $parent), 0);
		$this->assertSame(array(1, 2), array_keys($categories));
		$this->assertSame(5, $categories[1]->document_count);
		$this->assertSame(array(2), $categories[1]->childs);
		$this->assertSame(1, $categories[2]->depth);
		$this->assertTrue($categories[1]->first && $categories[1]->last);
	}

	public function testMidListReusesSiteCacheOnlyForTheUnfilteredSite()
	{
		$db = $this->useQueryFixture();
		class_exists('CacheHandler');
		require_once _XE_PATH_ . 'classes/cache/CacheFile.class.php';
		$GLOBALS['__CacheFile__'] = new CacheFile();
		$GLOBALS['__CacheFile__']->cache_dir = $this->fixtureDir;

		$model = new moduleModel();
		$site = (object)array('site_srl' => 0);
		$board = (object)array('mid' => 'board');
		$db->responses['module.getMidList'] = $board;
		$this->assertEquals(array('board' => $board), $model->getMidList($site));

		$page = (object)array('mid' => 'page');
		$db->responses['module.getMidList'] = $page;
		$this->assertEquals(array('board' => $board), $model->getMidList($site));
		$this->assertSame(array('page' => $page), $model->getMidList((object)array('site_srl' => 0, 'module' => 'page')));
		$this->assertSame(array('page' => $page), $model->getMidList());
		$this->assertCount(3, $db->queries);
	}

	public function testModuleExtraVariablesPreserveNullableAndUnselectedColumns()
	{
		$model = new CompatibilityModuleModel();
		$model->extra = array(1 => (object)array('custom' => 'value', 'browser_title' => 'must not replace'));
		$info = (object)array('module_srl' => 1, 'browser_title' => 'Title', 'header_text' => null, 'footer_text' => null, 'content' => null, 'mcontent' => null, 'custom' => null);
		$output = $model->addModuleExtraVars($info);
		$this->assertSame('value', $output->custom);
		$this->assertSame('Title', $output->browser_title);
		foreach(array('header_text', 'footer_text', 'content', 'mcontent') as $field)
		{
			$this->assertTrue(property_exists($output, $field));
			$this->assertNull($output->{$field});
		}
		$partial = (object)array('mid' => 'board');
		$this->failOnPhpWarnings();
		$this->assertSame(array('mid' => 'board'), get_object_vars($model->addModuleExtraVars($partial)));
		$model->extra = array(1 => new stdClass());
		$this->assertSame(array($info), $model->addModuleExtraVars(array($info)));
	}

	public function testGuestAndAdministratorGrantsWithoutXmlGrantDefinitions()
	{
		$db = $this->useQueryFixture();
		$db->responses['module.getModuleGrants'] = null;
		$model = new CompatibilityModuleModel();
		$module = (object)array('module' => 'board', 'module_srl' => 1, 'site_srl' => 0);
		$guest = (object)array('member_srl' => 0, 'is_admin' => 'N');
		$xml = (object)array('grant' => null);
		$grant = $model->getGrant($module, $guest, $xml);
		$this->assertTrue($grant->access);
		$this->assertFalse($grant->manager);
		$admin = (object)array('member_srl' => 1, 'is_admin' => 'Y', 'group_list' => array());
		$grant = $model->getGrant($module, $admin, $xml);
		$this->assertTrue($grant->access && $grant->manager && $grant->is_admin);
		$xml->grant = (object)array('view' => (object)array('default' => 'guest'));
		$this->assertTrue($model->getGrant($module, $guest, $xml)->view);
	}

	public function testBoardGrantFormRendersXmlGrantsWithoutModuleAdmins()
	{
		$db = $this->useQueryFixture();
		$db->responses['module.getAdminID'] = null;
		$db->responses['module.getModuleGrants'] = array((object)array('name' => 'view', 'group_srl' => 7));
		$module = new CompatibilityGrantModuleModel();
		$this->useModuleFixture('module', $module);
		$this->useModuleFixture('member', new CompatibilityGrantMemberModel());

		$view = new boardAdminView();
		$view->module_info = (object)array('module_srl' => 1);
		$view->xml_info = $module->getModuleActionXml('board');
		$view->dispBoardAdminGrantInfo();

		$html = Context::get('grant_content');
		foreach(array('access', 'view', 'write_document', 'manager') as $grant)
		{
			$this->assertTrue(strpos($html, 'id="' . $grant . '_default"') !== false, $grant);
		}
		$this->assertSame(array('view' => array(7)), Context::get('selected_group'));
		$db->responses['module.getModuleGrants'] = null;
		$view->dispBoardAdminGrantInfo();
		$this->assertNull(Context::get('selected_group'));
		$this->assertNull(Context::get('admin_member'));
	}

	public function testBulkBoardGrantsIncludeXmlAndVirtualPermissions()
	{
		$this->useModuleFixture('module', new CompatibilityGrantModuleModel());
		$this->useModuleFixture('member', new CompatibilityGrantMemberModel());
		Context::set('module_srls', '1,2', false);
		$view = new moduleAdminView();
		$view->dispModuleAdminModuleGrantSetup();
		$grants = Context::get('grant_list');
		$this->assertSame('guest', $grants->access->default);
		$this->assertSame('guest', $grants->write_document->default);
		$this->assertSame('manager', $grants->manager->default);
	}

	public function testModuleControllerSavesObjectSkinExtraAndGrantSettings()
	{
		$db = $this->useQueryFixture();
		foreach(array('module.deleteModuleSkinVars', 'module.insertModuleSkinVars', 'module.deleteModuleMobileSkinVars', 'module.insertModuleMobileSkinVars', 'module.deleteModuleExtraVars', 'module.insertModuleExtraVars', 'module.deleteModuleGrants', 'module.insertModuleGrant') as $query) $db->responses[$query] = null;
		$controller = new moduleController();
		$this->assertTrue($controller->insertModuleSkinVars(1, (object)array('color' => 'blue'))->toBool());
		$this->assertTrue($controller->insertModuleMobileSkinVars(1, new stdClass())->toBool());
		$controller->insertModuleExtraVars(1, (object)array('label' => 'extra'));
		$controller->insertModuleGrants(1, (object)array('view' => array(2)));
		$written = array();
		foreach($db->queries as $query) $written[$query[0]] = $query[1];
		$this->assertSame('blue', $written['module.insertModuleSkinVars']->value);
		$this->assertSame('extra', $written['module.insertModuleExtraVars']->value);
		$this->assertSame('view', $written['module.insertModuleGrant']->name);
		$this->assertSame('2', $written['module.insertModuleGrant']->group_srl);
		$this->assertFalse(isset($written['module.insertModuleMobileSkinVars']));
	}

	public function testEditorBuildsOptionsForDocumentAndCommentWithoutNullObjectAssignment()
	{
		$editor = new CompatibilityEditorModel();
		Context::set('is_logged', true, false);
		Context::set('logged_info', (object)array('is_admin' => 'Y', 'group_list' => array()), false);
		foreach(array('document', 'comment') as $type)
		{
			$option = $editor->getModuleEditor($type, 123, 456, 'document_srl', 'content');
			$this->assertInstanceOf('stdClass', $option);
			$this->assertSame($type, $option->module_type);
			$this->assertSame(123, $option->module_srl);
			$this->assertSame('content', $option->content_key_name);
			$this->assertTrue($option->allow_fileupload);
		}
	}

	public function testAdminEditorUsesItsExplicitModuleForTheUploadSessionAndMid()
	{
		$db = $this->useQueryFixture();
		$db->responses['file.getFilesCount'] = (object)array('count' => 0);
		$this->useModuleFixture('module', new CompatibilityGrantModuleModel());
		$this->useModuleFixture('file', new CompatibilityEditorFileModel());
		Context::set('is_logged', true, false);
		Context::set('logged_info', (object)array('is_admin' => 'Y', 'group_list' => array()), false);
		Context::set('current_module_info', (object)array('module' => 'admin'), false);
		Context::set('module_srl', 999, true);
		$editor = new CompatibilityConfiguredEditorModel();
		$editor->module_path = './modules/editor/';

		// Product forms allocate a document number before opening the editor.
		$html = $editor->getModuleEditor('document', '123', 456, 'document_srl', 'description');
		$this->assertNotFalse(strpos($html, 'id="ckeditor_instance_456"'));
		$this->assertSame(123, $_SESSION['upload_info'][456]->module_srl);
		$this->assertSame(456, $_SESSION['upload_info'][456]->upload_target_srl);
		$this->assertNotFalse(strpos(Context::getHtmlFooter(), 'editor_mid = "notice"'));

		Context::set('current_module_info', (object)array('module_srl' => 789), false);
		$editor->getModuleEditor('comment', 123, 567, 'comment_srl', 'content');
		$this->assertSame(123, $_SESSION['upload_info'][567]->module_srl);
	}

	public function testEditorLoadsTheAttachmentCountForTheDocumentBeingEdited()
	{
		$db = $this->useQueryFixture();
		$db->responses['file.getFilesCount'] = (object)array('count' => 2);
		$this->useModuleFixture('module', new CompatibilityGrantModuleModel());
		$this->useModuleFixture('file', new CompatibilityEditorFileModel());
		$option = (object)array('module_srl' => 123, 'allow_fileupload' => true, 'primary_key_name' => 'document_srl', 'content_key_name' => 'content');
		$editor = getModel('editor');
		$html = $editor->getEditor(456, $option);
		$this->assertTrue(strpos($html, 'id="ckeditor_instance_456"') !== false);
		$this->assertSame('notice', $option->mid);
		$this->assertSame(2, Context::get('files_count'));
		$this->assertSame(456, $db->queries[0][1]->upload_target_srl);
		$this->assertSame(123, $_SESSION['upload_info'][456]->module_srl);
	}

	public function testMissingMenuConfigurationIsCreatedBeforeAssigningItsId()
	{
		$model = new CompatibilityModuleModel();
		$controller = new CompatibilityModuleConfigController();
		$this->useModuleFixture('module', $model);
		$this->useModuleFixture('module', $controller, 'controller');
		$menu = new CompatibilityMenuController();
		$this->assertSame(987, $menu->getUnlinkedMenu());
		$this->assertSame('menu', $controller->name);
		$this->assertSame(987, $controller->config->unlinked_menu_srl);
	}

	public function testMemberSaveWithoutUploadedProfileImages()
	{
		$this->useModuleFixture('module', new CompatibilityModuleModel());
		Context::set('logged_info', (object)array('is_admin' => 'Y'), false);
		Context::setDBInfo((object)array('default_url' => 'http://localhost/', 'use_ssl' => 'none'));
		Context::set('success_return_url', '/index.php?module=admin', false);
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['HTTP_HOST'] = 'localhost';
		$_SERVER['HTTP_ORIGIN'] = 'http://localhost';
		$model = new CompatibilityMemberModel();
		$member = new CompatibilityMemberController();
		$this->useModuleFixture('member', $model);
		$this->useModuleFixture('member', $member, 'controller');
		$controller = new memberAdminController();
		$controller->procMemberAdminInsert();
		$this->assertSame(55, $controller->get('member_srl'));
		$this->assertTrue($member->signatureSaved);
	}

	public function testMemberExtraFormUsesCallbackReplacementInsteadOfRemovedRegexEval()
	{
		$this->useModuleFixture('module', new CompatibilityModuleModel());
		$model = new CompatibilityJoinFormModel();
		$this->useModuleFixture('member', $model);
		$view = new memberAdminView();
		$tags = $view->_getMemberInputTag((object)array('member_srl' => 1));
		$this->assertCount(1, $tags);
		$this->assertSame('custom_field', $tags[0]->name);
		$this->assertSame('<input type="text" name="custom_field" id="custom_field" value="Saved value" />', $tags[0]->inputTag);
	}

	public function testEditorFiltersComponentsWithoutChangingTheCachedList()
	{
		$cache = new CompatibilityComponentCache();
		$GLOBALS['__XE_CACHE_HANDLER__']['object_file'] = $cache;
		unset($cache->components->image_link->enabled);
		$cache->components->image_gallery = (object)array('enabled' => 'N');
		$cache->components->emoticon = (object)array('enabled' => 'Y', 'target_group' => array(3));
		$cache->components->poll_maker = (object)array('enabled' => 'Y', 'mid_list' => array('polls'));
		$editor = new editorModel();
		Context::set('mid', 'board', false);
		$this->assertSame(array('image_link'), array_keys((array)$editor->getComponentList()));
		Context::set('logged_info', (object)array('group_list' => array(3 => 'Members')), false);
		$this->assertSame(array('image_link', 'emoticon'), array_keys((array)$editor->getComponentList()));
		Context::set('logged_info', (object)array('is_admin' => 'Y'), false);
		$this->assertSame(array('image_link', 'emoticon', 'poll_maker'), array_keys((array)$editor->getComponentList()));
		$this->assertCount(4, (array)$editor->getComponentList(false));
		$cache->components = (array)$cache->components;
		Context::set('logged_info', null, false);
		Context::set('mid', 'polls', false);
		$this->assertSame(array('image_link', 'poll_maker'), array_keys($editor->getComponentList()));
	}

	public function testEditorComponentListAcceptsObjectCacheEntries()
	{
		$cache = new CompatibilityComponentCache();
		$GLOBALS['__XE_CACHE_HANDLER__']['object_file'] = $cache;
		$editor = new editorModel();
		$this->assertSame($cache->components, $editor->getComponentList(false));
	}

	public function testAutoinstallUpdatesAnOldServerAfterTheVersionUpdateWasLogged()
	{
		$db = $this->useQueryFixture();
		class_exists('CacheHandler');
		require_once _XE_PATH_ . 'classes/cache/CacheFile.class.php';
		$GLOBALS['__CacheFile__'] = new CacheFile();
		$GLOBALS['__CacheFile__']->cache_dir = $this->fixtureDir;
		$oldConfig = (object)array('downloadServer' => 'https://old.example/', 'other' => 'keep');
		$GLOBALS['__ModuleConfig__'][0]['autoinstall'] = $oldConfig;
		$db->responses['module.getModuleUpdateLog'] = array(new stdClass());
		$db->responses['module.deleteModuleConfig'] = null;
		$db->responses['module.insertModuleConfig'] = null;

		$module = new CompatibilityAutoinstallController();
		$this->assertTrue($module->checkUpdate());
		$this->assertTrue($module->moduleUpdate()->toBool());
		$this->assertFalse($module->checkUpdate());
		$this->assertTrue($module->moduleUpdate()->toBool());

		$writes = array();
		foreach($db->queries as $query)
		{
			if($query[0] === 'module.insertModuleConfig') $writes[] = unserialize($query[1]->config);
		}
		$this->assertEquals(array((object)array('downloadServer' => _XE_DOWNLOAD_SERVER_, 'other' => 'keep')), $writes);
	}

	public function testAutoinstallEmptyRemoteResponseDoesNotDeleteStoredCategories()
	{
		$db = $this->useQueryFixture();
		$controller = new CompatibilityAutoinstallController();
		$this->failOnPhpWarnings();
		foreach(array(null, new stdClass(), (object)array('response' => (object)array('packages' => null, 'categorylist' => null))) as $xml)
		{
			$controller->updatePackages($xml);
			$controller->updateCategory($xml);
		}
		$this->assertSame(array(), $db->queries);
	}

	public function testPagePreviewResolvesSiteDefaultBeforeCheckingInstalledSkins()
	{
		$this->useQueryFixture();
		Context::set('module_name', 'ARTICLE', false);
		Context::set('logged_info', (object)array('is_admin' => 'Y'), false);
		Context::set('site_module_info', (object)array('site_srl' => 0), false);
		Context::set('skin', '/USE_DEFAULT/', false);
		$view = getView('layout');
		$view->dispLayoutPreviewWithModule();
		$this->assertTrue(is_object(Context::get('oDocument')));
		$this->assertFalse(strpos(Context::get('content'), 'preview_error'));

		Context::set('skin', 'missing_skin', false);
		$view->dispLayoutPreviewWithModule();
		$this->assertNotFalse(strpos(Context::get('content'), 'preview_error'));
	}

	public function testWidgetWithNoColorsetsReturnsNull()
	{
		Context::set('selected_widget', 'content', false);
		Context::set('skin', 'missing_skin', false);
		$controller = new widgetController();
		$controller->procWidgetGetColorsetList();
		$this->assertNull($controller->get('colorset_list'));
	}

	public function testImporterWithoutExtraVariableKeysReturnsEmptyArray()
	{
		$file = $this->fixture('extra.xml', '</extra_vars>');
		$stream = fopen($file, 'r');
		$importer = new importerAdminController();
		$importer->oXmlParser = new XeXmlParser();
		$result = $importer->importExtraVars($stream);
		fclose($stream);
		$this->assertSame(array(), $result);
	}

	public function testSeoDefaultsDoNotPopulateMissingSettingsOrChangeCachedValues()
	{
		$module = new CompatibilityModuleModel();
		$module->config = (object)array('site_name' => null, 'site_keywords' => '0');
		$this->useModuleFixture('module', $module);
		Context::set('request_uri', 'http://localhost/', false);
		$seo = new seoController();
		$config = $seo->getConfig();
		$this->assertNull($config->site_name);
		$this->assertSame('0', $config->site_keywords);
		$this->assertSame('Y', $config->enable);
		foreach(array('site_slogan', 'site_description', 'ga_id', 'na_id', 'fb_admins', 'fb_app_id') as $name)
		{
			$this->assertFalse(property_exists($config, $name));
		}
		$this->assertSame(array('site_name' => null, 'site_keywords' => '0'), get_object_vars($module->config));
	}

	public function testSeoHandlesArticleWithoutTagsAndPreservesExistingTags()
	{
		$this->useModuleFixture('module', new CompatibilitySeoModuleModel());
		Context::set('request_uri', 'http://localhost/', false);
		Context::set('site_module_info', (object)array('module_srl' => 1, 'site_srl' => 0, 'domain' => ''), false);
		Context::set('current_module_info', (object)array('module_srl' => 1, 'mid' => 'board'), false);
		Context::set('document_srl', 10, false);
		$_SERVER['HTTP_USER_AGENT'] = 'Compatibility test';
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$document = new documentItem();
		$document->document_srl = 10;
		$document->adds((object)array('module_srl' => 1, 'status' => 'PUBLIC', 'title' => 'Article', 'content' => 'Article body', 'nick_name' => 'Author', 'is_secret' => 'N', 'uploaded_count' => 0, 'lang_code' => 'en', 'regdate' => '20260101000000', 'last_update' => '20260102000000'));
		Context::set('oDocument', $document, false);
		foreach(array(null, array('PHP', 'XE')) as $tags)
		{
			$document->add('tag_list', $tags);
			$seo = new seoController();
			$html = '';
			$seo->triggerBeforeDisplay($html);
			$meta = array();
			foreach($seo->SEO['meta'] as $item) $meta[$item['property']][] = $item['content'];
			$this->assertSame(array('article'), $meta['og:type']);
			$this->assertSame($tags ? $tags : array(), isset($meta['article:tag']) ? $meta['article:tag'] : array());
		}
	}

	public function testPublicBoardGrantDefaultsKeepDocumentAccessible()
	{
		$db = $this->useQueryFixture();
		$db->responses['module.getModuleGrants'] = array();
		$module = new CompatibilityPublicBoardModel();
		$this->useModuleFixture('module', $module);
		$guest = (object)array('member_srl' => 0, 'is_admin' => 'N', 'group_list' => array());
		Context::set('logged_info', $guest, false);
		Context::set('is_logged', false, false);
		Context::set('site_module_info', (object)array('site_srl' => 0), false);
		$grant = $module->getGrant($module->boardInfo, $guest);
		$this->assertTrue($grant->access);
		$this->assertTrue($grant->list);
		$this->assertTrue($grant->view);
		$document = new documentItem();
		$document->document_srl = 10;
		$document->adds((object)array('module_srl' => 100, 'status' => 'PUBLIC'));
		$this->assertTrue($document->isAccessible(true));
		$db->responses['module.getModuleGrants'] = array((object)array('name' => 'list', 'group_srl' => -1));
		$this->assertFalse($document->isAccessible(true));
	}
}

class CompatibilityAddonSettings
{
	public function getAddonInfoXml($addon, $site_srl, $gtype) { return new stdClass(); }
}

class CompatibilityNoTriggersModel
{
	public function getTriggers($trigger_name, $called_position) { return array(); }
}

class CompatibilityNoAddonsController
{
	public function getCacheFilePath($type) { return ''; }
}

class CompatibilityModuleModel extends moduleModel
{
	public $extra = array();
	public $config;
	public function getModuleExtraVars($list_module_srl) { return $this->extra; }
	public function isSiteAdmin($member_info, $site_srl = null) { return false; }
	public function getModuleConfig($module, $site_srl = 0) { return $this->config; }
}

class CompatibilitySeoModuleModel extends CompatibilityModuleModel
{
	public function getModuleInfoByModuleSrl($module_srl, $columnList = array()) { return (object)array('module_srl' => $module_srl, 'module' => 'board', 'site_srl' => 0); }
	public function getModuleActionXml($module) { return (object)array('grant' => (object)array('list' => true, 'view' => true)); }
	public function getGrant($module_info, $member_info, $xml_info = '') { return (object)array('access' => true, 'list' => true, 'view' => true, 'manager' => false); }
}

class CompatibilityPublicBoardModel extends CompatibilityModuleModel
{
	public $boardInfo;
	function __construct() { $this->boardInfo = (object)array('module_srl' => 100, 'module' => 'board', 'site_srl' => 0, 'consultation' => 'N'); }
	function getModuleInfoByModuleSrl($module_srl, $columnList = array()) { return $this->boardInfo; }
	function getModuleActionXml($module)
	{
		$xml = simplexml_load_file(_XE_PATH_ . 'modules/board/conf/module.xml');
		$info = (object)array('grant' => new stdClass());
		foreach($xml->grants->grant as $item)
		{
			$info->grant->{(string)$item['name']} = (object)array('default' => (string)$item['default']);
		}
		return $info;
	}
}

class CompatibilityModuleConfigController
{
	public $name;
	public $config;
	public function updateModuleConfig($name, $config) { $this->name = $name; $this->config = $config; }
}

class CompatibilityGrantModuleModel extends moduleModel
{
	public function getModuleInfoByModuleSrl($module_srl, $columnList = array())
	{
		return (object)array('module_srl' => $module_srl, 'module' => 'board', 'mid' => 'notice', 'site_srl' => 0);
	}
}

class CompatibilityGrantMemberModel
{
	public function getMemberConfig() { return (object)array('identifier' => 'email_address'); }
	public function getGroups($site_srl) { return array(7 => (object)array('group_srl' => 7, 'title' => 'Members', 'description' => '')); }
}

class CompatibilityMenuController extends menuAdminController
{
	public function addMenu($title, $siteSrl = 0)
	{
		$output = new BaseObject();
		$output->add('menuSrl', 987);
		return $output;
	}
}

class CompatibilityConfiguredEditorModel extends editorModel
{
	public function getEditorConfig($module_srl = null)
	{
		$config = new stdClass();
		foreach(array('editor_skin', 'content_style', 'content_font', 'content_font_size', 'sel_editor_colorset', 'editor_height', 'enable_autosave', 'comment_editor_skin', 'comment_content_style', 'sel_comment_editor_colorset', 'comment_editor_height') as $key) $config->{$key} = '';
		foreach(array('upload_file_grant', 'enable_default_component_grant', 'enable_component_grant', 'enable_html_grant', 'comment_upload_file_grant', 'enable_comment_default_component_grant', 'enable_comment_component_grant', 'enable_comment_html_grant') as $key) $config->{$key} = array();
		return $config;
	}
	public function getComponentList($filter_enabled = true, $site_srl = 0, $from_db = false) { return array(); }
}

class CompatibilityEditorModel extends CompatibilityConfiguredEditorModel
{
	public function getEditor($upload_target_srl = 0, $option = null) { return $option; }
}

class CompatibilityEditorFileModel extends fileModel
{
	public function getUploadConfig()
	{
		return (object)array('allowed_filesize' => 2, 'allowed_attach_size' => 3, 'allowed_filetypes' => '*.*');
	}
}

class CompatibilityMemberModel
{
	public function getMemberConfig() { return (object)array('signupForm' => array()); }
}

class CompatibilityMemberController
{
	public $signatureSaved = false;
	public function insertMember(&$args) { $args->member_srl = 55; return new BaseObject(); }
	public function putSignature($srl, $signature) { $this->signatureSaved = ($srl === 55); }
}

class CompatibilityJoinFormModel
{
	public function getMemberConfig()
	{
		$form = (object)array('name' => 'custom_field', 'title' => 'Custom field', 'isUse' => true, 'isDefaultForm' => false, 'required' => false, 'member_join_form_srl' => 5);
		return (object)array('identifier' => 'email_address', 'signupForm' => (object)array('custom' => $form));
	}
	public function getCombineJoinForm($memberInfo)
	{
		return array(5 => (object)array('column_name' => 'custom_field', 'column_type' => 'text', 'column_title' => 'Custom field', 'value' => 'Saved value', 'description' => '', 'default_value' => array()));
	}
}

class CompatibilityComponentCache
{
	public $components;
	public function __construct() { $this->components = (object)array('image_link' => (object)array('enabled' => 'Y')); }
	public function isSupport() { return true; }
	public function get($key, $modified_time = 0) { return $this->components; }
}

class CompatibilityAutoinstallController extends autoinstallAdminController
{
	public function __construct() {}
}
