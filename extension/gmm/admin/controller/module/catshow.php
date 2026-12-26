<?php
namespace Opencart\Admin\Controller\Extension\Gmm\Module;
class Catshow extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->response->redirect($this->url->link('design/catshow', 'user_token=' . $this->session->data['user_token'], true));
	}
	public function install(): void {
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_catshow', ['module_catshow_status' => 1]);
	}
	public function uninstall(): void {
		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting('module_catshow');
	}
}
