<?php
/* Copyright (C) XEHub <https://www.xehub.io> */

/**
 * @class  boardAdminController
 * @author XEHub (developers@xpressengine.com)
 * @brief  board module admin controller class
 **/

class boardAdminController extends board {

	/**
	 * @brief initialization
	 **/
	function init() {
	}

	/** Resolve a board and its grant from the requested target, not the routed mid. */
	private function getEditableBoard($module_srl)
	{
		if(!is_scalar($module_srl) || !preg_match('/^[1-9][0-9]*$/D', (string)$module_srl))
		{
			return new BaseObject(-1, 'msg_invalid_request');
		}
		$oModuleModel = getModel('module');
		$module_info = $oModuleModel->getModuleInfoByModuleSrl($module_srl);
		if(!$module_info || $module_info->module !== 'board' || (string)$module_info->module_srl !== (string)$module_srl)
		{
			return new BaseObject(-1, 'msg_invalid_request');
		}
		$logged_info = Context::get('logged_info');
		if(!Context::get('is_logged') || empty($logged_info->member_srl))
		{
			return new BaseObject(-1, 'msg_not_permitted');
		}
		$grant = $oModuleModel->getGrant($module_info, $logged_info);
		if(empty($grant->access) || empty($grant->manager))
		{
			return new BaseObject(-1, 'msg_not_permitted');
		}
		return $module_info;
	}

