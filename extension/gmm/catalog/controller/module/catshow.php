<?php
namespace Opencart\Catalog\Controller\Extension\Gmm\Module;
class Catshow extends \Opencart\System\Engine\Controller {
	public function index(): string {
		return (string)$this->load->controller('common/gmm_catshow');
	}
}
