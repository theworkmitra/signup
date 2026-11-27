<?php
namespace Opencart\Admin\Controller\Extension\GmmPayments\Payment;
class Ccavenue extends \Opencart\System\Engine\Controller {
	private function fields(): array {
		return [
			['mode', 'Mode', 'select', [['test', 'Test (sandbox)'], ['live', 'Live']]],
			['merchant_id', 'Merchant ID', 'text', 'From CCAvenue Dashboard > Settings > API keys.'],
			['access_code', 'Access code', 'text', ''],
			['working_key', 'Working key', 'password', 'Keep this secret. Customers pay on the CCAvenue page and come back to your store.']
		];
	}

	public function index(): void {
		$this->load->language('extension/gmm_payments/payment/ccavenue');
		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=payment')];
		$data['breadcrumbs'][] = ['text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/gmm_payments/payment/ccavenue', $token)];

		$data['save'] = $this->url->link('extension/gmm_payments/payment/ccavenue.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=payment');
		$data['prefix'] = 'payment_ccavenue_';

		$title = $this->config->get('payment_ccavenue_title');
		$data['title'] = ($title === null) ? 'Pay online (UPI, cards, netbanking)' : $title;
		$data['status'] = (int)$this->config->get('payment_ccavenue_status');
		$order_status = $this->config->get('payment_ccavenue_order_status_id');
		$data['order_status_id'] = ($order_status === null) ? 2 : (int)$order_status;
		$data['geo_zone_id'] = (int)$this->config->get('payment_ccavenue_geo_zone_id');
		$data['sort_order'] = $this->config->get('payment_ccavenue_sort_order');

		$data['fields'] = [];
		foreach ($this->fields() as $f) {
			$data['fields'][] = ['key' => $f[0], 'label' => $f[1], 'type' => $f[2], 'help' => is_string($f[3]) ? $f[3] : '', 'options' => is_array($f[3]) ? $f[3] : [], 'value' => (string)$this->config->get('payment_ccavenue_' . $f[0])];
		}

		$data['notes'] = ['Your store address must be added in CCAvenue as an allowed domain. Test mode uses test.ccavenue.com.'];

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('localisation/geo_zone');
		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmm_payments/payment/ccavenue', $data));
	}

	public function save(): void {
		$this->load->language('extension/gmm_payments/payment/ccavenue');
		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/gmm_payments/payment/ccavenue')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if (!$json && !empty($this->request->post['payment_ccavenue_status'])) {
			foreach (['merchant_id', 'access_code', 'working_key'] as $key) {
				if (trim((string)($this->request->post['payment_ccavenue_' . $key] ?? '')) === '') {
					$json['error'][$key] = $this->language->get('error_required');
				}
			}
		}

		if (!$json) {
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('payment_ccavenue', $this->request->post);
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
