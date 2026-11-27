<?php
namespace Opencart\Catalog\Controller\Extension\GmmPayments\Payment;
require_once __DIR__ . '/gmm_base.php';
class Ccavenue extends GmmBase {
	protected string $code = 'ccavenue';

	public function index(): string {
		$this->load->language('extension/gmm_payments/payment/ccavenue');
		[$order, $error] = $this->currentOrder();

		$data['error'] = $error;
		$data['action'] = '';
		$data['enc_request'] = '';
		$data['access_code'] = $this->cfg('access_code');

		if ($order && $order['currency_code'] !== 'INR') {
			$data['error'] = $this->lang('error_currency');
		} elseif ($order) {
			$fields = [
				'merchant_id'    => $this->cfg('merchant_id'),
				'order_id'       => 'oc' . $order['order_id'] . 'x' . time(),
				'amount'         => number_format($this->amount($order), 2, '.', ''),
				'currency'       => 'INR',
				'redirect_url'   => $this->link('back'),
				'cancel_url'     => $this->link('back'),
				'language'       => 'EN',
				'billing_name'   => trim($order['firstname'] . ' ' . $order['lastname']),
				'billing_email'  => $order['email'],
				'billing_tel'    => substr(preg_replace('/\D+/', '', (string)$order['telephone']), -10),
				'merchant_param1' => (string)$order['order_id']
			];

			$data['enc_request'] = $this->encrypt(http_build_query($fields), $this->cfg('working_key'));
			$data['action'] = ($this->cfg('mode') === 'live' ? 'https://secure.ccavenue.com' : 'https://test.ccavenue.com') . '/transaction/transaction.do?command=initiateTransaction';
		}

		return $this->load->view('extension/gmm_payments/payment/ccavenue', $data);
	}

	// CCAvenue posts an encrypted answer. Only someone who knows the working key can make a valid one.
	public function back(): void {
		$cipher = (string)($this->request->post['encResp'] ?? '');
		$plain = preg_match('/^[0-9a-fA-F]+$/', $cipher) ? $this->decrypt($cipher, $this->cfg('working_key')) : '';
		parse_str($plain, $r);

		$order_id = (int)($r['merchant_param1'] ?? 0);
		$this->load->model('checkout/order');
		$order = $order_id ? $this->model_checkout_order->getOrder($order_id) : [];

		$paid = $order && ($r['order_status'] ?? '') === 'Success'
			&& abs((float)($r['amount'] ?? 0) - round($this->amount($order), 2)) < 0.01;

		if ($paid) {
			$this->finish($order_id, sprintf($this->lang('text_comment'), (string)($r['tracking_id'] ?? $r['order_id'] ?? '')));
		}

		$this->bounce($paid ? $this->successUrl() : $this->failUrl());
	}

	private function iv(): string {
		return pack('C*', 0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15);
	}

	private function encrypt(string $plain, string $key): string {
		return bin2hex((string)openssl_encrypt($plain, 'aes-128-cbc', hex2bin(md5($key)), OPENSSL_RAW_DATA, $this->iv()));
	}

	private function decrypt(string $hex, string $key): string {
		return (string)openssl_decrypt((string)hex2bin($hex), 'aes-128-cbc', hex2bin(md5($key)), OPENSSL_RAW_DATA, $this->iv());
	}
}
