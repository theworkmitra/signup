<?php
namespace Opencart\Admin\Controller\Extension\Gmmfeatures;
/**
 * Testimonials, Blog and Portfolio admin pages.
 * URL: extension/gmmfeatures/content&type=testimonial|blog|portfolio
 */
class Content extends \Opencart\System\Engine\Controller {
	private function init(): string {
		$this->load->model('extension/gmmfeatures/content');

		$types = $this->model_extension_gmmfeatures_content->types();
		$type = (string)($this->request->get['type'] ?? 'testimonial');

		return isset($types[$type]) ? $type : 'testimonial';
	}

	public function index(): void {
		$type = $this->init();
		$info = $this->model_extension_gmmfeatures_content->types()[$type];
		$token = 'user_token=' . $this->session->data['user_token'];

		$this->document->setTitle($info['heading']);

		$data['heading_title'] = $info['heading'];
		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = ['text' => 'Home', 'href' => $this->url->link('common/dashboard', $token)];
		$data['breadcrumbs'][] = ['text' => $info['heading'], 'href' => $this->url->link('extension/gmmfeatures/content', $token . '&type=' . $type)];

		$data['add'] = $this->url->link('extension/gmmfeatures/content.form', $token . '&type=' . $type);
		$data['success'] = $this->session->data['gmm_success'] ?? '';
		unset($this->session->data['gmm_success']);

		$data['items'] = [];

		foreach ($this->model_extension_gmmfeatures_content->getItems($type) as $row) {
			$data['items'][] = [
				'title'      => $row[$info['title_field']],
				'status'     => $row['status'] ? 'Enabled' : 'Disabled',
				'sort_order' => $row['sort_order'],
				'date_added' => date('d M Y', strtotime($row['date_added'])),
				'edit'       => $this->url->link('extension/gmmfeatures/content.form', $token . '&type=' . $type . '&id=' . $row['id']),
				'delete'     => $this->url->link('extension/gmmfeatures/content.delete', $token . '&type=' . $type . '&id=' . $row['id'])
			];
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmmfeatures/content_list', $data));
	}

	public function form(): void {
		$type = $this->init();
		$info = $this->model_extension_gmmfeatures_content->types()[$type];
		$token = 'user_token=' . $this->session->data['user_token'];
		$id = (int)($this->request->get['id'] ?? 0);
		$row = $id ? $this->model_extension_gmmfeatures_content->getItem($type, $id) : [];

		$this->document->setTitle($info['heading']);

		$data['heading_title'] = $info['heading'];
		$data['text_form'] = $id ? 'Edit' : 'Add New';
		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = ['text' => 'Home', 'href' => $this->url->link('common/dashboard', $token)];
		$data['breadcrumbs'][] = ['text' => $info['heading'], 'href' => $this->url->link('extension/gmmfeatures/content', $token . '&type=' . $type)];

		$data['save'] = $this->url->link('extension/gmmfeatures/content.save', $token . '&type=' . $type . '&id=' . $id);
		$data['back'] = $this->url->link('extension/gmmfeatures/content', $token . '&type=' . $type);

		$data['fields'] = $info['fields'];
		$data['values'] = [];

		foreach ($info['fields'] as $field) {
			$default = ($field['name'] == 'rating') ? 5 : '';
			$data['values'][$field['name']] = $row[$field['name']] ?? $default;
		}

		$data['values']['status'] = $row['status'] ?? 1;
		$data['values']['sort_order'] = $row['sort_order'] ?? 0;

		$this->load->model('tool/image');

		$data['placeholder'] = $this->model_tool_image->resize('no_image.png', 100, 100);

		if (!empty($row['image']) && is_file(DIR_IMAGE . html_entity_decode($row['image'], ENT_QUOTES, 'UTF-8'))) {
			$data['thumb'] = $this->model_tool_image->resize(html_entity_decode($row['image'], ENT_QUOTES, 'UTF-8'), 100, 100);
		} else {
			$data['thumb'] = $data['placeholder'];
		}

		$data['button_edit'] = $this->language->get('button_edit');
		$data['button_clear'] = $this->language->get('button_clear');
		$data['button_save'] = $this->language->get('button_save');
		$data['button_back'] = $this->language->get('button_back');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmmfeatures/content_form', $data));
	}

	public function save(): void {
		$type = $this->init();
		$info = $this->model_extension_gmmfeatures_content->types()[$type];
		$id = (int)($this->request->get['id'] ?? 0);
		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/gmmfeatures/content')) {
			$json['error']['warning'] = 'Warning: You do not have permission to modify this!';
		}

		$missing = [];

		foreach ($info['fields'] as $field) {
			if ($field['required'] && trim((string)($this->request->post[$field['name']] ?? '')) === '') {
				$missing[] = $field['label'];
			}
		}

		if ($missing) {
			$json['error']['warning'] = 'Please fill: ' . implode(', ', $missing);
		}

		if (!$json) {
			$is_new = !$id;

			$this->model_extension_gmmfeatures_content->save($type, $id, $this->request->post);

			$json['success'] = 'Success: Saved!';

			if ($is_new) {
				$this->session->data['gmm_success'] = 'Success: Added!';
				$json['redirect'] = $this->url->link('extension/gmmfeatures/content', 'user_token=' . $this->session->data['user_token'] . '&type=' . $type, true);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function delete(): void {
		$type = $this->init();
		$id = (int)($this->request->get['id'] ?? 0);

		if ($this->user->hasPermission('modify', 'extension/gmmfeatures/content') && $id) {
			$this->model_extension_gmmfeatures_content->delete($type, $id);
			$this->session->data['gmm_success'] = 'Success: Deleted!';
		}

		$this->response->redirect($this->url->link('extension/gmmfeatures/content', 'user_token=' . $this->session->data['user_token'] . '&type=' . $type));
	}
}
