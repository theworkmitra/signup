<?php
namespace Opencart\Admin\Controller\Design;

class Tabproducts extends \Opencart\System\Engine\Controller {
    private string $route = 'design/tabproducts';

    public function index(): void {
        $this->load->language($this->route);
        $this->document->setTitle($this->language->get('heading_title'));
        $token = 'user_token=' . $this->session->data['user_token'];

        $data['save'] = $this->url->link($this->route . '.save', $token);
        $data['back'] = $this->url->link('common/dashboard', $token);

        foreach (['title', 'text', 'limit', 'status', 'category'] as $key) {
            $data[$key] = $this->config->get('module_tabproducts_' . $key);
        }

        $data['category'] = (array)$data['category'];
        $this->load->model('catalog/category');
        $data['categories'] = $this->model_catalog_category->getCategories();

        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view($this->route, $data));
    }

    public function save(): void {
        $this->load->language($this->route);

        if (!$this->user->hasPermission('modify', $this->route)) {
            $json = ['error' => $this->language->get('error_permission')];
        } else {
            $this->load->model('setting/setting');
            $this->model_setting_setting->editSetting('module_tabproducts', $this->request->post);
            $json = ['success' => $this->language->get('text_success')];
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }
}