	/**
	 * @brief insert borad module
	 **/
	function procBoardAdminInsertBoard($args = null) {
		// generate module model/controller object
		$oModuleController = getController('module');
		$oModuleModel = getModel('module');

		// Set up the board module information
		$args = Context::getRequestVars();
		$logged_info = Context::get('logged_info');
		if(!Context::get('is_logged') || empty($logged_info->member_srl))
		{
			return new BaseObject(-1, 'msg_not_permitted');
		}
		$requested_srl = isset($args->module_srl) ? $args->module_srl : null;
		if($requested_srl !== null && $requested_srl !== '' && $requested_srl !== 0 && $requested_srl !== '0')
		{
			if(!is_scalar($requested_srl) || !preg_match('/^[1-9][0-9]*$/D', (string)$requested_srl))
			{
				return new BaseObject(-1, 'msg_invalid_request');
			}
			$module_info = $oModuleModel->getModuleInfoByModuleSrl($requested_srl);
			if(!$module_info || $module_info->module !== 'board' || (string)$module_info->module_srl !== (string)$requested_srl)
			{
				return new BaseObject(-1, 'msg_invalid_request');
			}
			$grant = $oModuleModel->getGrant($module_info, $logged_info);
			if(empty($grant->access) || empty($grant->manager))
			{
				return new BaseObject(-1, 'msg_not_permitted');
			}
			$args->module_srl = $module_info->module_srl;
			$args->site_srl = $module_info->site_srl;
			if($logged_info->is_admin !== 'Y')
			{
				$args->board_name = $module_info->mid;
				$args->header_text = $module_info->header_text;
				$args->footer_text = $module_info->footer_text;
			}
		}
		else
		{
			if($requested_srl !== null && !is_scalar($requested_srl))
			{
				return new BaseObject(-1, 'msg_invalid_request');
			}
			$site_info = Context::get('site_module_info');
			$site_srl = isset($site_info->site_srl) ? $site_info->site_srl : 0;
			if($logged_info->is_admin !== 'Y' && !$oModuleModel->isSiteAdmin($logged_info, $site_srl))
			{
				return new BaseObject(-1, 'msg_not_permitted');
			}
			unset($args->module_srl);
			$args->site_srl = $site_srl;
		}
		$allowed = array('board_name', 'module_srl', 'module_category_srl', 'site_srl',
			'browser_title', 'description', 'layout_srl', 'mlayout_srl', 'skin', 'mskin',
			'use_mobile', 'list_count', 'search_list_count', 'page_count',
			'mobile_list_count', 'mobile_search_list_count', 'mobile_page_count',
			'except_notice', 'use_anonymous', 'consultation', 'protect_content',
			'order_target', 'order_type', 'use_status', 'mobile_use_editor',
			'header_text', 'footer_text', 'admin_mail');
		foreach($args as $key => $value)
		{
			if(!in_array($key, $allowed, true)) unset($args->{$key});
		}
		if(!isset($args->board_name) || !is_scalar($args->board_name))
		{
			return new BaseObject(-1, 'msg_invalid_request');
		}
		foreach(array('browser_title', 'description', 'admin_mail') as $field)
		{
			if(isset($args->{$field}))
			{
				if(!is_scalar($args->{$field})) return new BaseObject(-1, 'msg_invalid_request');
				$args->{$field} = htmlspecialchars((string)$args->{$field}, ENT_QUOTES, 'UTF-8', false);
			}
		}
		$args->module = 'board';
		$args->mid = $args->board_name;
		if(isset($args->use_status) && is_array($args->use_status))
		{
			foreach($args->use_status as $status)
			{
				if(!is_scalar($status)) return new BaseObject(-1, 'msg_invalid_request');
			}
			$args->use_status = implode('|@|', $args->use_status);
		}
		unset($args->board_name);

		// setup extra_order_target
		$extra_order_target = array();
		if($args->module_srl)
		{
			$oDocumentModel = getModel('document');
			$module_extra_vars = $oDocumentModel->getExtraKeys($args->module_srl);
			foreach($module_extra_vars as $oExtraItem)
			{
				$extra_order_target[$oExtraItem->eid] = $oExtraItem->name;
			}
		}

		// setup other variables
		if($args->except_notice != 'Y') $args->except_notice = 'N';
		if($args->use_anonymous != 'Y') $args->use_anonymous = 'N';
		if($args->consultation != 'Y') $args->consultation = 'N';
		if($args->protect_content!= 'Y') $args->protect_content = 'N';
		if(!in_array($args->order_target,$this->order_target) && !array_key_exists($args->order_target, $extra_order_target)) $args->order_target = 'list_order';
		if(!in_array($args->order_type, array('asc', 'desc'))) $args->order_type = 'asc';

		// insert/update the board module based on module_srl
		if(!$args->module_srl) {
			$args->hide_category = 'N';
			$output = $oModuleController->insertModule($args);
			$msg_code = 'success_registed';
		} else {
			$args->hide_category = $module_info->hide_category;
			$output = $oModuleController->updateModule($args);
			$msg_code = 'success_updated';
		}

		if(!$output->toBool()) return $output;

		// setup list config
		$list = explode(',', (string)Context::get('list'));
		if(count($list))
		{
			$list_arr = array();
			foreach($list as $val)
			{
				$val = trim($val);
				if(!$val) continue;
				if(substr($val,0,10)=='extra_vars') $val = substr($val,10);
				$list_arr[] = $val;
			}
			$oModuleController = getController('module');
			$oModuleController->insertModulePartConfig('board', $output->get('module_srl'), $list_arr);
		}

		$this->setMessage($msg_code);
		if (Context::get('success_return_url')){
			changeValueInUrl('mid', $args->mid, $module_info->mid);
			$this->setRedirectUrl(Context::get('success_return_url'));
		}else{
			$this->setRedirectUrl(getNotEncodedUrl('', 'module', 'admin', 'act', 'dispBoardAdminBoardInfo', 'module_srl', $output->get('module_srl')));
		}
	}

