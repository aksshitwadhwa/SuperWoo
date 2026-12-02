<?php
/** Razorpay product-page Buy Now must not consume the normal WooCommerce cart. */
define('ABSPATH', __DIR__ . '/');
class WP_Error {
    public $code;
    public function __construct($code, $message, $data = []) { $this->code = $code; }
}
class Buy_Now_Response extends Exception {
    public $payload;
    public function __construct($payload) { $this->payload = $payload; }
}
class Buy_Now_Session {
    public $values = [];
    public $drop_snapshot_writes = false;
    public $persisted = [];
    public $save_calls = 0;
    public $drop_persistence = false;
    public $customer_id = 'synthetic-shopper';
    public function get($key) { return $this->values[$key] ?? null; }
    public function set($key, $value) { if ($key !== 'superwoo_buy_now_saved_cart_v1' || !$this->drop_snapshot_writes) { $this->values[$key] = $value; } }
    public function __unset($key) { unset($this->values[$key]); }
    public function get_customer_id() { return $this->customer_id; }
    public function set_customer_session_cookie($enabled) {}
    public function save_data() { $this->save_calls++; if (!$this->drop_persistence) { $this->persisted = $this->values; } }
    public function get_session($id) { return $this->persisted; }
}
class Buy_Now_Cart {
    public $items = [];
    public $fail_add = false;
    public $session;
    public function get_cart_for_session() { return $this->items; }
    public function empty_cart($persistent = true) { $this->items = []; }
    public function add_to_cart($id, $quantity, $variation, $attrs) {
        if ($this->fail_add) { return false; }
        $this->items['buy-now'] = ['product_id' => $id, 'quantity' => $quantity, 'variation_id' => $variation, 'variation' => $attrs];
        return 'buy-now';
    }
    public function get_cart_from_session() { $this->items = WC()->session->get('cart') ?: []; }
    public function calculate_totals() {}
    public function set_session() { WC()->session->set('cart', $this->items); }
}
class Buy_Now_Cart_Session_Proxy {
    public $persistent = [];
    public function persistent_cart_update() { $this->persistent = WC()->cart->get_cart_for_session(); }
}
class Buy_Now_Product {
    private $parent;
    public function __construct($parent = 0) { $this->parent = $parent; }
    public function is_purchasable() { return true; }
    public function get_parent_id() { return $this->parent; }
    public function is_type($type) { return false; }
}
class Buy_Now_Request {
    private $params;
    private $nonce;
    public function __construct($params, $nonce = 'valid') { $this->params = $params; $this->nonce = $nonce; }
    public function get_params() { return $this->params; }
    public function get_method() { return 'POST'; }
    public function get_header($header) { return $this->nonce; }
    public function get_route() { return '/1cc/v1/order/create'; }
}
function WC() { return $GLOBALS['buy_now_wc']; }
// Signed-in shopper: WooCommerce keeps the persistent cart in user meta.
// (WC_Cart::$session is protected in WooCommerce, so the restore must write it.)
function get_current_user_id() { return 7; }
function get_current_blog_id() { return 1; }
function update_user_meta($u, $k, $v) { $GLOBALS['buy_now_meta'][$u][$k] = $v; return true; }
function get_user_meta($u, $k, $single = false) { return $GLOBALS['buy_now_meta'][$u][$k] ?? ''; }
function delete_user_meta($u, $k) { unset($GLOBALS['buy_now_meta'][$u][$k]); return true; }
function persistent_cart_items() { return $GLOBALS['buy_now_meta'][7]['_woocommerce_persistent_cart_1']['cart'] ?? null; }
function superwoo_get_settings() { return $GLOBALS['buy_now_settings'] ?? []; }
function wc_load_cart() {
    if (null === WC()->cart) {
        WC()->cart = new Buy_Now_Cart();
        WC()->cart->session = new Buy_Now_Cart_Session_Proxy();
    }
}
function wp_verify_nonce($nonce, $action) { return 'valid' === $nonce && in_array($action, ['wp_rest', 'superwoo_buy_now_snapshot'], true); }
function wp_unslash($value) { return $value; }
function wp_send_json_success($data) { throw new Buy_Now_Response(['success' => true, 'data' => $data]); }
function wp_send_json_error($data, $status = 400) { throw new Buy_Now_Response(['success' => false, 'data' => $data, 'status' => $status]); }
function wc_stock_amount($value) { return (int) $value; }
function wc_get_product($id) { return $id === 99 ? new Buy_Now_Product(10) : ($id === 10 ? new Buy_Now_Product() : null); }
function absint($value) { return abs((int) $value); }
function sanitize_key($value) { return strtolower((string) $value); }
function sanitize_text_field($value) { return (string) $value; }
function wc_clean($value) { return (string) $value; }
function __($message, $domain = '') { return $message; }
function nocache_headers() {}
function wp_generate_uuid4() { return bin2hex(random_bytes(16)); }
function add_action($hook, $callback, $priority = 10, $args = 1) {}
function is_admin() { return false; }
function wp_doing_ajax() { return false; }
function is_checkout() { return !empty($GLOBALS['buy_now_is_checkout']) || !empty($GLOBALS['buy_now_order_received']); }
function is_order_received_page() { return !empty($GLOBALS['buy_now_order_received']); }
function check($condition, $message) { if (!$condition) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }

