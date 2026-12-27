<?php
namespace Opencart\Admin\Controller\Extension\Gmmfeatures\Event;
/**
 * One-click login from the client dashboard: ...?route=common/login&gmm_sso=<signed one-time token>
 * Only works for a store on the multi-store platform (GMM_SUB), only for a fresh token made for this very store.
 */
class Sso extends \Opencart\System\Engine\Controller {
	public function index(string &$route, array &$args): void {
		// the store address: from the platform config, or from the database name (store_<address>)
		$store = defined('GMM_SUB') ? GMM_SUB : ((strpos(DB_DATABASE, 'store_') === 0) ? substr(DB_DATABASE, 6) : '');

		if ($store === '' || empty($this->request->get['gmm_sso']) || !is_file(DIR_SYSTEM . 'gmm/Provision.php')) {
			return;
		}

		require_once DIR_SYSTEM . 'gmm/Provision.php';

		$sub = \GmmProvision::ssoVerify((string)$this->request->get['gmm_sso']);

		if ($sub === null || $sub !== $store) {
			return;
		}

		$query = $this->db->query("SELECT `user_id` FROM `" . DB_PREFIX . "user` WHERE `user_id` = '1' AND `status` = '1'");

		if (!$query->num_rows) {
			return;
		}

		$this->session->data['user_id'] = 1;
		$this->session->data['user_token'] = oc_token(32);

		$this->response->redirect($this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true));
	}
}
