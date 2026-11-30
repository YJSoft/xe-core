<?php
require_once _XE_PATH_ . 'tests/_support/CompatibilityTestCase.php';
require_once _XE_PATH_ . 'modules/packageinstaller/PackageManager.php';

class PackageInstallerTest extends CompatibilityTestCase
{
	public function testChangingStoragePreservesHistoryAndRejectsAConcurrentInstall()
	{
		$target = dirname($this->fixture('site/modules/index.html', ''));
		$site = dirname($target);
		$_SERVER['DOCUMENT_ROOT'] = $site;
		$this->fixture('site/files/config/index.html', '');
		$newBase = dirname($this->fixture('private/index.html', ''));
		$original = new PackageStorage($site);
		$new = new PackageStorage($site, $newBase);
		$lock = PackageStorage::lock($site, LOCK_SH);
		try
		{
			$new->save($target);
			$this->fail('A write is already using the old location.');
		}
		catch(RuntimeException $e) { $this->assertSame('pkg_storage_busy', $e->getMessage()); }
		fclose($lock);

		mkdir($original->directory, 0700);
		file_put_contents($original->directory . '/history', 'keep');
		try
		{
			$new->save($target);
			$this->fail('Existing records must stay with the installation.');
		}
		catch(RuntimeException $e) { $this->assertSame('pkg_storage_has_records', $e->getMessage()); }
		rename($original->directory, $new->directory);
		$new->save($target);
		$reloaded = new PackageStorage($site);
		$this->assertSame($newBase, $reloaded->base);
		$this->assertSame('keep', file_get_contents($reloaded->directory . '/history'));
	}

	public function testStorageReportsTheDirectoryThatNeedsAttention()
	{
		$target = dirname($this->fixture('site/modules/index.html', ''));
		$site = dirname($target);
		$_SERVER['DOCUMENT_ROOT'] = $site;
		$public = new PackageStorage($site, $site);
		$this->assertSame(array('error' => 'pkg_storage_public', 'path' => $site), $public->check($target));

		$storage = new PackageStorage($site);
		mkdir($storage->directory, 0700);
		$this->assertNull($storage->check($target));
		$work = $storage->directory . '/ncenterlite';
		mkdir($work, 0700);
		chmod($work, 0755);
		$this->assertSame(array('error' => 'pkg_storage_private', 'path' => $work), $storage->check($target, 'ncenterlite'));
	}

