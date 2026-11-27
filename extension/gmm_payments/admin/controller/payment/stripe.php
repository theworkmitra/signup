<?php
namespace Opencart\Admin\Controller\Extension\GmmPayments\Payment;
class Stripe extends \Opencart\System\Engine\Controller {
	private string $code = 'stripe';

	private function fields(): array {
		return [
			['secret_key', 'Secret key', 'password', 'From Stripe Dashboard > Developers > API keys. Starts with sk_test_ or sk_live_.']
		];
	}

	public function index(): void {
		$this->load->language('extension/gmm_payments/payment/stripe');
		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)];
		$data['breadcrumbs'][] = ['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=payment')];
		$data['breadcrumbs'][] = ['text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/gmm_payments/payment/stripe', $token)];

		$data['save'] = $this->url->link('extension/gmm_payments/payment/stripe.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=payment');
		$data['prefix'] = 'payment_stripe_';

		$title = $this->config->get('payment_stripe_title');
		$data['title'] = ($title === null) ? 'Pay by card' : $title;
		$data['status'] = (int)$this->config->get('payment_stripe_status');
		$order_status = $this->config->get('payment_stripe_order_status_id');
		$data['order_status_id'] = ($order_status === null) ? 2 : (int)$order_status;
		$data['geo_zone_id'] = (int)$this->config->get('payment_stripe_geo_zone_id');
		$data['sort_order'] = $this->config->get('payment_stripe_sort_order');

		$data['fields'] = [];
		foreach ($this->fields() as $f) {
			$data['fields'][] = ['key' => $f[0], 'label' => $f[1], 'type' => $f[2], 'help' => is_string($f[3]) ? $f[3] : '', 'options' => is_array($f[3]) ? $f[3] : [], 'value' => (string)$this->config->get('payment_stripe_' . $f[0])];
		}

		$data['notes'] = [];
		
		$data['notes'][] = 'Customers pay on a Stripe hosted page and come back to your store. Works in the order currency.';

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('localisation/geo_zone');
		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmm_payments/payment/stripe', $data));
	}

	public function save(): void {
		$this->load->language('extension/gmm_payments/payment/stripe');
		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/gmm_payments/payment/stripe')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if (!$json && !empty($this->request->post['payment_stripe_status'])) {
			foreach (['secret_key'] as $key) {
				if (trim((string)($this->request->post['payment_stripe_' . $key] ?? '')) === '') {
					$json['error'][$key] = $this->language->get('error_required');
				}
			}
		}

		if (!$json && !empty($this->request->post['payment_stripe_status']) && !preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/', (string)($this->request->post['payment_stripe_secret_key'] ?? ''))) {
			$json['error']['secret_key'] = 'Secret key must look like sk_test_xxxx or sk_live_xxxx.';
		}

		if (!$json) {
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('payment_stripe', $this->request->post);
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
