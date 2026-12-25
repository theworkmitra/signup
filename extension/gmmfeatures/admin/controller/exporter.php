<?php
namespace Opencart\Admin\Controller\Extension\Gmmfeatures;
/**
 * CSV export for products, orders and customers + simple product CSV import.
 */
class Exporter extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$token = 'user_token=' . $this->session->data['user_token'];

		$this->document->setTitle('Import / Export');

		$data['heading_title'] = 'Import / Export';
		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = ['text' => 'Home', 'href' => $this->url->link('common/dashboard', $token)];
		$data['breadcrumbs'][] = ['text' => 'Import / Export', 'href' => $this->url->link('extension/gmmfeatures/exporter', $token)];

		$data['export_products'] = $this->url->link('extension/gmmfeatures/exporter.products', $token);
		$data['export_orders'] = $this->url->link('extension/gmmfeatures/exporter.orders', $token);
		$data['export_customers'] = $this->url->link('extension/gmmfeatures/exporter.customers', $token);
		$data['sample'] = $this->url->link('extension/gmmfeatures/exporter.sample', $token);
		$data['import'] = $this->url->link('extension/gmmfeatures/exporter.import', $token);

		$data['success'] = $this->session->data['gmm_success'] ?? '';
		$data['error'] = $this->session->data['gmm_error'] ?? '';
		unset($this->session->data['gmm_success'], $this->session->data['gmm_error']);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/gmmfeatures/exporter', $data));
	}

	private function csv(string $name, array $header, array $rows): void {
		$handle = fopen('php://temp', 'r+');

		fwrite($handle, "\xEF\xBB\xBF");
		fputcsv($handle, $header, ',', '"', '');

		foreach ($rows as $row) {
			$clean = [];

			foreach ($row as $cell) {
				$cell = html_entity_decode((string)$cell, ENT_QUOTES, 'UTF-8');

				// Stop spreadsheet formula injection
				if ($cell !== '' && strpos('=+-@', $cell[0]) !== false && !is_numeric($cell)) {
					$cell = "'" . $cell;
				}

				$clean[] = $cell;
			}

			fputcsv($handle, $clean, ',', '"', '');
		}

		rewind($handle);

		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="' . $name . '_' . date('Ymd_His') . '.csv"');
		$this->response->setOutput(stream_get_contents($handle));

		fclose($handle);
	}

	public function products(): void {
		$query = $this->db->query("SELECT p.`product_id`, pd.`name`, p.`model`, p.`sku`, p.`price`, p.`quantity`, p.`status`, p.`image`, p.`date_added` FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (p.`product_id` = pd.`product_id` AND pd.`language_id` = '" . (int)$this->config->get('config_language_id') . "') ORDER BY p.`product_id` ASC");

		$this->csv('products', ['product_id', 'name', 'model', 'sku', 'price', 'quantity', 'status', 'image', 'date_added'], $query->rows);
	}

	public function orders(): void {
		$query = $this->db->query("SELECT o.`order_id`, CONCAT(o.`invoice_prefix`, o.`invoice_no`) AS invoice, CONCAT(o.`firstname`, ' ', o.`lastname`) AS customer, o.`email`, o.`telephone`, o.`total`, o.`currency_code`, os.`name` AS status, o.`date_added` FROM `" . DB_PREFIX . "order` o LEFT JOIN `" . DB_PREFIX . "order_status` os ON (o.`order_status_id` = os.`order_status_id` AND os.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE o.`order_status_id` > '0' ORDER BY o.`order_id` DESC");

		$this->csv('orders', ['order_id', 'invoice', 'customer', 'email', 'telephone', 'total', 'currency', 'status', 'date_added'], $query->rows);
	}

	public function customers(): void {
		$query = $this->db->query("SELECT `customer_id`, `firstname`, `lastname`, `email`, `telephone`, `status`, `date_added` FROM `" . DB_PREFIX . "customer` ORDER BY `customer_id` ASC");

		$this->csv('customers', ['customer_id', 'firstname', 'lastname', 'email', 'telephone', 'status', 'date_added'], $query->rows);
	}

	public function sample(): void {
		$this->csv('products_sample', ['name', 'model', 'sku', 'price', 'quantity', 'status', 'description', 'image'], [
			['Sample Kurti', 'KRT-001', 'SKU-001', '799', '25', '1', 'Soft cotton printed kurti', ''],
			['Sample Saree', 'SAR-001', 'SKU-002', '1499', '10', '1', 'Silk saree with border', '']
		]);
	}

	public function import(): void {
		$redirect = $this->url->link('extension/gmmfeatures/exporter', 'user_token=' . $this->session->data['user_token']);

		if (!$this->user->hasPermission('modify', 'extension/gmmfeatures/exporter')) {
			$this->session->data['gmm_error'] = 'Warning: You do not have permission to import!';
			$this->response->redirect($redirect);
		}

		$file = $this->request->files['file'] ?? [];

		if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
			$this->session->data['gmm_error'] = 'Please choose a CSV file.';
			$this->response->redirect($redirect);
		}

		if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) != 'csv' || $file['size'] > 2097152) {
			$this->session->data['gmm_error'] = 'Only .csv files up to 2 MB are allowed.';
			$this->response->redirect($redirect);
		}

		$handle = fopen($file['tmp_name'], 'r');
		$header = fgetcsv($handle);

		if (!$header) {
			$this->session->data['gmm_error'] = 'The CSV file is empty.';
			$this->response->redirect($redirect);
		}

		$header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
		$header = array_map(fn($h) => strtolower(trim((string)$h)), $header);

		if (!in_array('name', $header) || !in_array('model', $header)) {
			$this->session->data['gmm_error'] = 'CSV must have at least the columns: name, model (see the sample file).';
			$this->response->redirect($redirect);
		}

		$this->load->model('catalog/product');

		$language_id = (int)$this->config->get('config_language_id');
		$added = 0;
		$skipped = 0;

		while (($line = fgetcsv($handle)) !== false && ($added + $skipped) < 200) {
			$row = [];

			foreach ($header as $i => $column) {
				$row[$column] = trim((string)($line[$i] ?? ''));
			}

			if ($row['name'] === '' || $row['model'] === '') {
				$skipped++;

				continue;
			}

			$product_id = $this->model_catalog_product->addProduct([
				'master_id'           => 0,
				'model'               => $row['model'],
				'location'            => '',
				'quantity'            => (int)($row['quantity'] ?? 0),
				'minimum'             => 1,
				'subtract'            => 1,
				'stock_status_id'     => 7,
				'date_available'      => date('Y-m-d'),
				'manufacturer_id'     => 0,
				'shipping'            => 1,
				'price'               => (float)($row['price'] ?? 0),
				'points'              => 0,
				'weight'              => 0,
				'weight_class_id'     => 1,
				'length'              => 0,
				'width'               => 0,
				'height'              => 0,
				'length_class_id'     => 1,
				'status'              => (int)($row['status'] ?? 1),
				'tax_class_id'        => 0,
				'sort_order'          => 0,
				'image'               => $row['image'] ?? '',
				'product_description' => [
					$language_id => [
						'name'             => $row['name'],
						'description'      => $row['description'] ?? '',
						'tag'              => '',
						'meta_title'       => $row['name'],
						'meta_description' => '',
						'meta_keyword'     => ''
					]
				],
				'product_store'       => [0]
			]);

			if (!empty($row['sku'])) {
				$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `sku` = '" . $this->db->escape($row['sku']) . "' WHERE `product_id` = '" . (int)$product_id . "'");
			}

			$added++;
		}

		fclose($handle);

		$this->session->data['gmm_success'] = 'Import finished: ' . $added . ' product(s) added, ' . $skipped . ' row(s) skipped.';
		$this->response->redirect($redirect);
	}
}
