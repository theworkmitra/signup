<?php
namespace Opencart\Catalog\Controller\Extension\Opencart\Module;
/**
 * Class Banner
 *
 * @package Opencart\Catalog\Controller\Extension\Opencart\Module
 */
class Banner extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @param array<string, mixed> $setting array of filters
	 *
	 * @return string
	 */
	public function index(array $setting): string {
		static $module = 0;

		// Banner
		$this->load->model('design/banner');

		// Image
		$this->load->model('tool/image');

		$data['banners'] = [];

		$results = $this->model_design_banner->getBanner($setting['banner_id']);

		$gmm = json_decode((string)($results[0]['gmm'] ?? ''), true);

		if (!empty($gmm['on'])) {
			return $this->gmmSlider($results, $gmm, $module++);
		}

		foreach ($results as $result) {
			if (is_file(DIR_IMAGE . html_entity_decode($result['image'], ENT_QUOTES, 'UTF-8'))) {
				$data['banners'][] = [
					'title' => $result['title'],
					'link'  => $result['link'],
					'image' => $this->model_tool_image->resize(html_entity_decode($result['image'], ENT_QUOTES, 'UTF-8'), $setting['width'], $setting['height'])
				];
			}
		}

		if ($data['banners']) {
			$data['module'] = $module++;

			$data['effect'] = $setting['effect'];
			$data['controls'] = $setting['controls'];
			$data['indicators'] = $setting['indicators'];
			$data['items'] = $setting['items'];
			$data['interval'] = $setting['interval'];
			$data['width'] = $setting['width'];
			$data['height'] = $setting['height'];

			return $this->load->view('extension/opencart/module/banner', $data);
		} else {
			return '';
		}
	}

	private function gmmSlider(array $results, array $gmm, int $number): string {
		$slides = [];

		foreach ($results as $result) {
			$extra = json_decode((string)($result['extra'] ?? ''), true) ?: [];
			$path = function (string $file): string {
				$file = html_entity_decode($file, ENT_QUOTES, 'UTF-8');

				return $file && is_file(DIR_IMAGE . $file) ? 'image/' . str_replace('%2F', '/', rawurlencode($file)) : '';
			};

			$slide = $extra + ['heading' => '', 'description' => '', 'button_text' => '', 'video_desktop' => '', 'video_mobile' => ''];
			$slide['title'] = $result['title'];
			$slide['link'] = preg_match('#^\s*(javascript|data|vbscript):#i', html_entity_decode($result['link'])) ? '' : $result['link'];
			$slide['image'] = $path((string)$result['image']);
			$slide['tablet'] = $path($extra['tablet'] ?? '') ?: $slide['image'];
			$slide['mobile'] = $path($extra['mobile'] ?? '') ?: $slide['tablet'];

			if ($slide['image'] || $slide['video_desktop'] || $slide['video_mobile']) {
				$slides[] = $slide;
			}
		}

		if (!$slides) {
			return '';
		}

		$data['slides'] = $slides;
		$data['uid'] = 'gmm-slider-' . $number;
		$data['autoplay'] = !empty($gmm['autoplay']);
		$data['interval'] = $data['autoplay'] ? max(2, (int)($gmm['interval'] ?? 5)) * 1000 : 'false';

		foreach (['desktop' => [1920, 700], 'tablet' => [1200, 600], 'mobile' => [800, 1000]] as $device => $size) {
			$data[$device . '_width'] = max(100, (int)($gmm[$device . '_width'] ?? $size[0]));
			$data[$device . '_height'] = max(100, (int)($gmm[$device . '_height'] ?? $size[1]));
		}

		return $this->load->view('extension/opencart/module/banner_gmm', $data);
	}
}
