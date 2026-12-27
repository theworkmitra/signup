<?php
namespace Opencart\Admin\Model\Extension\Gmmfeatures;
class Setup extends \Opencart\System\Engine\Model {
	public function install(): void {
		$p = DB_PREFIX;

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . $p . "gmm_testimonial` (
			`id` INT(11) NOT NULL AUTO_INCREMENT, `name` VARCHAR(128) NOT NULL, `designation` VARCHAR(128) NOT NULL DEFAULT '',
			`message` TEXT NOT NULL, `rating` INT(11) NOT NULL DEFAULT 5, `image` VARCHAR(255) NOT NULL DEFAULT '',
			`status` TINYINT(1) NOT NULL DEFAULT 1, `sort_order` INT(11) NOT NULL DEFAULT 0, `date_added` DATETIME NOT NULL,
			PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . $p . "gmm_blog` (
			`id` INT(11) NOT NULL AUTO_INCREMENT, `title` VARCHAR(255) NOT NULL, `short_description` TEXT NOT NULL,
			`content` MEDIUMTEXT NOT NULL, `image` VARCHAR(255) NOT NULL DEFAULT '',
			`status` TINYINT(1) NOT NULL DEFAULT 1, `sort_order` INT(11) NOT NULL DEFAULT 0, `date_added` DATETIME NOT NULL,
			PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . $p . "gmm_portfolio` (
			`id` INT(11) NOT NULL AUTO_INCREMENT, `title` VARCHAR(255) NOT NULL, `category` VARCHAR(128) NOT NULL DEFAULT '',
			`description` TEXT NOT NULL, `link` VARCHAR(255) NOT NULL DEFAULT '', `image` VARCHAR(255) NOT NULL DEFAULT '',
			`status` TINYINT(1) NOT NULL DEFAULT 1, `sort_order` INT(11) NOT NULL DEFAULT 0, `date_added` DATETIME NOT NULL,
			PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . $p . "gmm_enquiry` (
			`id` INT(11) NOT NULL AUTO_INCREMENT, `name` VARCHAR(128) NOT NULL, `email` VARCHAR(128) NOT NULL,
			`phone` VARCHAR(32) NOT NULL DEFAULT '', `subject` VARCHAR(255) NOT NULL DEFAULT '', `message` TEXT NOT NULL,
			`status` TINYINT(1) NOT NULL DEFAULT 0, `date_added` DATETIME NOT NULL,
			PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

		$this->load->model('setting/event');

		$events = [
			['gmmfeatures_menu',   'GMM Features sidebar menu',    'admin/view/common/column_left/before', 'extension/gmmfeatures/event/menu'],
			['gmmfeatures_button', 'GMM Features WhatsApp button', 'catalog/view/common/footer/after',     'extension/gmmfeatures/event/button.footer'],
			['gmmfeatures_skin',   'GMM panel skin',               'admin/controller/common/header/before', 'extension/gmmfeatures/event/panel.skin'],
			['gmmfeatures_header', 'GMM panel header links',       'admin/view/common/header/after',        'extension/gmmfeatures/event/panel.header'],
			['gmmfeatures_dash',   'GMM panel dashboard checklist','admin/view/common/dashboard/after',     'extension/gmmfeatures/event/panel.dashboard'],
			['gmmfeatures_orders', 'GMM panel order status cards', 'admin/view/sale/order/after',           'extension/gmmfeatures/event/panel.orders'],
			['gmmfeatures_foot',   'GMM panel support button',     'admin/view/common/footer/after',        'extension/gmmfeatures/event/panel.footer'],
			['gmmfeatures_sso',    'GMM one-click panel login',    'admin/controller/common/login/before',  'extension/gmmfeatures/event/sso']
		];

		foreach ($events as $event) {
			if (!$this->model_setting_event->getEventByCode($event[0])) {
				$this->model_setting_event->addEvent([
					'code'        => $event[0],
					'description' => $event[1],
					'trigger'     => $event[2],
					'action'      => $event[3],
					'status'      => 1,
					'sort_order'  => 1
				]);
			}
		}
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('gmmfeatures_menu');
		$this->model_setting_event->deleteEventByCode('gmmfeatures_button');
		foreach (['skin', 'header', 'dash', 'orders', 'foot', 'sso'] as $code) {
			$this->model_setting_event->deleteEventByCode('gmmfeatures_' . $code);
		}
		// Tables are kept on purpose so no content is lost.
	}
}
