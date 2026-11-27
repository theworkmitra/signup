<?php
namespace Opencart\Catalog\Controller\Extension\GmmPayments\Payment;
require_once __DIR__ . '/gmm_base.php';
class Upi extends GmmBase {
	protected string $code = 'upi';

	public function index(): string {
		$this->load->language('extension/gmm_payments/payment/upi');
		[$order, $error] = $this->currentOrder();

		$vpa = $this->cfg('upi_id');
		$data['error'] = $error;
		$data['upi_id'] = $vpa;
		$data['instructions'] = $this->cfg('instructions');
		$data['confirm_url'] = $this->link('confirm');
		$qr = trim($this->cfg('qr_image'));
		$data['qr'] = ($qr !== '' && is_file(DIR_IMAGE . $qr)) ? 'image/' . $qr : '';
		$data['pay_link'] = '';

		if ($order) {
			$data['amount'] = $this->currency->format($order['total'], $order['currency_code'], $order['currency_value']);
			$data['pay_link'] = 'upi://pay?pa=' . rawurlencode($vpa) . '&pn=' . rawurlencode($this->cfg('payee_name') ?: (string)$this->config->get('config_name'))
				. '&am=' . number_format($this->amount($order), 2, '.', '') . '&cu=INR&tn=' . rawurlencode('Order ' . $order['order_id']);
		}

		return $this->load->view('extension/gmm_payments/payment/upi', $data);
	}

	// The customer says they paid and gives the UTR. The shop owner checks the bank app and then changes the order status.
	public function confirm(): void {
		[$order, $error] = $this->currentOrder();
		$utr = trim((string)($this->request->post['utr'] ?? ''));

		if (!$order) {
			$this->json(['error' => $error]);
			return;
		}

		if (!preg_match('/^[A-Za-z0-9]{8,30}$/', $utr)) {
			$this->json(['error' => $this->lang('error_utr')]);
			return;
		}

		$this->finish((int)$order['order_id'], sprintf($this->lang('text_comment'), $utr));
		$this->json(['redirect' => $this->successUrl()]);
	}
}
