<?php
/** An unauthenticated Razorpay 1cc request must not destroy a signed-in shopper's WooCommerce session. */
define('ABSPATH', __DIR__ . '/');
define('COOKIEHASH', 'abc');
$current_user = 0;
function get_current_user_id() { global $current_user; return $current_user; }
function apply_filters($hook, $value) { return $value; }
function wp_unslash($v) { return $v; }
function add_filter() {} function add_action() {}
function check($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }
class Req { private $r; public function __construct($r) { $this->r = $r; } public function get_route() { return $this->r; } }
require dirname(__DIR__) . '/includes/class-buy-now-cart.php';

$cookie = 'wp_woocommerce_session_abc';
$h = new SuperWoo_Buy_Now_Cart();

// abandoned-cart arrives without a nonce: WordPress sees no user, the cookie belongs to user 1.
$_COOKIE[$cookie] = '1||1796300000||1796290000||hash';
check(null === $h->shield_signed_in_session_from_gateway_request(null, null, new Req('/1cc/v1/abandoned-cart')), 'must not short-circuit the request');
check(!isset($_COOKIE[$cookie]), 'signed-in session cookie must be hidden from an unauthenticated 1cc request');

// Guest sessions are left alone (old hash ids and "t_" ids).
foreach (['t_8f3a2c', '5e9f0b0c6e8d4a1b9c2d3e4f5a6b7c8d'] as $guest) {
    $_COOKIE[$cookie] = $guest . '||1796300000||1796290000||hash';
    $h->shield_signed_in_session_from_gateway_request(null, null, new Req('/1cc/v1/abandoned-cart'));
    check(isset($_COOKIE[$cookie]), "guest session $guest must keep its cookie");
}

// Authenticated 1cc requests (create-cart, order/create send the nonce) keep the session.
$_COOKIE[$cookie] = '1||1796300000||1796290000||hash';
$current_user = 1;
$h->shield_signed_in_session_from_gateway_request(null, null, new Req('/1cc/v1/order/create'));
check(isset($_COOKIE[$cookie]), 'authenticated 1cc request must keep the session cookie');

// Other REST routes are untouched.
$current_user = 0;
$h->shield_signed_in_session_from_gateway_request(null, null, new Req('/wc/store/v1/cart'));
check(isset($_COOKIE[$cookie]), 'non-1cc routes must keep the session cookie');

// The CSS keeps Razorpay's Buy Now button out of the Add to cart grid cell.
$css = file_get_contents(dirname(__DIR__) . '/public/css/cart-drawer.css');
check((bool) preg_match('/#btn-1cc-pdp:not\(\.superwoo-inline-buy-now\):not\(\.superwoo-native-buy-now-mobile\)\s*\{[^}]*grid-row:\s*2\s*!important/s', $css), 'Razorpay Buy Now must get its own grid row before scripts run');
echo "PASS: unauthenticated Razorpay requests cannot destroy a signed-in cart; Buy Now never covers Add to cart\n";
