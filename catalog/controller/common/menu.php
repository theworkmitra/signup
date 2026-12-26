<?php
namespace Opencart\Catalog\Controller\Common;
/**
 * Class Menu
 *
 * Can be called from $this->load->controller('common/menu');
 *
 * @package Opencart\Catalog\Controller\Common
 */
class Menu extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$this->load->language('common/menu');

		$custom = $this->gmmMenu();

		if ($custom) {
			$data['categories'] = $custom;

			return $this->load->view('common/menu', $data);
		}

		// Category
		$this->load->model('catalog/category');

		// Product
		$this->load->model('catalog/product');

		$data['categories'] = [];

		$categories = $this->model_catalog_category->getCategories(0);

		foreach ($categories as $category) {
			// Level 2
			$children_data = [];

			$children = $this->model_catalog_category->getCategories($category['category_id']);

			foreach ($children as $child) {
				$filter_data = [
					'filter_category_id'  => $child['category_id'],
					'filter_sub_category' => true
				];

				$children_data[] = [
					'name' => $child['name'] . ($this->config->get('config_product_count') ? ' (' . $this->model_catalog_product->getTotalProducts($filter_data) . ')' : ''),
					'href' => $this->url->link('product/category', 'language=' . $this->config->get('config_language') . '&path=' . $category['category_id'] . '_' . $child['category_id'])
				];
			}

			// Level 1
			$data['categories'][] = [
				'children' => $children_data,
				'href'     => $this->url->link('product/category', 'language=' . $this->config->get('config_language') . '&path=' . $category['category_id'])
			] + $category;
		}

		return $this->load->view('common/menu', $data);
	}

	/**
	 * Store owner's own menu (Design > Menu). Empty array = use the category menu.
	 */
	private function gmmMenu(): array {
		$items = $this->config->get('gmm_menu_items');

		if (is_string($items)) {
			$items = json_decode($items, true);
		}

		if (!is_array($items) || !$items) {
			return [];
		}

		$language_id = (string)$this->config->get('config_language_id');
		$code = (string)$this->config->get('config_language');
		$nodes = [];

		foreach ($items as $item) {
			if (!is_array($item) || empty($item['id'])) {
				continue;
			}

			$titles = (array)($item['titles'] ?? []);
			$title = trim((string)($titles[$language_id] ?? ''));

			if ($title === '') {
				foreach ($titles as $text) {
					if (trim((string)$text) !== '') {
						$title = trim((string)$text);

						break;
					}
				}
			}

			if ($title === '') {
				continue;
			}

			$value = trim((string)($item['value'] ?? ''));

			switch ((string)($item['type'] ?? 'custom')) {
				case 'category':
					$href = $this->url->link('product/category', 'language=' . $code . '&path=' . (int)$value);
					break;
				case 'information':
					$href = $this->url->link('information/information', 'language=' . $code . '&information_id=' . (int)$value);
					break;
				case 'home':
					$href = $this->url->link('common/home', 'language=' . $code);
					break;
				default:
					$href = $value === '' ? '#' : (preg_match('#^(https?://|/|\#|mailto:|tel:)#i', $value) ? $value : 'https://' . $value);
					$href = htmlspecialchars($href, ENT_QUOTES, 'UTF-8');
					break;
			}

			$nodes[(int)$item['id']] = [
				'parent'   => (int)($item['parent_id'] ?? 0),
				'name'     => htmlspecialchars($title, ENT_QUOTES, 'UTF-8'),
				'href'     => $href,
				'children' => []
			];
		}

		$kids = [];

		foreach ($nodes as $id => $node) {
			$kids[isset($nodes[$node['parent']]) ? $node['parent'] : 0][] = $id;
		}

		$build = function (int $parent, int $depth) use (&$build, $nodes, $kids): array {
			$list = [];

			foreach ($kids[$parent] ?? [] as $id) {
				$list[] = ['name' => $nodes[$id]['name'], 'href' => $nodes[$id]['href'], 'children' => $depth < 3 ? $build($id, $depth + 1) : []];
			}

			return $list;
		};

		return $build(0, 1);
	}
}
