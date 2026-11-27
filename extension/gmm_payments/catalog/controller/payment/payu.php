<?php
namespace Opencart\Catalog\Controller\Extension\GmmPayments\Payment;
require_once __DIR__ . '/gmm_base.php';
class Payu extends GmmBase {
	protected string $code = 'payu';

	public function index(): string {
		$this->load->language('extension/gmm_payments/payment/payu');
		[$order, $error] = $this->currentOrder();

		$data['error'] = $error;
		$data['fields'] = [];
		$data['action'] = '';

		if ($order && $order['currency_code'] === 'INR') {
			$key = $this->cfg('merchant_key');
			$amount = number_format($this->amount($order), 2, '.', '');
			$txnid = 'oc' . $order['order_id'] . 'x' . time();
			$info = 'Order ' . $order['order_id'];
			$first = trim(preg_replace('/[^A-Za-z0-9 ]/', '', (string)$order['firstname'])) ?: 'Customer';
			$udf1 = (string)$order['order_id'];

			$hash = hash('sha512', implode('|', [$key, $txnid, $amount, $info, $first, $order['email'], $udf1, '', '', '', '', '', '', '', '', '', $this->cfg('salt')]));

			$data['fields'] = [
				'key' => $key, 'txnid' => $txnid, 'amount' => $amount, 'productinfo' => $info, 'firstname' => $first,
				'email' => $order['email'], 'phone' => substr(preg_replace('/\D+/', '', (string)$order['telephone']), -10),
				'surl' => $this->link('back'), 'furl' => $this->link('back'), 'udf1' => $udf1, 'hash' => $hash
			];
			$data['action'] = $this->cfg('mode') === 'production' ? 'https://secure.payu.in/_payment' : 'https://test.payu.in/_payment';
		} elseif ($order) {
			$data['error'] = $this->lang('error_currency');
		}

		return $this->load->view('extension/gmm_payments/payment/payu', $data);
	}

	// PayU posts the result here. The reverse hash proves the data came from PayU and was not changed.
	public function back(): void {
		$p = $this->request->post;
		$status = (string)($p['status'] ?? '');
		$order_id = (int)($p['udf1'] ?? 0);

		$parts = [$this->cfg('salt'), $status, '', '', '', '', '', (string)($p['udf5'] ?? ''), (string)($p['udf4'] ?? ''), (string)($p['udf3'] ?? ''), (string)($p['udf2'] ?? ''), (string)($p['udf1'] ?? ''), (string)($p['email'] ?? ''), (string)($p['firstname'] ?? ''), (string)($p['productinfo'] ?? ''), (string)($p['amount'] ?? ''), (string)($p['txnid'] ?? ''), (string)($p['key'] ?? '')];

		if (isset($p['additionalCharges']) && $p['additionalCharges'] !== '') {
			array_unshift($parts, (string)$p['additionalCharges']);
		}

		$expected = hash('sha512', implode('|', $parts));
		$this->load->model('checkout/order');
		$order = $order_id ? $this->model_checkout_order->getOrder($order_id) : [];

		$paid = $order && $status === 'success'
			&& hash_equals($expected, strtolower((string)($p['hash'] ?? '')))
			&& hash_equals($this->cfg('merchant_key'), (string)($p['key'] ?? ''))
			&& abs((float)($p['amount'] ?? 0) - round($this->amount($order), 2)) < 0.01;

		if ($paid) {
			$this->finish($order_id, sprintf($this->lang('text_comment'), (string)($p['mihpayid'] ?? $p['txnid'] ?? '')));
		}

		$this->bounce($paid ? $this->successUrl() : $this->failUrl());
	}
}
