<?php
namespace Opencart\Admin\Controller\Extension\Gmmfeatures;
/**
 * Media Gallery: opens the OpenCart file manager (upload, folders, delete).
 */
class Media extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$t = 'user_token=' . $this->session->data['user_token'];

		$this->document->setTitle('Media Gallery');

		$this->load->model('tool/image');

		$data['placeholder'] = $this->model_tool_image->resize('no_image.png', 100, 100);
		$data['breadcrumbs'] = [
			['text' => 'Home', 'href' => $this->url->link('common/dashboard', $t)],
			['text' => 'Media Gallery', 'href' => $this->url->link('extension/gmmfeatures/media', $t)]
		];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmmfeatures/media', $data));
	}
}