	public function testBlockedDependenciesShowTheirSharedPathsUntilWritable()
	{
		if(!function_exists('curl_init') || !class_exists('ZipArchive')) $this->markTestSkipped('Installation requires cURL and ZipArchive.');
		$this->fixture('site/layouts/.keep', '');
		$site = realpath($this->fixtureDir . 'site');
		$_SERVER['DOCUMENT_ROOT'] = $site;
		$widgets = $site . str_replace('/', DIRECTORY_SEPARATOR, '/widgets/content/skins');
		$members = $site . str_replace('/', DIRECTORY_SEPARATOR, '/modules/member/skins');
		$catalog = PackageRegistry::catalog($site);
		$catalog['content_skin_second'] = array_merge($catalog['content_skin_simplestrap_sb'], array(
			'id' => 'content_skin_second', 'title' => 'Second widget skin', 'source_path' => 'widgets/content/skins/second'));
		$catalog['simplestrap']['requires'] = array('content_skin_simplestrap_sb', 'content_skin_second', 'member_skin_simplestrap');
		foreach($catalog as &$row)
		{
			$row['online'] = $row['available'] = true;
			$row['approved'] = array($row['tree'] => $row['version']);
		}
		unset($row);
		$cache = new ReflectionProperty('PackageRegistry', 'catalogs');
		$cache->setAccessible(true);
		$original = $cache->getValue(null);
		$cache->setValue(null, array_merge($original, array($site => $catalog)));
		$manager = new PackageManager($site, 'simplestrap');
		$missing = $manager->inspectWithDependencies();
		mkdir($widgets, 0755, true);
		mkdir($members, 0755, true);
		chmod($widgets, 0555);
		chmod($members, 0555);
		clearstatcache();
		$enforcesPermissions = !is_writable($widgets) && !is_writable($members);
		$readOnly = $manager->inspectWithDependencies();
		chmod($widgets, 0755);
		chmod($members, 0755);
		clearstatcache();
		$writable = $manager->inspectWithDependencies();
		$this->fixture('site/widgets/content/skins/second/local.txt', 'local changes');
		$modified = $manager->inspectWithDependencies();
		$cache->setValue(null, $original);

		$paths = array($widgets => array($catalog['content_skin_simplestrap_sb']['title'], 'Second widget skin'),
			$members => array($catalog['member_skin_simplestrap']['title']));
		$this->assertSame(array('pkg_storage_target_path' => $paths), $missing['dependency_issues']);
		$this->assertSame(array('install'), $missing['local']['blocked_actions']);
		$this->assertSame(array(), $missing['local']['actions']);
		if($enforcesPermissions) $this->assertSame(array('pkg_storage_target_write' => $paths), $readOnly['dependency_issues']);
		$this->assertSame(array(), $writable['dependency_issues']);
		$this->assertSame(array(), $writable['local']['blocked_actions']);
		$this->assertSame(array('install'), $writable['local']['actions']);
		$this->assertSame(array('pkg_dependency_blocked' => array('' => array('Second widget skin'))), $modified['dependency_issues']);

		$package = $catalog['simplestrap'];
		$package['install_path'] = PackageRegistry::installPath($package);
		$package['download_url'] = '';
		Context::set('pkg_token', 'test', false);
		Context::setLang('pkg_install', 'Install files');
		foreach(array($missing, $writable) as $state)
		{
			Context::set('pkg', array_merge($package, $state), false);
			$panel = TemplateHandler::getInstance()->compile('modules/packageinstaller/tpl', '_package_state');
			$dom = new DOMDocument();
			@$dom->loadHTML($panel);
			$xpath = new DOMXPath($dom);
			$blocked = $state === $missing;
			$this->assertSame($blocked ? 1 : 0, $xpath->query('//button[@disabled and contains(., "Install files")]')->length);
			$this->assertSame($blocked ? 0 : 1, $xpath->query('//form[input[@name="pkg_action" and @value="install"]]//button[@type="submit"]')->length);
			$this->assertSame($blocked ? 2 : 0, $xpath->query('//*[@id="pkg-dependency-issues"]//li[code]')->length);
		}
	}

	public function testRecoveryRestoresPreviousDirectoryAfterInterruptedSwap()
	{
		$site = $this->fixtureDir . 'site';
		$_SERVER['DOCUMENT_ROOT'] = $site;
		$base = 'site/modules/ncenterlite/';
		$file = $this->fixture($base . 'conf/info.xml', 'old');
		$live = dirname(dirname($file));
		$old = array('version' => '1.0', 'tree' => PackageArchive::fingerprint($live));
		$mgr = new PackageManager($site, 'ncenterlite');
		$store = $this->fixtureDir . '.xe-packages-' . substr(hash('sha256', realpath($site)), 0, 16) . '/ncenterlite';
		mkdir($store, 0700, true);
		$backup = 'backup-123.45';
		$state = array('active' => array('version' => '2.0', 'tree' => str_repeat('a', 64)), 'previous' => $old, 'backup' => $backup, 'history' => array());
		file_put_contents($store . '/transaction.json', json_encode(array('backup' => $backup, 'state' => $state)));
		rename($live, $store . '/' . $backup);
		$mgr->apply('recover');
		$this->assertSame('old', file_get_contents($file));
		$this->assertFalse(file_exists($store . '/transaction.json'));
		$mgr->apply('recover');
		$this->assertSame($old['tree'], PackageArchive::fingerprint($live));
	}

