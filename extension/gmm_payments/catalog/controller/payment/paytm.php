<?php
namespace Opencart\Catalog\Controller\Extension\GmmPayments\Payment;
require_once __DIR__ . '/gmm_base.php';
class Paytm extends GmmBase {
	protected string $code = 'paytm';

	private function host(): string {
		return $this->cfg('mode') === 'live' ? 'https://securegw.paytm.in' : 'https://securegw-stage.paytm.in';
	}

	public function index(): string {
		$this->load->language('extension/gmm_payments/payment/paytm');
		$data['order_url'] = $this->link('order');
		return $this->load->view('extension/gmm_payments/payment/paytm', $data);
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

		$mid = $this->cfg('merchant_id');
		$paytm_id = 'oc' . $order['order_id'] . 'x' . time();
		$amount = number_format($this->amount($order), 2, '.', '');

		$result = $this->call('/theia/api/v1/initiateTransaction?mid=' . rawurlencode($mid) . '&orderId=' . rawurlencode($paytm_id), [
			'requestType'  => 'Payment',
			'mid'          => $mid,
			'websiteName'  => $this->cfg('website') ?: ($this->cfg('mode') === 'live' ? 'DEFAULT' : 'WEBSTAGING'),
			'orderId'      => $paytm_id,
			'callbackUrl'  => $this->link('back'),
			'txnAmount'    => ['value' => $amount, 'currency' => 'INR'],
			'userInfo'     => ['custId' => 'c' . ((int)$order['customer_id'] ?: 'g' . $order['order_id'])]
		]);

		$token = (string)($result['body']['txnToken'] ?? '');

		if ($token === '') {
			$this->json(['error' => (string)($result['body']['resultInfo']['resultMsg'] ?? $this->lang('error_gateway'))]);
			return;
		}

		$this->json(['host' => $this->host(), 'mid' => $mid, 'orderId' => $paytm_id, 'token' => $token, 'amount' => $amount]);
	}

	// Paytm sends the customer back here. We ask Paytm directly (signed request) whether the order is paid.
	public function back(): void {
		$paytm_id = (string)($this->request->post['ORDERID'] ?? $this->request->get['ORDERID'] ?? '');

		if (!preg_match('/^oc(\d+)x\d+$/', $paytm_id, $m)) {
			$this->bounce($this->failUrl());
			return;
		}

		$result = $this->call('/v3/order/status', ['mid' => $this->cfg('merchant_id'), 'orderId' => $paytm_id]);
		$this->load->model('checkout/order');
		$order = $this->model_checkout_order->getOrder((int)$m[1]);

		$paid = $order && ($result['body']['resultInfo']['resultStatus'] ?? '') === 'TXN_SUCCESS'
			&& abs((float)($result['body']['txnAmount'] ?? 0) - round($this->amount($order), 2)) < 0.01;

		if ($paid) {
			$this->finish((int)$m[1], sprintf($this->lang('text_comment'), (string)($result['body']['txnId'] ?? $paytm_id)));
		}

		$this->bounce($paid ? $this->successUrl() : $this->failUrl());
	}

	// Paytm signature: sha256(body|salt)+salt, encrypted with AES-128-CBC using the merchant key.
	private function sign(string $body): string {
		$salt = substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 4);
		return (string)openssl_encrypt(hash('sha256', $body . '|' . $salt) . $salt, 'AES-128-CBC', $this->cfg('merchant_key'), 0, '@@@@&&&&####$$$$');
	}

	private function call(string $path, array $body): array {
		$inner = json_encode($body, JSON_UNESCAPED_SLASHES);
		$payload = '{"body":' . $inner . ',"head":{"signature":' . json_encode($this->sign($inner)) . '}}';
		$result = $this->http('POST', $this->host() . $path, ['Content-Type: application/json'], $payload);

		return $result['data'] ?: ['body' => ['resultInfo' => ['resultMsg' => $result['error'] ?: 'No response from Paytm']]];
	}
}
