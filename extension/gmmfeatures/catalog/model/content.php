<?php
namespace Opencart\Catalog\Model\Extension\Gmmfeatures;
class Content extends \Opencart\System\Engine\Model {
	private array $tables = ['testimonial' => 'gmm_testimonial', 'blog' => 'gmm_blog', 'portfolio' => 'gmm_portfolio'];

	public function getItems(string $type): array {
		if (!isset($this->tables[$type])) {
			return [];
		}

		return $this->db->query("SELECT * FROM `" . DB_PREFIX . $this->tables[$type] . "` WHERE `status` = '1' ORDER BY `sort_order` ASC, `id` DESC")->rows;
	}

	public function getItem(string $type, int $id): array {
		if (!isset($this->tables[$type])) {
			return [];
		}

		return $this->db->query("SELECT * FROM `" . DB_PREFIX . $this->tables[$type] . "` WHERE `id` = '" . (int)$id . "' AND `status` = '1'")->row;
	}

	public function addEnquiry(array $data): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "gmm_enquiry` SET `name` = '" . $this->db->escape((string)$data['name']) . "', `email` = '" . $this->db->escape((string)$data['email']) . "', `phone` = '" . $this->db->escape((string)$data['phone']) . "', `subject` = '" . $this->db->escape((string)$data['subject']) . "', `message` = '" . $this->db->escape((string)$data['message']) . "', `status` = '0', `date_added` = NOW()");
	}
}
