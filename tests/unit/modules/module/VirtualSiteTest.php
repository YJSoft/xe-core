<?php
require_once _XE_PATH_ . 'modules/module/VirtualSite.php';

class VirtualSiteTest extends \Codeception\TestCase\Test
{
	public function testDomainNormalizationPreservesInstallationPath()
	{
		$this->assertSame('example.org/Blog', VirtualSite::address('HTTPS://Example.ORG.:443/Blog/', 'domain'));
		$this->assertSame('example.org:8443/blog', VirtualSite::address('https://Example.ORG:8443/blog', 'domain'));
		$this->assertSame('my_cafe', VirtualSite::address('My_Cafe', 'vid'));
	}

	public function testAddressAndSiteNumberMustBeUnambiguous()
	{
		foreach(array('', '//example.org', 'example.org/a/../b', 'test@example.org', 'example.org?q=1', array()) as $input)
			$this->assertFalse(VirtualSite::address($input, 'domain'));
		foreach(array(null, '', false, -1, '01', '1.2', array(0)) as $input)
			$this->assertFalse((bool)VirtualSite::validNumber($input));
		$this->assertTrue((bool)VirtualSite::validNumber('0'));
		$this->assertTrue((bool)VirtualSite::validNumber(12));
	}
}
