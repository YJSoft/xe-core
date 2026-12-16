<?php
require_once _XE_PATH_.'classes/context/Context.class.php';
require_once _XE_PATH_.'classes/xml/XeXmlParser.class.php';
require_once _XE_PATH_.'classes/handler/Handler.class.php';
require_once _XE_PATH_.'classes/file/FileHandler.class.php';
require_once _XE_PATH_.'classes/validator/Validator.class.php';

class ValidatorTest extends \Codeception\TestCase\Test
{
    public function _before()
    {
        global $lang;

        $lang->filter = new stdClass();
        $lang->filter->isnull = 'isnull';
        $lang->filter->outofrange = 'outofrange';
        $lang->filter->equalto = 'equalto';
    }

    public function testRequired()
    {
        $vd = new Validator();
        $vd->addFilter('userid', array('required'=>'true'));

        // given data
        $this->assertFalse( $vd->validate(array('no-userid'=>'hello')) );
        $this->assertTrue( $vd->validate(array('userid'=>'myuserid')) );
        $this->assertFalse( $vd->validate(array('userid'=>'')) );

        // context data
        $this->assertFalse( $vd->validate() );
        Context::set('userid', '', true);
        $this->assertFalse( $vd->validate() );
        Context::set('userid', 'myuserid', true);
        $this->assertTrue( $vd->validate() );
        $vd->removeFilter('userid');
        $this->assertTrue( $vd->validate() );
    }

    public function testDirectRulesPreserveValueTypes()
    {
        $vd = new Validator();
        $this->assertFalse($vd->applyRule('number', array('1', '2')));
        $this->assertTrue($vd->applyRule('number', array('tmp_name' => '/tmp/example', 'name' => '12')));
        $vd->addRule(array('integer_value' => array('type' => 'expr', 'test' => 'is_int($$)')));
        $this->assertTrue($vd->applyRule('integer_value', 12));
        $this->assertFalse($vd->applyRule('integer_value', '12'));
    }

    public function testArrayAndFileFields()
    {
        $vd = new Validator();
        $vd->addFilter('field', array('required' => 'true', 'length' => '3:3'));

        $this->assertTrue($vd->validate(array('field' => array('a', 'bc'))));
        $this->assertTrue($vd->validate(array('field' => array('name' => 'abc', 'tmp_name' => '/tmp/upload'))));
        $this->assertFalse($vd->validate(array('field' => array('name' => '', 'tmp_name' => ''))));
        $uploads = array(array('name' => 'a', 'tmp_name' => '/tmp/one'), array('name' => 'bc', 'tmp_name' => '/tmp/two'));
        $this->assertTrue($vd->validate(array('field' => $uploads)));
        $this->assertFalse($vd->validate(array('field' => new stdClass())));
    }

    public function testNestedFieldAndComparisonTypes()
    {
        $vd = new Validator();
        $vd->addFilter('user[name]', array('required' => 'true'));
        $this->assertTrue($vd->validate(array('user' => array('name' => 'XE'))));
        $this->assertFalse($vd->validate(array('user' => array())));
        $this->assertFalse($vd->validate(array('user' => 'XE')));

        $vd = new Validator();
        $vd->addFilter('confirm', array('equalto' => 'original'));
        $this->assertFalse($vd->validate(array('confirm' => 'XE', 'original' => array('XE'))));
    }

    public function testNamePattern()
    {
        $vd = new Validator();
        $vd->addFilter('^user_', array('length'=>'5:'));

        Context::set('user_123', 'abcd', true);
        Context::set('user_456', '123', true);
        $this->assertFalse( $vd->validate() );

        Context::set('user_123', 'abcdefg', true);
        $this->assertFalse( $vd->validate() );

        Context::set('user_456', '123456', true);
        $this->assertTrue( $vd->validate() );
    }

    public function testEqualTo()
    {
        $vd = new Validator();
        $vd->addFilter('pass1', array('equalto'=>'pass2'));

        Context::set('pass1', 'MyPassword', true);
        $this->assertFalse( $vd->validate() );
        Context::set('pass2', 'WorngPassword', true);
        $this->assertFalse( $vd->validate() );
        Context::set('pass2', 'MyPassword', true);
        $this->assertTrue( $vd->validate() );
    }

    public function testArrayTrim()
    {
        $vd = new Validator();

        $arr = array('red'=>'apple', 'yellow'=>'banana ', 'green'=>' papaya ');
        $this->assertEquals($vd->arrayTrim($arr), array('red'=>'apple', 'yellow'=>'banana', 'green'=>'papaya'));
        $this->assertEquals($vd->arrayTrim(' string '), 'string');
    }

