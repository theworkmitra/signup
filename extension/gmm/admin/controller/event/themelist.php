<?php
namespace Opencart\Admin\Controller\Extension\Gmm\Event;
/**
 * Extensions > Themes list: shows ACTIVE on the theme a store uses and an
 * "Is store par lagao" button on the others.
 */
class Themelist extends \Opencart\System\Engine\Controller {
	public function index(string &$route, array &$data): void {
		if (empty($data['extensions']) || !isset($this->session->data['user_token'])) {
			return;
		}

		$this->load->model('setting/setting');

		foreach ($data['extensions'] as &$extension) {
			if (empty($extension['installed']) || empty($extension['store'])) {
				continue;
			}

			foreach ($extension['store'] as &$store) {
				if (!preg_match('#extension/gmm/theme/([a-z0-9_]+)#', (string)$store['edit'], $code)) {
					continue;
				}

				$store_id = preg_match('#store_id=(\d+)#', (string)$store['edit'], $id) ? (int)$id[1] : 0;
				$current = $store_id ? $this->model_setting_setting->getValue('config_theme', $store_id) : $this->config->get('config_theme');

				if ($current == $code[1]) {
					$store['name'] .= ' <span class="badge bg-success ms-2">ACTIVE</span>';
					$store['status'] = 1;
				} else {
					$link = str_replace('extension/gmm/theme/' . $code[1], 'extension/gmm/theme/' . $code[1] . '.activate', $store['edit']);

					$store['name'] .= ' <a href="' . $link . '" class="btn btn-sm btn-success ms-2">Is store par lagao</a>';
				}
			}

			unset($store);
		}

		unset($extension);
	}
}
