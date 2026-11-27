<?php
namespace Opencart\Admin\Controller\Extension\GmmPageform\Startup;
class PageForm extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$route = (string)($this->request->get['route'] ?? '');
		if (strpos($route, 'catalog/information') === 0) { error_log('GMM page_form startup route=' . $route); }
		$status = $this->config->get('module_page_form_status');

		if (($status === null || $status) && strpos($route, 'catalog/information') === 0 && preg_match('/(form|edit|add)$/', $route)) {
			$this->event->register('view/common/header/after', new \Opencart\System\Engine\Action('extension/gmm_pageform/startup/page_form.header'));
		}
	}

	public function header(string &$route, array &$args, mixed &$output): void {
		$dir = DIR_EXTENSION . 'gmm_pageform/admin/view/';
		$css = is_file($dir . 'stylesheet/page_form.css') ? (string)file_get_contents($dir . 'stylesheet/page_form.css') : '';
		$js = is_file($dir . 'javascript/page_form.js') ? (string)file_get_contents($dir . 'javascript/page_form.js') : '';

		error_log('GMM page_form header injected');
		$pos = stripos($output, '</head>');

		if ($pos !== false) {
			$output = substr($output, 0, $pos) . '<style id="gpf-css">' . $css . '</style><script id="gpf-js">' . $js . '</script>' . substr($output, $pos);
		}
	}
}
