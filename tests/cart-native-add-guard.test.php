<?php
/** SuperWoo AJAX adds must not also trigger WooCommerce's form handler; drawer shipping must not promise "Free!" before a rate exists. */
define('ABSPATH', __DIR__ . '/');
function wp_unslash($v) { return $v; }
function sanitize_key($v) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $v)); }
function absint($v) { return abs((int) $v); }
function wp_doing_ajax() { return !empty($GLOBALS['doing_ajax']); }
function esc_html__($t, $d = '') { return $t; }
function check($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

require_once dirname(__DIR__) . '/includes/class-cart-drawer.php';
require_once dirname(__DIR__) . '/includes/functions.php';

function reset_request($get, $post, $ajax = false) {
    $_GET = $get; $_POST = $post; $_REQUEST = array_merge($get, $post); $GLOBALS['doing_ajax'] = $ajax;
}

// wc-ajax product add from a serialized product form (simple product button / variable hidden input).
reset_request(['wc-ajax' => 'superwoo_add_product_to_cart'], ['add-to-cart' => '8266', 'quantity' => '1']);
SuperWoo_Cart_Drawer::neutralize_native_add_for_superwoo_ajax();
check(!isset($_REQUEST['add-to-cart']) && !isset($_POST['add-to-cart']), 'add-to-cart left in a SuperWoo add request (WooCommerce adds it a second time)');
check($_POST['product_id'] === '8266', 'product id was lost when stripping add-to-cart');

// admin-ajax fallback with an explicit product_id keeps that id.
reset_request([], ['action' => 'superwoo_add_product_to_cart', 'add-to-cart' => '8912', 'product_id' => '8912', 'variation_id' => '8913'], true);
SuperWoo_Cart_Drawer::neutralize_native_add_for_superwoo_ajax();
check(!isset($_REQUEST['add-to-cart']) && $_POST['product_id'] === '8912', 'admin-ajax add was not neutralized');

// Native WooCommerce form posts and other actions are untouched.
reset_request([], ['add-to-cart' => '8266', 'quantity' => '1']);
SuperWoo_Cart_Drawer::neutralize_native_add_for_superwoo_ajax();
check(isset($_REQUEST['add-to-cart'], $_POST['add-to-cart']), 'a normal product form submit lost add-to-cart');
reset_request(['wc-ajax' => 'add_to_cart'], ['add-to-cart' => '8266']);
SuperWoo_Cart_Drawer::neutralize_native_add_for_superwoo_ajax();
check(isset($_REQUEST['add-to-cart']), 'another wc-ajax action was modified');

class Ship_Cart {
    public $calc; public $methods; public $total;
    public function __construct($calc, $methods, $total) { $this->calc = $calc; $this->methods = $methods; $this->total = $total; }
    public function needs_shipping() { return true; }
    public function has_calculated_shipping() { return $this->calc; }
    public function get_shipping_methods() { return $this->methods; }
    public function get_cart_shipping_total() { return $this->total > 0 ? 'INR' . $this->total : 'Free!'; }
}
check(superwoo_cart_shipping_label(new Ship_Cart(false, [], 0)) === 'Calculated at checkout', 'uncalculated shipping still shown as Free!');
// Guests have no address yet; a rate from the default customer location is still real.
check(superwoo_cart_shipping_label(new Ship_Cart(false, ['flat_rate'], 75)) === 'INR75', 'flat rate hidden until the shopper types an address');
check(superwoo_cart_shipping_label(new Ship_Cart(false, ['free_shipping'], 0)) === 'Free!', 'free shipping rate hidden until the shopper types an address');
check(superwoo_cart_shipping_label(new Ship_Cart(true, [], 0)) === 'Calculated at checkout', 'no shipping rate still shown as Free!');
check(superwoo_cart_shipping_label(new Ship_Cart(true, ['flat_rate'], 75)) === 'INR75', 'calculated flat rate not shown');
check(superwoo_cart_shipping_label(new Ship_Cart(true, ['free_shipping'], 0)) === 'Free!', 'calculated free shipping not shown as Free!');

$js = file_get_contents(dirname(__DIR__) . '/public/js/cart-drawer.js');
check(strpos($js, "delete data['add-to-cart'];") !== false, 'drawer still posts add-to-cart with product adds');
check(strpos($js, 'failure.fragments') !== false && strpos($js, 'visibilitychange.superwooCart') !== false, 'stale drawer recovery missing from the drawer script');
echo "PASS: native add-to-cart neutralized for SuperWoo AJAX, shipping label honest before rates, stale drawer recovery wired\n";