    public function testLength()
    {
        $vd = new Validator();

        $vd->addFilter('field1', array('length'=>'3:'));
        $this->assertFalse( $vd->validate(array('field1'=>'ab')) );
        $this->assertTrue( $vd->validate(array('field1'=>'abc')) );
        $this->assertTrue( $vd->validate(array('field1'=>'abcd')) );
    }

    public function testCustomRule()
    {
        // regex
        $vd = new Validator();
        $customRules['regex_rule']['type'] = 'regex';
        $customRules['regex_rule']['test'] = '/^[a-z]+$/';
        $vd->addRule($customRules);
        $vd->addFilter('regex_field', array('rule' => 'regex_rule'));

        $this->assertTrue($vd->validate(array('regex_field' => 'abc')));
        $this->assertFalse($vd->validate(array('regex_field' => 'ABC')));

        // enum
        $vd = new Validator();
        $customRules['enum_rule']['type'] = 'enum';
        $customRules['enum_rule']['test'] = 'a,b,c';
        $vd->addRule($customRules);
        $vd->addFilter('enum_field', array('rule' => 'enum_rule'));

        $this->assertTrue($vd->validate(array('enum_field' => 'a')));
        $this->assertFalse($vd->validate(array('enum_field' => 'd')));

        // enum with custom delimiter
        $vd = new Validator();
        $customRules['enum_rule2']['type'] = 'enum';
        $customRules['enum_rule2']['test'] = 'a@b@c';
        $customRules['enum_rule2']['delim'] = '@';
        $vd->addRule($customRules);
        $vd->addFilter('enum_field2', array('rule' => 'enum_rule2'));

        $this->assertTrue($vd->validate(array('enum_field2' => 'a')));
        $this->assertFalse($vd->validate(array('enum_field2' => 'd')));

        // expr
        $vd = new Validator();
        $customRules['expr_rule']['type'] = 'expr';
        $customRules['expr_rule']['test'] = '$$ &lt; 10';
        $vd->addRule($customRules);
        $vd->addFilter('expr_field', array('rule' => 'expr_rule'));

        $this->assertTrue($vd->validate(array('expr_field' => '5')));
        $this->assertFalse($vd->validate(array('expr_field' => '15')));
    }

    public function testCustomRuleXml()
    {
        $vd = new Validator(dirname(__FILE__).'/customrule.xml');

        $this->assertTrue($vd->validate(array('regex_field' => 'abc')));
        $this->assertFalse($vd->validate(array('regex_field' => 'ABC')));

        $this->assertTrue($vd->validate(array('enum_field' => 'a')));
        $this->assertFalse($vd->validate(array('enum_field' => 'd')));

        $this->assertTrue($vd->validate(array('enum_field2' => 'a')));
        $this->assertFalse($vd->validate(array('enum_field2' => 'd')));

        $this->assertTrue($vd->validate(array('expr_field' => '5')));
        $this->assertFalse($vd->validate(array('expr_field' => '15')));
    }

    public function testCondition()
    {
        $vd = new Validator();
        $data = array('greeting1'=>'hello');

        // No condition
        $vd->addFilter('greeting1', array('required'=>'true'));
        $this->assertTrue($vd->validate($data));

        // Now greeting2 being mandatory if greeting1 is 'Hello'
        $vd->addFilter('greeting2', array('if'=>array('test'=>'$greeting1 == "Hello"', 'attr'=>'required', 'value'=>'true')));

        // Because greeting1 is 'hello', including lowercase 'h', greeting2 isn't required yet.
        $this->assertTrue($vd->validate($data));

        // Change the value of greeting1. Greeting2 is required now
        $data['greeting1'] = 'Hello';
        $this->assertFalse($vd->validate($data));

        $data['greeting2'] = 'World';
        $this->assertTrue($vd->validate($data));
    }

    public function testConditionXml()
    {

        $vd = new Validator(dirname(__FILE__).'/condition.xml');
        $data = array('greeting1'=>'hello');

        $this->assertTrue($vd->validate($data));

        // Change the value of greeting1. Greeting2 is required now
        $data['greeting1'] = 'Hello';
        $this->assertFalse($vd->validate($data));

        $data['greeting2'] = 'World';
        $this->assertTrue($vd->validate($data));

        // javascript
        $vd->setCacheDir(dirname(__FILE__));
        $js = $vd->getJsPath();
        $this->assertFileEquals($js, dirname(__FILE__).'/condition.en.js');
    }

    /** @after */
    protected function removeRulesetCache()
    {
        // remove cache directory
        $cache_dir = dirname(__FILE__).'/ruleset';
        if(is_dir($cache_dir))
        {
            $files = (array)glob($cache_dir.'/*');
            foreach($files as $file)
            {
                unlink($file);
            }
            rmdir($cache_dir);
        }
    }
}

