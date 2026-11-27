<?php
namespace Opencart\Admin\Controller\Extension\GmmPayments\Payment;
class Cashfree extends \Opencart\System\Engine\Controller {
	private string $code = 'cashfree';

	private function fields(): array {
		return [
			['mode', 'Mode', 'select', [['sandbox', 'Test (sandbox)'], ['production', 'Live']]],
			['app_id', 'App ID (Client ID)', 'text', 'From Cashfree Dashboard > Developers > API keys. Use sandbox keys while testing.'],
			['secret_key', 'Secret key', 'password', '']
		];
	}

	public function index(): void {
		$this->load->language('extension/gmm_payments/payment/cashfree');
		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=payment')];
		$data['breadcrumbs'][] = ['text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/gmm_payments/payment/cashfree', $token)];

		$data['save'] = $this->url->link('extension/gmm_payments/payment/cashfree.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=payment');
		$data['prefix'] = 'payment_cashfree_';

		$title = $this->config->get('payment_cashfree_title');
		$data['title'] = ($title === null) ? 'Pay online (UPI, cards, netbanking)' : $title;
		$data['status'] = (int)$this->config->get('payment_cashfree_status');
		$order_status = $this->config->get('payment_cashfree_order_status_id');
		$data['order_status_id'] = ($order_status === null) ? 2 : (int)$order_status;
		$data['geo_zone_id'] = (int)$this->config->get('payment_cashfree_geo_zone_id');
		$data['sort_order'] = $this->config->get('payment_cashfree_sort_order');

		$data['fields'] = [];
		foreach ($this->fields() as $f) {
			$data['fields'][] = ['key' => $f[0], 'label' => $f[1], 'type' => $f[2], 'help' => is_string($f[3]) ? $f[3] : '', 'options' => is_array($f[3]) ? $f[3] : [], 'value' => (string)$this->config->get('payment_cashfree_' . $f[0])];
		}

		$data['notes'] = [];
		
		$data['notes'][] = 'Live mode needs an https store address. The customer must give a 10 digit mobile number at checkout.';

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('localisation/geo_zone');
		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmm_payments/payment/cashfree', $data));
	}

	public function save(): void {
		$this->load->language('extension/gmm_payments/payment/cashfree');
		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/gmm_payments/payment/cashfree')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if (!$json && !empty($this->request->post['payment_cashfree_status'])) {
			foreach (['app_id', 'secret_key'] as $key) {
				if (trim((string)($this->request->post['payment_cashfree_' . $key] ?? '')) === '') {
					$json['error'][$key] = $this->language->get('error_required');
				}
			}
		}

		if (!$json) {
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('payment_cashfree', $this->request->post);
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
