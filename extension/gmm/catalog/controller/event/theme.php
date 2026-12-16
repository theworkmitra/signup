<?php
namespace Opencart\Catalog\Controller\Extension\Gmm\Event;
/**
 * Folder based themes: catalog/view/theme/<theme>/template/<route>.twig
 * Missing file = normal OpenCart template (fallback).
 * Gold theme: rates ticker under <body> and rates data for the home page.
 */
class Theme extends \Opencart\System\Engine\Controller {
	public function template(string &$route, array &$args, string &$code): void {
		$theme = basename((string)$this->config->get('config_theme'));

		if (!$theme) {
			return;
		}

		if ($theme == 'gold' && $route == 'common/home') {
			$args['gm_rates'] = $this->rates();
			$args['gm_updated'] = (string)$this->config->get('theme_gold_updated');
		}

		if ($route == 'common/home') {
			$args['gm_categories'] = $this->categories();
		}

		if ($code) {
			return;
		}

		// Order: active theme -> default theme -> OpenCart core template
		foreach (array_unique([$theme == 'basic' ? 'default' : $theme, 'default']) as $folder) {
			$file = DIR_APPLICATION . 'view/theme/' . $folder . '/template/' . $route . '.twig';

			if (is_file($file)) {
				$code = file_get_contents($file);

				break;
			}
		}
	}

	public function assets(string &$route, array &$args): void {
		$theme = basename((string)$this->config->get('config_theme'));

		if (!$theme) {
			return;
		}
// Fashion uses only its own assets; other themes keep default fallback.
$folders = ($theme == 'fashion')
    ? ['fashion']
    : array_unique(['default', $theme == 'basic' ? 'default' : $theme]);

foreach ($folders as $folder) {
			$base = 'catalog/view/theme/' . $folder . '/';

			foreach (['css', 'stylesheet'] as $dir) {
				if (is_file(DIR_APPLICATION . 'view/theme/' . $folder . '/' . $dir . '/theme.css')) {
					$this->document->addStyle($base . $dir . '/theme.css');

					break;
				}
			}

			if (is_file(DIR_APPLICATION . 'view/theme/' . $folder . '/js/theme.js') && filesize(DIR_APPLICATION . 'view/theme/' . $folder . '/js/theme.js') > 0) {
				$this->document->addScript($base . 'js/theme.js');
			}
		}
	}

	public function header(string &$route, array &$args, string &$output): void {
		if (basename((string)$this->config->get('config_theme')) != 'gold' || !$this->config->get('theme_gold_status')) {
			return;
		}

		$rates = $this->rates();

		if (!$rates) {
			return;
		}

		$items = '';

		foreach ($rates as $rate) {
			$arrow = $rate['dir'] == 'up' ? '&#9650;' : ($rate['dir'] == 'down' ? '&#9660;' : '&#8212;');
			$items .= '<span class="gm-item"><b>' . $rate['label'] . '</b> ' . $rate['price'] . '/g <i class="gm-' . $rate['dir'] . '">' . $arrow . ' ' . $rate['diff'] . '</i></span>';
		}

		$html = '<div id="gm-ticker"><div class="gm-track">' . $items . $items . $items . '</div></div>';

		$output = preg_replace_callback('/<body[^>]*>/i', fn($m) => $m[0] . $html, $output, 1);
	}

	private function categories(): array {
		$this->load->model('catalog/category');
		$this->load->model('tool/image');

		$language = 'language=' . $this->config->get('config_language');
		$list = [];

		foreach ($this->model_catalog_category->getCategories(0) as $category) {
			$image = html_entity_decode((string)($category['image'] ?? ''), ENT_QUOTES, 'UTF-8');

			$list[] = [
				'name'  => $category['name'],
				'href'  => $this->url->link('product/category', $language . '&path=' . $category['category_id']),
				'thumb' => ($image && is_file(DIR_IMAGE . $image)) ? $this->model_tool_image->resize($image, 300, 300) : ''
			];
		}

		return array_slice($list, 0, 8);
	}

	private function rates(): array {
		$list = [];
		$labels = ['gold24' => '24K Gold', 'gold22' => '22K Gold', 'gold18' => '18K Gold', 'silver' => 'Silver'];

		foreach ($labels as $key => $label) {
			$value = (float)$this->config->get('theme_gold_' . $key);

			if ($value <= 0) {
				continue;
			}

			$diff = (float)$this->config->get('theme_gold_' . $key . '_diff');

			$list[] = [
				'label' => $label,
				'price' => '&#8377; ' . number_format($value, 0, '.', ','),
				'diff'  => number_format(abs($diff), 0, '.', ','),
				'dir'   => $diff > 0 ? 'up' : ($diff < 0 ? 'down' : 'flat')
			];
		}

		return $list;
	}
}