require_once dirname(__DIR__) . '/includes/class-buy-now-cart.php';
$session = new Buy_Now_Session();
$cart = new Buy_Now_Cart();
$cart->session = new Buy_Now_Cart_Session_Proxy();
$cart->items = ['old-a' => ['product_id' => 1, 'quantity' => 2], 'old-b' => ['product_id' => 2, 'quantity' => 1]];
$session->set('cart', $cart->items);
$session->set('applied_coupons', ['SAVE10']);
$session->set('chosen_shipping_methods', ['flat_rate:7']);
$session->set('shipping_method_counts', [1]);
$session->set('previous_shipping_methods', ['flat_rate:7']);
$GLOBALS['buy_now_wc'] = (object) ['cart' => null, 'session' => $session];
$GLOBALS['buy_now_settings'] = ['enable_buy_now_cart_preservation' => true];
$module = new SuperWoo_Buy_Now_Cart();
$request = new Buy_Now_Request(['pdpCheckout' => 'true', 'productId' => 10, 'quantity' => 1]);

$_POST = ['nonce' => 'valid'];
try { $module->ajax_snapshot_cart(); }
catch (Buy_Now_Response $response) { $snapshot_response = $response->payload; }
check(isset($snapshot_response) && $snapshot_response['success'] && $snapshot_response['data']['count'] === 2, 'pre-click snapshot did not save the original cart');
check(count($session->get('superwoo_buy_now_saved_cart_v1')['cart']) === 2, 'late-loaded WooCommerce cart was snapshotted before session hydration');
check($session->save_calls > 0 && count($session->persisted['superwoo_buy_now_saved_cart_v1']['cart'] ?? []) === 2, 'snapshot acknowledged before WooCommerce persisted it for the next request');
$cart = WC()->cart;
check(count($cart->items) === 2, 'pre-click snapshot changed cart items');
$_POST = ['nonce' => 'bad'];
try { $module->ajax_snapshot_cart(); }
catch (Buy_Now_Response $response) { $bad_snapshot = $response->payload; }
check(isset($bad_snapshot) && !$bad_snapshot['success'] && $bad_snapshot['status'] === 403, 'snapshot accepted an invalid nonce');

check(null === $module->prepare_razorpay_order(null, $request, '/1cc/v1/order/create', []), 'Buy Now preparation failed');
check(count($cart->items) === 1 && $cart->items['buy-now']['product_id'] === 10, 'old cart leaked into Buy Now order');
check(count($session->get('superwoo_buy_now_saved_cart_v1')['cart']) === 2, 'original cart snapshot missing');

