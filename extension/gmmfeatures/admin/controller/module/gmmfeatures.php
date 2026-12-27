<?php
namespace Opencart\Admin\Controller\Extension\Gmmfeatures\Module;
/**
 * GMM Features: settings page + install/uninstall
 */
class Gmmfeatures extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->language('extension/gmmfeatures/module/gmmfeatures');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')];
		$data['breadcrumbs'][] = ['text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/gmmfeatures/module/gmmfeatures', $token)];

		$data['save'] = $this->url->link('extension/gmmfeatures/module/gmmfeatures.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$data['module_gmmfeatures_status'] = $this->config->get('module_gmmfeatures_status');
		$data['module_gmmfeatures_whatsapp'] = $this->config->get('module_gmmfeatures_whatsapp');
		$data['module_gmmfeatures_wa_text'] = $this->config->get('module_gmmfeatures_wa_text') ?: 'Hello, I want to know more about your products.';
		$data['module_gmmfeatures_call'] = $this->config->get('module_gmmfeatures_call');
		$data['module_gmmfeatures_enquiry'] = $this->config->get('module_gmmfeatures_enquiry') ?? 1;
		$data['module_gmmfeatures_position'] = $this->config->get('module_gmmfeatures_position') ?: 'right';

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmmfeatures/module/gmmfeatures', $data));
	}

	public function save(): void {
		$this->load->language('extension/gmmfeatures/module/gmmfeatures');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/gmmfeatures/module/gmmfeatures')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_gmmfeatures', $this->request->post);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		if ($this->user->hasPermission('modify', 'extension/module')) {
			$this->load->model('extension/gmmfeatures/setup');
			$this->model_extension_gmmfeatures_setup->install();

			$this->load->model('user/user_group');

			foreach (['content', 'enquiry', 'exporter', 'apps', 'media', 'billing', 'domain'] as $page) {
				$this->model_user_user_group->addPermission($this->user->getGroupId(), 'access', 'extension/gmmfeatures/' . $page);
				$this->model_user_user_group->addPermission($this->user->getGroupId(), 'modify', 'extension/gmmfeatures/' . $page);
			}
		}
	}

	public function uninstall(): void {
		if ($this->user->hasPermission('modify', 'extension/module')) {
			$this->load->model('extension/gmmfeatures/setup');
			$this->model_extension_gmmfeatures_setup->uninstall();
		}
	}
}
