<?php
namespace Opencart\Admin\Controller\Extension\Gmmfeatures;
/**
 * Apps: every installed extension as a card with a Configure button, grouped in tabs.
 */
class Apps extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$t = 'user_token=' . $this->session->data['user_token'];

		$this->document->setTitle('Apps');

		$tabs = [
			'general'      => ['General', ['module'], 'fa-puzzle-piece'],
			'addons'       => ['E-commerce Addons', ['report', 'fraud', 'captcha', 'dashboard'], 'fa-cubes'],
			'marketing'    => ['Marketing', ['feed', 'analytics', 'advertising'], 'fa-bullhorn'],
			'payment'      => ['Payment', ['payment'], 'fa-credit-card'],
			'shipping'     => ['Shipping', ['shipping'], 'fa-truck'],
			'total'        => ['Order Total', ['total'], 'fa-calculator'],
			'localisation' => ['Localisation', ['currency'], 'fa-coins']
		];

		$rows = $this->db->query("SELECT `extension`, `type`, `code` FROM `" . DB_PREFIX . "extension` WHERE `type` <> 'theme' ORDER BY `type`, `code`")->rows;

		$data['tabs'] = [];

		foreach ($tabs as $key => $tab) {
			$cards = [];

			foreach ($rows as $row) {
				if (!in_array($row['type'], $tab[1])) {
					continue;
				}

				$name = $row['code'];
				$route = 'extension/' . $row['extension'] . '/' . $row['type'] . '/' . $row['code'];

				try {
					$this->load->language($route);
					$title = $this->language->get('heading_title');

					if ($title && $title != 'heading_title') {
						$name = $title;
					}
				} catch (\Throwable $e) {
					// keep the code as the name
				}

				$cards[] = [
					'name'      => strip_tags($name),
					'icon'      => $tab[2],
					'enabled'   => (bool)$this->config->get($row['type'] . '_' . $row['code'] . '_status'),
					'configure' => $this->url->link($route, $t)
				];
			}

			$data['tabs'][] = [
				'key'    => $key,
				'name'   => $tab[0],
				'cards'  => $cards,
				'manage' => $this->url->link('marketplace/extension', $t . '&type=' . $tab[1][0])
			];
		}

		$data['breadcrumbs'] = [
			['text' => 'Home', 'href' => $this->url->link('common/dashboard', $t)],
			['text' => 'Apps', 'href' => $this->url->link('extension/gmmfeatures/apps', $t)]
		];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmmfeatures/apps', $data));
	}
}
