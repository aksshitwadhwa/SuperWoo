<?php
/** Reproduce WooCommerce quantity-update callback re-entry on the disposable candidate site. */
if (!defined('WP_CLI') || !WP_CLI || !defined('DB_NAME') || !in_array(DB_NAME, ['superwoo_phase14_candidate', 'superwoo_phase2_hpos'], true)
    || get_option('home') !== 'http://127.0.0.1:8770') {
    throw new RuntimeException('Quantity re-entry test is restricted to the disposable Phase 14 candidate site/database.');
}
if (class_exists('SuperWoo_Cart_Drawer', false)) {
    throw new RuntimeException('Run with --skip-plugins=SuperWoo so this test loads the current source.');
}
$root = dirname(__DIR__, 2);
require_once $root . '/includes/functions.php';
require_once $root . '/includes/class-bundle-offers.php';
require_once $root . '/includes/class-cart-drawer.php';
if (!defined('SUPERWOO_VERSION')) { define('SUPERWOO_VERSION', '1.6.35'); }
if (!defined('SUPERWOO_PATH')) { define('SUPERWOO_PATH', $root . '/'); }

final class SuperWoo_Quantity_Reentry_Json_Exit extends RuntimeException {}
final class SuperWoo_Quantity_Reentry_Drawer extends SuperWoo_Cart_Drawer {
    public function get_inner_html($include_cross_sells = true) { return '<p>Disposable cart fixture</p>'; }
}
final class SuperWoo_Quantity_Reentry_Session extends WC_Session_Handler {
    public function for_customer($id) {
        $this->_customer_id = $id;
        $this->_has_cookie = true;
        $this->_data = $this->get_session($id, []);
        return $this;
    }
}
add_filter('pre_option_superwoo_settings', static function () {
    return ['enable_cart_drawer' => true, 'enable_bundle_offers' => false, 'enable_multi_currency' => false];
});
add_filter('pre_option_pbi_bundle_rules', static function () { return []; });
add_filter('wp_doing_ajax', '__return_true');
add_filter('wp_die_ajax_handler', static function () {
    return static function () { throw new SuperWoo_Quantity_Reentry_Json_Exit(); };
});

$previous_cart = WC()->cart;
$previous_session = WC()->session;
$session_id = 'quantity_reentry_' . bin2hex(random_bytes(10));
WC()->session = (new SuperWoo_Quantity_Reentry_Session())->for_customer($session_id);
WC()->cart = new WC_Cart();
$product = new WC_Product_Simple();
$product->set_name('Synthetic quantity re-entry ' . bin2hex(random_bytes(4)));
$product->set_status('publish');
$product->set_virtual(true);
$product->set_tax_status('none');
$product->set_regular_price('100');
$product->set_price('100');
$product->save();
$other_product = new WC_Product_Simple();
$other_product->set_name('Synthetic unrelated callback add ' . bin2hex(random_bytes(4)));
$other_product->set_status('publish');
$other_product->set_virtual(true);
$other_product->set_tax_status('none');
$other_product->set_regular_price('50');
$other_product->set_price('50');
$other_product->save();
$reentry_count = 0;
$reentry_product_id = $product->get_id();
$reenter = static function ($cart_item_key, $quantity, $cart) use (&$reentry_count, &$reentry_product_id) {
    if ($reentry_count > 0) { return; }
    $reentry_count++;
    $cart->add_to_cart($reentry_product_id, 1);
};

try {
    $key = WC()->cart->add_to_cart($product->get_id(), 1);
    if (!$key) { throw new RuntimeException('Could not add synthetic product.'); }
    add_action('woocommerce_cart_item_set_quantity', $reenter, 10, 3);
    WC()->cart->set_quantity($key, 2, false);
    remove_action('woocommerce_cart_item_set_quantity', $reenter, 10);

    $actual = (int) WC()->cart->get_cart()[$key]['quantity'];
    if ($reentry_count !== 1 || $actual !== 3) {
        throw new RuntimeException(sprintf('Expected one recursive add and resulting quantity 3; observed count=%d quantity=%d.', $reentry_count, $actual));
    }
    $baseline_quantity = $actual;

    // Exercise the audited SuperWoo AJAX setter with the same callback. The
    // scoped validation guard must reject its recursive add while preserving
    // the requested quantity and matching WooCommerce totals.
    WC()->cart->empty_cart(false);
    $key = WC()->cart->add_to_cart($product->get_id(), 1);
    $reentry_count = 0;
    add_action('woocommerce_cart_item_set_quantity', $reenter, 10, 3);
    $_GET = [];
    $_POST = [
        'action' => 'superwoo_update_cart_item',
        'nonce' => wp_create_nonce('superwoo_cart_nonce'),
        'cart_item_key' => $key,
        'quantity' => 2,
    ];
    ob_start();
    try { (new SuperWoo_Quantity_Reentry_Drawer())->ajax_update_cart_item(); }
    catch (SuperWoo_Quantity_Reentry_Json_Exit $done) {}
    $response = json_decode(ob_get_clean(), true);
    remove_action('woocommerce_cart_item_set_quantity', $reenter, 10);
    $safe_quantity = (int) WC()->cart->get_cart()[$key]['quantity'];
    $safe_total = (float) WC()->cart->get_total('edit');
    if (empty($response['success']) || $reentry_count !== 1 || $safe_quantity !== 2 || abs($safe_total - 200) > 0.001) {
        throw new RuntimeException(sprintf('SuperWoo guarded setter failed: response=%s reentry=%d qty=%d total=%.2f.', wp_json_encode($response), $reentry_count, $safe_quantity, $safe_total));
    }

    // Guard scope must not suppress a third-party callback adding another item.
    WC()->cart->empty_cart(false);
    $key = WC()->cart->add_to_cart($product->get_id(), 1);
    $reentry_count = 0;
    $reentry_product_id = $other_product->get_id();
    add_action('woocommerce_cart_item_set_quantity', $reenter, 10, 3);
    WC()->cart->set_quantity($key, 2, false);
    remove_action('woocommerce_cart_item_set_quantity', $reenter, 10);
    $cart = WC()->cart->get_cart();
    $other_added = false;
    foreach ($cart as $item) {
        if ((int) ($item['product_id'] ?? 0) === $other_product->get_id() && (int) ($item['quantity'] ?? 0) === 1) {
            $other_added = true;
        }
    }
    if ($reentry_count !== 1 || !$other_added || (int) $cart[$key]['quantity'] !== 2) {
        throw new RuntimeException('Scoped quantity guard unexpectedly blocked an unrelated product add.');
    }
    printf("PASS: raw setter control quantity 1 -> 2 -> %d; guarded setter retained qty %d / total %.2f and allowed unrelated callback add\n", $baseline_quantity, $safe_quantity, $safe_total);
} finally {
    remove_action('woocommerce_cart_item_set_quantity', $reenter, 10);
    $product->delete(true);
    $other_product->delete(true);
    (new SuperWoo_Quantity_Reentry_Session())->delete_session($session_id);
    WC()->cart = $previous_cart;
    WC()->session = $previous_session;
}