// The gateway draft is built from the one-product cart, but the response must
// leave the customer's original cart in WooCommerce's session immediately.
$response = (object) ['order_id' => 123];
check($response === $module->restore_after_razorpay_request($response, [], $request), 'gateway response changed');
check(count($cart->items) === 2 && isset($cart->items['old-a'], $cart->items['old-b']), 'order creation left the temporary Buy Now product in the normal cart');
check(count($session->get('cart')) === 2, 'original cart was not saved after gateway order creation');
check(count(persistent_cart_items() ?? []) === 2, 'logged-in persistent cart was not restored');
check(is_array($session->get('superwoo_buy_now_saved_cart_v1')), 'snapshot disappeared before later gateway callbacks');
check($session->get('chosen_shipping_methods') === ['flat_rate:7'], 'selected shipping method was not restored after order creation');
check($session->get('shipping_method_counts') === [1], 'shipping package count state was not restored after order creation');
check($session->get('previous_shipping_methods') === ['flat_rate:7'], 'previous shipping method state was not restored after order creation');

$cart->empty_cart();
$session->set('cart', []);
$module->restore_before_regular_cart_api(null, new class {
    public function get_method() { return 'GET'; }
}, '/wc/store/v1/cart', []);
check(count($cart->items) === 2 && count($session->get('cart')) === 2, 'Store API exposed a cleared Razorpay cart');
$cart->empty_cart();
$session->set('cart', []);
$_GET['wc-ajax'] = 'get_refreshed_fragments';
$module->restore_before_cart_fragments();
unset($_GET['wc-ajax']);
check(count($cart->items) === 2, 'WooCommerce fragments exposed a cleared Razorpay cart');

// Razorpay shipping and coupon callbacks can empty the cart in a later request.
$cart->empty_cart();
check($response === $module->restore_after_razorpay_request($response, [], new class {
    public function get_route() { return '/1cc/v1/shipping'; }
}), 'shipping callback response changed');
check(count($cart->items) === 2, 'later Razorpay callback erased the original cart');
$before_duplicate_callback = $cart->items;
check($response === $module->restore_after_razorpay_request($response, [], new class {
    public function get_route() { return '/1cc/v1/order/create'; }
}), 'duplicate Razorpay callback response changed');
check($cart->items === $before_duplicate_callback, 'duplicate callback changed the restored cart');
$cart->empty_cart();
check($response === $module->restore_after_razorpay_request($response, [], new class {
    public function get_route() { return '/wc/store/v1/cart'; }
}) && count($cart->items) === 0, 'unrelated REST request restored the cart');
check(SuperWoo_Buy_Now_Cart::restore_pending(), 'cart restoration failed');
check(count($cart->items) === 2 && $cart->items['old-a']['quantity'] === 2, 'original items or quantities changed');
check($session->get('applied_coupons') === ['SAVE10'], 'original coupon was lost');
check(null === $session->get('superwoo_buy_now_saved_cart_v1'), 'snapshot was not cleared');
check(!SuperWoo_Buy_Now_Cart::restore_pending(), 'repeat restore changed the cart');

$variation_request = new Buy_Now_Request([
    'pdpCheckout' => 'true', 'productId' => 10, 'variationId' => 99,
    'quantity' => 2, 'variations' => '{"attribute_pa_size":"large"}',
    'fieldObj' => ['Gift note' => 'Happy birthday'],
]);
check(null === $module->prepare_razorpay_order(null, $variation_request, '/1cc/v1/order/create', []), 'variation Buy Now failed');
check($cart->items['buy-now']['variation_id'] === 99 && $cart->items['buy-now']['quantity'] === 2, 'selected variation or quantity missing');
check($cart->items['buy-now']['variation']['Gift note'] === 'Happy birthday', 'selected custom field missing');
check(null === $module->prepare_razorpay_order(null, $request, '/1cc/v1/order/create', []), 'repeated Buy Now failed');
check(count($session->get('superwoo_buy_now_saved_cart_v1')['cart']) === 2, 'repeated Buy Now replaced the original snapshot');
check(SuperWoo_Buy_Now_Cart::restore_pending() && count($cart->items) === 2, 'repeat Buy Now lost the original cart');

