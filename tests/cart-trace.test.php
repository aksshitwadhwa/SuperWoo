<?php
/** The cart trace logs only administrator carts and only product ids/quantities. */
define('ABSPATH', __DIR__ . '/'); define('COOKIEHASH', 'h');
$logged = []; $user = 0; $caps = [1 => true];
function superwoo_log($m, $c) { global $logged; $logged[] = $c; }
function get_current_user_id() { global $user; return $user; }
function user_can($id, $cap) { global $caps; return !empty($caps[$id]); }
function get_user_meta() { return ['cart' => ['a' => ['product_id' => 9, 'quantity' => 2]]]; }
function get_current_blog_id() { return 1; }
function wp_unslash($v) { return $v; } function absint($v) { return abs((int) $v); }
function wp_normalize_path($p) { return $p; } function wp_parse_url($u, $c) { return parse_url($u, $c); }
function sanitize_key($v) { return strtolower($v); } function sanitize_text_field($v) { return $v; }
function add_action() {}
class S { function get_customer_id() { return '1'; } function get($k) { return null; } }
class C { function get_cart_for_session() { return ['k' => ['product_id' => 99, 'variation_id' => 0, 'quantity' => 1, 'data_hash' => 'x']]; } }
class W { public $cart; public $session; } $W = new W(); $W->cart = new C(); $W->session = new S(); function WC() { global $W; return $W; }
function check($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }
require dirname(__DIR__) . '/includes/class-cart-trace.php';

// A shopper (no admin user, guest session cookie): nothing is logged.
$_COOKIE['wp_woocommerce_session_h'] = 't_abc||1||2||h';
$_SERVER['REQUEST_URI'] = '/cart/'; $_SERVER['REQUEST_METHOD'] = 'GET';
$t = new SuperWoo_Cart_Trace(); $t->hooks(); $t->summarize();
check(!$logged, 'shopper requests must not be logged');
echo "PASS: cart trace skips shopper requests\n";