	public function testRecoveryFinishesPublicationAndRetainsBackup()
	{
		$site = $this->fixtureDir . 'site';
		$_SERVER['DOCUMENT_ROOT'] = $site;
		$live = dirname($this->fixture('site/modules/ncenterlite/release', 'new'));
		$this->fixture('site/modules/ncenterlite/settings.blade.php', 'settings');
		$cache = $this->fixture('site/files/cache/template/modules/ncenterlite/settings.blade.php.compiled.php', 'cached');
		$store = $this->fixtureDir . '.xe-packages-' . substr(hash('sha256', realpath($site)), 0, 16) . '/ncenterlite';
		mkdir($store, 0700, true);
		mkdir($store . '/backup-123.45');
		file_put_contents($store . '/backup-123.45/release', 'old');
		$state = array('active' => array('version' => '2.0', 'tree' => PackageArchive::fingerprint($live)),
			'previous' => array('version' => '1.0', 'tree' => PackageArchive::fingerprint($store . '/backup-123.45')),
			'backup' => 'backup-123.45', 'history' => array());
		file_put_contents($store . '/transaction.json', json_encode(array('backup' => $state['backup'], 'state' => $state)));
		$mgr = new PackageManager($site, 'ncenterlite');
		$mgr->apply('recover');
		$state['files'] = array('release' => hash('sha256', 'new'), 'settings.blade.php' => hash('sha256', 'settings'));
		$this->assertFalse(file_exists($cache));
		$this->assertSame($state, json_decode(file_get_contents($store . '/state.json'), true));
		$this->assertSame('new', file_get_contents($live . '/release'));
		$this->assertSame('old', file_get_contents($store . '/backup-123.45/release'));
		$this->assertFalse(file_exists($store . '/transaction.json'));
	}

	public function testCatalogSelectsCompatibleReleaseAndExcludesWithdrawnVersionFromRestore()
	{
		$rows = json_decode(file_get_contents(_XE_PATH_ . 'modules/packageinstaller/conf/catalog.json'), true);
		$p = $rows[0];
		$release = $p;
		$release['notes'] = '';
		$release['withdrawn'] = false;
		$newer = $release;
		$newer['version'] = '4.0.0';
		$newer['php'] = '99.0';
		$newer['tree'] = str_repeat('b', 64);
		$withdrawn = $release;
		$withdrawn['version'] = '5.0.0';
		$withdrawn['withdrawn'] = true;
		$withdrawn['tree'] = str_repeat('c', 64);
		$p['releases'] = array($withdrawn, $release, $newer);
		$detail = json_encode($p);
		$digest = hash('sha256', $detail);
		$details = array($digest => $detail);
		$index = array('packages' => array($p['id'] => $digest));
		$reader = new ReflectionMethod('PackageRegistry', 'loadRows');
		$reader->setAccessible(true);
		$catalog = $reader->invokeArgs(null, array($index, &$details, false));
		$selected = $catalog[$p['id']];
		$this->assertSame($release['version'], $selected['version']);
		$this->assertSame('5.0.0', $selected['latest']);
		$this->assertSame(array($release['tree'] => $release['version']), $selected['approved']);
		$this->assertSame('5.0.0', $selected['upgrade_from'][$withdrawn['tree']]);
	}

	public function testSharedDependenciesAreOrderedOnceAndInvalidGraphsAreRejected()
	{
		$catalog = array('layout' => array('requires' => array('a', 'b')), 'a' => array('requires' => array('shared')),
			'b' => array('requires' => array('shared')), 'shared' => array());
		$this->assertSame(array('shared', 'a', 'b'), PackageRegistry::dependencies($catalog, 'layout'));
		foreach(array('layout', 'missing') as $bad)
		{
			$catalog['shared']['requires'] = array($bad);
			try
			{
				PackageRegistry::dependencies($catalog, 'layout');
				$this->fail('An invalid dependency graph must stop installation.');
			}
			catch(RuntimeException $e) { $this->assertSame('pkg_dependency_invalid', $e->getMessage()); }
		}
	}

