<?php
// php tests/total.php [path to OpenCart 4.1 upload]
use Opencart\System\Engine\Registry;
use Opencart\Catalog\Model\Extension\OcnGifts\Total\OcnGifts;
use Opencart\Admin\Controller\Extension\OcnGifts\Total\OcnGifts as Editor;

$root = $argv[1] ?? dirname(__DIR__, 3) . '/upload';
foreach (['model', 'controller', 'registry'] as $class) require $root . '/system/engine/' . $class . '.php';
require $root . '/extension/opencart/catalog/model/total/tax.php';
$package = dirname(__DIR__) . '/ocn_gifts.ocmod/';
require $package . 'catalog/model/total/ocn_gifts.php';
require $package . 'admin/controller/total/ocn_gifts.php';
require $package . 'catalog/controller/event/offer.php';

function check(bool $ok, string $context): void {
	if (!$ok) throw new RuntimeException($context);
}

$r = new Registry();
$r->config = new class {
	public array $values = ['total_ocn_gifts_status' => 1, 'total_ocn_gifts_sort_order' => 2, 'total_ocn_gifts_gift_id' => 2, 'total_ocn_gifts_threshold' => 100];
	public function get(string $key): mixed { return $this->values[$key] ?? null; }
};
$r->session = (object)['data' => ['currency' => 'USD']];
$r->load = new class {
	public function model(string $route): void {}
	public function language(string $route): void {}
};
$r->language = new class {
	public array $strings;
	public function get(string $key): string { return $this->strings[$key] ?? $key; }
};
$r->model_catalog_product = new class {
	public function getProduct(int $id): array { return $id > 2 ? [] : ['status' => 1, 'minimum' => 1, 'quantity' => 5, 'name' => '<b>Demo</b>']; }
	public function getOptions(int $id): array { return []; }
};
$r->url = new class {
	public function link(string $route, string $args): string { return 'index.php?route=' . $route . '&' . $args; }
};
$r->currency = new class {
	public function format(float $amount, string $currency): string { return $amount . ' ' . $currency; }
};
$r->tax = new class {
	public function getRates(float $amount, int $class): array {
		return [
			['tax_rate_id' => $class, 'type' => 'P', 'amount' => $amount * ($class === 1 ? 0.1 : 0.2)],
			['tax_rate_id' => 3, 'type' => 'F', 'amount' => 1]
		];
	}
	public function getRateName(int $key): string { return (string)$key; }
};
$r->cart = new class {
	public array $items;
	public function getProducts(): array { return $this->items; }
	public function hasProducts(): bool { return (bool)$this->items; }
};

$a = ['product_id' => 1, 'price' => 100.0, 'quantity' => 1, 'minimum' => 1, 'tax_class_id' => 1, 'minimum_status' => true, 'stock_status' => true];
$b = ['product_id' => 2, 'price' => 20.0, 'quantity' => 2, 'tax_class_id' => 2] + $a;
$model = new OcnGifts($r);
$r->model_extension_ocn_gifts_total_ocn_gifts = $model;
$calculate = static function (array $items, array $extras = []) use ($r, $model): array {
	$r->cart->items = $items;
	$subtotal = array_sum(array_map(static fn(array $item): float => $item['price'] * $item['quantity'], $items));
	$rows = [['code' => 'sub_total', 'value' => $subtotal], ...$extras];
	$taxes = [1 => 10.0, 2 => 8.0, 3 => 1.0];
	$total = $subtotal;
	$model->getTotal($rows, $taxes, $total);
	$model->getTotal($rows, $taxes, $total);
	check($r->cart->items === $items, 'cart mutation');

	return [$subtotal - $total, $taxes, $rows, $total];
};
foreach (['ru-ru', 'en-gb'] as $lang) {
	$_ = [];
	require $package . 'catalog/language/' . $lang . '/total/ocn_gifts.php';
	$r->language->strings = $_;
	[$discount, $taxes, $rows, $amount] = $calculate([$a, $b]);
	check($discount === 20.0 && count($rows) === 2, 'discount or duplicate');
	check($taxes === [1 => 10.0, 2 => 4.0, 3 => 1.0], 'taxes');
	check($rows[1]['title'] === $_['text_ocn_gifts_discount'], 'translation');
	(new \Opencart\Catalog\Model\Extension\Opencart\Total\Tax($r))->getTotal($rows, $taxes, $amount);
	check(abs($amount - 135.0) < 0.0001, 'tax-inclusive total');

	$event = new \Opencart\Catalog\Controller\Extension\OcnGifts\Event\Offer($r);
	$route = 'checkout/cart';
	$view = ['content_top' => 'Keep'];
	$event->index($route, $view);
	check(str_starts_with($view['content_top'], 'Keep') && str_contains($view['content_top'], '&lt;b&gt;Demo') && !str_contains($view['content_top'], '<b>'), 'cart event');
	require $package . 'admin/language/' . $lang . '/total/ocn_gifts.php';
	check(str_starts_with($_['heading_title'], 'OCN: '), 'admin heading');
	$notice = (require $package . 'system/library/kit/notice.php')($lang);
	check(str_contains($notice, $lang === 'ru-ru' ? 'Вы используете это ПО на свой страх и риск. Автор не несёт никакой ответственности' : 'You use this software at your own risk. The author accepts no liability whatsoever.'), 'warning');
}
foreach (['stock_status' => false, 'minimum_status' => false, 'subscription' => ['plan' => 1], 'ocn_bundle' => 'manual', 'price' => 0, 'quantity' => 0] as $key => $value) {
	check(!$calculate([$a, [$key => $value] + $b])[0], $key);
}
check(!$calculate([$b])[0] && !$calculate([$a])[0], 'missing product');
foreach (['coupon', 'reward'] as $key) {
	$r->session->data[$key] = 1;
	check(!$calculate([$a, $b])[0], $key);
	unset($r->session->data[$key]);
}
check(!$calculate([$a, $b], [['code' => 'other', 'value' => -1]])[0], 'overlap');
check(!$calculate([$a, $b], [['code' => 'tax', 'value' => 3]])[0], 'late calculation');
$r->config->values['config_store_id'] = 1;
check(!$calculate([$a, $b])[0], 'other store');
unset($r->config->values['config_store_id']);
check(!$calculate([['price' => 99.99] + $a, $b])[0], 'threshold');
check(!$calculate([$a, ['option' => [1]] + $b])[0], 'paid options');
check(!$calculate([$a, ['minimum' => 2] + $b])[0], 'minimum quantities');
$editor = new Editor($r);
$method = new ReflectionMethod($editor, 'settings');
$settings = $r->config->values;
check($method->invoke($editor, $settings) == $settings, 'settings');
check(!$method->invoke($editor, ['total_ocn_gifts_threshold' => 0] + $settings), 'limit');
check(!$method->invoke($editor, ['total_ocn_gifts_gift_id' => 3] + $settings), 'invalid product');
check($method->invoke($editor, ['total_ocn_gifts_sort_order' => 99, 'config_name' => 'bad'] + $settings) == $settings, 'settings allowlist');
$r->config->values['total_ocn_gifts_status'] = 0;
check(!$calculate([$a, $b])[0], 'disabled');
echo "ocn_gifts totals, taxes, eligibility, settings, cart, RU/EN OK\n";
