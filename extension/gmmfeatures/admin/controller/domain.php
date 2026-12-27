<?php
namespace Opencart\Admin\Controller\Extension\Gmmfeatures;
/**
 * Custom domain for a store (www.apnashop.com instead of shop.<platform domain>).
 */
class Domain extends \Opencart\System\Engine\Controller {
	private function lib(): bool {
		if (defined('GMM_SUB') && is_file(DIR_SYSTEM . 'gmm/Provision.php')) {
			require_once DIR_SYSTEM . 'gmm/Provision.php';

			return true;
		}

		return false;
	}

	public function index(): void {
		$t = 'user_token=' . $this->session->data['user_token'];

		$this->document->setTitle('Custom Domain');

		$data['available'] = $this->lib();
		$data['domain'] = '';
		$data['target'] = '';

		if ($data['available']) {
			$tenant = \GmmProvision::tenant(GMM_SUB);
			$data['domain'] = (string)($tenant['custom_domain'] ?? '');
			$data['target'] = GMM_SUB . '.' . \GmmProvision::conf()['main_domain'];
		}

		$data['success'] = $this->session->data['gmm_success'] ?? '';
		$data['error'] = $this->session->data['gmm_error'] ?? '';
		unset($this->session->data['gmm_success'], $this->session->data['gmm_error']);

		$data['save'] = $this->url->link('extension/gmmfeatures/domain.save', $t);
		$data['remove'] = $this->url->link('extension/gmmfeatures/domain.remove', $t);
		$data['breadcrumbs'] = [
			['text' => 'Home', 'href' => $this->url->link('common/dashboard', $t)],
			['text' => 'Custom Domain', 'href' => $this->url->link('extension/gmmfeatures/domain', $t)]
		];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmmfeatures/domain', $data));
	}

	public function save(): void {
		if ($this->lib() && $this->user->hasPermission('modify', 'extension/gmmfeatures/domain')) {
			try {
				$domain = \GmmProvision::setCustomDomain(GMM_SUB, html_entity_decode((string)($this->request->post['domain'] ?? ''), ENT_QUOTES, 'UTF-8'));
				$this->session->data['gmm_success'] = 'Domain laga diya: ' . $domain;
			} catch (\InvalidArgumentException $e) {
				$this->session->data['gmm_error'] = $e->getMessage();
			} catch (\Throwable $e) {
				$this->session->data['gmm_error'] = 'Domain abhi nahi lag saka.';
			}
		}

		$this->response->redirect($this->url->link('extension/gmmfeatures/domain', 'user_token=' . $this->session->data['user_token']));
	}

	public function remove(): void {
		if ($this->lib() && $this->user->hasPermission('modify', 'extension/gmmfeatures/domain')) {
			try {
				\GmmProvision::removeCustomDomain(GMM_SUB);
				$this->session->data['gmm_success'] = 'Custom domain hata diya.';
			} catch (\Throwable $e) {
				$this->session->data['gmm_error'] = 'Domain nahi hata.';
			}
		}

		$this->response->redirect($this->url->link('extension/gmmfeatures/domain', 'user_token=' . $this->session->data['user_token']));
	}
}
