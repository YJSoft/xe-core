<?php
require_once dirname(__FILE__) . '/PackageArchive.php';
require_once dirname(__FILE__) . '/PackageRegistry.php';
require_once dirname(__FILE__) . '/PackageStorage.php';

class PackageManager
{
	private $site;
	private $parentDirectory;
	private $store;
	private $storage;
	private $work;
	private $target;
	private $package;
	private $parentId;
	private $children;
	private $excluded;
	public $failedDependency;
	public $installedDependencies = 0;

	public function __construct($site, $id)
	{
		$this->site = $site = realpath($site);
		$this->setPackage($this->catalog(), $id);
		$this->storage = new PackageStorage($site);
		$this->store = $this->storage->directory;
		$this->work = $this->store . DIRECTORY_SEPARATOR . $id;
	}

	protected function catalog($fresh = false)
	{
		return PackageRegistry::catalog($this->site, $fresh);
	}

	protected function download($package, $archive)
	{
		PackageArchive::download($package, $archive);
	}

	private function setPackage($catalog, $id)
	{
		if(!is_string($id) || !isset($catalog[$id])) throw new RuntimeException('msg_invalid_request');
		$this->package = $catalog[$id];
		$path = PackageRegistry::installPath($this->package);
		$this->target = $this->site . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
		$this->parentDirectory = dirname($this->target);
		$this->parentId = null;
		$this->children = array();
		foreach($catalog as $otherId => $other)
		{
			$otherPath = PackageRegistry::installPath($other);
			if(strpos($otherPath, $path . '/') === 0) $this->children[substr($otherPath, strlen($path) + 1)] = $otherId;
			elseif(strpos($path, $otherPath . '/') === 0) $this->parentId = $otherId;
		}
		$this->excluded = array_keys($this->children);
		if($path === 'modules/upgletyle') $this->excluded[] = 'custom_skins';
	}

	private function readRecord($name)
	{
		$path = $this->work . '/' . $name . '.json';
		if(!file_exists($path)) return null;
		$value = json_decode(file_get_contents($path), true);
		if(!is_array($value)) throw new RuntimeException('pkg_storage_record');
		return $value;
	}

	private function saveRecord($name, $value)
	{
		$path = $this->work . '/' . $name . '.json';
		$data = json_encode($value);
		if($data === false || @file_put_contents($path . '.tmp', $data) !== strlen($data) || !@rename($path . '.tmp', $path))
			throw new RuntimeException('pkg_storage_error');
	}

	private function ownedTree($directory, &$inventory, $excluded)
	{
		$inventory = array();
		if(!is_link($directory) && !file_exists($directory)) return null;
		$tree = PackageArchive::fingerprint($directory, $inventory, $excluded);
		if($tree === false || !$excluded) return $tree;
		// Removing a parent can leave just the directories leading to independently owned data.
		$containers = array();
		foreach($excluded as $path)
		{
			while(($path = dirname($path)) !== '.') $containers[$path . '/'] = true;
		}
		foreach($inventory as $name => $digest) if(!isset($containers[$name])) return $tree;
		return null;
	}

	private function installed(&$inventory = null)
	{
		return $this->ownedTree($this->target, $inventory, $this->excluded);
	}

	private function storageIssue()
	{
		$id = $this->package['id'];
		$target = $this->parentDirectory;
		$issue = $this->storage->check($target, $id);
		if($issue && $issue['error'] === 'pkg_storage_target_path' && $this->parentId
			&& !file_exists($this->parentDirectory) && !is_link($this->parentDirectory)
			&& in_array($this->parentId, PackageRegistry::dependencies($this->catalog(), $id), true))
		{
			$parent = new static($this->site, $this->parentId);
			// The prerequisite supplies the skin directory. applyFiles() checks its actual permissions after installation.
			if($parent->installed() === null)
			{
				$target = $parent->parentDirectory;
				$issue = $this->storage->check($target, $id);
			}
		}
		if(!$issue && $this->parentId) $issue = $this->storage->check($target, $this->parentId);
		return $issue;
	}

	private function known($hash, $state)
	{
		$p = $this->package;
		if(isset($state['active']['tree']) && $state['active']['tree'] === $hash) return $state['active'];
		if($hash === $p['tree']) return array('version' => $p['version'], 'tree' => $hash);
		if(is_string($hash) && isset($p['upgrade_from'][$hash])) return array('version' => $p['upgrade_from'][$hash], 'tree' => $hash);
		return null;
	}

