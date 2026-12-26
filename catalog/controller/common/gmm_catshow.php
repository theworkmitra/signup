<?php
namespace Opencart\Catalog\Controller\Common;
class GmmCatshow extends \Opencart\System\Engine\Controller {
	public function index(): string {
		$set = $this->config->get('gmm_catshow_data');
		if (!$this->config->get('module_catshow_status') || empty($set['rows'])) return '';
		$this->load->model('catalog/category');
		$this->load->model('catalog/product');
		$tabs = [];
		foreach ($set['rows'] as $row) {
			$id = (int)$row['category_id'];
			$category = $id ? $this->model_catalog_category->getCategory($id) : [];
			$t = (int)$row['tab'];
			$tabs[$t]['name'] = $set['tabs'][$t] ?? '';
			$tabs[$t]['cards'][] = [
				'title' => $row['title'] ?: ($category['name'] ?? ''),
				'href'  => $row['link'] ?: ($id ? $this->url->link('product/category', 'language=' . $this->config->get('config_language') . '&path=' . $id) : '#'),
				'media' => $row['media'] ? 'image/' . $row['media'] : '',
				'video' => (bool)preg_match('/\.(mp4|webm)$/', $row['media']),
				'count' => $id ? $this->model_catalog_product->getTotalProducts(['filter_category_id' => $id]) : 0
			];
		}
		ksort($tabs);
		return $this->load->view('common/gmm_catshow', ['heading' => $set['heading'], 'tabs' => array_values($tabs)]);
	}
}
