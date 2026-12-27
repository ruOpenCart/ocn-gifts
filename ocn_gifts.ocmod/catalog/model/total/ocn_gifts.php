<?php
namespace Opencart\Catalog\Model\Extension\OcnGifts\Total;

/** Order total only. Never changes a cart line or a stock balance. */
class OcnGifts extends \Opencart\System\Engine\Model {
	private const GROUP = 'total_ocn_gifts_';

	public function available(): bool {
		return (int)$this->config->get(self::GROUP . 'status') === 1
			&& !(int)$this->config->get('config_store_id')
			&& !isset($this->session->data['coupon']) && empty($this->session->data['reward']);
	}

	public function getTotal(array &$totals, array &$taxes, float &$total): void {
		if (!$this->available() || !is_finite($total) || $total <= 0) return;

		// Run after subtotal, before taxes. A previous discount wins, including
		// discounts produced by a theme, this total or another promotion.
		$subtotal = 0.0;
		foreach ($totals as $row) {
			if ($row['value'] < 0 || in_array($row['code'], ['tax', 'total'], true)) return;
			if ($row['code'] === 'sub_total') $subtotal = (float)$row['value'];
		}
		if ($subtotal <= 0) return;

		$parts = $this->discounts($this->cart->getProducts());
		$amount = array_sum(array_column($parts, 'amount'));
		if (!is_finite($amount) || $amount <= 0 || $amount >= min($subtotal, $total)) return;

		foreach ($parts as $part) {
			foreach ($this->tax->getRates($part['amount'], $part['class']) as $rate) {
				$id = $rate['tax_rate_id'];
				if ($rate['type'] === 'P' && isset($taxes[$id])) {
					$taxes[$id] = max(0.0, $taxes[$id] - $rate['amount']);
				}
			}
		}

		$this->load->language('extension/ocn_gifts/total/ocn_gifts');
		$totals[] = [
			'extension' => 'ocn_gifts',
			'code' => 'ocn_gifts',
			'title' => $this->language->get('text_ocn_gifts_discount'),
			'value' => -$amount,
			'sort_order' => (int)$this->config->get(self::GROUP . 'sort_order')
		];
		$total -= $amount;
	}

	private function discounts(array $products): array {
		$gift = (int)$this->config->get(self::GROUP . 'gift_id');
		$threshold = (float)$this->config->get(self::GROUP . 'threshold');
		if ($gift < 1 || $threshold < 0.01 || !is_finite($threshold)) return [];

		$paid = 0.0;
		$candidate = null;
		foreach ($products as $line) {
			if (!$this->eligible($line)) continue;
			if ((int)$line['product_id'] !== $gift) {
				$paid += $line['price'] * $line['quantity'];
			} elseif (empty($line['option']) && (int)$line['minimum'] === 1 && (!$candidate || $line['price'] < $candidate['price'])) {
				$candidate = $line;
			}
		}
		if (!$candidate || round($paid, 4) < $threshold) return [];

		return [['amount' => round($candidate['price'], 4), 'class' => (int)$candidate['tax_class_id']]];
	}

	private function eligible(array $line): bool {
		return !empty($line['stock_status']) && !empty($line['minimum_status'])
			&& empty($line['ocn_bundle']) && empty($line['subscription'])
			&& (int)$line['quantity'] > 0 && is_finite((float)$line['price']) && $line['price'] > 0;
	}
}
