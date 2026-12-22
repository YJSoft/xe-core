<?php
// RVE-2026-59: consultation posts may have PUBLIC status.
require_once _XE_PATH_ . 'modules/integration_search/integration_search.model.php';
require_once _XE_PATH_ . 'modules/rss/rss.class.php';
require_once _XE_PATH_ . 'modules/rss/rss.view.php';

class Rve59Modules extends moduleModel
{
	function getModuleConfig($module, $site_srl = 0)
	{
		return (object)array('use_total_feed' => 'Y', 'feed_title' => 'Feed');
	}
	function getModulePartConfig($module, $module_srl)
	{
		return (object)array('open_rss' => 'Y', 'open_total_feed' => 'T_Y');
	}
	function getModulePartConfigs($module, $site_srl = 0)
	{
		return array_fill_keys(array(100, 200), $this->getModulePartConfig($module, 100));
	}
	function replaceDefinedLangCode(&$title) {}
}
class Rve59Results
{
	var $queries = array();
	function getDocumentList($args)
	{
		$this->queries[] = $args;
		$output = new BaseObject();
		$output->data = array();
		return $output;
	}
	function getTotalCommentList($args) { return $this->getDocumentList($args); }
	function getTotalTrackbackList($args) { return $this->getDocumentList($args); }
	function getFileList($args) { return $this->getDocumentList($args); }
}
class TemplateHandler
{
	function compile($path, $file) { return $file; }
}
function getUrl() { return '/'; }

function checkRve59()
{
	$saved_models = $GLOBALS['models'];
	$saved_context = Context::$values;
	$query = 'module.getConsultationModules';
	$GLOBALS['query_data'][$query] = array((object)array('module_srl' => '100'));
	$GLOBALS['models']['module_controller'] = $GLOBALS['models']['module'] = new Rve59Modules();
	$results = new Rve59Results();
	foreach(array('document', 'comment', 'file_admin', 'trackback_admin') as $name) $GLOBALS['models'][$name] = $results;

	$search = new integration_searchModel();
	$start = count($GLOBALS['query_log']);
	foreach(array('getDocuments', 'getComments', 'getFiles', 'getImages', 'getTrackbacks') as $method)
	{
		$terms = $method === 'getDocuments' || $method === 'getTrackbacks' ? array('title', 'topic') : array('topic');
		call_user_func_array(array($search, $method), array_merge(array('include', '100,200'), $terms));
		$args = array_pop($results->queries);
		check($args->module_srl === '200', $method . ' removes consultation boards from included modules');
		call_user_func_array(array($search, $method), array_merge(array('exclude', array(300)), $terms));
		$args = array_pop($results->queries);
		$excluded = explode(',', $args->exclude_module_srl);
		check(in_array('100', $excluded) && in_array('300', $excluded) && !in_array('200', $excluded), $method . ' preserves exclusions');
		$output = call_user_func_array(array($search, $method), array_merge(array('include', array(100)), $terms));
		check(!$results->queries && !$output->data && !$output->total_count, $method . ' stops on an empty allowlist');
	}
	check(count($GLOBALS['query_log']) === $start + 1, 'Searches share one consultation lookup');

	$rss = new rssView();
	$rss->module_info = (object)array('module_srl' => 100);
	Context::$values = array('mid' => 'private', 'site_module_info' => (object)array('site_srl' => 0), 'request_url' => '/');
	$rss->rss();
	check(!$results->queries && !Context::get('document_list'), 'A single consultation feed stays empty');
	$rss->module_info->module_srl = 200;
	Context::set('mid', 'public');
	$rss->rss();
	$args = array_pop($results->queries);
	check($args->module_srl === '200', 'Public board feeds remain available');
	Context::set('mid', null);
	$rss->atom();
	$args = array_pop($results->queries);
	check($args->module_srl === '200' && array_keys(Context::get('open_rss_config')) === array(200), 'Combined Atom feed excludes consultation boards');
	$public = new RveDocument(2, 200);
	$rss->rss(array(new RveDocument(1, 100), $public), 'Manual');
	check(array_values(Context::get('document_list')) === array($public), 'Preselected documents also respect consultation settings');

	$GLOBALS['models']['module'] = new Rve59Modules();
	$GLOBALS['query_fail_name'] = $query;
	$search->getDocuments('exclude', array(), 'title', 'topic');
	$rss->rss();
	check(!$results->queries && !Context::get('document_list'), 'Lookup failure cannot expand search or feed scope');
	unset($GLOBALS['query_fail_name'], $GLOBALS['query_data'][$query]);
	$GLOBALS['models'] = $saved_models;
	Context::$values = $saved_context;
}
checkRve59();