$before = $cart->items;
$invalid = $module->prepare_razorpay_order(null, new Buy_Now_Request(['pdpCheckout' => 'true', 'productId' => 10], 'bad'), '/1cc/v1/order/create', []);
check($invalid instanceof WP_Error && $cart->items === $before, 'invalid nonce changed the cart');
$not_pdp = $module->prepare_razorpay_order(null, new Buy_Now_Request(['productId' => 10]), '/1cc/v1/order/create', []);
check(null === $not_pdp && $cart->items === $before, 'regular checkout changed the cart');
$bad_variation = $module->prepare_razorpay_order(null, new Buy_Now_Request(['pdpCheckout' => 'true', 'productId' => 11, 'variationId' => 99]), '/1cc/v1/order/create', []);
check($bad_variation instanceof WP_Error && $cart->items === $before, 'unrelated variation changed the cart');

$cart->fail_add = true;
$failed = $module->prepare_razorpay_order(null, $request, '/1cc/v1/order/create', []);
check($failed instanceof WP_Error && $cart->items === $before, 'failed Buy Now did not restore original cart');

// An empty original cart must be restored to empty after Buy Now, too.
$cart->fail_add = false;
$cart->items = [];
$session->set('cart', []);
check(null === $module->prepare_razorpay_order(null, $request, '/1cc/v1/order/create', []), 'Buy Now from empty cart failed');
check(count($cart->items) === 1, 'gateway draft did not contain the selected product');
$module->restore_after_razorpay_request($response, [], $request);
check($cart->items === [] && $session->get('cart') === [], 'Buy Now product remained in previously empty cart');
check(persistent_cart_items() === [], 'empty persistent cart was not restored');
check(SuperWoo_Buy_Now_Cart::restore_pending(), 'empty original cart snapshot could not be finalized');

$session->drop_snapshot_writes = true;
$_POST = ['nonce' => 'valid'];
try { $module->ajax_snapshot_cart(); }
catch (Buy_Now_Response $response) { $unsaved_snapshot = $response->payload; }
check(isset($unsaved_snapshot) && !$unsaved_snapshot['success'] && $unsaved_snapshot['status'] === 503, 'snapshot endpoint claimed success without saving its evidence');
$session->drop_snapshot_writes = false;

// A later Buy Now click must refresh, not reuse, a snapshot from an older flow.
$cart->items = ['latest-a' => ['product_id' => 3], 'latest-b' => ['product_id' => 4], 'latest-c' => ['product_id' => 5]];
$session->set('cart', $cart->items);
$_POST = ['nonce' => 'valid'];
try { $module->ajax_snapshot_cart(); }
catch (Buy_Now_Response $response) { $fresh_snapshot = $response->payload; }
check(isset($fresh_snapshot['success']) && $fresh_snapshot['data']['count'] === 3, 'subsequent Buy Now did not replace a stale cart snapshot');
check(count($session->get('superwoo_buy_now_saved_cart_v1')['cart']) === 3, 'refreshed Buy Now snapshot omitted updated cart items');

// Retry while the first flow has left its single product in the working cart.
$original = $cart->items;
$cart->items = ['temporary' => ['product_id' => 10, 'quantity' => 1]];
$cart->set_session();
try { $module->ajax_snapshot_cart(); }
catch (Buy_Now_Response $response) { $retry_snapshot = $response->payload; }
check($retry_snapshot['success'] && $session->get('superwoo_buy_now_saved_cart_v1')['cart'] === $original, 'second Buy Now attempt replaced the recovery copy with the temporary product');

