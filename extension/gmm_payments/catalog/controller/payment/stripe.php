<?php
namespace Opencart\Catalog\Controller\Extension\GmmPayments\Payment;
require_once __DIR__ . '/gmm_base.php';
class Stripe extends GmmBase {
	protected string $code = 'stripe';
	private const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

	public function index(): string {
		$this->load->language('extension/gmm_payments/payment/stripe');
		$data['order_url'] = $this->link('order');
		return $this->load->view('extension/gmm_payments/payment/stripe', $data);
	}

	public function order(): void {
		[$order, $error] = $this->currentOrder();

		if (!$order) {
			$this->json(['error' => $error]);
			return;
		}

		$currency = strtoupper($order['currency_code']);
		$unit = in_array($currency, self::ZERO_DECIMAL, true) ? (int)round($this->amount($order)) : (int)round($this->amount($order) * 100);

		$body = http_build_query([
			'mode'                => 'payment',
			'success_url'         => $this->link('back') . '&sid={CHECKOUT_SESSION_ID}',
			'cancel_url'          => $this->failUrl(),
			'client_reference_id' => (string)$order['order_id'],
			'customer_email'      => $order['email'],
			'line_items'          => [[
				'quantity'   => 1,
				'price_data' => [
					'currency'     => strtolower($currency),
					'unit_amount'  => $unit,
					'product_data' => ['name' => $this->config->get('config_name') . ' order #' . $order['order_id']]
				]
			]],
			'metadata'            => ['oc_order_id' => (string)$order['order_id']]
		]);

		$result = $this->api('POST', '/checkout/sessions', $body);

		if (empty($result['url'])) {
			$this->json(['error' => (string)($result['error']['message'] ?? $this->lang('error_gateway'))]);
			return;
		}

		$this->json(['url' => $result['url']]);
	}

	// Stripe sends the customer back with a session id. We ask Stripe directly whether it is paid.
	public function back(): void {
		$sid = (string)($this->request->get['sid'] ?? '');

		if (!preg_match('/^cs_(test|live)_[A-Za-z0-9]+$/', $sid)) {
			$this->bounce($this->failUrl());
			return;
		}

		$result = $this->api('GET', '/checkout/sessions/' . $sid);
		$order_id = (int)($result['client_reference_id'] ?? 0);

		$this->load->model('checkout/order');
		$order = $order_id ? $this->model_checkout_order->getOrder($order_id) : [];

		$paid = $order && ($result['payment_status'] ?? '') === 'paid';

		if ($paid) {
			$currency = strtoupper($order['currency_code']);
			$expected = in_array($currency, self::ZERO_DECIMAL, true) ? (int)round($this->amount($order)) : (int)round($this->amount($order) * 100);
			$paid = (int)($result['amount_total'] ?? -1) === $expected && strtoupper((string)($result['currency'] ?? '')) === $currency;
		}

		if ($paid) {
			$this->finish($order_id, sprintf($this->lang('text_comment'), $sid));
		}

		$this->bounce($paid ? $this->successUrl() : $this->failUrl());
	}

	private function api(string $method, string $path, string $body = ''): array {
		$result = $this->http($method, 'https://api.stripe.com/v1' . $path, ['Content-Type: application/x-www-form-urlencoded'], $method === 'POST' ? $body : null, $this->cfg('secret_key') . ':');
		return $result['data'] ?: ['error' => ['message' => $result['error'] ?: 'No response from Stripe']];
	}
}
