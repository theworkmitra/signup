<?php
namespace Opencart\Catalog\Controller\Extension\Gmmfeatures;
/**
 * Public pages:
 *   index.php?route=extension/gmmfeatures/content.testimonials
 *   index.php?route=extension/gmmfeatures/content.blog
 *   index.php?route=extension/gmmfeatures/content.portfolio
 */
class Content extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->blog();
	}

	public function testimonials(): void {
		$this->page('testimonial', 'Testimonials');
	}

	public function blog(): void {
		$this->page('blog', 'Blog');
	}

	public function portfolio(): void {
		$this->page('portfolio', 'Portfolio');
	}

	public function post(): void {
		$this->load->model('extension/gmmfeatures/content');
		$this->load->model('tool/image');

		$lang = 'language=' . $this->config->get('config_language');
		$item = $this->model_extension_gmmfeatures_content->getItem('blog', (int)($this->request->get['id'] ?? 0));

		if (!$item) {
			$this->response->redirect($this->url->link('extension/gmmfeatures/content.blog', $lang));
		}

		$this->document->setTitle($item['title']);

		$data['breadcrumbs'] = [
			['text' => 'Home', 'href' => $this->url->link('common/home', $lang)],
			['text' => 'Blog', 'href' => $this->url->link('extension/gmmfeatures/content.blog', $lang)],
			['text' => $item['title'], 'href' => '']
		];

		$data['title'] = $item['title'];
		$data['content'] = $item['content'];
		$data['date_added'] = date('d M Y', strtotime($item['date_added']));
		$data['thumb'] = $this->thumb($item['image'], 900, 450);
		$data['back'] = $this->url->link('extension/gmmfeatures/content.blog', $lang);

		$this->layout($data);

		$this->response->setOutput($this->load->view('extension/gmmfeatures/post', $data));
	}

	private function page(string $type, string $title): void {
		$this->load->model('extension/gmmfeatures/content');
		$this->load->model('tool/image');

		$lang = 'language=' . $this->config->get('config_language');

		$this->document->setTitle($title);

		$data['breadcrumbs'] = [
			['text' => 'Home', 'href' => $this->url->link('common/home', $lang)],
			['text' => $title, 'href' => $this->url->link('extension/gmmfeatures/content.' . $type . ($type == 'testimonial' ? 's' : ''), $lang)]
		];

		$data['heading_title'] = $title;
		$data['type'] = $type;
		$data['items'] = [];

		foreach ($this->model_extension_gmmfeatures_content->getItems($type) as $row) {
			$row['thumb'] = $this->thumb($row['image'], 400, 300);
			$row['href'] = $type == 'blog' ? $this->url->link('extension/gmmfeatures/content.post', $lang . '&id=' . $row['id']) : '';
			$row['date_added'] = date('d M Y', strtotime($row['date_added']));
			$data['items'][] = $row;
		}

		$this->layout($data);

		$this->response->setOutput($this->load->view('extension/gmmfeatures/content', $data));
	}

	private function thumb(string $image, int $width, int $height): string {
		$image = html_entity_decode($image, ENT_QUOTES, 'UTF-8');

		if ($image && is_file(DIR_IMAGE . $image)) {
			return $this->model_tool_image->resize($image, $width, $height);
		}

		return '';
	}

	private function layout(array &$data): void {
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');
	}
}