	public function inspect()
	{
		$p = $this->package;
		$issue = $this->storageIssue();
		$available = !$issue;
		$state = $available ? $this->readRecord('state') : null;
		$pending = $available && file_exists($this->work . '/transaction.json');
		$inventory = array();
		$current = $this->installed($inventory);
		$known = $this->known($current, $state);
		$active = isset($state['active']) ? $state['active'] : null;
		$changed = $active && $active['tree'] !== $current;
		$differences = array();
		if($changed && isset($state['files']) && is_string($current))
		{
			$differences = array_keys(array_diff_assoc($state['files'], $inventory) + array_diff_assoc($inventory, $state['files']));
			sort($differences, SORT_STRING);
		}
		$status = $current === null ? 'absent' : 'manual';
		if($known) $status = $active ? 'managed' : 'recognized';
		if($changed || ($current !== null && !$known)) $status = 'modified';
		if($pending) $status = 'pending';
		$compatible = version_compare(PHP_VERSION, $p['php'], '>=') && version_compare(__XE_VERSION__, $p['core'], '>=');
		$download = $compatible && $p['online'] && !empty($p['available']) && function_exists('curl_init') && class_exists('ZipArchive');
		$actions = array();
		$removeBlockers = array();
		if($active && $this->children)
		{
			$catalog = $this->catalog();
			foreach($this->children as $path => $child)
			{
				if(is_dir($this->target . '/' . $path) || is_file($this->store . '/' . $child . '/transaction.json'))
					$removeBlockers[$child] = $catalog[$child]['title'];
			}
		}
		if($pending) $actions[] = 'recover';
		elseif($status !== 'modified')
		{
			if($download && $current !== $p['tree'] && (!$known || version_compare($p['version'], $known['version'], '>='))) $actions[] = $current === null ? 'install' : 'update';
			if($available && !$active && $p['online'] && !empty($p['available']) && $current === $p['tree']) $actions[] = 'adopt';
			if($active && $known && !$removeBlockers) $actions[] = 'remove';
			// Only offer explicit restore to the currently approved release.
			if($p['online'] && isset($state['previous']['tree'], $p['approved'][$state['previous']['tree']])
				&& $current !== $state['previous']['tree']) $actions[] = 'restore';
		}
		return array('status' => $status, 'version' => $known ? $known['version'] : '',
			'approved_install' => !$pending && !$changed && $known && isset($p['approved'])
				&& (isset($p['approved'][$current]) || (isset($p['upgrade_from'][$current]) && in_array($p['upgrade_from'][$current], $p['approved'], true))),
			'actions' => $available ? $actions : array(), 'blocked_actions' => array_merge($available ? array() : $actions, $removeBlockers ? array('remove') : array()),
			'remove_blockers' => $removeBlockers,
			'storage' => $available, 'storage_issue' => $issue, 'download' => $download,
			'differences' => $differences, 'history' => isset($state['history']) ? array_reverse($state['history']) : array());
	}

	private function move($from, $to)
	{
		if(file_exists($to) || is_link($to) || !@rename($from, $to)) throw new RuntimeException('pkg_storage_error');
		clearstatcache(true);
	}

	private function discard($path)
	{
		if(is_link($path) || is_file($path))
		{
			if(!unlink($path)) throw new RuntimeException('pkg_storage_error');
		}
		elseif(is_dir($path))
		{
			foreach(new FilesystemIterator($path) as $file) $this->discard($file->getPathname());
			if(!rmdir($path)) throw new RuntimeException('pkg_storage_error');
		}
	}

	private function invalidateFiles($files)
	{
		foreach($files as $relative => $digest)
		{
			if(substr($relative, -5) === '.html' || substr($relative, -10) === '.blade.php')
			{
				$template = PackageRegistry::installPath($this->package) . '/' . $relative;
				\Rhymix\Framework\Template::invalidateFile($this->site, $template);
			}
			if(function_exists('opcache_invalidate') && substr($relative, -4) === '.php')
			{
				@opcache_invalidate($this->target . '/' . $relative, true);
			}
		}
	}

	private function finish($tx)
	{
		$files = array();
		$expected = $tx['state']['active'];
		$excluded = isset($tx['excluded']) ? $tx['excluded'] : $this->excluded;
		if($this->ownedTree($this->target, $files, $excluded) !== ($expected ? $expected['tree'] : null)) throw new RuntimeException('pkg_recovery_error');
		if(isset($tx['preserved']))
		{
			foreach($tx['preserved'] as $path) if(!is_dir($this->target . '/' . $path)) throw new RuntimeException('pkg_recovery_error');
		}
		$tx['state']['files'] = $files;
		$this->invalidateFiles($files);
		$pattern = $this->site . '/files/cache/module_info/' . $this->package['id'] . '.*.php';
		foreach($this->package['type'] === 'module' ? (array)glob($pattern) : array() as $metadata)
		{
			if($metadata && is_file($metadata))
			{
				if(function_exists('opcache_invalidate')) @opcache_invalidate($metadata, true);
				unlink($metadata);
			}
		}
		$this->saveRecord('state', $tx['state']);
		if(!unlink($this->work . '/transaction.json')) throw new RuntimeException('pkg_storage_error');
	}