// A gateway can replace the session object after dispatch. The request-local
// recovery copy must remain bound to the same shopper and preserve its reply.
$module->remember_before_razorpay_request(null, $request, '/1cc/v1/order/create', []);
$replacement = new Buy_Now_Session();
$replacement->set('cart', ['temporary' => ['product_id' => 10, 'quantity' => 1]]);
$replacement->persisted = $session->persisted; // same customer's durable session row
$GLOBALS['buy_now_wc']->session = $replacement;
$cart->items = $replacement->get('cart');
check($response === $module->restore_after_razorpay_request($response, [], $request), 'session replacement changed the gateway reply');
check($cart->items === $original && $replacement->get('cart') === $original, 'gateway session replacement lost the original cart');
$session = $replacement;

// Drawer/background reads retain recovery until a genuine normal-cart edit.
$module->restore_before_regular_cart_api(null, new class {
    public function get_method() { return 'GET'; }
}, '/wc/store/v1/cart', []);
check(is_array($session->get('superwoo_buy_now_saved_cart_v1')), 'background cart read cleared recovery while checkout could still be active');
check($module->restore_before_customer_add(true) === true, 'normal add validation result changed');
check(null === $session->get('superwoo_buy_now_saved_cart_v1'), 'normal cart edit did not finalize the original recovery');
$cart->items['customer-added'] = ['product_id' => 7, 'quantity' => 3];
$cart->set_session();
try { $module->ajax_snapshot_cart(); }
catch (Buy_Now_Response $response) { $new_flow = $response->payload; }
check(isset($session->get('superwoo_buy_now_saved_cart_v1')['cart']['customer-added']), 'new Buy Now omitted legitimate cart edits after cancellation');

// A storage failure must block the replayed Buy Now before the cart is lost.
$session->drop_persistence = true;
try { $module->ajax_snapshot_cart(); }
catch (Buy_Now_Response $response) { $write_failure = $response->payload; }
check(!$write_failure['success'] && $write_failure['status'] === 503, 'snapshot endpoint acknowledged a failed durable write');
$session->drop_persistence = false;

// Store API mutations finalize recovery before applying the customer's edit.
$module->restore_before_regular_cart_api(null, new class {
    public function get_method() { return 'POST'; }
}, '/wc/store/v1/cart/update-item', []);
check(null === $session->get('superwoo_buy_now_saved_cart_v1'), 'Store API mutation retained a stale recovery snapshot');

// A replacement session for a different shopper must never receive this cart.
try { $module->ajax_snapshot_cart(); } catch (Buy_Now_Response $response) {}
$module->remember_before_razorpay_request(null, $request, '/1cc/v1/order/create', []);
$other = new Buy_Now_Session();
$other->customer_id = 'other-synthetic-shopper';
$GLOBALS['buy_now_wc']->session = $other;
$cart->items = [];
$module->restore_after_razorpay_request((object) [], [], $request);
check($cart->items === [] && null === $other->get('superwoo_buy_now_saved_cart_v1'), 'recovery snapshot crossed shopper sessions');

