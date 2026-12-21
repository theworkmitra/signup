<?php
namespace Opencart\Admin\Controller\Design;
/**
 * Design > Custom CSS: colours + custom code (header / cart page / product page) for the storefront.
 */
class CustomCss extends \Opencart\System\Engine\Controller {
    public function index(): void {
        $this->load->language('design/custom_css');

        $this->document->setTitle($this->language->get('heading_title'));

        $token = 'user_token=' . $this->session->data['user_token'];

        $data['breadcrumbs'] = [];

        $data['breadcrumbs'][] = [
            'text' => $this->language->get('text_home'),
            'href' => $this->url->link('common/dashboard', $token)
        ];

        $data['breadcrumbs'][] = [
            'text' => $this->language->get('heading_title'),
            'href' => $this->url->link('design/custom_css', $token)
        ];

        $data['cancel'] = $this->url->link('common/dashboard', $token);

        $this->load->model('setting/setting');

        $setting = $this->model_setting_setting->getSetting('gmm_custom_css');

        $data['css'] = (string)($setting['gmm_custom_css_code'] ?? '');
        $data['cart_css'] = (string)($setting['gmm_custom_css_cart'] ?? '');
        $data['product_css'] = (string)($setting['gmm_custom_css_product'] ?? '');
        $data['status'] = (int)($setting['gmm_custom_css_status'] ?? 1);

        $colors = [];

        foreach (['primary', 'secondary', 'bg', 'bg2'] as $key) {
            $value = (string)($setting['gmm_custom_css_' . $key] ?? '');
            $colors[$key] = preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : '';
        }

        $data['css_json'] = json_encode([
            'save_url' => str_replace('&amp;', '&', $this->url->link('design/custom_css.save', $token)),
            'saved'    => $this->language->get('text_success'),
            'err_net'  => $this->language->get('error_network'),
            'err_color' => $this->language->get('error_color'),
            'colors'   => $colors
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view('design/custom_css', $data));
    }

    public function save(): void {
        $this->load->language('design/custom_css');

        $json = [];

        if (!$this->user->hasPermission('modify', 'design/banner') && !$this->user->hasPermission('modify', 'design/layout')) {
            $json['error'] = $this->language->get('error_permission');
        }

        $values = [];

        if (!$json) {
            $boxes = ['css' => 'gmm_custom_css_code', 'cart' => 'gmm_custom_css_cart', 'product' => 'gmm_custom_css_product'];

            foreach ($boxes as $post => $key) {
                $css = html_entity_decode((string)($this->request->post[$post] ?? ''), ENT_QUOTES, 'UTF-8');
                $css = str_replace(["\r\n", "\r"], "\n", $css);
                $css = (string)preg_replace('~</?style[^>]*>~i', '', $css);
                $css = (string)preg_replace('~<script\b.*?</script\s*>~is', '', $css);
                $css = str_ireplace(['</script', '<script'], '', $css);

                if (strlen($css) > 100000) {
                    $json['error'] = $this->language->get('error_size');

                    break;
                }

                $values[$key] = trim($css);
            }
        }

        if (!$json) {
            foreach (['primary', 'secondary', 'bg', 'bg2'] as $key) {
                $color = trim((string)($this->request->post['color_' . $key] ?? ''));

                if ($color !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                    $json['error'] = $this->language->get('error_color');

                    break;
                }

                $values['gmm_custom_css_' . $key] = strtolower($color);
            }
        }

        if (!$json) {
            $values['gmm_custom_css_status'] = !empty($this->request->post['status']) ? 1 : 0;

            $this->load->model('setting/setting');

            $this->model_setting_setting->editSetting('gmm_custom_css', $values);

            $json['success'] = $this->language->get('text_success');
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }
}