	private function recover($rollback = false)
	{
		$tx = $this->readRecord('transaction');
		if(!$tx) return;
		if(!isset($tx['backup']) || !is_string($tx['backup']) || !preg_match('/^backup-[0-9a-f.]+$/D', $tx['backup']))
			throw new RuntimeException('pkg_recovery_error');
		if(isset($tx['preserved']))
		{
			$this->recoverReplacement($tx, $rollback);
			return;
		}
		// Journals written before independently installed subdirectories were supported.
		$current = $this->installed();
		$new = $tx['state']['active'];
		$old = $tx['state']['previous'];
		$backup = $this->work . '/' . $tx['backup'];
		if($current === ($new ? $new['tree'] : null) && (!$old || is_dir($backup)))
		{
			$this->finish($tx);
			return;
		}
		if($current === null && $old && $this->ownedTree($backup, $files, $this->excluded) === $old['tree'])
		{
			$this->move($backup, $this->target);
		}
		elseif($current !== ($old ? $old['tree'] : null) || is_dir($backup))
		{
			throw new RuntimeException('pkg_recovery_error');
		}
		if(!unlink($this->work . '/transaction.json')) throw new RuntimeException('pkg_storage_error');
	}

	/** Before publication the backup and the candidate together contain every preserved directory. */
	private function recoverReplacement($tx, $rollback)
	{
		if(!isset($tx['excluded'], $tx['had_target']) || !is_bool($tx['had_target']) || !is_array($tx['excluded']) || !is_array($tx['preserved'])
			|| !array_key_exists('source', $tx) || $tx['source'] === $tx['backup']
			|| ($tx['source'] !== null && $tx['source'] !== 'stage' && (!is_string($tx['source']) || !preg_match('/^backup-[0-9a-f.]+$/D', $tx['source'])))
			|| ($tx['preserved'] && (!$tx['had_target'] || !$tx['source']))) throw new RuntimeException('pkg_recovery_error');
		foreach($tx['excluded'] as $path)
		{
			if(!is_string($path) || !preg_match('~^[a-z0-9_][a-z0-9_.-]*(?:/[a-z0-9_][a-z0-9_.-]*)*$~iD', $path))
				throw new RuntimeException('pkg_recovery_error');
		}
		foreach($tx['preserved'] as $path)
		{
			if(!in_array($path, $tx['excluded'], true)) throw new RuntimeException('pkg_recovery_error');
		}

		$backup = $this->work . '/' . $tx['backup'];
		$source = $tx['source'] === null ? null : $this->work . '/' . $tx['source'];
		if(is_link($backup) || is_link($this->target) || ($source && is_link($source))) throw new RuntimeException('pkg_recovery_error');
		$live = is_dir($this->target);
		$published = $source ? (!is_dir($source) && $live && (!$tx['had_target'] || is_dir($backup))) : (!$live && is_dir($backup));
		if($published)
		{
			$state = $this->readRecord('state');
			if(!$rollback || (isset($state['backup']) && $state['backup'] === $tx['backup']))
			{
				$this->finish($tx);
				return;
			}
			// The state record has not committed. Put the new release back where the swap found it.
			if($source) $this->move($this->target, $source);
		}
		if(is_dir($backup))
		{
			if(file_exists($this->target) || is_link($this->target)) throw new RuntimeException('pkg_recovery_error');
			foreach($tx['preserved'] as $path)
			{
				$original = $backup . '/' . $path;
				$staged = $source . '/' . $path;
				if(is_link($original) || is_link($staged) || is_dir($original) === is_dir($staged))
					throw new RuntimeException('pkg_recovery_error');
				if(is_dir($staged)) $this->move($staged, $original);
			}
			$this->move($backup, $this->target);
		}
		if(is_dir($this->target) !== $tx['had_target']) throw new RuntimeException('pkg_recovery_error');
		if(!unlink($this->work . '/transaction.json')) throw new RuntimeException('pkg_storage_error');
	}

	private function cleanWork()
	{
		$state = $this->readRecord('state');
		foreach(new FilesystemIterator($this->work) as $entry)
		{
			$name = $entry->getFilename();
			if($name === 'stage' || $name === 'download.zip' || (preg_match('/^backup-[0-9a-f.]+$/D', $name)
				&& (!isset($state['backup']) || $name !== $state['backup']))) $this->discard($entry->getPathname());
		}
	}

