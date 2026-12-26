<?php
namespace Opencart\Admin\Controller\Extension\Gmmfeatures\Event;
/**
 * Commrz style sidebar:
 * Dashboard, Admin, Online Website, Catalog, All Orders, Customers, Discounts, Apps, Themes,
 * User Account, Media Gallery, Settings, My Account.
 */
class Menu extends \Opencart\System\Engine\Controller {
	public function index(string &$route, array &$data): void {
		if (!isset($this->session->data['user_token']) || !isset($data['menus'])) {
			return;
		}

		$t = 'user_token=' . $this->session->data['user_token'];
		$content = 'extension/gmmfeatures/content';

		$item = function (string $name, string $route, string $query = '') use ($t) {
			if (!$this->user->hasPermission('access', $route)) {
				return null;
			}

			return ['name' => $name, 'href' => $this->url->link($route, $t . $query), 'children' => []];
		};

		$group = function (string $id, string $icon, string $name, array $children) {
			$children = array_values(array_filter($children));

			return $children ? ['id' => $id, 'icon' => $icon, 'name' => $name, 'href' => '', 'children' => $children] : null;
		};

		$sub = function (string $name, array $children) {
			$children = array_values(array_filter($children));

			return $children ? ['name' => $name, 'href' => '', 'children' => $children] : null;
		};

		$single = function (string $id, string $icon, string $name, string $route, string $query = '') use ($item) {
			$i = $item($name, $route, $query);

			return $i ? ['id' => $id, 'icon' => $icon, 'name' => $name, 'href' => $i['href'], 'children' => []] : null;
		};

		$menus = [];

		$menus[] = ['id' => 'menu-dashboard', 'icon' => 'fa-solid fa-chart-column', 'name' => 'Dashboard', 'href' => $this->url->link('common/dashboard', $t), 'children' => []];

		$menus[] = $group('menu-gmm-admin', 'fa-solid fa-gear', 'Admin', [
			$item('Extensions', 'marketplace/extension', '&type=module'),
			$item('Installer', 'marketplace/installer'),
			$item('Settings', 'setting/setting'),
			$item('Layouts', 'design/layout'),
			$item('SEO URL', 'design/seo_url'),
			$sub('Users', [$item('Users', 'user/user'), $item('User Groups', 'user/user_permission'), $item('API', 'user/api')]),
			$sub('Reports', [$item('Reports', 'report/report'), $item("Who's Online", 'report/online'), $item('Statistics', 'report/statistics')]),
			$sub('Localisation', [
				$item('Languages', 'localisation/language'), $item('Currencies', 'localisation/currency'), $item('Countries', 'localisation/country'),
				$item('Zones', 'localisation/zone'), $item('Tax Classes', 'localisation/tax_class'), $item('Tax Rates', 'localisation/tax_rate'),
				$item('Order Statuses', 'localisation/order_status')
			]),
			$sub('Tools', [$item('Upload', 'tool/upload'), $item('Backup / Restore', 'tool/backup'), $item('Error Logs', 'tool/log')])
		]);

		$menus[] = $group('menu-gmm-website', 'fa-solid fa-window-maximize', 'Online Website', [
			$item('Design Website', 'marketplace/extension', '&type=theme'),
			$item('Banners', 'design/banner'),
			$item('Category Module', 'design/catshow'),
                        $this->user->hasPermission('access', 'design/banner') ? ['name' => 'Menu', 'href' => $this->url->link('design/menu', $t), 'children' => []] : null,
                        $this->user->hasPermission('access', 'design/banner') ? ['name' => 'Custom CSS', 'href' => $this->url->link('design/custom_css', $t), 'children' => []] : null,
			$item('Image Dimension', 'setting/setting'),
			$item('Pages', 'catalog/information'),
			$item('Testimonials', $content, '&type=testimonial'),
			$item('Blog', $content, '&type=blog'),
			$item('Portfolio', $content, '&type=portfolio'),
			$item('Themes', 'marketplace/extension', '&type=theme'),
			$item('Homepage Layout', 'design/layout'),
			$item('Theme Editor', 'design/theme'),
			$item('Translations', 'design/translation')
		]);

		$menus[] = $group('menu-gmm-catalog', 'fa-solid fa-tags', 'Catalog', [
			$item('Categories', 'catalog/category'),
			$item('Products', 'catalog/product'),
			$item('Product Reviews', 'catalog/review'),
			$item('Import Export', 'extension/gmmfeatures/exporter'),
			$sub('Attributes', [$item('Attributes', 'catalog/attribute'), $item('Attribute Groups', 'catalog/attribute_group')]),
			$item('Options', 'catalog/option'),
			$item('Brand', 'catalog/manufacturer'),
			$item('Filters', 'catalog/filter'),
			$item('Downloads', 'catalog/download')
		]);

		$menus[] = $group('menu-gmm-orders', 'fa-solid fa-cart-shopping', 'All Orders', [
			$item('Orders', 'sale/order'),
			$item('Order Export', 'extension/gmmfeatures/exporter'),
			$item('Returns', 'sale/returns'),
			$item('Subscriptions', 'sale/subscription')
		]);

		$menus[] = $group('menu-gmm-customers', 'fa-regular fa-user', 'Customers', [
			$item('Customers', 'customer/customer'),
			$item('Customer Export', 'extension/gmmfeatures/exporter'),
			$item('Enquiries', 'extension/gmmfeatures/enquiry'),
			$item('Call & WhatsApp Chat', 'extension/gmmfeatures/module/gmmfeatures'),
			$item('Customer Groups', 'customer/customer_group'),
			$item('Customer Approvals', 'customer/customer_approval'),
			$item('Custom Fields', 'customer/custom_field'),
			$item('GDPR', 'customer/gdpr')
		]);

		$menus[] = $group('menu-gmm-discounts', 'fa-solid fa-share-nodes', 'Discounts', [
			$item('Coupons', 'marketing/coupon'),
			$item('Marketing', 'marketing/marketing'),
			$item('Affiliates', 'marketing/affiliate'),
			$item('Mail', 'marketing/contact')
		]);

		$menus[] = $single('menu-gmm-apps', 'fa-solid fa-circle-nodes', 'Apps', 'extension/gmmfeatures/apps');
		$menus[] = $single('menu-gmm-themes', 'fa-solid fa-palette', 'Themes', 'marketplace/extension', '&type=theme');
		$menus[] = $single('menu-gmm-useraccount', 'fa-solid fa-users', 'User Account', 'user/user');
		$menus[] = $single('menu-gmm-media', 'fa-regular fa-image', 'Media Gallery', 'extension/gmmfeatures/media');
		$menus[] = $single('menu-gmm-settings', 'fa-solid fa-gear', 'Settings', 'setting/setting');

		$menus[] = $group('menu-gmm-account', 'fa-regular fa-user', 'My Account', [
			$item('My Profile', 'user/profile'),
			['name' => 'Logout', 'href' => $this->url->link('common/logout', $t), 'children' => []]
		]);

		$data['menus'] = array_values(array_filter($menus));
	}
}
