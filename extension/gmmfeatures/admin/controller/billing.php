<?php
namespace Opencart\Admin\Controller\Extension\Gmmfeatures;
/**
 * Plan & Billing (store panels only): plan, expiry, Pay Now, payment history.
 */
class Billing extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$t = 'user_token=' . $this->session->data['user_token'];

		$this->document->setTitle('Plan & Billing');

		$data['tenant'] = null;
		$data['payments'] = [];

		if (defined('GMM_SUB') && is_file(DIR_SYSTEM . 'gmm/Provision.php')) {
			require_once DIR_SYSTEM . 'gmm/Provision.php';

			$tenant = \GmmProvision::tenant(GMM_SUB);

			if ($tenant) {
				$plan = \GmmProvision::planInfo($tenant['plan']);
				$days = $tenant['expires_at'] ? (int)floor((strtotime($tenant['expires_at']) - strtotime(date('Y-m-d'))) / 86400) : null;

				$data['tenant'] = [
					'name'    => $tenant['store_name'],
					'plan'    => $plan ? $plan['name'] : $tenant['plan'],
					'expires' => (string)$tenant['expires_at'],
					'days'    => $days,
					'state'   => GMM_STATE,
					'pay'     => GMM_PAY_URL,
					'domain'  => (string)$tenant['custom_domain'],
					'domain_link' => $this->url->link('extension/gmmfeatures/domain', $t)
				];

				foreach (\GmmProvision::payments(GMM_SUB, 20) as $p) {
					$data['payments'][] = ['date' => (string)($p['paid_at'] ?: $p['created_at']), 'plan' => $p['plan'], 'amount' => number_format($p['amount'] / 100, 2), 'status' => $p['status'], 'order' => $p['order_id']];
				}
			}
		}

		$data['breadcrumbs'] = [
			['text' => 'Home', 'href' => $this->url->link('common/dashboard', $t)],
			['text' => 'Plan & Billing', 'href' => $this->url->link('extension/gmmfeatures/billing', $t)]
		];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmmfeatures/billing', $data));
	}
}
