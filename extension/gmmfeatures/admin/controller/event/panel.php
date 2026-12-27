<?php
namespace Opencart\Admin\Controller\Extension\Gmmfeatures\Event;
/**
 * Commrz style panel: skin, header links, dashboard checklist, order status cards, support button.
 */
class Panel extends \Opencart\System\Engine\Controller {
	private function token(): string {
		return 'user_token=' . ($this->session->data['user_token'] ?? '');
	}

	private function inject(string $output, string $html): string {
		// put $html right after the page header block (breadcrumb) of a normal admin page
		$count = 0;
		$result = preg_replace_callback('~(</ol>\s*</div>\s*</div>\s*<div class="container-fluid">)~', fn($m) => $m[1] . $html, $output, 1, $count);

		return $count ? $result : $output;
	}

	public function skin(string &$route, array &$args): void {
		$this->document->addStyle('../extension/gmmfeatures/admin/view/stylesheet/commrz.css');
		$this->document->addScript('../extension/gmmfeatures/admin/view/javascript/commrz.js');
	}

	public function header(string &$route, array &$args, string &$output): void {
		if (empty($args['logged'])) {
			return;
		}

		$name = htmlspecialchars((string)$this->config->get('config_name') ?: 'Admin Panel', ENT_QUOTES, 'UTF-8');
		$wa = preg_replace('/\D/', '', (string)$this->config->get('module_gmmfeatures_whatsapp'));
		$help = $wa ? 'https://wa.me/' . $wa : 'https://docs.opencart.com';

		$links = '<li class="nav-item"><a href="' . HTTP_CATALOG . '" target="_blank" class="nav-link"><i class="fa-solid fa-laptop"></i> <span class="d-none d-md-inline">View Website</span></a></li>'
			. '<li class="nav-item"><a href="' . $help . '" target="_blank" rel="noopener" class="nav-link"><i class="fa-solid fa-circle-question"></i> <span class="d-none d-md-inline">Help &amp; Support</span></a></li>';

		$output = preg_replace_callback('~<li id="nav-notification"~', fn($m) => $links . $m[0], $output, 1);
		$output = preg_replace_callback('~(<a href="[^"]*" class="navbar-brand[^"]*">)<img[^>]*/>~', fn($m) => $m[1] . '<span class="gm-brand">' . $name . '</span>', $output, 1);

		if (defined('GMM_STATE') && defined('GMM_PAY_URL')) {
			$bar = '';
			$more = $this->url->link('extension/gmmfeatures/billing', $this->token());

			if (GMM_STATE === 'suspended') {
				$bar = '<div class="gm-bar"><span><i class="fa-solid fa-circle-info"></i> Your account is suspended <a href="' . $more . '">show more...</a></span><a href="' . GMM_PAY_URL . '" target="_blank" class="gm-bar-btn">Pay Now</a></div>';
			} elseif (defined('GMM_EXPIRES') && GMM_EXPIRES !== '') {
				$days = (int)floor((strtotime(GMM_EXPIRES) - strtotime(date('Y-m-d'))) / 86400);

				if ($days <= 7) {
					$bar = '<div class="gm-bar gm-bar-warn"><span><i class="fa-solid fa-triangle-exclamation"></i> Your plan ends in ' . max($days, 0) . ' day(s) <a href="' . $more . '">details</a></span><a href="' . GMM_PAY_URL . '" target="_blank" class="gm-bar-btn">Renew</a></div>';
				}
			}

			if ($bar !== '') {
				$output = preg_replace_callback('~(<body[^>]*>)~', fn($m) => $m[1] . $bar, $output, 1);
			}
		}
	}

