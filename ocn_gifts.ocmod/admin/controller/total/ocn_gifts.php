<?php
namespace Opencart\Admin\Controller\Extension\OcnGifts\Total;

class OcnGifts extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_gifts/total/ocn_gifts';
	private const KIT = 'extension/ocn_gifts/kit/';
	private const GROUP = 'total_ocn_gifts';
	private const HISTORY = ['type' => 'setting', 'group' => self::GROUP];
	private const PRODUCTS = ['gift_id'];
	private const VALUE = 'threshold';
	private const SORT = 2;

	public function install(): void {
		if (!$this->user->hasPermission('modify', 'extension/total')) return;

		$this->load->model(self::KIT . 'setup');
		$this->model_extension_ocn_gifts_kit_setup->install();
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('ocn_gifts_offer');
		$this->model_setting_event->addEvent([
			'code' => 'ocn_gifts_offer',
			'description' => 'OCN: Order gifts',
			'trigger' => 'catalog/view/checkout/cart/before',
			'action' => 'extension/ocn_gifts/event/offer',
			'status' => 1,
			'sort_order' => 50
		]);
	}

	public function uninstall(): void {
		if (!$this->user->hasPermission('modify', 'extension/total')) return;
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('ocn_gifts_offer');
		$this->load->model(self::KIT . 'setup');
		$this->model_extension_ocn_gifts_kit_setup->uninstall();
	}

	public function index(): void {
		$this->load->language(self::ROUTE);
		$this->load->language(self::KIT . 'settings_history');
		$this->document->setTitle($this->language->get('heading_title'));
		$token = 'user_token=' . $this->session->data['user_token'];
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=total');
		$data['save'] = $this->url->link(self::ROUTE . '.save', $token);
		$data['autocomplete'] = $this->url->link('catalog/product.autocomplete', $token);
		$data['can_modify'] = $this->user->hasPermission('modify', self::ROUTE);
		if ($data['can_modify']) {
			$this->load->model(self::KIT . 'setup');
			$this->model_extension_ocn_gifts_kit_setup->ensure();
		}

		$this->load->model('catalog/product');
		$data['products'] = [];
		foreach (self::PRODUCTS as $field) {
			$id = (int)$this->config->get(self::GROUP . '_' . $field);
			$product = $id ? $this->model_catalog_product->getProduct($id) : [];
			$data['products'][] = [
				'field' => $field, 'id' => $id, 'label' => $this->language->get('entry_' . $field),
				'name' => html_entity_decode($product['name'] ?? '', ENT_QUOTES, 'UTF-8')
			];
		}
		$data['status'] = (int)$this->config->get(self::GROUP . '_status');
		$data['amount'] = (float)($this->config->get(self::GROUP . '_' . self::VALUE) ?? 100);
		$data['currency_code'] = $this->config->get('config_currency');
		$this->load->model(self::KIT . 'version');
		$data['version_panel'] = $this->model_extension_ocn_gifts_kit_version->panel(self::ROUTE);
		$data['history_url'] = $this->url->link(self::ROUTE . '.settingsHistory', $token);
		$this->document->addStyle('../extension/ocn_gifts/admin/view/stylesheet/kit/settings-history.css');
		$data['ocn_notice'] = (require DIR_EXTENSION . 'ocn_gifts/system/library/kit/notice.php')((string)$this->config->get('config_language_admin'));
		foreach (['header', 'column_left', 'footer'] as $part) $data[$part] = $this->load->controller('common/' . $part);
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	public function release(): void {
		$this->load->model(self::KIT . 'version');
		$this->model_extension_ocn_gifts_kit_version->endpoint(self::ROUTE);
	}

	public function settingsHistory(): void {
		$this->load->language(self::ROUTE);
		$this->load->model(self::KIT . 'settings_history');
		$this->model_extension_ocn_gifts_kit_settings_history->handle('gifts', self::HISTORY + [
			'validate' => function (array $data): array {
				return !$data || $this->settings($data) == $data ? [] : [$this->language->get('error_rule')];
			}
		]);
	}

	public function save(): void {
		$this->load->language(self::ROUTE);
		$this->response->addHeader('Content-Type: application/json');
		if ($this->request->server['REQUEST_METHOD'] !== 'POST' || !$this->user->hasPermission('modify', self::ROUTE)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$settings = $this->settings($this->request->post)) {
			$json['error'] = $this->language->get('error_rule');
		} else {
			$this->load->model('setting/setting');
			$this->load->model(self::KIT . 'settings_history');
			$history = $this->model_extension_ocn_gifts_kit_settings_history;
			$before = $history->read('gifts', 0, self::HISTORY);
			$this->model_setting_setting->editSetting(self::GROUP, $settings);
			$history->record('gifts', 0, $before, self::HISTORY);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->setOutput(json_encode($json));
	}

	private function settings(array $input): array {
		$prefix = self::GROUP . '_';
		$status = $input[$prefix . 'status'] ?? '0';
		if (!in_array($status, [0, 1, '0', '1'], true)) return [];
		$settings = [$prefix . 'status' => (int)$status, $prefix . 'sort_order' => self::SORT];
		$value = $input[$prefix . self::VALUE] ?? '';
		if (!is_numeric($value) || !preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', (string)$value) || (float)$value < 0.01) return [];
		$settings[$prefix . self::VALUE] = (float)$value;

		$this->load->model('catalog/product');
		$ids = [];
		foreach (self::PRODUCTS as $field) {
			$id = filter_var($input[$prefix . $field] ?? '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
			if ($id === false) return [];
			if ($status) {
				if (!$id || isset($ids[$id])) return [];
				$product = $this->model_catalog_product->getProduct($id);
				if (empty($product['status'])) return [];
				if ((int)$product['minimum'] !== 1 || $this->model_catalog_product->getOptions($id)) return [];
			}
			$ids[$id] = true;
			$settings[$prefix . $field] = $id;
		}

		return $settings;
	}
}