	public function dependencyPlan()
	{
		$catalog = $this->catalog();
		$plan = array();
		foreach(PackageRegistry::dependencies($catalog, $this->package['id']) as $id)
		{
			$manager = new static($this->site, $id);
			$info = $manager->inspect();
			$step = 'blocked';
			if($info['approved_install']) $step = 'ready';
			elseif(in_array('install', $info['actions'], true)) $step = 'install';
			elseif(in_array('update', $info['actions'], true)) $step = 'update';
			$plan[$id] = array('title' => $catalog[$id]['title'], 'step' => $step,
				'storage_issue' => $step === 'blocked' ? $info['storage_issue'] : null);
		}
		return $plan;
	}

	/** Describe executable actions and the requirements that an administrator must resolve. */
	public function inspectWithDependencies()
	{
		$local = $this->inspect();
		$dependencies = $this->dependencyPlan();
		$issues = array();
		$needed = false;
		foreach($dependencies as $dependency)
		{
			if($dependency['step'] !== 'ready') $needed = true;
			if($dependency['step'] !== 'blocked') continue;
			$issue = $dependency['storage_issue'];
			$reason = $issue ? $issue['error'] : 'pkg_dependency_blocked';
			$path = $issue ? $issue['path'] : '';
			$issues[$reason][$path][] = $dependency['title'];
		}
		if($needed && $local['approved_install'] && $this->package['online']) $local['actions'][] = 'dependencies';
		if($issues)
		{
			$blocked = array_intersect($local['actions'], array('install', 'update', 'restore', 'adopt', 'dependencies'));
			$local['blocked_actions'] = array_merge($local['blocked_actions'], $blocked);
			$local['actions'] = array_values(array_diff($local['actions'], $blocked));
		}
		return array('local' => $local, 'dependencies' => $dependencies, 'dependency_issues' => $issues);
	}

	public function apply($action)
	{
		if(!in_array($action, array('install', 'update', 'restore', 'adopt', 'dependencies'), true)) return $this->applyFiles($action);
		$id = $this->package['id'];
		$catalog = $this->catalog(true);
		if(empty($catalog[$id]['online'])) throw new RuntimeException('pkg_registry_error');
		if($catalog[$id]['revision'] !== $this->package['revision']) throw new RuntimeException('pkg_conflict');
		$this->setPackage($catalog, $id);
		$info = $this->inspect();
		if($action === 'dependencies')
		{
			if(!$info['approved_install'] || empty($this->package['requires'])) throw new RuntimeException('pkg_conflict');
		}
		elseif(!in_array($action, $info['actions'], true))
		{
			if(in_array($action, $info['blocked_actions'], true)) throw new PackageStorageException($info['storage_issue']);
			throw new RuntimeException('pkg_conflict');
		}

		$plan = $this->dependencyPlan();
		foreach($plan as $dep => $item)
		{
			if($item['step'] === 'blocked')
			{
				$this->failedDependency = $dep;
				if($item['storage_issue']) throw new PackageStorageException($item['storage_issue']);
				throw new RuntimeException('pkg_dependency_blocked');
			}
		}
		foreach($plan as $dep => $item)
		{
			if($item['step'] === 'ready') continue;
			$this->failedDependency = $dep;
			$manager = new static($this->site, $dep);
			$manager->applyFiles($item['step']);
			$this->installedDependencies++;
			$this->failedDependency = null;
		}
		if($action !== 'dependencies') $this->applyFiles($action);
	}

	private function applyFiles($action)
	{
		if(!in_array($action, array('install', 'update', 'adopt', 'remove', 'restore', 'recover'), true)) throw new RuntimeException('msg_invalid_request');
		// A skin and its parent must never rename overlapping live directories concurrently.
		$lockId = $this->parentId ? $this->parentId : $this->package['id'];
		$lockWork = $this->store . '/' . $lockId;
		$ids = array_unique(array($lockId, $this->package['id']));
		foreach($ids as $id)
		{
			$issue = $this->storage->check($this->parentDirectory, $id);
			if($issue) throw new PackageStorageException($issue);
		}
		foreach(array_unique(array($this->store, $lockWork, $this->work)) as $dir)
		{
			if(!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir))
				throw new PackageStorageException(array('error' => 'pkg_storage_mkdir', 'path' => $dir));
		}
		foreach($ids as $id)
		{
			$issue = $this->storage->check($this->parentDirectory, $id);
			if($issue) throw new PackageStorageException($issue);
		}
		$lock = @fopen($lockWork . '/lock', 'c');
		if(!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('pkg_busy');
		try
		{
			if($this->parentId && is_file($lockWork . '/transaction.json')) throw new RuntimeException('pkg_related_pending');
			$this->recover();
			$this->cleanWork();
			if($action !== 'recover')
			{
				foreach($this->children as $child)
				{
					if(is_file($this->store . '/' . $child . '/transaction.json')) throw new RuntimeException('pkg_related_pending');
				}
				try { $this->change($action); }
				catch(Exception $error)
				{
					$this->recover(true);
					$this->cleanWork();
					throw $error;
				}
			}
			$this->cleanWork();
		}
		catch(Exception $error)
		{
			fclose($lock);
			throw $error;
		}
		fclose($lock);
	}

