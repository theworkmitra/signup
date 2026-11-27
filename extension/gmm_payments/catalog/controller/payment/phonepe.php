<?php
namespace Opencart\Catalog\Controller\Extension\GmmPayments\Payment;
require_once __DIR__ . '/gmm_base.php';
class Phonepe extends GmmBase {
	protected string $code = 'phonepe';

	private function pg(): string {
		return $this->cfg('mode') === 'live' ? 'https://api.phonepe.com/apis/pg' : 'https://api-preprod.phonepe.com/apis/pg-sandbox';
	}

	private function identity(): string {
		return $this->cfg('mode') === 'live' ? 'https://api.phonepe.com/apis/identity-manager' : 'https://api-preprod.phonepe.com/apis/pg-sandbox';
	}

	public function index(): string {
		$this->load->language('extension/gmm_payments/payment/phonepe');
		$data['order_url'] = $this->link('order');
		return $this->load->view('extension/gmm_payments/payment/phonepe', $data);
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

		$token = $this->token();

		if ($token === '') {
			$this->json(['error' => $this->lang('error_gateway')]);
			return;
		}

		$merchant_order = 'oc' . $order['order_id'] . 'x' . time();
		$result = $this->http('POST', $this->pg() . '/checkout/v2/pay', ['Content-Type: application/json', 'Authorization: O-Bearer ' . $token], json_encode([
			'merchantOrderId' => $merchant_order,
			'amount'          => (int)round($this->amount($order) * 100),
			'expireAfter'     => 1200,
			'paymentFlow'     => [
				'type'         => 'PG_CHECKOUT',
				'message'      => 'Order ' . $order['order_id'],
				'merchantUrls' => ['redirectUrl' => $this->link('back', ['m' => $merchant_order])]
			]
		]))['data'];

		if (empty($result['redirectUrl'])) {
			$this->json(['error' => (string)($result['message'] ?? $this->lang('error_gateway'))]);
			return;
		}

		$this->json(['url' => $result['redirectUrl']]);
	}

	// PhonePe sends the customer back here. We ask PhonePe directly whether the order is completed.
	public function back(): void {
		$merchant_order = (string)($this->request->get['m'] ?? '');

		if (!preg_match('/^oc(\d+)x\d+$/', $merchant_order, $m)) {
			$this->bounce($this->failUrl());
			return;
		}

		$token = $this->token();
		$result = $token === '' ? [] : $this->http('GET', $this->pg() . '/checkout/v2/order/' . $merchant_order . '/status', ['Authorization: O-Bearer ' . $token])['data'];

		$this->load->model('checkout/order');
		$order = $this->model_checkout_order->getOrder((int)$m[1]);

		$paid = $order && ($result['state'] ?? '') === 'COMPLETED'
			&& (int)($result['amount'] ?? -1) === (int)round($this->amount($order) * 100);

		if ($paid) {
			$this->finish((int)$m[1], sprintf($this->lang('text_comment'), (string)($result['orderId'] ?? $merchant_order)));
		}

		$this->bounce($paid ? $this->successUrl() : $this->failUrl());
	}

	private function token(): string {
		$result = $this->http('POST', $this->identity() . '/v1/oauth/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
			'client_id'      => $this->cfg('client_id'),
			'client_version' => $this->cfg('client_version') ?: '1',
			'client_secret'  => $this->cfg('client_secret'),
			'grant_type'     => 'client_credentials'
		]));

		return (string)($result['data']['access_token'] ?? '');
	}
}
