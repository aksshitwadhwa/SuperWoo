<?php
/** A signed-in shopper whose WooCommerce session was discarded mid Buy Now gets their original cart back. */
define('ABSPATH', __DIR__ . '/');
$user = 7; $meta = []; $now = 1796300000;
function get_current_user_id() { global $user; return $user; }
function update_user_meta($u, $k, $v) { global $meta; $meta[$u][$k] = $v; return true; }
function get_user_meta($u, $k, $single) { global $meta; return $meta[$u][$k] ?? ''; }
function delete_user_meta($u, $k) { global $meta; unset($meta[$u][$k]); return true; }
function get_current_blog_id() { return 1; }
function absint($v) { return abs((int) $v); }
function add_filter() {} function add_action() {}
function check($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }
class Sess { public $v = []; function get($k) { return $this->v[$k] ?? null; } function set($k, $x) { $this->v[$k] = $x; } function __unset($k) { unset($this->v[$k]); } }
class PCart { public $persisted = null; function persistent_cart_update() { $this->persisted = WC()->session->get('cart'); } }
class Cart { public $items = []; public $session; function __construct() { $this->session = new PCart(); }
  function get_cart_for_session() { return $this->items; } function empty_cart($p = true) { $this->items = []; }
  function get_cart_from_session() { $this->items = WC()->session->get('cart') ?: []; } function calculate_totals() {} function set_session() { WC()->session->set('cart', $this->items); } }
class W { public $session; public $cart; }
$W = new W(); function WC() { global $W; return $W; }
require dirname(__DIR__) . '/includes/class-buy-now-cart.php';

$honey = ['k1' => ['product_id' => 2878, 'variation_id' => 0, 'quantity' => 1]];
$jalneti = ['k2' => ['product_id' => 99, 'variation_id' => 0, 'quantity' => 1]];
$backup = ['cart' => $honey, 'applied_coupons' => ['SAVE10'], 'buy_now_lines' => ['99:0:1'], 'backup_at' => time() - 60];

// Session was discarded: no SESSION_KEY, cart rebuilt as only the Buy Now product.
$W->session = new Sess(); $W->cart = new Cart(); $W->cart->items = $jalneti;
$meta[7]['_superwoo_buy_now_backup'] = $backup;
check(SuperWoo_Buy_Now_Cart::restore_from_user_backup() === true, 'backup must restore when the cart is only the Buy Now product');
check($W->cart->items === $honey, 'original cart must be restored');
check($W->session->get('applied_coupons') === ['SAVE10'], 'coupons must be restored');
check(($meta[7]['_woocommerce_persistent_cart_1']['cart'] ?? null) === $honey, 'persistent cart must be rewritten to the original cart');
check(!isset($meta[7]['_superwoo_buy_now_backup']), 'backup must be removed after restoring');

// The shopper changed their cart since: discard the backup, keep their cart.
$W->cart->items = $jalneti + ['k3' => ['product_id' => 5, 'variation_id' => 0, 'quantity' => 2]];
$meta[7]['_superwoo_buy_now_backup'] = $backup;
check(SuperWoo_Buy_Now_Cart::restore_from_user_backup() === false && isset($W->cart->items['k3']), 'a changed cart must not be overwritten');
check(!isset($meta[7]['_superwoo_buy_now_backup']), 'stale backup must be discarded');

// Too old: discarded.
$W->cart->items = $jalneti;
$meta[7]['_superwoo_buy_now_backup'] = ['backup_at' => time() - 200000] + $backup;
check(SuperWoo_Buy_Now_Cart::restore_from_user_backup() === false && $W->cart->items === $jalneti, 'expired backup must not restore');

// Paid Buy Now: WooCommerce emptied the cart; order-received restores the original.
$W->cart->items = [];
$meta[7]['_superwoo_buy_now_backup'] = $backup;
check(SuperWoo_Buy_Now_Cart::restore_from_user_backup() === false, 'an empty cart is not a Buy Now cart on normal pages');
$meta[7]['_superwoo_buy_now_backup'] = $backup;
check(SuperWoo_Buy_Now_Cart::restore_from_user_backup(true) === true && $W->cart->items === $honey, 'order-received must restore the original cart after payment');

// Guests never use user meta.
$user = 0; $W->cart->items = $jalneti; $meta = [0 => ['_superwoo_buy_now_backup' => $backup]];
check(SuperWoo_Buy_Now_Cart::restore_from_user_backup() === false && $W->cart->items === $jalneti, 'guests must not use the user backup');
echo "PASS: signed-in Buy Now carts are restored from the user backup only when still the Buy Now cart\n";
