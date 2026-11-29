<?php
// Run with php tests/database/virtual_sites.php /path/to/a/disposable/installed/XE.
// Creates and removes uniquely named sites using the normal module lifecycle.
if(PHP_SAPI !== 'cli' || $argc !== 2 || !is_file($argv[1].'/files/config/db.config.php')) exit(2);
chdir($argv[1]);
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME'] = $_SERVER['REQUEST_URI'] = '/index.php';
define('__XE__',true);
require './config/config.inc.php';
Context::getInstance()->init();
require_once _XE_PATH_.'modules/module/VirtualSiteManager.php';

function expectSiteResult($result, $operation)
{
	if(!$result || !$result->toBool()) throw new RuntimeException($operation.' failed');
	return $result;
}

$sites = array();
$prefix = 'vtest'.substr(sha1(uniqid('',true)),0,12);
$error = null;
try
{
	foreach(array('a','b') as $suffix)
	{
		$r = expectSiteResult(VirtualSiteManager::save(null,null,'vid',$prefix.$suffix,'en',null,'Home',false),'create');
		$sites[] = $r->get('site_srl');
	}
	$a = VirtualSiteManager::detail($sites[0]);
	$b = VirtualSiteManager::detail($sites[1]);
	if(!$a || !$b || $a->mid !== 'home' || $b->mid !== 'home' || $a->index_module_srl == $b->index_module_srl)
		throw new RuntimeException('The same MID must resolve independently in each site');
	$controller = getController('module');
	foreach(array($a,$b) as $site)
		expectSiteResult(executeQuery('module.insertModulePartConfig',(object)array('module'=>'vsite_test','module_srl'=>$site->index_module_srl,'config'=>'a:0:{}')),'part config');
	if($controller->updateSite((object)array('site_srl'=>$a->site_srl,'index_module_srl'=>$b->index_module_srl))->toBool())
		throw new RuntimeException('Accepted a home module from a different site');
	expectSiteResult(VirtualSiteManager::save($a->site_srl,$a->revision,'vid',$prefix.'new','ko',$a->index_module_srl,null,false),'rename');
	if(VirtualSite::resolve($a->domain) || VirtualSiteManager::remove($a->site_srl,'ordinary',$a->revision)->toBool())
		throw new RuntimeException('Renamed site kept its previous address or accepted stale confirmation');
	if(VirtualSiteManager::remove(0,'ordinary','')->toBool()) throw new RuntimeException('Deleted the default site');
}
catch(Exception $exception)
{
	$error = $exception;
}
foreach($sites as $id)
{
	$site = VirtualSiteManager::detail($id);
	if($site && strpos($site->domain,$prefix) === 0) expectSiteResult(VirtualSiteManager::remove($id,'ordinary',$site->revision),'cleanup');
}
if($error) throw $error;
foreach(array($a,$b) as $site)
{
	$r = executeQuery('module.getModulePartConfig',(object)array('module'=>'vsite_test','module_srl'=>$site->index_module_srl));
	if(!$r->toBool() || $r->data) throw new RuntimeException('Per-module settings survived site deletion');
}
echo "Virtual site lifecycle passed on PHP ".PHP_VERSION."\n";