// Simulate overlapping HTTP requests: the Buy Now request holds an old
// in-memory session while a normal cart request restores and edits the same
// customer's durable session. The late gateway response must not overwrite
// that newer cart with the stale snapshot.
$race_session = new Buy_Now_Session();
$race_cart = new Buy_Now_Cart();
$race_cart->session = new Buy_Now_Cart_Session_Proxy();
$race_cart->items = ['race-original' => ['product_id' => 1, 'quantity' => 2]];
$race_session->set('cart', $race_cart->items);
$GLOBALS['buy_now_wc'] = (object) ['cart' => $race_cart, 'session' => $race_session];
$race_module = new SuperWoo_Buy_Now_Cart();
$_POST = ['nonce' => 'valid'];
try { $race_module->ajax_snapshot_cart(); }
catch (Buy_Now_Response $response) { $race_snapshot = $response->payload; }
check(!empty($race_snapshot['success']), 'concurrency fixture did not persist the original snapshot');
$race_request = new Buy_Now_Request(['pdpCheckout' => 'true', 'productId' => 10, 'quantity' => 1]);
$race_module->remember_before_razorpay_request(null, $race_request, '/1cc/v1/order/create', []);
check(null === $race_module->prepare_razorpay_order(null, $race_request, '/1cc/v1/order/create', []), 'concurrency fixture could not prepare Buy Now cart');
$race_persisted = $race_session->persisted;
$parallel_session = new Buy_Now_Session();
$parallel_session->values = $race_persisted;
$parallel_cart = new Buy_Now_Cart();
$parallel_cart->session = new Buy_Now_Cart_Session_Proxy();
$parallel_cart->items = $parallel_session->get('cart');
$GLOBALS['buy_now_wc'] = (object) ['cart' => $parallel_cart, 'session' => $parallel_session];
(new SuperWoo_Buy_Now_Cart())->restore_before_customer_add(true);
$parallel_cart->items['concurrent-customer-edit'] = ['product_id' => 2, 'quantity' => 1];
$parallel_cart->set_session();
$parallel_session->save_data();
$race_session->persisted = $parallel_session->persisted;
$GLOBALS['buy_now_wc'] = (object) ['cart' => $race_cart, 'session' => $race_session];
$race_response = (object) ['gateway_order_created' => true];
$race_module->restore_after_razorpay_request($race_response, [], $race_request);
$race_session->save_data(); // WooCommerce's normal end-of-request session save.
check(isset($race_session->persisted['cart']['concurrent-customer-edit']), 'late Buy Now response overwrote a concurrent cart edit');

// Turning the independent feature off rejects new snapshots and leaves the
// cart, Offers, and drawer settings untouched. A browser page served before
// the toggle may still submit a request, so the server is authoritative.
$before_disable_cart = $race_cart->items;
$before_disable_persisted = $race_session->persisted;
$GLOBALS['buy_now_settings']['enable_buy_now_cart_preservation'] = false;
$_POST = ['nonce' => 'valid'];
try { $race_module->ajax_snapshot_cart(); }
catch (Buy_Now_Response $response) { $disabled_snapshot = $response->payload; }
check(isset($disabled_snapshot) && !$disabled_snapshot['success'] && $disabled_snapshot['status'] === 410
    && $disabled_snapshot['data']['code'] === 'superwoo_buy_now_disabled', 'disabled feature accepted a new snapshot');
check($race_cart->items === $before_disable_cart && $race_session->persisted === $before_disable_persisted, 'disabling Buy Now changed the cart or durable session');
$disabled_request = new Buy_Now_Request(['pdpCheckout' => 'true', 'productId' => 10, 'quantity' => 1]);
check(null === $race_module->prepare_razorpay_order(null, $disabled_request, '/1cc/v1/order/create', [])
    && $race_cart->items === $before_disable_cart, 'disabled Buy Now preservation intercepted the Razorpay product order');

// If disablement races a flow whose marker was already durably committed,
// allow that exact current flow to finish and restore its saved normal cart.
$flight_session = new Buy_Now_Session();
$flight_cart = new Buy_Now_Cart();
$flight_cart->session = new Buy_Now_Cart_Session_Proxy();
$flight_cart->items = ['flight-original' => ['product_id' => 21, 'quantity' => 1]];
$flight_session->set('cart', $flight_cart->items);
$GLOBALS['buy_now_wc'] = (object) ['cart' => $flight_cart, 'session' => $flight_session];
$GLOBALS['buy_now_settings']['enable_buy_now_cart_preservation'] = true;
$flight_module = new SuperWoo_Buy_Now_Cart();
try { $flight_module->ajax_snapshot_cart(); } catch (Buy_Now_Response $response) { $flight_snapshot = $response->payload; }
check(!empty($flight_snapshot['success']), 'in-flight fixture did not commit its recovery snapshot');
$stale_snapshot_fixture = $flight_session->get('superwoo_buy_now_saved_cart_v1');
$GLOBALS['buy_now_settings']['enable_buy_now_cart_preservation'] = false;
$flight_request = new Buy_Now_Request(['pdpCheckout' => 'true', 'productId' => 10, 'quantity' => 1]);
check(null === $flight_module->prepare_razorpay_order(null, $flight_request, '/1cc/v1/order/create', [])
    && isset($flight_cart->items['flight-original']), 'disabled feature started a new SuperWoo temporary cart despite a pending marker');