	public function testComponentIdsCannotSelectAnotherSkinOrCoreDirectory()
	{
		$skin = array('id' => 'member_skin_simplestrap', 'type' => 'module_skin', 'source_path' => 'modules/member/skins/simplestrap');
		$this->assertSame($skin['source_path'], PackageRegistry::installPath($skin));
		foreach(array('modules/member/skins/default', 'modules/communication/skins/simplestrap', 'modules/member/skins/../conf') as $other)
		{
			$skin['source_path'] = $other;
			try
			{
				PackageRegistry::installPath($skin);
				$this->fail('Accepted a destination outside the assigned skin.');
			}
			catch(RuntimeException $e) { $this->assertSame('pkg_registry_error', $e->getMessage()); }
		}
	}

	public function testMobilePackagesAreBoundToTheirOwnDestinations()
	{
		$mobile = array('type' => 'mobile_module_skin', 'id' => 'board_mskin_example', 'source_path' => 'modules/board/m.skins/example');
		$layout = array('type' => 'mobile_layout', 'id' => 'mobile_layout_example', 'source_path' => 'm.layouts/example');
		$this->assertSame($mobile['source_path'], PackageRegistry::installPath($mobile));
		$this->assertSame($layout['source_path'], PackageRegistry::installPath($layout));
		foreach(array(array_merge($mobile, array('source_path' => 'modules/board/skins/example')),
			array_merge($layout, array('source_path' => 'layouts/example')),
			array('type' => 'mobile_layout', 'id' => 'mobile_layout_default', 'source_path' => 'm.layouts/default')) as $invalid)
		{
			try
			{
				PackageRegistry::installPath($invalid);
				$this->fail('Accepted an unrelated or built-in mobile destination.');
			}
			catch(RuntimeException $e) { $this->assertSame('pkg_registry_error', $e->getMessage()); }
		}
	}

	public function testCafeComponentsKeepTheirOriginalInstallationPaths()
	{
		$layout = array('type' => 'layout', 'id' => 'cafexe', 'source_path' => 'layouts/cafeXE');
		$login = array('type' => 'widget_skin', 'id' => 'login_info_skin_cafe_site', 'source_path' => 'widgets/login_info/skins/cafe_site');
		$language = array('type' => 'widget_skin', 'id' => 'language_select_skin_cafe_site', 'source_path' => 'widgets/language_select/skins/cafe_site');
		foreach(array($layout, $login, $language) as $package)
		{
			$this->assertSame($package['source_path'], PackageRegistry::installPath($package));
		}
		foreach(array(array_merge($layout, array('source_path' => 'layouts/cafexe')),
			array_merge($login, array('source_path' => $language['source_path'])),
			array('type' => 'widget_skin', 'id' => 'login_info_skin_default', 'source_path' => 'widgets/login_info/skins/default'),
			array('type' => 'widget_skin', 'id' => 'language_select_skin_default', 'source_path' => 'widgets/language_select/skins/default')) as $invalid)
		{
			try
			{
				PackageRegistry::installPath($invalid);
				$this->fail('Accepted an incorrect CafeXE component destination.');
			}
			catch(RuntimeException $e) { $this->assertSame('pkg_registry_error', $e->getMessage()); }
		}
	}

	public function testEditorSkinDestinations()
	{
		$skin = array('type' => 'editor_skin', 'id' => 'editor_skin_ckeditor5');
		$this->assertSame('modules/editor/skins/ckeditor5', PackageRegistry::installPath($skin));
		foreach(array('editor_skin_ckeditor', 'editor_skin_xpresseditor', 'member_skin_example') as $id)
		{
			try
			{
				PackageRegistry::installPath(array('type' => 'editor_skin', 'id' => $id));
				$this->fail('Expected an invalid editor skin destination to be rejected');
			}
			catch(RuntimeException $e) { $this->assertSame('pkg_registry_error', $e->getMessage()); }
		}
	}

