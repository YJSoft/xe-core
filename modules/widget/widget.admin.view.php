<?php
/* Copyright (C) XEHub <https://www.xehub.io> */
/**
 * @class  widgetAdminView
 * @author XEHub (developers@xpressengine.com)
 * @brief admin view class for widget modules
 */
class widgetAdminView extends widget
{
	/**
	 * @brief Initialization
	 */
	function init()
	{
		$this->setTemplatePath($this->module_path.'tpl');
	}

	/**
	 * @brief Showing a list of widgets
	 */
	function dispWidgetAdminDownloadedList()
	{
		// Set widget list
		$oWidgetModel = getModel('widget');
		$widget_list = $oWidgetModel->getDownloadedWidgetList();

		$security = new Security($widget_list);
		$widget_list = $security->encodeHTML('..', '..author..');

		foreach($widget_list as $no => $widget)
		{
			if($widget->widget)
			{
				$widget_list[$no]->description = nl2br(trim((string)$widget->description));
			}
			else
			{
				unset($widget_list[$no]);
			}
		}

		Context::set('widget_list', $widget_list);
		Context::set('tCount', count($widget_list));

		$this->setTemplateFile('downloaded_widget_list');
	}

	function dispWidgetAdminGenerateCode()
	{
		$oView = getView('widget');
		Context::set('in_admin', true);
		$this->setTemplateFile('widget_generate_code');
		return $oView->dispWidgetGenerateCode();
	}

	/**
	 * @brief For information on direct entry widget popup kkuhim
	 */
	function dispWidgetAdminAddContent()
	{
		$module_srl = Context::get('module_srl');
		if(!is_scalar($module_srl) || !preg_match('/^[1-9][0-9]*$/D', (string)$module_srl)) return $this->stop('msg_invalid_request');
		$module_srl = (string)$module_srl;
		$logged_info = Context::get('logged_info');
		if(!$logged_info || !$logged_info->member_srl) return $this->stop('msg_not_permitted');

		$oModuleModel = getModel('module');
		$module_info = $oModuleModel->getModuleInfoByModuleSrl($module_srl, array('module_srl', 'module', 'mid'));
		if($module_info && $module_info->module_srl && $module_info->module === 'page')
		{
			$grant = $oModuleModel->getGrant($module_info, $logged_info);
			if(!$grant->manager) return $this->stop('msg_not_permitted');
		}
		else
		{
			// Faceoff layouts are edited by site administrators, not unrelated module managers.
			$oLayoutModel = getModel('layout');
			$layout_info = $oLayoutModel->getLayout($module_srl);
			if(!$layout_info || $layout_info->type !== 'faceoff' || $logged_info->is_admin !== 'Y') return $this->stop('msg_not_permitted');
		}

		$document_srl = Context::get('document_srl');
		$oDocumentModel = getModel('document');
		$oDocument = $oDocumentModel->getDocument($document_srl);
		if($oDocument->isExists() && ((string)$oDocument->get('module_srl') !== $module_srl || !$oDocument->isGranted())) return $this->stop('msg_not_permitted');
		Context::set('oDocument', $oDocument);
		Context::set('module_info', $module_info);
		// Editors settings of the module by calling getEditor
		$oEditorModel = getModel('editor');
		$editor = $oEditorModel->getModuleEditor('document',$module_srl, $module_srl,'module_srl','content');
		Context::set('editor', $editor);

		$security = new Security();
		$security->encodeHTML('member_config..');

		$this->setLayoutPath('./common/tpl');
		$this->setLayoutFile("default_layout");
		$this->setTemplateFile('add_content_widget');
	}
}
/* End of file widget.admin.view.php */
/* Location: ./modules/widget/widget.admin.view.php */
