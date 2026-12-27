<?php
namespace Opencart\Catalog\Controller\Extension\OcnGifts\Event;

/** Render conditions, never a second calculation or a forced cart addition. */
class Offer extends \Opencart\System\Engine\Controller {
	public function index(string &$route, array &$data): void {
		if (!$this->cart->hasProducts() || ($this->config->get('config_customer_price') && !$this->customer->isLogged())) return;
		$this->load->model('extension/ocn_gifts/total/ocn_gifts');
		if (!$this->model_extension_ocn_gifts_total_ocn_gifts->available()) return;
		$this->load->model('catalog/product');
		$links = [];
		foreach (['gift_id'] as $field) {
			$id = (int)$this->config->get('total_ocn_gifts_' . $field);
			$product = $this->model_catalog_product->getProduct($id);
			if (!$product || (int)$product['quantity'] < (int)$product['minimum']) return;
			$url = $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $id);
			$links[] = '<a class="alert-link" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8', false) . '">' . htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8', false) . '</a>';
		}

		$this->load->language('extension/ocn_gifts/total/ocn_gifts');
		$amount = $this->currency->format((float)$this->config->get('total_ocn_gifts_threshold'), $this->session->data['currency']);
		$message = sprintf($this->language->get('text_ocn_gifts_offer'), htmlspecialchars((string)$amount, ENT_QUOTES, 'UTF-8', false), ...$links);
		$data['content_top'] = ($data['content_top'] ?? '') . '<aside class="alert alert-info" role="note">' . $message . '</aside>';
	}
}
