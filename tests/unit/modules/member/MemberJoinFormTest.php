<?php
require_once _XE_PATH_ . 'modules/member/member.class.php';
require_once _XE_PATH_ . 'modules/member/member.model.php';

class MemberJoinFormTest extends \Codeception\TestCase\Test
{
	public function testSignupWithoutAdditionalFields()
	{
		$model = new MemberModelWithoutJoinFields();
		$this->assertSame(array(), $model->getCombineJoinForm(null));
	}
}

class MemberModelWithoutJoinFields extends memberModel
{
	public function __construct()
	{
		// The member module normally reads site settings from the database.
	}

	public function getJoinFormList($filter_response = false)
	{
		return null;
	}
}
