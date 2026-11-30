<?php

namespace Rhymix\Framework;

/** Expose Xnaru member information and the Rhymix template membership checks. */
class TemplateUser
{
	private $member;

	public function __construct($member)
	{
		$this->member = is_object($member) ? $member : (object)array('member_srl' => 0, 'is_admin' => 'N');
	}

	public function __isset($key) { return isset($this->member->{$key}); }
	public function __get($key) { return isset($this->member->{$key}) ? $this->member->{$key} : null; }
	public function isMember() { return !empty($this->member->member_srl); }
	public function isAdmin() { return isset($this->member->is_admin) && $this->member->is_admin === 'Y'; }
	public function getGroups() { return isset($this->member->group_list) ? (array)$this->member->group_list : array(); }
	public function getProfileImage() { return isset($this->member->profile_image->src) ? $this->member->profile_image->src : ''; }
}
