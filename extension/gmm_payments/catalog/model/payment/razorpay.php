<?php
namespace Opencart\Catalog\Model\Extension\GmmPayments\Payment;
class Razorpay extends \Opencart\System\Engine\Model {
	public function getMethods(array $address = []): array {
		$this->load->language('extension/gmm_payments/payment/razorpay');

		$status = (bool)$this->config->get('payment_razorpay_status')
			&& (string)$this->config->get('payment_razorpay_key_id') !== ''
			&& (string)$this->config->get('payment_razorpay_key_secret') !== '' && ($this->session->data['currency'] ?? $this->config->get('config_currency')) === 'INR';

		if ($status && $this->config->get('payment_razorpay_geo_zone_id')) {
			$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "zone_to_geo_zone` WHERE `geo_zone_id` = '" . (int)$this->config->get('payment_razorpay_geo_zone_id') . "' AND `country_id` = '" . (int)($address['country_id'] ?? 0) . "' AND (`zone_id` = '" . (int)($address['zone_id'] ?? 0) . "' OR `zone_id` = '0')");
			$status = (bool)$query->num_rows;
		}

		$method_data = [];

		if ($status) {
			$title = trim((string)$this->config->get('payment_razorpay_title')) ?: $this->language->get('heading_title');

			$method_data = [
				'code'       => 'razorpay',
				'name'       => $title,
				'option'     => ['razorpay' => ['code' => 'razorpay.razorpay', 'name' => $title]],
				'sort_order' => $this->config->get('payment_razorpay_sort_order')
			];
		}

		return $method_data;
	}
}
