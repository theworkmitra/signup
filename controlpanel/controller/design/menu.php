<?php
namespace Opencart\Admin\Controller\Design;
/**
 * Design > Menu: the store owner edits the header menu (2 levels, drag and drop).
 */
class Menu extends \Opencart\System\Engine\Controller {
    public function index(): void {
        $this->load->language('design/menu');

        $this->document->setTitle($this->language->get('heading_title'));

        $token = 'user_token=' . $this->session->data['user_token'];

        $data['breadcrumbs'] = [];

        $data['breadcrumbs'][] = [
            'text' => $this->language->get('text_home'),
            'href' => $this->url->link('common/dashboard', $token)
        ];

        $data['breadcrumbs'][] = [
            'text' => $this->language->get('heading_title'),
            'href' => $this->url->link('design/menu', $token)
        ];

        $data['cancel'] = $this->url->link('common/dashboard', $token);

        $languages = $this->languages();

        $this->load->model('catalog/category');

        $categories = [];

        foreach ($this->model_catalog_category->getCategories() as $category) {
            $categories[] = ['id' => (int)$category['category_id'], 'name' => html_entity_decode((string)$category['name'], ENT_QUOTES, 'UTF-8')];
        }

        $this->load->model('catalog/information');

        $informations = [];

        foreach ($this->model_catalog_information->getInformations() as $information) {
            $informations[] = ['id' => (int)$information['information_id'], 'name' => (string)$information['title']];
        }

        $this->load->model('setting/setting');

        $setting = $this->model_setting_setting->getSetting('gmm_menu');
        $items = $this->clean($setting['gmm_menu_items'] ?? [], $languages);

        $current = (string)$this->config->get('config_language_id');

        if (!in_array((int)$current, array_column($languages, 'id'), true)) {
            $current = (string)$languages[0]['id'];
        }

        $texts = [];

        foreach (['text_empty', 'text_two_levels', 'text_add', 'text_edit', 'text_none', 'text_custom', 'text_category', 'text_information', 'text_home_page', 'text_confirm_delete', 'button_add', 'button_update', 'error_title', 'error_link', 'error_network'] as $key) {
            $texts[$key] = $this->language->get($key);
        }

        $data['menu_json'] = json_encode([
            'items'        => $items,
            'languages'    => $languages,
            'current'      => $current,
            'categories'   => $categories,
            'informations' => $informations,
            'save_url'     => str_replace('&amp;', '&', $this->url->link('design/menu.save', $token)),
            't'            => $texts
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view('design/menu', $data));
    }

    public function save(): void {
        $this->load->language('design/menu');

        $json = [];

        if (!$this->user->hasPermission('modify', 'design/banner') && !$this->user->hasPermission('modify', 'design/layout')) {
            $json['error'] = $this->language->get('error_permission');
        }

        $list = null;

        if (!$json) {
            $raw = html_entity_decode((string)($this->request->post['items'] ?? '[]'), ENT_QUOTES, 'UTF-8');
            $list = json_decode($raw, true);

            if (!is_array($list)) {
                $json['error'] = $this->language->get('error_data');
            }
        }

        if (!$json) {
            $items = $this->clean($list, $this->languages());

            $this->load->model('setting/setting');

            $this->model_setting_setting->editSetting('gmm_menu', ['gmm_menu_items' => $items]);

            $json['success'] = $this->language->get('text_success');
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    private function languages(): array {
        $this->load->model('localisation/language');

        $languages = [];

        foreach ($this->model_localisation_language->getLanguages() as $language) {
            $languages[] = ['id' => (int)$language['language_id'], 'name' => (string)$language['name'], 'code' => (string)$language['code']];
        }

        if (!$languages) {
            $languages[] = ['id' => 1, 'name' => 'English'];
        }

        return $languages;
    }

    private function clean(mixed $list, array $languages): array {
        if (!is_array($list)) {
            return [];
        }

        $ids = array_column($languages, 'id');
        $types = ['custom', 'category', 'information', 'home'];
        $clean = [];
        $seen = [];

        foreach ($list as $item) {
            if (!is_array($item) || count($clean) >= 200) {
                continue;
            }

            $id = (int)($item['id'] ?? 0);

            if ($id < 1 || isset($seen[$id])) {
                continue;
            }

            $source = (array)($item['titles'] ?? []);
            $titles = [];
            $has = false;

            foreach ($ids as $lid) {
                $text = mb_substr(trim((string)($source[$lid] ?? '')), 0, 100);
                $titles[(string)$lid] = $text;

                if ($text !== '') {
                    $has = true;
                }
            }

            if (!$has) {
                continue;
            }

            $type = in_array(($item['type'] ?? ''), $types, true) ? (string)$item['type'] : 'custom';
            $value = trim((string)($item['value'] ?? ''));

            if ($type === 'category' || $type === 'information') {
                $value = (string)(int)$value;

                if ($value === '0') {
                    continue;
                }
            } elseif ($type === 'home') {
                $value = '';
            } else {
                $value = mb_substr($value, 0, 500);

                if ($value === '') {
                    continue;
                }
            }

            $seen[$id] = true;

            $clean[] = ['id' => $id, 'parent_id' => (int)($item['parent_id'] ?? 0), 'titles' => $titles, 'type' => $type, 'value' => $value];
        }

        $tops = [];

        foreach ($clean as $item) {
            if ($item['parent_id'] === 0) {
                $tops[$item['id']] = true;
            }
        }

        foreach ($clean as $key => $item) {
            if ($item['parent_id'] !== 0 && !isset($tops[$item['parent_id']])) {
                $clean[$key]['parent_id'] = 0;
            }
        }

        return $clean;
    }
}
