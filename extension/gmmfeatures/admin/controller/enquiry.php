<?php
namespace Opencart\Admin\Controller\Extension\Gmmfeatures;
/**
 * Enquiries sent from the storefront enquiry form.
 */
class Enquiry extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->model('extension/gmmfeatures/content');

		$token = 'user_token=' . $this->session->data['user_token'];

		$this->document->setTitle('Enquiries');

		$data['heading_title'] = 'Enquiries';
		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = ['text' => 'Home', 'href' => $this->url->link('common/dashboard', $token)];
		$data['breadcrumbs'][] = ['text' => 'Enquiries', 'href' => $this->url->link('extension/gmmfeatures/enquiry', $token)];

		$data['success'] = $this->session->data['gmm_success'] ?? '';
		unset($this->session->data['gmm_success']);

		$data['items'] = [];

		foreach ($this->model_extension_gmmfeatures_content->getEnquiries() as $row) {
			// These values were html-encoded by OpenCart when they were received.
			$data['items'][] = [
				'name'       => $row['name'],
				'email'      => $row['email'],
				'phone'      => $row['phone'],
				'subject'    => $row['subject'],
				'message'    => nl2br($row['message']),
				'is_new'     => !$row['status'],
				'date_added' => date('d M Y H:i', strtotime($row['date_added'])),
				'read'       => $this->url->link('extension/gmmfeatures/enquiry.read', $token . '&id=' . $row['id']),
				'delete'     => $this->url->link('extension/gmmfeatures/enquiry.delete', $token . '&id=' . $row['id'])
			];
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmmfeatures/enquiry', $data));
	}

	public function read(): void {
		$this->load->model('extension/gmmfeatures/content');

		if ($this->user->hasPermission('modify', 'extension/gmmfeatures/enquiry')) {
			$this->model_extension_gmmfeatures_content->readEnquiry((int)($this->request->get['id'] ?? 0));
		}

		$this->response->redirect($this->url->link('extension/gmmfeatures/enquiry', 'user_token=' . $this->session->data['user_token']));
	}

	public function delete(): void {
		$this->load->model('extension/gmmfeatures/content');

		if ($this->user->hasPermission('modify', 'extension/gmmfeatures/enquiry')) {
			$this->model_extension_gmmfeatures_content->deleteEnquiry((int)($this->request->get['id'] ?? 0));
			$this->session->data['gmm_success'] = 'Success: Deleted!';
		}

		$this->response->redirect($this->url->link('extension/gmmfeatures/enquiry', 'user_token=' . $this->session->data['user_token']));
	}
}
