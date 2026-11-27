<?php
namespace Opencart\Admin\Controller\Extension\GmmPageform\Module;
class PageForm extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->language('extension/gmm_pageform/module/page_form');
		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')];
		$data['breadcrumbs'][] = ['text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/gmm_pageform/module/page_form', $token)];

		$data['save'] = $this->url->link('extension/gmm_pageform/module/page_form.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$status = $this->config->get('module_page_form_status');
		$data['status'] = ($status === null) ? 1 : (int)$status;

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmm_pageform/module/page_form', $data));
	}

	public function save(): void {
		$this->load->language('extension/gmm_pageform/module/page_form');
		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/gmm_pageform/module/page_form')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('module_page_form', $this->request->post);
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		if ($this->user->hasPermission('modify', 'extension/module')) {
			$this->load->model('setting/startup');
			$this->model_setting_startup->addStartup([
				'code'        => 'page_form',
				'description' => 'GMM Page Form',
				'action'      => 'admin/extension/gmm_pageform/startup/page_form',
				'status'      => 1,
				'sort_order'  => 5
			]);
		}
	}

	public function uninstall(): void {
		if ($this->user->hasPermission('modify', 'extension/module')) {
			$this->load->model('setting/startup');
			$this->model_setting_startup->deleteStartupByCode('page_form');
		}
	}
}
