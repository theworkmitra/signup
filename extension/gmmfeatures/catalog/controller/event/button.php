<?php
namespace Opencart\Catalog\Controller\Extension\Gmmfeatures\Event;
/**
 * Adds floating WhatsApp / Call / Enquiry buttons to every storefront page.
 * Runs after the footer view is rendered.
 */
class Button extends \Opencart\System\Engine\Controller {
	public function footer(string &$route, array &$args, string &$output): void {
		if (!$this->config->get('module_gmmfeatures_status')) {
			return;
		}

		$wa = preg_replace('/\D/', '', (string)$this->config->get('module_gmmfeatures_whatsapp'));
		$call = preg_replace('/[^\d+]/', '', (string)$this->config->get('module_gmmfeatures_call'));
		$side = ($this->config->get('module_gmmfeatures_position') == 'left') ? 'left' : 'right';
		$text = rawurlencode(html_entity_decode((string)$this->config->get('module_gmmfeatures_wa_text'), ENT_QUOTES, 'UTF-8'));

		$buttons = '';

		if ($wa) {
			$buttons .= '<a href="https://wa.me/' . $wa . '?text=' . $text . '" target="_blank" rel="noopener" title="WhatsApp" style="background:#25d366;">&#128172;</a>';
		}

		if ($call) {
			$buttons .= '<a href="tel:' . $call . '" title="Call us" style="background:#2563eb;">&#128222;</a>';
		}

		if ($this->config->get('module_gmmfeatures_enquiry')) {
			$buttons .= '<a href="' . $this->url->link('extension/gmmfeatures/enquiry', 'language=' . $this->config->get('config_language')) . '" title="Enquiry" style="background:#0f172a;">&#9993;</a>';
		}

		if (!$buttons) {
			return;
		}

		$html = '<style>#gmm-float{position:fixed;bottom:20px;' . $side . ':16px;z-index:9999;display:flex;flex-direction:column;gap:10px}'
			. '#gmm-float a{width:50px;height:50px;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-size:24px;text-decoration:none;box-shadow:0 3px 10px rgba(0,0,0,.3)}'
			. '#gmm-float a:hover{transform:scale(1.08)}</style><div id="gmm-float">' . $buttons . '</div>';

		$pos = strripos($output, '</body>');

		if ($pos !== false) {
			$output = substr($output, 0, $pos) . $html . substr($output, $pos);
		} else {
			$output .= $html;
		}
	}
}
