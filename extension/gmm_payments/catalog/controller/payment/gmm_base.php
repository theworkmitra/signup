<?php
namespace Opencart\Catalog\Controller\Extension\GmmPayments\Payment;
abstract class GmmBase extends \Opencart\System\Engine\Controller {
	protected string $code = '';

	protected function cfg(string $key): string {
		return (string)$this->config->get('payment_' . $this->code . '_' . $key);
	}

	protected function lang(string $key): string {
		$this->load->language('extension/gmm_payments/payment/' . $this->code);
		return (string)$this->language->get($key);
	}

	protected function link(string $method, array $args = []): string {
		$query = 'language=' . $this->config->get('config_language');

		foreach ($args as $key => $value) {
			$query .= '&' . $key . '=' . rawurlencode((string)$value);
		}

		return $this->url->link('extension/gmm_payments/payment/' . $this->code . '.' . $method, $query, true);
	}

	protected function successUrl(): string {
		return $this->url->link('checkout/success', 'language=' . $this->config->get('config_language'), true);
	}

	protected function failUrl(): string {
		return $this->url->link('checkout/checkout', 'language=' . $this->config->get('config_language'), true);
	}

	// The order the customer is paying for right now, with the checks every gateway needs.
	protected function currentOrder(): array {
		if (empty($this->session->data['order_id'])) {
			return [null, $this->lang('error_order')];
		}

		if (explode('.', (string)($this->session->data['payment_method']['code'] ?? ''))[0] !== $this->code) {
			return [null, $this->lang('error_method')];
		}

		$this->load->model('checkout/order');
		$order = $this->model_checkout_order->getOrder((int)$this->session->data['order_id']);

		return $order ? [$order, ''] : [null, $this->lang('error_order')];
	}

	protected function amount(array $order): float {
		return (float)$this->currency->format($order['total'], $order['currency_code'], $order['currency_value'], false);
	}

	protected function finish(int $order_id, string $comment, ?int $status_id = null): void {
		$this->load->model('checkout/order');
		$order = $this->model_checkout_order->getOrder($order_id);
		$status_id = $status_id ?? (int)$this->config->get('payment_' . $this->code . '_order_status_id');

		if ($order && (int)$order['order_status_id'] !== $status_id) {
			$this->model_checkout_order->addHistory($order_id, $status_id, $comment, true);
		}
	}

	protected function json(array $data): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($data));
	}

	// Gateways send the customer back from another site, where the login cookie is not sent.
	// This tiny page makes the browser continue from our own site, so the cart and session work again.
	protected function bounce(string $url): void {
		$this->response->addHeader('Content-Type: text/html; charset=utf-8');
		$this->response->setOutput('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Please wait</title>'
			. '<p style="font-family:sans-serif;text-align:center;margin-top:20vh">Please wait...</p>'
			. '<script>location.replace(' . json_encode($url) . ');</script>'
			. '<noscript><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">Continue</a></noscript>');
	}

	protected function http(string $method, string $url, array $headers = [], $body = null, string $userpwd = ''): array {
		$curl = curl_init($url);
		$options = [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 8,
			CURLOPT_TIMEOUT        => 20,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_CUSTOMREQUEST  => $method
		];

		if ($userpwd !== '') {
			$options[CURLOPT_USERPWD] = $userpwd;
		}

		if ($body !== null) {
			$options[CURLOPT_POSTFIELDS] = $body;
		}

		curl_setopt_array($curl, $options);
		$raw = (string)curl_exec($curl);
		$error = curl_error($curl);
		curl_close($curl);

		$data = json_decode($raw, true);

		return ['data' => is_array($data) ? $data : [], 'raw' => $raw, 'error' => $error];
	}
}