	/**
	 * Board info update in basic setup page
	 * @return void
	 */
	public function procBoardAdminUpdateBoardFroBasic()
	{
		$request = Context::getRequestVars();
		$module_info = $this->getEditableBoard(isset($request->module_srl) ? $request->module_srl : null);
		if($module_info instanceof BaseObject) return $module_info;
		if(isset($request->admin_member) && !is_scalar($request->admin_member))
		{
			return new BaseObject(-1, 'msg_invalid_request');
		}
		$args = clone $module_info;
		foreach(array('browser_title', 'description', 'list_count', 'search_list_count',
			'page_count', 'mobile_list_count', 'mobile_search_list_count', 'mobile_page_count',
			'order_target', 'order_type', 'use_status', 'use_mobile') as $field)
		{
			if(isset($request->{$field}))
			{
				if(!is_scalar($request->{$field}) && !($field === 'use_status' && is_array($request->{$field})))
				{
					return new BaseObject(-1, 'msg_invalid_request');
				}
				$args->{$field} = $request->{$field};
			}
		}
		$logged_info = Context::get('logged_info');
		if($logged_info->is_admin === 'Y' && isset($request->board_name))
		{
			if(!is_scalar($request->board_name)) return new BaseObject(-1, 'msg_invalid_request');
			$args->mid = $request->board_name;
		}
		if(is_array($args->use_status))
		{
			foreach($args->use_status as $status)
			{
				if(!is_scalar($status)) return new BaseObject(-1, 'msg_invalid_request');
			}
			$args->use_status = implode('|@|', $args->use_status);
		}
		foreach(array('browser_title', 'description') as $field)
		{
			$args->{$field} = htmlspecialchars((string)$args->{$field}, ENT_QUOTES, 'UTF-8', false);
		}
		if(!in_array($args->order_target, $this->order_target)) $args->order_target = 'list_order';
		if(!in_array($args->order_type, array('asc', 'desc'))) $args->order_type = 'asc';
		$args->module = 'board';
		$args->module_srl = $module_info->module_srl;
		$args->site_srl = $module_info->site_srl;
		$oModuleController = getController('module');
		$output = $oModuleController->updateModule($args);
		if(!$output->toBool()) return $output;

		// for grant info, Register Admin ID
		if(isset($request->admin_member))
		{
			$oModuleController->deleteAdminId($args->module_srl);
			$admin_members = explode(',', $request->admin_member);
			for($i=0;$i<count($admin_members);$i++)
			{
				$admin_id = trim($admin_members[$i]);
				if(!$admin_id) continue;
				$oModuleController->insertAdminId($args->module_srl, $admin_id);
			}
		}
	}

	/**
	 * @brief delete the board module
	 **/
	function procBoardAdminDeleteBoard() {
		$module_srl = Context::get('module_srl');
		$module_info = $this->getEditableBoard($module_srl);
		if($module_info instanceof BaseObject) return $module_info;

		// get the current module
		$oModuleController = getController('module');
		$output = $oModuleController->deleteModule($module_srl);
		if(!$output->toBool()) return $output;

		$this->add('module','board');
		$this->add('page',Context::get('page'));
		$this->setMessage('success_deleted');
	}

	function procBoardAdminSaveCategorySettings()
	{
		$module_srl = Context::get('module_srl');
		$mid = Context::get('mid');

		$module_info = $this->getEditableBoard($module_srl);
		if($module_info instanceof BaseObject) return $module_info;
		if($module_info->mid != $mid)
		{
			return new BaseObject(-1, 'msg_invalid_request');
		}

		$module_info->hide_category = Context::get('hide_category') == 'Y' ? 'Y' : 'N';
		$oModuleController = getController('module'); /* @var $oModuleController moduleController */
		$output = $oModuleController->updateModule($module_info);
		if(!$output->toBool())
		{
			return $output;
		}

		$this->setMessage('success_updated');
		if (Context::get('success_return_url'))
		{
			$this->setRedirectUrl(Context::get('success_return_url'));
		}
		else
		{
			$this->setRedirectUrl(getNotEncodedUrl('', 'module', 'admin', 'act', 'dispBoardAdminCategoryInfo', 'module_srl', $output->get('module_srl')));
		}
	}
}
