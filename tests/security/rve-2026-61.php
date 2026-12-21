<?php
// RVE-2026-61: validate category ownership before any ordering or cache changes.
class Rve61Controller extends documentController
{
	var $rebuilt = array();
	function makeCategoryFile($module_srl) { $this->rebuilt[] = $module_srl; return 'fixture.xml'; }
}

function checkRve61()
{
	$models = $GLOBALS['models'];
	$context = Context::$values;
	$log = $GLOBALS['query_log'];
	$modules = $GLOBALS['models']['module'] = new RveModuleModel();
	$documents = $GLOBALS['models']['document'] = new RveDocumentModel();
	foreach(array(100, 200) as $id)
	{
		$modules->modules[$id] = (object)array('module_srl' => $id, 'module' => 'board');
		$modules->grants[$id] = (object)array('manager' => $id === 100);
	}
	foreach(array(1 => 100, 2 => 100, 3 => 200, 4 => 100, 5 => 100) as $id => $module)
	{
		$documents->categories[$id] = (object)array('category_srl' => $id, 'module_srl' => $module, 'parent_srl' => 0, 'list_order' => $id);
	}
	$documents->categories[4]->parent_srl = 3;
	$documents->categories[5]->parent_srl = 2;
	$controller = new Rve61Controller();
	$before = DB::getInstance()->begins;
	$GLOBALS['query_log'] = array();
	$form = array('module_srl' => '100', 'category_title' => 'Fixture', 'group_srls' => '');
	foreach(array(array(3, 0), array(999, 0), array(0, 3), array(1, 3), array(1, 999), array(array(1), 0)) as $ids)
	{
		Context::$values = $form + array('category_srl' => $ids[0], 'parent_srl' => $ids[1]);
		$output = $controller->procDocumentInsertCategory();
		check($output instanceof BaseObject && !$output->toBool(), 'Reject foreign, missing or malformed categories and parents');
	}
	check(DB::getInstance()->begins === $before, 'Rejected category forms never start a transaction');
	foreach(array(array(1, 3, 0), array(1, 0, 3), array(1, 999, 0), array(1, 0, 999), array(1, 0, 4), array(3, 0, 0), array(1, 2, 3), array(1, 0, array(2))) as $ids)
	{
		Context::$values = $form + array('source_srl' => $ids[0], 'parent_srl' => $ids[1], 'target_srl' => $ids[2]);
		$output = $controller->procDocumentMoveCategory();
		check($output instanceof BaseObject && !$output->toBool(), 'Reject invalid moves including foreign inherited parents');
	}
	Context::$values = array('source_srl' => 3, 'parent_srl' => 0, 'target_srl' => 0);
	check(!$controller->procDocumentMoveCategory()->toBool(), 'The source module still requires manager rights');
	check(!$GLOBALS['query_log'] && !$controller->rebuilt, 'Denied operations cannot reorder categories or rebuild caches');

	foreach(array(0 => 'document.insertCategory', 1 => 'document.updateCategory') as $id => $query)
	{
		Context::$values = $form + array('category_srl' => (string)$id, 'parent_srl' => '2');
		$controller->procDocumentInsertCategory();
		$entry = array_pop($GLOBALS['query_log']);
		check($entry[0] === $query && $entry[1]->parent_srl == 2 && $entry[1]->module_srl == 100, 'Allow same-module category writes');
	}
	$GLOBALS['query_data']['document.getChildCategoryMinListOrder'] = (object)array('list_order' => 5);
	foreach(array(array(0, 0, 0), array(2, 0, 2), array(0, 5, 2)) as $move)
	{
		$GLOBALS['query_log'] = array();
		Context::$values = $form + array('source_srl' => '1', 'parent_srl' => $move[0], 'target_srl' => $move[1]);
		$controller->procDocumentMoveCategory();
		$entry = array_pop($GLOBALS['query_log']);
		check($entry[0] === 'document.updateCategory' && $entry[1]->module_srl == 100 && $entry[1]->parent_srl == $move[2], 'Allow root, child and sibling moves in the same module');
	}
	unset($GLOBALS['query_data']['document.getChildCategoryMinListOrder']);
	$GLOBALS['models'] = $models;
	$GLOBALS['query_log'] = $log;
	Context::$values = $context;
}
checkRve61();
