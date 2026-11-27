<?php
namespace Opencart\Catalog\Controller\Extension\GmmPayments\Payment;
require_once __DIR__ . '/gmm_base.php';
class Cashfree extends GmmBase {
	protected string $code = 'cashfree';

	public function index(): string {
		$this->load->language('extension/gmm_payments/payment/cashfree');
		$data['order_url'] = $this->link('order');
		return $this->load->view('extension/gmm_payments/payment/cashfree', $data);
	}

	public function order(): void {
		[$order, $error] = $this->currentOrder();

		if (!$order) {
			$this->json(['error' => $error]);
			return;
		}

		if ($order['currency_code'] !== 'INR') {
			$this->json(['error' => $this->lang('error_currency')]);
			return;
		}

		$phone = substr(preg_replace('/\D+/', '', (string)$order['telephone']), -10);

		if (strlen($phone) !== 10) {
			$this->json(['error' => $this->lang('error_phone')]);
			return;
		}

		$cf_id = 'oc' . $order['order_id'] . '_' . time();
		$result = $this->api('POST', '/orders', [
			'order_id'         => $cf_id,
			'order_amount'     => round($this->amount($order), 2),
			'order_currency'   => 'INR',
			'customer_details' => [
				'customer_id'    => 'c' . ((int)$order['customer_id'] ?: 'g' . $order['order_id']),
				'customer_name'  => trim($order['firstname'] . ' ' . $order['lastname']),
				'customer_email' => $order['email'],
				'customer_phone' => $phone
			],
			'order_meta'       => ['return_url' => $this->link('back', ['cf' => $cf_id])]
		]);

		if (empty($result['payment_session_id'])) {
			$this->json(['error' => (string)($result['message'] ?? $this->lang('error_gateway'))]);
			return;
		}

		$this->json(['session' => $result['payment_session_id'], 'mode' => $this->cfg('mode') === 'production' ? 'production' : 'sandbox']);
	}

	// Cashfree sends the customer back here. We ask Cashfree directly whether the order is paid.
	public function back(): void {
		$cf_id = (string)($this->request->get['cf'] ?? '');

		if (!preg_match('/^oc(\d+)_\d+$/', $cf_id, $m)) {
			$this->bounce($this->failUrl());
			return;
		}

		$result = $this->api('GET', '/orders/' . $cf_id);
		$this->load->model('checkout/order');
		$order = $this->model_checkout_order->getOrder((int)$m[1]);

		$paid = $order && ($result['order_status'] ?? '') === 'PAID' && abs((float)($result['order_amount'] ?? 0) - round($this->amount($order), 2)) < 0.01;

		if ($paid) {
			$this->finish((int)$m[1], sprintf($this->lang('text_comment'), $cf_id));
		}

		$this->bounce($paid ? $this->successUrl() : $this->failUrl());
	}

	private function api(string $method, string $path, array $body = []): array {
		$base = $this->cfg('mode') === 'production' ? 'https://api.cashfree.com/pg' : 'https://sandbox.cashfree.com/pg';
		$result = $this->http($method, $base . $path, [
			'Content-Type: application/json',
			'x-api-version: 2023-08-01',
			'x-client-id: ' . $this->cfg('app_id'),
			'x-client-secret: ' . $this->cfg('secret_key')
		], $method === 'POST' ? json_encode($body) : null);

		return $result['data'] ?: ['message' => $result['error'] ?: 'No response from Cashfree'];
	}
}