// Model the gateway's own temporary cart during a request that was already
// underway when the setting changed. Recovery may restore only while the
// durable cart still equals the captured snapshot.
$flight_cart->items = ['gateway-temporary' => ['product_id' => 10, 'quantity' => 1]];
$flight_session->set('cart', $flight_cart->items);
$flight_module->restore_after_razorpay_request((object) ['ok' => true], [], $flight_request);
check(is_array($flight_session->get('superwoo_buy_now_saved_cart_v1')), 'in-flight snapshot cleared before the shopper returned to the storefront');
SuperWoo_Buy_Now_Cart::restore_pending();
check(isset($flight_cart->items['flight-original']) && !isset($flight_cart->items['gateway-temporary'])
    && null === $flight_session->get('superwoo_buy_now_saved_cart_v1'), 'safe matching recovery did not restore and finalize the in-flight cart after disablement');

// A stale request-local snapshot must lose to a newer durable cart after the
// toggle; recovery must neither replay nor retain the stale marker.
$latest = ['newer-committed-cart' => ['product_id' => 44, 'quantity' => 3]];
$flight_session->persisted['cart'] = $latest;
unset($flight_session->persisted['superwoo_buy_now_saved_cart_v1']);
$flight_session->values['cart'] = ['stale-memory-cart' => ['product_id' => 10, 'quantity' => 1]];
$flight_session->values['superwoo_buy_now_saved_cart_v1'] = $stale_snapshot_fixture;
$flight_cart->items = $flight_session->values['cart'];
check(!SuperWoo_Buy_Now_Cart::restore_pending() && $flight_cart->items === $latest
    && null === $flight_session->get('superwoo_buy_now_saved_cart_v1'), 'disabled stale recovery overwrote the latest committed cart');

// Re-enable is independent of drawer/Offers configuration and permits fresh
// snapshots again for an existing install.
$GLOBALS['buy_now_settings'] = ['enable_buy_now_cart_preservation' => true, 'enable_cart_drawer' => false, 'enable_bundle_offers' => false];
$_POST = ['nonce' => 'valid'];
try { $flight_module->ajax_snapshot_cart(); } catch (Buy_Now_Response $response) { $reenabled_snapshot = $response->payload; }
check(!empty($reenabled_snapshot['success']) && isset($flight_session->get('superwoo_buy_now_saved_cart_v1')['cart']['newer-committed-cart'])
    && empty($GLOBALS['buy_now_settings']['enable_cart_drawer']) && empty($GLOBALS['buy_now_settings']['enable_bundle_offers']), 'Buy Now switch did not re-enable independently of Smart Cart and Offers');

// --- Regression: edge cases found in the 2026-12 audit -------------------
$GLOBALS['buy_now_settings'] = ['enable_buy_now_cart_preservation' => true];
function edge_setup() {
    $session = new Buy_Now_Session();
    $cart = new Buy_Now_Cart();
    $cart->session = new Buy_Now_Cart_Session_Proxy();
    $cart->items = ['real-a' => ['product_id' => 1, 'quantity' => 3]];
    $session->set('cart', $cart->items);
    $GLOBALS['buy_now_wc'] = (object) ['cart' => $cart, 'session' => $session];
    $snapshot = ['created_at' => time(), 'flow_id' => 'edge-flow', 'cart' => $cart->items,
        'applied_coupons' => [], 'chosen_shipping_methods' => null, 'shipping_method_counts' => null, 'previous_shipping_methods' => null];
    $session->set('superwoo_buy_now_saved_cart_v1', $snapshot);
    $session->save_data();
    // Temporary Buy Now product left in the session by an interrupted request.
    $cart->items = ['buy-now' => ['product_id' => 10, 'quantity' => 1]];
    $session->set('cart', $cart->items);
    return [$session, $cart];
}

