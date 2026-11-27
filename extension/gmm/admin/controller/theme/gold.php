<?php
namespace Opencart\Admin\Controller\Extension\Gmm\Theme;
/**
 * Gold Jewellery theme settings: status + today's rates (per gram).
 * Up/down arrows are worked out from the previous saved rate.
 */
class Gold extends \Opencart\System\Engine\Controller {
	private array $rates = ['gold24', 'gold22', 'gold18', 'silver'];

	public function index(): void {
		$this->load->language('extension/gmm/theme/gold');

		$this->document->setTitle($this->language->get('heading_title'));

		$store_id = (int)($this->request->get['store_id'] ?? 0);
		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=theme')];
		$data['breadcrumbs'][] = ['text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/gmm/theme/gold', $token . '&store_id=' . $store_id)];

		$data['save'] = $this->url->link('extension/gmm/theme/gold.save', $token . '&store_id=' . $store_id);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=theme');

		$this->load->model('setting/setting');

		$setting = $this->model_setting_setting->getSetting('theme_gold', $store_id);

		$data['theme_gold_status'] = $setting['theme_gold_status'] ?? '';

		// Is this theme the one the store uses right now?
		$this->load->model('setting/setting');

		$current = $store_id ? $this->model_setting_setting->getValue('config_theme', $store_id) : $this->config->get('config_theme');

		$data['active'] = ($current == 'gold');
		$data['activate'] = $this->url->link('extension/gmm/theme/gold.activate', $token . '&store_id=' . $store_id);

		$data['theme_gold_updated'] = $setting['theme_gold_updated'] ?? '';

		foreach ($this->rates as $rate) {
			$data['theme_gold_' . $rate] = $setting['theme_gold_' . $rate] ?? '';
			$data['theme_gold_' . $rate . '_diff'] = $setting['theme_gold_' . $rate . '_diff'] ?? 0;
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmm/theme/gold', $data));
	}

	public function save(): void {
		$this->load->language('extension/gmm/theme/gold');

		$json = [];
		$store_id = (int)($this->request->get['store_id'] ?? 0);

		if (!$this->user->hasPermission('modify', 'extension/gmm/theme/gold')) {
			$json['error'] = $this->language->get('error_permission');
		}

		foreach ($this->rates as $rate) {
			$value = trim((string)($this->request->post['theme_gold_' . $rate] ?? ''));

			if ($value !== '' && (!is_numeric($value) || (float)$value < 0)) {
				$json['error'] = $this->language->get('error_rate');
			}
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$old = $this->model_setting_setting->getSetting('theme_gold', $store_id);
			$new = ['theme_gold_status' => (int)($this->request->post['theme_gold_status'] ?? 0)];

			foreach ($this->rates as $rate) {
				$key = 'theme_gold_' . $rate;
				$value = (float)($this->request->post[$key] ?? 0);
				$previous = (float)($old[$key] ?? 0);

				$new[$key] = $value;

				if ($previous > 0 && $value != $previous) {
					$new[$key . '_diff'] = round($value - $previous, 2);
				} else {
					$new[$key . '_diff'] = (float)($old[$key . '_diff'] ?? 0);
				}
			}

			$new['theme_gold_updated'] = date('d M Y, h:i A');

			$this->model_setting_setting->editSetting('theme_gold', $new, $store_id);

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

		if ($this->user->hasPermission('modify', 'extension/gmm/theme/gold')) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '" . $store_id . "' AND `key` = 'config_theme'");
			$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '" . $store_id . "', `code` = 'config', `key` = 'config_theme', `value` = 'gold', `serialized` = '0'");

			$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '" . $store_id . "' AND `key` = 'theme_gold_status'");
			$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '" . $store_id . "', `code` = 'theme_gold', `key` = 'theme_gold_status', `value` = '1', `serialized` = '0'");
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
