<?php
// RVE-2026-55: iframe upload responses must not expose physical storage paths.
$iframe_template = file_get_contents(_XE_PATH_ . 'modules/file/tpl/iframe.html');
check(strpos($iframe_template, "get('uploaded_filename')") === false, 'RVE-2026-55 iframe response does not read the physical filename');
check(strpos($iframe_template, 'uploaded_fileinfo.uploaded_filename = uploaded_fileinfo.download_url;') !== false, 'Legacy iframe clients receive the public download URL');

$file_module = file_get_contents(_XE_PATH_ . 'modules/file/file.class.php');
foreach(array('Content-Type "application/octet-stream"', 'Content-Disposition "attachment"', 'X-Content-Type-Options "nosniff"') as $header)
{
	check(strpos($file_module, $header) !== false, 'Upload guard includes ' . $header);
}

class Rve55FileModule extends file
{
	function _getUploadGuardFiles()
	{
		$guards = parent::_getUploadGuardFiles();
		return array(
			$GLOBALS['fixture_dir'] . 'rve-55/binaries.htaccess' => $guards['./files/attach/binaries/.htaccess'],
			$GLOBALS['fixture_dir'] . 'rve-55/images.htaccess' => $guards['./files/attach/images/.htaccess'],
		);
	}
}
$rve55_file_module = new Rve55FileModule();
FileHandler::makeDir($GLOBALS['fixture_dir'] . 'rve-55');
check($rve55_file_module->_writeUploadGuardFiles(), 'Module updater creates both upload guard files');
foreach($rve55_file_module->_getUploadGuardFiles() as $filename => $contents)
{
	check(file_get_contents($filename) === $contents, 'Module updater writes the expected upload guard rules');
}
