<?php
namespace Opencart\Admin\Model\Extension\Gmmfeatures;
class Content extends \Opencart\System\Engine\Model {
	public function types(): array {
		return [
			'testimonial' => [
				'table' => 'gmm_testimonial', 'heading' => 'Testimonials', 'title_field' => 'name',
				'fields' => [
					['name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => 1],
					['name' => 'designation', 'label' => 'Designation / City', 'type' => 'text', 'required' => 0],
					['name' => 'message', 'label' => 'Testimonial', 'type' => 'textarea', 'required' => 1],
					['name' => 'rating', 'label' => 'Rating (1-5)', 'type' => 'number', 'required' => 0],
					['name' => 'image', 'label' => 'Photo', 'type' => 'image', 'required' => 0]
				]
			],
			'blog' => [
				'table' => 'gmm_blog', 'heading' => 'Blog', 'title_field' => 'title',
				'fields' => [
					['name' => 'title', 'label' => 'Title', 'type' => 'text', 'required' => 1],
					['name' => 'short_description', 'label' => 'Short Description', 'type' => 'textarea', 'required' => 0],
					['name' => 'content', 'label' => 'Content (HTML allowed)', 'type' => 'textarea', 'required' => 1],
					['name' => 'image', 'label' => 'Image', 'type' => 'image', 'required' => 0]
				]
			],
			'portfolio' => [
				'table' => 'gmm_portfolio', 'heading' => 'Portfolio', 'title_field' => 'title',
				'fields' => [
					['name' => 'title', 'label' => 'Project Title', 'type' => 'text', 'required' => 1],
					['name' => 'category', 'label' => 'Category', 'type' => 'text', 'required' => 0],
					['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'required' => 0],
					['name' => 'link', 'label' => 'Project Link', 'type' => 'text', 'required' => 0],
					['name' => 'image', 'label' => 'Image', 'type' => 'image', 'required' => 1]
				]
			]
		];
	}

	private function table(string $type): string {
		$types = $this->types();

		return DB_PREFIX . $types[$type]['table'];
	}

	public function getItems(string $type): array {
		$query = $this->db->query("SELECT * FROM `" . $this->table($type) . "` ORDER BY `sort_order` ASC, `id` DESC");

		return $query->rows;
	}

	public function getItem(string $type, int $id): array {
		$query = $this->db->query("SELECT * FROM `" . $this->table($type) . "` WHERE `id` = '" . (int)$id . "'");

		return $query->row;
	}

	public function save(string $type, int $id, array $post): int {
		$types = $this->types();
		$set = [];

		foreach ($types[$type]['fields'] as $field) {
			$value = $post[$field['name']] ?? '';

			if ($field['type'] == 'number') {
				$set[] = "`" . $field['name'] . "` = '" . (int)$value . "'";
			} else {
				// Request data arrives html-encoded; store the real text.
				$set[] = "`" . $field['name'] . "` = '" . $this->db->escape(html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8')) . "'";
			}
		}

		$set[] = "`status` = '" . (int)($post['status'] ?? 0) . "'";
		$set[] = "`sort_order` = '" . (int)($post['sort_order'] ?? 0) . "'";

		if ($id) {
			$this->db->query("UPDATE `" . $this->table($type) . "` SET " . implode(', ', $set) . " WHERE `id` = '" . (int)$id . "'");

			return $id;
		}

		$this->db->query("INSERT INTO `" . $this->table($type) . "` SET " . implode(', ', $set) . ", `date_added` = NOW()");

		return $this->db->getLastId();
	}

	public function delete(string $type, int $id): void {
		$this->db->query("DELETE FROM `" . $this->table($type) . "` WHERE `id` = '" . (int)$id . "'");
	}

	public function getEnquiries(): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "gmm_enquiry` ORDER BY `id` DESC LIMIT 500")->rows;
	}

	public function deleteEnquiry(int $id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "gmm_enquiry` WHERE `id` = '" . (int)$id . "'");
	}

	public function readEnquiry(int $id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "gmm_enquiry` SET `status` = 1 WHERE `id` = '" . (int)$id . "'");
	}
}
