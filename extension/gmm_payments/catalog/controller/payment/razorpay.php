<?php
namespace Opencart\Catalog\Controller\Extension\GmmPayments\Payment;
require_once __DIR__ . '/gmm_base.php';
class Razorpay extends GmmBase {
	protected string $code = 'razorpay';

	public function index(): string {
		$this->load->language('extension/gmm_payments/payment/razorpay');
		$data['order_url'] = $this->link('order');
		$data['callback_url'] = $this->link('callback');
		return $this->load->view('extension/gmm_payments/payment/razorpay', $data);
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

		$amount = (int)round($this->amount($order) * 100);
		$result = $this->api('POST', 'orders', ['amount' => $amount, 'currency' => 'INR', 'receipt' => 'oc_' . $order['order_id'], 'notes' => ['oc_order_id' => (string)$order['order_id']]]);

		if (empty($result['id'])) {
			$this->json(['error' => (string)($result['error']['description'] ?? $this->lang('error_gateway'))]);
			return;
		}

		$this->session->data['razorpay_order'] = ['id' => $result['id'], 'order_id' => (int)$order['order_id']];

		$this->json([
			'key'      => $this->cfg('key_id'),
			'order_id' => $result['id'],
			'amount'   => $amount,
			'currency' => 'INR',
			'name'     => (string)$this->config->get('config_name'),
			'prefill'  => ['name' => trim($order['firstname'] . ' ' . $order['lastname']), 'email' => $order['email'], 'contact' => $order['telephone']]
		]);
	}

	public function callback(): void {
		$payment_id = (string)($this->request->post['razorpay_payment_id'] ?? '');
		$order_id = (string)($this->request->post['razorpay_order_id'] ?? '');
		$signature = (string)($this->request->post['razorpay_signature'] ?? '');
		$pending = $this->session->data['razorpay_order'] ?? [];

		$valid = preg_match('/^[A-Za-z0-9_]{5,64}$/', $payment_id) && preg_match('/^[A-Za-z0-9_]{5,64}$/', $order_id) && preg_match('/^[a-f0-9]{64}$/', $signature)
			&& !empty($pending['id']) && hash_equals((string)$pending['id'], $order_id);

		if (!$valid || !hash_equals(hash_hmac('sha256', $order_id . '|' . $payment_id, $this->cfg('key_secret')), $signature)) {
			$this->json(['error' => $this->lang('error_verify')]);
			return;
		}

		$this->finish((int)$pending['order_id'], sprintf($this->lang('text_comment'), $payment_id));
		unset($this->session->data['razorpay_order']);
		$this->json(['redirect' => $this->successUrl()]);
	}

	// Razorpay calls this by itself, so the order is marked paid even if the customer closed the browser.
	public function webhook(): void {
		$secret = $this->cfg('webhook_secret');
		$raw = (string)file_get_contents('php://input');

		if ($secret === '' || !hash_equals(hash_hmac('sha256', $raw, $secret), (string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? ''))) {
			$this->response->addHeader('HTTP/1.1 400 Bad Request');
			$this->response->setOutput('invalid signature');
			return;
		}

		$event = json_decode($raw, true);

		if (in_array((string)($event['event'] ?? ''), ['order.paid', 'payment.captured'], true)) {
			$receipt = (string)($event['payload']['order']['entity']['receipt'] ?? '');
			$payment_id = (string)($event['payload']['payment']['entity']['id'] ?? '');
			$rzp_order = (string)($event['payload']['payment']['entity']['order_id'] ?? ($event['payload']['order']['entity']['id'] ?? ''));

			if ($receipt === '' && preg_match('/^[A-Za-z0-9_]+$/', $rzp_order)) {
				$receipt = (string)($this->api('GET', 'orders/' . $rzp_order)['receipt'] ?? '');
			}

			if (preg_match('/^oc_(\d+)$/', $receipt, $m)) {
				$this->finish((int)$m[1], sprintf($this->lang('text_comment'), $payment_id ?: $rzp_order));
			}
		}

		$this->response->setOutput('ok');
	}

	private function api(string $method, string $path, array $body = []): array {
		$result = $this->http($method, 'https://api.razorpay.com/v1/' . $path, ['Content-Type: application/json'], $method === 'POST' ? json_encode($body) : null, $this->cfg('key_id') . ':' . $this->cfg('key_secret'));
		return $result['data'] ?: ['error' => ['description' => $result['error'] ?: 'No response from Razorpay']];
	}
}