// Cart-drawer checkout must be built from the real cart, not a leftover Buy Now product.
[$edge_session, $edge_cart] = edge_setup();
$edge_module = new SuperWoo_Buy_Now_Cart();
$drawer_request = new Buy_Now_Request(['pdpCheckout' => '']);
$edge_module->remember_before_razorpay_request(null, $drawer_request, '/1cc/v1/order/create', []);
check(isset($edge_cart->items['real-a']) && !isset($edge_cart->items['buy-now']), 'cart-drawer checkout was built from a leftover Buy Now cart');
check(null === $edge_session->get('superwoo_buy_now_saved_cart_v1'), 'cart-drawer checkout did not end the stale Buy Now flow');

// A product-page Buy Now order/create must not restore early.
[$edge_session, $edge_cart] = edge_setup();
$edge_module->remember_before_razorpay_request(null, new Buy_Now_Request(['pdpCheckout' => 'true']), '/1cc/v1/order/create', []);
check(isset($edge_cart->items['buy-now']), 'product-page Buy Now restored the normal cart before its own order');

// Order-received: nothing at priority 0, restore after WooCommerce clears the paid cart.
[$edge_session, $edge_cart] = edge_setup();
$GLOBALS['buy_now_order_received'] = true;
$edge_module->restore_on_storefront();
check(isset($edge_cart->items['buy-now']), 'order-received restored before WooCommerce cleared the paid cart');
$edge_cart->empty_cart(); // what wc_clear_cart_after_payment does at priority 20
$edge_session->set('cart', []);
$edge_module->restore_after_order_received();
check(isset($edge_cart->items['real-a']) && 3 === $edge_cart->items['real-a']['quantity'], 'Buy Now payment wiped the original cart');
$GLOBALS['buy_now_order_received'] = false;

// Checkout page keeps the temporary cart.
[$edge_session, $edge_cart] = edge_setup();
$GLOBALS['buy_now_is_checkout'] = true;
$edge_module->restore_on_storefront();
check(isset($edge_cart->items['buy-now']), 'checkout page restored the cart mid-payment');
$GLOBALS['buy_now_is_checkout'] = false;

// Native WooCommerce cart form edits finalize the snapshot first.
[$edge_session, $edge_cart] = edge_setup();
$_POST = ['update_cart' => 'Update cart'];
$edge_module->restore_before_native_cart_form();
check(isset($edge_cart->items['real-a']) && null === $edge_session->get('superwoo_buy_now_saved_cart_v1'), 'native cart update did not finalize Buy Now recovery');
[$edge_session, $edge_cart] = edge_setup();
$_POST = [];
$edge_module->restore_before_native_cart_form();
check(isset($edge_cart->items['buy-now']), 'non-cart request finalized Buy Now recovery');

// Native coupon AJAX finalizes too.
[$edge_session, $edge_cart] = edge_setup();
$_GET = ['wc-ajax' => 'apply_coupon'];
$edge_module->restore_before_cart_fragments();
check(isset($edge_cart->items['real-a']) && null === $edge_session->get('superwoo_buy_now_saved_cart_v1'), 'native coupon AJAX did not finalize Buy Now recovery');
$_GET = [];

echo "PASS: Buy Now persistence, shipping-method snapshot, duplicate callback idempotence, session replacement, retry, original-cart edits, order isolation, coupons, variations and failure handling\n";