	public function testSplitArchiveExtractsOnlyTheSelectedSkin()
	{
		if(!class_exists('ZipArchive')) $this->markTestSkipped('Requires ZipArchive.');
		$skin = array('id' => 'content_skin_example', 'type' => 'widget_skin', 'source_path' => 'widgets/content/skins/example');
		$this->fixture('original/skin.xml', '<skin/>');
		$skin['tree'] = PackageArchive::fingerprint($this->fixtureDir . 'original');
		$archive = $this->fixtureDir . 'skin.zip';
		$zip = new ZipArchive();
		$this->assertTrue($zip->open($archive, ZipArchive::CREATE));
		$zip->addFromString($skin['source_path'] . '/skin.xml', '<skin/>');
		$zip->close();

		$target = $this->fixtureDir . 'extracted';
		mkdir($target);
		$skin['sha256'] = hash_file('sha256', $archive);
		$skin['size'] = filesize($archive);
		PackageArchive::extract($skin, $archive, $target);
		$this->assertSame('<skin/>', file_get_contents($target . '/skin.xml'));

		$zip->open($archive);
		$zip->addFromString('widgets/content/content.class.php', 'sibling');
		$zip->close();
		clearstatcache();
		$skin['sha256'] = hash_file('sha256', $archive);
		$skin['size'] = filesize($archive);
		try
		{
			PackageArchive::extract($skin, $archive, $target);
			$this->fail('Accepted a file outside the selected component.');
		}
		catch(RuntimeException $e) { $this->assertSame('pkg_archive_error', $e->getMessage()); }
	}

	public function testVerifiedArchiveInstallsOnlyInsideEachDeclaredPackageDirectory()
	{
		if(!class_exists('ZipArchive')) $this->markTestSkipped('Requires ZipArchive.');
		foreach(array('module' => 'sample.class.php', 'widget' => 'sample.class.php', 'layout' => 'layout.html', 'addon' => 'sample.addon.php') as $type => $entry)
		{
			$revision = str_repeat('a', 40);
			$prefix = 'example-' . $revision . '/';
			$archive = $this->fixtureDir . $type . '.zip';
			$zip = new ZipArchive();
			$this->assertTrue($zip->open($archive, ZipArchive::CREATE));
			$files = array($entry => 'sample', 'conf/info.xml' => '<' . $type . '/>');
			foreach($files as $name => $data)
			{
				$zip->addFromString($prefix . $name, $data);
				$this->fixture('expected-' . $type . '/' . $name, $data);
			}
			$zip->close();
			$package = array('type' => $type, 'id' => 'sample', 'repo' => 'owner/example', 'revision' => $revision,
				'size' => filesize($archive), 'sha256' => hash_file('sha256', $archive),
				'tree' => PackageArchive::fingerprint($this->fixtureDir . 'expected-' . $type));
			$target = $this->fixtureDir . 'stage-' . $type;
			mkdir($target);
			PackageArchive::extract($package, $archive, $target);
			$this->assertSame('sample', file_get_contents($target . '/' . $entry));
			$this->assertSame($package['tree'], PackageArchive::fingerprint($target));
		}
	}

	public function testLocalAdditionsAndEmptyDirectoriesChangeFingerprint()
	{
		$path = dirname($this->fixture('module/app.php', 'original'));
		$baseline = PackageArchive::fingerprint($path);
		mkdir($path . '/custom');
		$this->assertNotSame($baseline, PackageArchive::fingerprint($path));
		rmdir($path . '/custom');
		file_put_contents($path . '/.local', 'keep');
		$this->assertNotSame($baseline, PackageArchive::fingerprint($path));
		unlink($path . '/.local');
		$this->assertSame($baseline, PackageArchive::fingerprint($path));
	}
}
