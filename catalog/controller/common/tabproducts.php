<?php
namespace Opencart\Catalog\Controller\Common;

class Tabproducts extends \Opencart\System\Engine\Controller {
    public function index(): string {
        if (!$this->config->get('module_tabproducts_status')) {
            return '';
        }

        $this->load->model('catalog/category');
        $this->load->model('catalog/product');
        $this->load->model('tool/image');

        $lang = 'language=' . $this->config->get('config_language');
        $show = !$this->config->get('config_customer_price') || $this->customer->isLogged();
        $limit = (int)$this->config->get('module_tabproducts_limit') ?: 8;
        $tabs = [];

        foreach ((array)$this->config->get('module_tabproducts_category') as $category_id) {
            $category = $this->model_catalog_category->getCategory((int)$category_id);

            if (!$category) {
                continue;
            }

            $products = [];

            foreach ($this->model_catalog_product->getProducts(['filter_category_id' => (int)$category_id, 'start' => 0, 'limit' => $limit]) as $p) {
                $special = (float)($p['special'] ?? 0);
                $images = [$this->thumb($p['image'], 600)];

                foreach (array_slice($this->model_catalog_product->getImages($p['product_id']), 0, 4) as $image) {
                    $images[] = $this->thumb($image['image'], 600);
                }

                $options = [];
                $full_page = false;

                foreach ($this->model_catalog_product->getOptions($p['product_id']) as $o) {
                    if (!in_array($o['type'], ['radio', 'select'])) {
                        $full_page = $full_page || $o['required'];
                        continue;
                    }

                    $values = [];

                    foreach ($o['product_option_value'] as $v) {
                        if ($v['subtract'] && $v['quantity'] <= 0) {
                            continue;
                        }

                        $extra = $show && (float)$v['price'] ? $v['price_prefix'] . $this->money((float)$v['price'], (int)$p['tax_class_id']) : '';
                        $values[] = ['id' => $v['product_option_value_id'], 'name' => $v['name'], 'extra' => $extra];
                    }

                    $options[] = ['id' => $o['product_option_id'], 'name' => $o['name'], 'required' => $o['required'], 'values' => $values];
                }

                $text = trim(strip_tags(html_entity_decode($p['description'], ENT_QUOTES, 'UTF-8')));

                $products[] = [
                    'id'        => $p['product_id'],
                    'name'      => $p['name'],
                    'images'    => $images,
                    'options'   => $options,
                    'brand'     => $p['manufacturer'] ?? '',
                    'full_page' => $full_page,
                    'text'      => htmlspecialchars(mb_strimwidth($text, 0, 220, '...'), ENT_QUOTES, 'UTF-8'),
                    'rating'    => (int)($p['rating'] ?? 0),
                    'minimum'   => max(1, (int)$p['minimum']),
                    'price'     => $show ? $this->money((float)$p['price'], (int)$p['tax_class_id']) : '',
                    'special'   => $show && $special ? $this->money($special, (int)$p['tax_class_id']) : '',
                    'sale'      => $special > 0,
                    'new'       => strtotime($p['date_added']) > strtotime('-30 days'),
                    'href'      => $this->url->link('product/product', $lang . '&product_id=' . $p['product_id'])
                ];
            }

            if ($products) {
                $tabs[] = ['name' => $category['name'], 'icon' => $this->thumb($category['image'], 80), 'products' => $products];
            }
        }

        if (!$tabs) {
            return '';
        }

        return $this->load->view('common/tabproducts', [
            'title' => $this->config->get('module_tabproducts_title'),
            'text'  => $this->config->get('module_tabproducts_text'),
            'cart'  => $this->url->link('checkout/cart.add', $lang),
            'info'  => $this->url->link('common/cart.info', $lang),
            'tabs'  => $tabs
        ]);
    }

    private function thumb(string $image, int $size): string {
        $file = html_entity_decode($image, ENT_QUOTES, 'UTF-8');

        if (!$file || !is_file(DIR_IMAGE . $file)) {
            $file = 'placeholder.png';
        }

        return $this->model_tool_image->resize($file, $size, $size);
    }

    private function money(float $amount, int $tax_class_id): string {
        return $this->currency->format($this->tax->calculate($amount, $tax_class_id, $this->config->get('config_tax')), $this->session->data['currency']);
    }
}
