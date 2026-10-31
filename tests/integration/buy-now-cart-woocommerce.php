<?php
/** Cart/session-only integration test. No gateway, checkout submission or order creation. */
if (!defined('WP_CLI') || !WP_CLI || !defined('DB_NAME') || !in_array(DB_NAME, ['superwoo_phase14_candidate', 'superwoo_phase2_hpos'], true)
    || get_option('home') !== 'http://127.0.0.1:8770') {
    throw new RuntimeException('Restricted to the disposable Phase 14 candidate site/database.');
}
if (class_exists('SuperWoo_Buy_Now_Cart', false)) {
    throw new RuntimeException('Run with --skip-plugins=SuperWoo so this test loads the current source.');
}
require_once dirname(__DIR__, 2) . '/includes/class-buy-now-cart.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';

// Explicit session identities replace HTTP cookies for this CLI test. Storage,
// serialization, cart hydration, products and cart hooks are real WooCommerce.
class SuperWoo_Test_Buy_Now_Session extends WC_Session_Handler {
    public function for_customer($id) {
        $this->_customer_id = $id;
        $this->_has_cookie = true;
        $this->_data = $this->get_session($id, []);
        return $this;
    }
}
class SuperWoo_Test_Json_Exit extends RuntimeException {}
add_filter('wp_doing_ajax', '__return_true');
add_filter('wp_die_ajax_handler', static function () {
    return static function () { throw new SuperWoo_Test_Json_Exit(); };
});
$snapshot_call = static function ($module) {
    $_POST['nonce'] = wp_create_nonce('superwoo_buy_now_snapshot');
    ob_start();
    try { $module->ajax_snapshot_cart(); } catch (SuperWoo_Test_Json_Exit $done) {}
    return json_decode(ob_get_clean(), true);
};
$checks = 0;
$buy_now_enabled = true;
add_filter('pre_option_superwoo_settings', static function () use (&$buy_now_enabled) {
    return ['enable_buy_now_cart_preservation' => $buy_now_enabled];
});
$expect = static function ($passed, $message) use (&$checks) {
    $checks++;
    if (!$passed) { throw new RuntimeException($message); }
};
$products = [];
$sessions = [];
$saved_cart = WC()->cart;
$saved_session = WC()->session;
$module = new SuperWoo_Buy_Now_Cart();
$module->hooks();
try {
    foreach ([['Original A', 125], ['Original B', 349], ['Buy Now only', 777]] as [$name, $price]) {
        $product = new WC_Product_Simple();
        $product->set_name('Synthetic cart recovery ' . $name);
        $product->set_status('publish');
        $product->set_virtual(true);
        $product->set_tax_status('none');
        $product->set_regular_price((string) $price);
        $product->save();
        $products[] = $product;
    }
    foreach ([false, true] as $empty_original) {
        $id = 't_' . bin2hex(random_bytes(12));
        $sessions[] = $id;
        WC()->session = (new SuperWoo_Test_Buy_Now_Session())->for_customer($id);
        WC()->cart = new WC_Cart();
        if (!$empty_original) {
            WC()->cart->add_to_cart($products[0]->get_id(), 2);
            WC()->cart->add_to_cart($products[1]->get_id(), 1);
        }
        WC()->cart->calculate_totals();
        WC()->cart->set_session();
        $original = WC()->cart->get_cart_for_session();
        $reply = $snapshot_call($module);
        $expect(!empty($reply['success']), 'snapshot endpoint did not acknowledge the real session');

        // Check the actual DB row before any WordPress shutdown save occurs.
        global $wpdb;
        $row = $wpdb->get_var($wpdb->prepare("SELECT session_value FROM {$wpdb->prefix}woocommerce_sessions WHERE session_key = %s", $id));
        $stored = maybe_unserialize($row);
        $expect(is_array($stored) && isset($stored['superwoo_buy_now_saved_cart_v1']), 'recovery was not written to the database before the response');

        // A fresh session object represents the next request, not the original
        // in-memory object that the former unit-only test suite reused.
        WC()->session = (new SuperWoo_Test_Buy_Now_Session())->for_customer($id);
        WC()->cart->get_cart_from_session();
        $request = new WP_REST_Request('POST', '/1cc/v1/order/create');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
        $request->set_param('pdpCheckout', true);
        $request->set_param('productId', $products[2]->get_id());
        $request->set_param('quantity', 1);
        $module->remember_before_razorpay_request(null, $request, $request->get_route(), []);
        $expect(null === $module->prepare_razorpay_order(null, $request, $request->get_route(), []), 'temporary product preparation failed');
        $contents = WC()->cart->get_cart();
        $expect(count($contents) === 1 && (int) reset($contents)['product_id'] === $products[2]->get_id(), 'temporary Buy Now cart contained original products');
        $response = (object) ['synthetic_cart_callback' => true];
        $expect($module->restore_after_razorpay_request($response, [], $request) === $response, 'gateway response was altered');
        $expect(array_keys(WC()->cart->get_cart()) === array_keys($original), 'original cart keys were not restored');
        $expect(array_column(WC()->cart->get_cart(), 'quantity') === array_column($original, 'quantity'), 'original quantities were not restored');

        // A passive cart read must retain recovery for a later callback.
        $read = new WP_REST_Request('GET', '/wc/store/v1/cart');
        $module->restore_before_regular_cart_api(null, $read, $read->get_route(), []);
        $expect(is_array(WC()->session->get('superwoo_buy_now_saved_cart_v1')), 'background read cleared the recovery copy');
        $module->remember_before_razorpay_request(null, $request, $request->get_route(), []);
        WC()->session->__unset('superwoo_buy_now_saved_cart_v1');
        WC()->cart->empty_cart(false);
        WC()->cart->add_to_cart($products[2]->get_id(), 1);
        $module->restore_after_razorpay_request($response, [], $request);
        $expect(array_keys(WC()->cart->get_cart()) === array_keys($original), 'later gateway callback lost the original cart');

        // Returning to normal shopping and editing must not resurrect an old
        // snapshot over a legitimate new line on the next Buy Now attempt.
        $expect(apply_filters('woocommerce_add_to_cart_validation', true, $products[0]->get_id(), 1), 'normal add validation was blocked');
        WC()->cart->add_to_cart($products[0]->get_id(), 1);
        $expect(null === WC()->session->get('superwoo_buy_now_saved_cart_v1'), 'normal add did not finish recovery');
        WC()->cart->set_session();
        $edited = WC()->cart->get_cart_for_session();
        $reply = $snapshot_call($module);
        $expect(!empty($reply['success']) && WC()->session->get('superwoo_buy_now_saved_cart_v1')['cart'] === $edited, 'next Buy Now omitted a legitimate cart edit');
        $expect(SuperWoo_Buy_Now_Cart::restore_pending(), 'edited original could not be restored');
    }

    // Model two independent PHP requests for one Woo session. Request A has
    // prepared the temporary gateway cart; request B restores the original,
    // adds a legitimate item, and commits it before A's gateway response.
    $race_id = 't_' . bin2hex(random_bytes(12));
    $sessions[] = $race_id;
    WC()->session = (new SuperWoo_Test_Buy_Now_Session())->for_customer($race_id);
    WC()->cart = new WC_Cart();
    WC()->cart->add_to_cart($products[0]->get_id(), 1);
    WC()->cart->calculate_totals();
    WC()->cart->set_session();
    $race_original = WC()->cart->get_cart_for_session();
    $expect(!empty($snapshot_call($module)['success']), 'concurrency fixture did not save the original cart');
    $request_a_session = WC()->session;
    $request_a_cart = WC()->cart;
    $request_a = new SuperWoo_Buy_Now_Cart();
    $gateway_request = new WP_REST_Request('POST', '/1cc/v1/order/create');
    $gateway_request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
    $gateway_request->set_param('pdpCheckout', true);
    $gateway_request->set_param('productId', $products[2]->get_id());
    $gateway_request->set_param('quantity', 1);
    $request_a->remember_before_razorpay_request(null, $gateway_request, $gateway_request->get_route(), []);
    $expect(null === $request_a->prepare_razorpay_order(null, $gateway_request, $gateway_request->get_route(), []), 'request A did not prepare the isolated Buy Now cart');

    WC()->session = (new SuperWoo_Test_Buy_Now_Session())->for_customer($race_id);
    WC()->cart = new WC_Cart();
    WC()->cart->get_cart_from_session();
    (new SuperWoo_Buy_Now_Cart())->restore_before_customer_add(true);
    $expect(WC()->cart->add_to_cart($products[1]->get_id(), 1), 'request B could not add a normal cart item');
    WC()->cart->calculate_totals();
    WC()->cart->set_session();
    WC()->session->save_data();
    $concurrent_cart = WC()->cart->get_cart_for_session();
    $expect(count($concurrent_cart) === 2, 'request B did not retain the original and newly added items');
    $expect(!isset(WC()->session->get('superwoo_buy_now_saved_cart_v1')['flow_id']), 'request B unexpectedly retained the old Buy Now snapshot');
    $durable_b = WC()->session->get_session($race_id, false);
    $durable_b_cart = is_array($durable_b) ? maybe_unserialize($durable_b['cart'] ?? []) : [];
    $expect(is_array($durable_b) && is_array($durable_b_cart) && count($durable_b_cart) === 2 && !isset($durable_b['superwoo_buy_now_saved_cart_v1']), 'request B did not durably commit the edited cart before request A resumed');

    WC()->session = $request_a_session;
    WC()->cart = $request_a_cart;
    $durable_before_a_restore = $request_a_session->get_session($race_id, false);
    $durable_a_cart = maybe_unserialize($durable_before_a_restore['cart'] ?? []);
    $expect(is_array($durable_a_cart) && count($durable_a_cart) === 2 && !isset($durable_before_a_restore['superwoo_buy_now_saved_cart_v1']), 'request A could not observe request B durable cart state');
    $request_a->restore_after_razorpay_request((object) ['gateway_order' => 'synthetic'], [], $gateway_request);
    $expect(array_keys(WC()->cart->get_cart()) === array_keys($concurrent_cart), 'late request A overwrote request B cart in WooCommerce: ' . implode(',', array_keys(WC()->cart->get_cart())) . ' vs ' . implode(',', array_keys($concurrent_cart)));
    WC()->cart->set_session();
    WC()->session->save_data();
    global $wpdb;
    $race_row = $wpdb->get_var($wpdb->prepare("SELECT session_value FROM {$wpdb->prefix}woocommerce_sessions WHERE session_key = %s", $race_id));
    $race_data = maybe_unserialize($race_row);
    $race_persisted_cart = is_array($race_data) ? maybe_unserialize($race_data['cart'] ?? []) : [];
    $expect(is_array($race_data) && is_array($race_persisted_cart) && array_keys($race_persisted_cart) === array_keys($concurrent_cart), 'WooCommerce durable session lost the concurrent edit after request A saved');

    // Verify the independent setting against real WooCommerce session storage.
    $toggle_id = 't_' . bin2hex(random_bytes(12));
    $sessions[] = $toggle_id;
    WC()->session = (new SuperWoo_Test_Buy_Now_Session())->for_customer($toggle_id);
    WC()->cart = new WC_Cart();
    WC()->cart->add_to_cart($products[0]->get_id(), 1);
    WC()->cart->set_session();
    $toggle_original = WC()->cart->get_cart_for_session();
    $buy_now_enabled = false;
    $before_values = WC()->session->get_session($toggle_id, false);
    $disabled_reply = $snapshot_call($module);
    $expect(empty($disabled_reply['success']) && 'superwoo_buy_now_disabled' === ($disabled_reply['data']['code'] ?? ''), 'disabled Buy Now snapshot was not rejected');
    $expect($before_values === WC()->session->get_session($toggle_id, false), 'disabled snapshot changed the durable WooCommerce session');
    $disabled_order_request = new WP_REST_Request('POST', '/1cc/v1/order/create');
    $disabled_order_request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
    $disabled_order_request->set_param('pdpCheckout', true);
    $disabled_order_request->set_param('productId', $products[2]->get_id());
    $module->remember_before_razorpay_request(null, $disabled_order_request, $disabled_order_request->get_route(), []);
    $expect(null === $module->prepare_razorpay_order(null, $disabled_order_request, $disabled_order_request->get_route(), []), 'disabled Buy Now blocked the gateway-owned flow');
    $expect($toggle_original === WC()->cart->get_cart_for_session(), 'disabled Buy Now changed the WooCommerce cart');
    $buy_now_enabled = true;
    $expect(!empty($snapshot_call($module)['success']), 're-enabled Buy Now did not permit a new preservation flow');
    SuperWoo_Buy_Now_Cart::restore_pending();
} finally {
    foreach ($sessions as $id) {
        (new SuperWoo_Test_Buy_Now_Session())->delete_session($id);
    }
    foreach ($products as $product) { $product->delete(true); }
    WC()->cart = $saved_cart;
    WC()->session = $saved_session;
}
echo "PASS: {$checks} real WooCommerce cart/session recovery checks; no orders or payments\n";
