<?php
namespace Opencart\Admin\Controller\Extension\GmmPayments\Payment;
class Razorpay extends \Opencart\System\Engine\Controller {
	private string $code = 'razorpay';

	private function fields(): array {
		return [
			['key_id', 'Key ID', 'text', 'From Razorpay Dashboard > Account & Settings > API keys. Starts with rzp_test_ or rzp_live_.'],
			['key_secret', 'Key secret', 'password', ''],
			['webhook_secret', 'Webhook secret', 'password', 'Optional but recommended. Add the webhook URL shown below in Razorpay Dashboard > Webhooks (events: order.paid, payment.captured) and use the same secret here.']
		];
	}

	public function index(): void {
		$this->load->language('extension/gmm_payments/payment/razorpay');
		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=payment')];
		$data['breadcrumbs'][] = ['text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/gmm_payments/payment/razorpay', $token)];

		$data['save'] = $this->url->link('extension/gmm_payments/payment/razorpay.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=payment');
		$data['prefix'] = 'payment_razorpay_';

		$title = $this->config->get('payment_razorpay_title');
		$data['title'] = ($title === null) ? 'Pay online (UPI, cards, netbanking)' : $title;
		$data['status'] = (int)$this->config->get('payment_razorpay_status');
		$order_status = $this->config->get('payment_razorpay_order_status_id');
		$data['order_status_id'] = ($order_status === null) ? 2 : (int)$order_status;
		$data['geo_zone_id'] = (int)$this->config->get('payment_razorpay_geo_zone_id');
		$data['sort_order'] = $this->config->get('payment_razorpay_sort_order');

		$data['fields'] = [];
		foreach ($this->fields() as $f) {
			$data['fields'][] = ['key' => $f[0], 'label' => $f[1], 'type' => $f[2], 'help' => is_string($f[3]) ? $f[3] : '', 'options' => is_array($f[3]) ? $f[3] : [], 'value' => (string)$this->config->get('payment_razorpay_' . $f[0])];
		}

		$data['notes'] = [];
		$data['notes'][] = 'Webhook URL: ' . HTTP_CATALOG . 'index.php?route=extension/gmm_payments/payment/razorpay.webhook';
		

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('localisation/geo_zone');
		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmm_payments/payment/razorpay', $data));
	}

	public function save(): void {
		$this->load->language('extension/gmm_payments/payment/razorpay');
		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/gmm_payments/payment/razorpay')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if (!$json && !empty($this->request->post['payment_razorpay_status'])) {
			foreach (['key_id', 'key_secret'] as $key) {
				if (trim((string)($this->request->post['payment_razorpay_' . $key] ?? '')) === '') {
					$json['error'][$key] = $this->language->get('error_required');
				}
			}
		}

		if (!$json && !empty($this->request->post['payment_razorpay_status']) && !preg_match('/^rzp_(test|live)_[A-Za-z0-9]+$/', (string)($this->request->post['payment_razorpay_key_id'] ?? ''))) {
			$json['error']['key_id'] = 'Key ID must look like rzp_test_xxxxxxxx or rzp_live_xxxxxxxx.';
		}

		if (!$json) {
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('payment_razorpay', $this->request->post);
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