	public function dashboard(string &$route, array &$args, string &$output): void {
		$t = $this->token();
		$q = fn(string $sql) => (int)$this->db->query($sql)->row['n'];
		$p = DB_PREFIX;

		$logo = (string)$this->config->get('config_logo');
		$payments = $q("SELECT COUNT(*) AS n FROM `{$p}extension` e INNER JOIN `{$p}setting` s ON (s.`key` = CONCAT('payment_', e.`code`, '_status') AND s.`value` = '1') WHERE e.`type` = 'payment'");
		$shipping = $q("SELECT COUNT(*) AS n FROM `{$p}extension` e INNER JOIN `{$p}setting` s ON (s.`key` = CONCAT('shipping_', e.`code`, '_status') AND s.`value` = '1') WHERE e.`type` = 'shipping'");
		$feeds = $q("SELECT COUNT(*) AS n FROM `{$p}extension` e INNER JOIN `{$p}setting` s ON (s.`key` = CONCAT('feed_', e.`code`, '_status') AND s.`value` = '1') WHERE e.`type` = 'feed'");

		$steps = [
			['Upload Your Logo', 'Upload', $logo && is_file(DIR_IMAGE . $logo), $this->url->link('setting/setting', $t)],
			['Design Your Website', 'Design', !in_array((string)$this->config->get('config_theme'), ['', 'basic']), $this->url->link('marketplace/extension', $t . '&type=theme')],
			['Add Your Products', 'Add Products', $q("SELECT COUNT(*) AS n FROM `{$p}product`") > 0, $this->url->link('catalog/product.form', $t)],
			['Add Your Pages', 'Click Here', $q("SELECT COUNT(*) AS n FROM `{$p}information`") > 0, $this->url->link('catalog/information.form', $t)],
			['Set up payment method', 'Click Here', $payments > 0, $this->url->link('marketplace/extension', $t . '&type=payment')],
			['Set up shipping method', 'Click Here', $shipping > 0, $this->url->link('marketplace/extension', $t . '&type=shipping')],
			['Link Social Pages', 'Link Pages', (bool)$this->config->get('module_gmmfeatures_whatsapp'), $this->url->link('extension/gmmfeatures/module/gmmfeatures', $t)],
			['Update Meta Detail', 'Click Here', (string)$this->config->get('config_meta_description') !== '', $this->url->link('setting/setting', $t)],
			['Get Your Website on Google', 'Setup', $feeds > 0, $this->url->link('marketplace/extension', $t . '&type=feed')]
		];

		$done = 0;
		$rows = '';

		foreach ($steps as $step) {
			$done += $step[2] ? 1 : 0;
			$rows .= '<div class="gm-step' . ($step[2] ? ' is-done' : '') . '"><span>' . ($step[2] ? '<i class="fa-solid fa-circle-check"></i> ' : '') . $step[0] . '</span><a href="' . $step[3] . '" class="gm-pill">' . ($step[2] ? 'Edit' : $step[1]) . '</a></div>';
		}

		$store = htmlspecialchars((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
		$user = htmlspecialchars($this->user->getUserName(), ENT_QUOTES, 'UTF-8');

		$html = '<div class="gm-welcome"><h2><i class="fa-solid fa-angles-right"></i> Welcome ' . $user . ' (' . $store . ')</h2></div>'
			. '<div class="card gm-setup"><div class="card-body"><h3>Let\'s set up your website <small>' . $done . ' / ' . count($steps) . ' done</small></h3>'
			. '<div class="progress mb-3" style="height:8px"><div class="progress-bar" style="width:' . round($done * 100 / count($steps)) . '%"></div></div>' . $rows . '</div></div>';

		$output = $this->inject($output, $html);
	}

	public function orders(string &$route, array &$args, string &$output): void {
		$t = $this->token();
		$p = DB_PREFIX;
		$lang = (int)$this->config->get('config_language_id');

		$map = [
			['All Orders', 'fa-file-lines', 'gm-os-all', []],
			['Active Orders', 'fa-clock', 'gm-os-active', ['Pending', 'Processing']],
			['In Transit', 'fa-truck', 'gm-os-transit', ['Processed']],
			['Shipped', 'fa-box', 'gm-os-shipped', ['Shipped']],
			['Delivered', 'fa-circle-check', 'gm-os-delivered', ['Complete']],
			['Failed', 'fa-circle-xmark', 'gm-os-failed', ['Canceled', 'Denied', 'Expired', 'Failed', 'Voided', 'Refunded', 'Reversed', 'Chargeback', 'Canceled Reversal']]
		];

		$statuses = [];

		foreach ($this->db->query("SELECT `order_status_id`, `name` FROM `{$p}order_status` WHERE `language_id` = '" . $lang . "'")->rows as $row) {
			$statuses[$row['name']] = (int)$row['order_status_id'];
		}

		$cards = '';

		foreach ($map as $card) {
			$ids = [];

			foreach ($card[3] as $name) {
				if (isset($statuses[$name])) {
					$ids[] = $statuses[$name];
				}
			}

			if ($card[3] && !$ids) {
				continue;
			}

			$where = $ids ? "`order_status_id` IN (" . implode(',', $ids) . ")" : "`order_status_id` > '0'";
			$count = (int)$this->db->query("SELECT COUNT(*) AS n FROM `{$p}order` WHERE " . $where)->row['n'];
			$link = $this->url->link('sale/order', $t . ($ids ? '&filter_order_status_id=' . $ids[0] : ''));

			$cards .= '<a href="' . $link . '" class="gm-os ' . $card[2] . '"><i class="fa-solid ' . $card[1] . '"></i> <b>' . $card[0] . '</b><span>' . $count . '</span></a>';
		}

		$output = $this->inject($output, '<div class="gm-ostats">' . $cards . '</div>');
	}

	public function footer(string &$route, array &$args, string &$output): void {
		if (!isset($this->session->data['user_token'])) {
			return;
		}

		$wa = preg_replace('/\D/', '', (string)$this->config->get('module_gmmfeatures_whatsapp'));

		if (!$wa) {
			return;
		}

		$html = '<a href="https://wa.me/' . $wa . '?text=' . rawurlencode('Hello, I need help with my store panel.') . '" target="_blank" rel="noopener" class="gm-wa" title="Help & Support"><i class="fa-brands fa-whatsapp"></i></a>';
		$pos = strripos($output, '</body>');

		$output = $pos !== false ? substr($output, 0, $pos) . $html . substr($output, $pos) : $output . $html;
	}
}
