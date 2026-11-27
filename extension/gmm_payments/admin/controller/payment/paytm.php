<?php
namespace Opencart\Admin\Controller\Extension\GmmPayments\Payment;
class Paytm extends \Opencart\System\Engine\Controller {
	private function fields(): array {
		return [
			['mode', 'Mode', 'select', [['test', 'Test (sandbox)'], ['live', 'Live']]],
			['merchant_id', 'Merchant ID (MID)', 'text', 'From Paytm Business Dashboard > Developer Settings > API keys.'],
			['merchant_key', 'Merchant key', 'password', 'Exactly 16 characters.'],
			['website', 'Website name', 'text', 'Test: WEBSTAGING. Live: DEFAULT, or the name Paytm gave you. Leave empty to use these defaults.']
		];
	}

	public function index(): void {
		$this->load->language('extension/gmm_payments/payment/paytm');
		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=payment')];
		$data['breadcrumbs'][] = ['text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/gmm_payments/payment/paytm', $token)];

		$data['save'] = $this->url->link('extension/gmm_payments/payment/paytm.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=payment');
		$data['prefix'] = 'payment_paytm_';

		$title = $this->config->get('payment_paytm_title');
		$data['title'] = ($title === null) ? 'Pay with Paytm' : $title;
		$data['status'] = (int)$this->config->get('payment_paytm_status');
		$order_status = $this->config->get('payment_paytm_order_status_id');
		$data['order_status_id'] = ($order_status === null) ? 2 : (int)$order_status;
		$data['geo_zone_id'] = (int)$this->config->get('payment_paytm_geo_zone_id');
		$data['sort_order'] = $this->config->get('payment_paytm_sort_order');

		$data['fields'] = [];
		foreach ($this->fields() as $f) {
			$data['fields'][] = ['key' => $f[0], 'label' => $f[1], 'type' => $f[2], 'help' => is_string($f[3]) ? $f[3] : '', 'options' => is_array($f[3]) ? $f[3] : [], 'value' => (string)$this->config->get('payment_paytm_' . $f[0])];
		}

		$data['notes'] = ['Paytm may need your store address whitelisted before live payments work.'];

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('localisation/geo_zone');
		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmm_payments/payment/paytm', $data));
	}

	public function save(): void {
		$this->load->language('extension/gmm_payments/payment/paytm');
		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/gmm_payments/payment/paytm')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if (!$json && !empty($this->request->post['payment_paytm_status'])) {
			foreach (['merchant_id', 'merchant_key'] as $key) {
				if (trim((string)($this->request->post['payment_paytm_' . $key] ?? '')) === '') {
					$json['error'][$key] = $this->language->get('error_required');
				}
			}
		}

		if (!$json) {
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('payment_paytm', $this->request->post);
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
