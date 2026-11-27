<?php
namespace Opencart\Admin\Controller\Extension\GmmPayments\Payment;
class Upi extends \Opencart\System\Engine\Controller {
	private string $code = 'upi';

	private function fields(): array {
		return [
			['upi_id', 'UPI ID', 'text', 'For example shopname@okbank.'],
			['payee_name', 'Payee name', 'text', 'Shown in the UPI app. Leave empty to use the store name.'],
			['qr_image', 'QR image path', 'text', 'Optional. Path inside the image folder, for example catalog/upi-qr.png.'],
			['instructions', 'Instructions for customer', 'textarea', '']
		];
	}

	public function index(): void {
		$this->load->language('extension/gmm_payments/payment/upi');
		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=payment')];
		$data['breadcrumbs'][] = ['text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/gmm_payments/payment/upi', $token)];

		$data['save'] = $this->url->link('extension/gmm_payments/payment/upi.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=payment');
		$data['prefix'] = 'payment_upi_';

		$title = $this->config->get('payment_upi_title');
		$data['title'] = ($title === null) ? 'Pay by UPI' : $title;
		$data['status'] = (int)$this->config->get('payment_upi_status');
		$order_status = $this->config->get('payment_upi_order_status_id');
		$data['order_status_id'] = ($order_status === null) ? 1 : (int)$order_status;
		$data['geo_zone_id'] = (int)$this->config->get('payment_upi_geo_zone_id');
		$data['sort_order'] = $this->config->get('payment_upi_sort_order');

		$data['fields'] = [];
		foreach ($this->fields() as $f) {
			$data['fields'][] = ['key' => $f[0], 'label' => $f[1], 'type' => $f[2], 'help' => is_string($f[3]) ? $f[3] : '', 'options' => is_array($f[3]) ? $f[3] : [], 'value' => (string)$this->config->get('payment_upi_' . $f[0])];
		}

		$data['notes'] = [];
		
		$data['notes'][] = 'No gateway fee. The order stays in the chosen status until you check your bank app and change it yourself.';

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('localisation/geo_zone');
		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmm_payments/payment/upi', $data));
	}

	public function save(): void {
		$this->load->language('extension/gmm_payments/payment/upi');
		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/gmm_payments/payment/upi')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if (!$json && !empty($this->request->post['payment_upi_status'])) {
			foreach (['upi_id'] as $key) {
				if (trim((string)($this->request->post['payment_upi_' . $key] ?? '')) === '') {
					$json['error'][$key] = $this->language->get('error_required');
				}
			}
		}

		if (!$json && !empty($this->request->post['payment_upi_status']) && !preg_match('/^[A-Za-z0-9._-]{2,}@[A-Za-z0-9]{2,}$/', (string)($this->request->post['payment_upi_upi_id'] ?? ''))) {
			$json['error']['upi_id'] = 'UPI ID must look like name@bank.';
		}

		if (!$json) {
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('payment_upi', $this->request->post);
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
