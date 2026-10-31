<?php
/** Run four Offers/Smart Cart ownership combinations on a disposable WooCommerce site. */
if (!defined('WP_CLI') || !WP_CLI || !defined('DB_NAME') || !in_array(DB_NAME, ['superwoo_phase14_candidate', 'superwoo_phase2_hpos'], true)
    || get_option('home') !== 'http://127.0.0.1:8770') {
    throw new RuntimeException('Module isolation test is restricted to the disposable Phase 14 candidate site/database.');
}
if (class_exists('SuperWoo_Cart_Drawer', false) || class_exists('SuperWoo_Bundle_Offers', false)) {
    throw new RuntimeException('Run with --skip-plugins=SuperWoo so this test loads the current source.');
}

$root = dirname(__DIR__, 2);
require_once $root . '/includes/functions.php';
require_once $root . '/includes/class-bundle-offers.php';
require_once $root . '/includes/class-cart-drawer.php';
if (!defined('SUPERWOO_VERSION')) { define('SUPERWOO_VERSION', '1.6.35'); }
if (!defined('SUPERWOO_PATH')) { define('SUPERWOO_PATH', $root . '/'); }

final class SuperWoo_Module_Isolation_Json_Exit extends RuntimeException {}
final class SuperWoo_Module_Isolation_Drawer extends SuperWoo_Cart_Drawer {
    public function get_inner_html($include_cross_sells = true) { return '<p>Disposable cart fixture</p>'; }
}
final class SuperWoo_Module_Isolation_Session extends WC_Session_Handler {
    public function for_customer($id) {
        $this->_customer_id = $id;
        $this->_has_cookie = true;
        $this->_data = $this->get_session($id, []);
        return $this;
    }
}

$offers_enabled = '1' === getenv('SUPERWOO_ISOLATION_OFFERS');
$drawer_enabled = '1' === getenv('SUPERWOO_ISOLATION_DRAWER');
$state = [
    'settings' => [
        'enable_bundle_offers' => $offers_enabled,
        'enable_cart_drawer' => $drawer_enabled,
        'enable_multi_currency' => false,
        'enable_add_to_cart_diagnostics' => false,
    ],
];
add_filter('pre_option_superwoo_settings', static function () use (&$state) { return $state['settings']; });
add_filter('pre_option_pbi_bundle_rules', static function () use ($offers_enabled) {
    return $offers_enabled ? [[
        'id' => 'module-isolation-ten', 'title' => 'Module isolation 10%', 'enabled' => true,
        'priority' => 1, 'offer_type' => 'price_discount', 'applies_to' => 'global',
        'min_amount' => 0, 'max_amount' => 0, 'discount' => 10,
    ]] : [];
});
add_filter('pre_option_woocommerce_currency', static function () { return 'INR'; });
add_filter('pre_option_woocommerce_price_num_decimals', static function () { return 2; });
add_filter('wp_doing_ajax', '__return_true');
add_filter('wp_die_ajax_handler', static function () {
    return static function () { throw new SuperWoo_Module_Isolation_Json_Exit(); };
});

$old_cart = WC()->cart;
$old_session = WC()->session;
$session_id = 'module_iso_' . bin2hex(random_bytes(10));
WC()->session = (new SuperWoo_Module_Isolation_Session())->for_customer($session_id);
WC()->cart = new WC_Cart();
$product = new WC_Product_Simple();
$product->set_name('Synthetic module isolation ' . bin2hex(random_bytes(4)));
$product->set_status('publish');
$product->set_virtual(true);
$product->set_tax_status('none');
$product->set_regular_price('100');
$product->set_price('100');
$product->save();

try {
    $offers = new SuperWoo_Bundle_Offers();
    $offers->hooks();
    $drawer = new SuperWoo_Module_Isolation_Drawer();
    $drawer->hooks();

    if ($drawer_enabled) {
        $_GET = [];
        $_POST = [
            'action' => 'superwoo_add_product_to_cart',
            'nonce' => wp_create_nonce('superwoo_cart_nonce'),
            'product_id' => $product->get_id(),
            'quantity' => 1,
            'superwoo_action_id' => 'isolation-' . bin2hex(random_bytes(6)),
        ];
        ob_start();
        try { $drawer->ajax_add_product_to_cart(); }
        catch (SuperWoo_Module_Isolation_Json_Exit $done) {}
        $response = json_decode(ob_get_clean(), true);
        if (empty($response['success'])) {
            throw new RuntimeException('Drawer AJAX add failed: ' . wp_json_encode($response));
        }
    } else {
        if (!WC()->cart->add_to_cart($product->get_id(), 1)) {
            throw new RuntimeException('WooCommerce control add failed.');
        }
        WC()->cart->calculate_totals();
    }

    $expected_total = $offers_enabled ? 90.0 : 100.0;
    $actual_total = (float) WC()->cart->get_total('edit');
    if (abs($actual_total - $expected_total) > 0.001) {
        throw new RuntimeException(sprintf('Expected total %.2f, got %.2f.', $expected_total, $actual_total));
    }
    $contents = WC()->cart->get_cart();
    if (count($contents) !== 1 || (int) reset($contents)['product_id'] !== $product->get_id()) {
        throw new RuntimeException('Cart contents differ from the single synthetic customer add.');
    }

    printf(
        "PASS: offers=%s drawer=%s total=%.2f item_count=%d add_path=%s\n",
        $offers_enabled ? 'on' : 'off',
        $drawer_enabled ? 'on' : 'off',
        $actual_total,
        count($contents),
        $drawer_enabled ? 'SuperWoo AJAX' : 'WooCommerce core'
    );
} finally {
    $product->delete(true);
    (new SuperWoo_Module_Isolation_Session())->delete_session($session_id);
    WC()->cart = $old_cart;
    WC()->session = $old_session;
}
