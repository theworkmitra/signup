<?php
namespace Opencart\Admin\Controller\Design;
class Catshow extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->document->setTitle('Category Module');
		$token = 'user_token=' . $this->session->data['user_token'];
		$this->load->model('catalog/category');
		$data['categories'] = $this->model_catalog_category->getCategories();
		$set = $this->config->get('gmm_catshow_data') ?: [];
		$data['heading'] = $set['heading'] ?? 'Explore Categories';
		$data['tabs'] = $set['tabs'] ?? ['Men', 'Women', 'Kids'];
		$data['rows'] = $set['rows'] ?? [];
		$data['saved'] = isset($this->request->get['saved']);
		$data['action'] = $this->url->link('design/catshow.save', $token);
		$data['base'] = HTTP_CATALOG;
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('design/catshow', $data));
	}

	public function save(): void {
		$token = 'user_token=' . $this->session->data['user_token'];
		if (!$this->user->hasPermission('modify', 'design/catshow') || $this->request->server['REQUEST_METHOD'] != 'POST') {
			$this->response->redirect($this->url->link('design/catshow', $token, true));
			return;
		}
		$dir = 'catalog/catshow/' . (defined('GMM_SUB') ? GMM_SUB : 'main') . '/';
		if (!is_dir(DIR_IMAGE . $dir)) @mkdir(DIR_IMAGE . $dir, 0775, true);
		$types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'video/webm' => 'webm'];
		$rows = [];
		foreach ((array)($this->request->post['rows'] ?? []) as $i => $row) {
			$media = (string)($row['media'] ?? '');
			$tmp = $this->request->files['file' . $i]['tmp_name'] ?? '';
			if ($tmp && is_uploaded_file($tmp)) {
				$ext = $types[(new \finfo(FILEINFO_MIME_TYPE))->file($tmp)] ?? '';
				$name = $dir . bin2hex(random_bytes(8)) . '.' . $ext;
				if ($ext && move_uploaded_file($tmp, DIR_IMAGE . $name)) {
					chmod(DIR_IMAGE . $name, 0644);
					$media = $name;
				}
			}
			$link = trim((string)($row['link'] ?? ''));
			if (!preg_match('#^(https?://|/|index\.php)#i', $link)) $link = '';
			$rows[] = ['tab' => (int)($row['tab'] ?? 0), 'category_id' => (int)($row['category_id'] ?? 0), 'title' => trim((string)($row['title'] ?? '')), 'link' => $link, 'media' => $media];
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('gmm_catshow', ['gmm_catshow_data' => ['heading' => (string)($this->request->post['heading'] ?? ''), 'tabs' => array_values((array)($this->request->post['tabs'] ?? [])), 'rows' => $rows]]);
		$this->response->redirect($this->url->link('design/catshow', $token . '&saved=1', true));
	}
}