	private function change($action)
	{
		$info = $this->inspect();
		if($action === 'remove' && $info['remove_blockers']) throw new RuntimeException('pkg_remove_children');
		if(!in_array($action, $info['actions'], true)) throw new RuntimeException('pkg_conflict');
		$p = $this->package;
		$state = $this->readRecord('state');
		$current = $this->installed();
		$old = $this->known($current, $state);
		$new = array('version' => $p['version'], 'tree' => $p['tree']);
		$history = isset($state['history']) ? $state['history'] : array();
		$history[] = array('time' => gmdate('Y-m-d H:i:s'), 'action' => $action, 'from' => $old ? $old['version'] : '',
			'to' => $action === 'remove' ? '' : $new['version']);
		$backup = 'backup-' . uniqid('', true);
		$next = array('active' => $action === 'remove' ? null : $new, 'previous' => $old, 'backup' => $backup,
			'history' => array_slice($history, -25));
		if($action === 'adopt')
		{
			if($this->installed($files) !== $p['tree']) throw new RuntimeException('pkg_conflict');
			$next['files'] = $files;
			$next['previous'] = $next['backup'] = null;
			$this->saveRecord('state', $next);
			return;
		}

		$source = $this->work . '/stage';
		if($action === 'restore')
		{
			$source = $this->work . '/' . $state['backup'];
			$new = $state['previous'];
			$next['active'] = $new;
			$last = count($next['history']) - 1;
			$next['history'][$last]['to'] = $new['version'];
			if(PackageArchive::fingerprint($source) !== $new['tree']) throw new RuntimeException('pkg_recovery_error');
		}
		elseif($action !== 'remove')
		{
			$free = disk_free_space($this->work);
			if($free !== false && $free < PackageArchive::MAX_BYTES + $p['size']) throw new RuntimeException('pkg_storage_space');
			if(!mkdir($source, 0755)) throw new RuntimeException('pkg_storage_error');
			$archive = $this->work . '/download.zip';
			$this->download($p, $archive);
			PackageArchive::extract($p, $archive, $source);
		}
		// Recheck after the download, immediately before moving the live directory.
		if($this->installed($files) !== $current || ($current !== null && !$old)) throw new RuntimeException('pkg_conflict');
		$kept = array();
		foreach($this->excluded as $path)
		{
			if(file_exists($source . '/' . $path) || is_link($source . '/' . $path)) throw new RuntimeException('pkg_nested_conflict');
			if(!is_dir($this->target . '/' . $path)) continue;
			if($action === 'remove' && isset($this->children[$path])) throw new RuntimeException('pkg_remove_children');
			$kept[] = $path;
		}
		$publish = $action !== 'remove' || $kept;
		if($action === 'remove' && $kept && !mkdir($source, 0755)) throw new RuntimeException('pkg_storage_error');
		foreach($kept as $path)
		{
			if(!is_dir(dirname($source . '/' . $path))) throw new RuntimeException('pkg_nested_conflict');
		}
		$tx = array('backup' => $backup, 'state' => $next, 'had_target' => is_dir($this->target),
			'source' => $publish ? basename($source) : null, 'excluded' => $this->excluded, 'preserved' => $kept);
		$this->saveRecord('transaction', $tx);
		if($tx['had_target'])
		{
			$this->invalidateFiles($files);
			$this->move($this->target, $this->work . '/' . $backup);
			foreach($this->excluded as $path)
			{
				if(is_dir($this->work . '/' . $backup . '/' . $path) !== in_array($path, $kept, true)) throw new RuntimeException('pkg_conflict');
			}
		}
		foreach($kept as $path) $this->move($this->work . '/' . $backup . '/' . $path, $source . '/' . $path);
		if($publish) $this->move($source, $this->target);
		$this->finish($tx);
	}
}
