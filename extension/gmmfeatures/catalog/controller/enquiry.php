<?php
namespace Opencart\Catalog\Controller\Extension\Gmmfeatures;
/**
 * Public enquiry form: index.php?route=extension/gmmfeatures/enquiry
 */
class Enquiry extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$lang = 'language=' . $this->config->get('config_language');

		$this->document->setTitle('Enquiry');

		$data['breadcrumbs'] = [
			['text' => 'Home', 'href' => $this->url->link('common/home', $lang)],
			['text' => 'Enquiry', 'href' => $this->url->link('extension/gmmfeatures/enquiry', $lang)]
		];

		$data['action'] = $this->url->link('extension/gmmfeatures/enquiry', $lang);
		$data['success'] = '';
		$data['error'] = '';
		$data['name'] = $data['email'] = $data['phone'] = $data['subject'] = $data['message'] = '';

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$post = $this->request->post;

			$data['name'] = (string)($post['name'] ?? '');
			$data['email'] = (string)($post['email'] ?? '');
			$data['phone'] = (string)($post['phone'] ?? '');
			$data['subject'] = (string)($post['subject'] ?? '');
			$data['message'] = (string)($post['message'] ?? '');

			$last = (int)($this->session->data['gmm_enquiry_time'] ?? 0);

			if (!empty($post['website'])) {
				// Hidden trap field: bots fill it, people do not.
				$data['success'] = 'Thank you! We will contact you soon.';
			} elseif (time() - $last < 20) {
				$data['error'] = 'Please wait a few seconds before sending another enquiry.';
			} elseif (oc_strlen($data['name']) < 2 || oc_strlen($data['name']) > 64) {
				$data['error'] = 'Please enter your name (2 to 64 characters).';
			} elseif (!filter_var(html_entity_decode($data['email'], ENT_QUOTES, 'UTF-8'), FILTER_VALIDATE_EMAIL)) {
				$data['error'] = 'Please enter a valid email address.';
			} elseif (oc_strlen($data['phone']) > 32) {
				$data['error'] = 'Phone number is too long.';
			} elseif (oc_strlen($data['message']) < 5 || oc_strlen($data['message']) > 2000) {
				$data['error'] = 'Please write your message (5 to 2000 characters).';
			} else {
				$this->load->model('extension/gmmfeatures/content');

				$this->model_extension_gmmfeatures_content->addEnquiry([
					'name'    => $data['name'],
					'email'   => $data['email'],
					'phone'   => $data['phone'],
					'subject' => oc_substr($data['subject'], 0, 200),
					'message' => $data['message']
				]);

				$this->session->data['gmm_enquiry_time'] = time();

				$data['success'] = 'Thank you! Your enquiry has been sent. We will contact you soon.';
				$data['name'] = $data['email'] = $data['phone'] = $data['subject'] = $data['message'] = '';
			}
		}

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('extension/gmmfeatures/enquiry', $data));
	}
}
