<?php
namespace Opencart\Admin\Controller\Extension\Gmm\Theme;
/**
 * Ecommerce theme: status + "use this theme for the store".
 */
class Ecommerce extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->language('extension/gmm/theme/ecommerce');

		$this->document->setTitle($this->language->get('heading_title'));

		$store_id = (int)($this->request->get['store_id'] ?? 0);
		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=theme')];
		$data['breadcrumbs'][] = ['text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/gmm/theme/ecommerce', $token . '&store_id=' . $store_id)];

		$data['save'] = $this->url->link('extension/gmm/theme/ecommerce.save', $token . '&store_id=' . $store_id);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=theme');

		$this->load->model('setting/setting');

		$setting = $this->model_setting_setting->getSetting('theme_ecommerce', $store_id);

		$data['theme_ecommerce_status'] = $setting['theme_ecommerce_status'] ?? '';

		// Is this theme the one the store uses right now?
		$this->load->model('setting/setting');

		$current = $store_id ? $this->model_setting_setting->getValue('config_theme', $store_id) : $this->config->get('config_theme');

		$data['active'] = ($current == 'ecommerce');
		$data['activate'] = $this->url->link('extension/gmm/theme/ecommerce.activate', $token . '&store_id=' . $store_id);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmm/theme/ecommerce', $data));
	}

	public function save(): void {
		$this->load->language('extension/gmm/theme/ecommerce');

		$json = [];

		$store_id = (int)($this->request->get['store_id'] ?? 0);

		if (!$this->user->hasPermission('modify', 'extension/gmm/theme/ecommerce')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('theme_ecommerce', ['theme_ecommerce_status' => (int)($this->request->post['theme_ecommerce_status'] ?? 0)], $store_id);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Use this theme for the store (store_id in the URL)
	 */
	public function activate(): void {
		$store_id = (int)($this->request->get['store_id'] ?? 0);

		if ($this->user->hasPermission('modify', 'extension/gmm/theme/ecommerce')) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '" . $store_id . "' AND `key` = 'config_theme'");
			$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '" . $store_id . "', `code` = 'config', `key` = 'config_theme', `value` = 'ecommerce', `serialized` = '0'");

			$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '" . $store_id . "' AND `key` = 'theme_ecommerce_status'");
			$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '" . $store_id . "', `code` = 'theme_ecommerce', `key` = 'theme_ecommerce_status', `value` = '1', `serialized` = '0'");
		}

		$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=theme'));
	}

	public function install(): void {
		if ($this->user->hasPermission('modify', 'extension/theme')) {
			$this->load->model('setting/event');

			$events = [
				['gmm_theme_view',   'GMM folder theme templates',  'catalog/view/*/before',               'extension/gmm/event/theme.template'],
				['gmm_theme_assets', 'GMM folder theme stylesheet', 'catalog/controller/common/header/before', 'extension/gmm/event/theme.assets'],
				['gmm_theme_header', 'GMM gold rates ticker',       'catalog/view/common/header/after',     'extension/gmm/event/theme.header'],
				['gmm_theme_list',   'GMM theme list: activate button', 'admin/view/extension/theme/before', 'extension/gmm/event/themelist']
			];

			foreach ($events as $event) {
				if (!$this->model_setting_event->getEventByCode($event[0])) {
					$this->model_setting_event->addEvent([
						'code' => $event[0], 'description' => $event[1], 'trigger' => $event[2],
						'action' => $event[3], 'status' => 1, 'sort_order' => 600
					]);
				}
			}
		}
	}

	public function uninstall(): void {
		// Shared events stay so the other GMM themes keep working.
	}
}
