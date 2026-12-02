<?php
/** Background Action Scheduler runs must not save (and so overwrite) the visitor's WooCommerce session. */
define('ABSPATH', __DIR__ . '/');
$ajax = true; $hooks = []; $removed = [];
function wp_doing_ajax() { global $ajax; return $ajax; }
function sanitize_key($v) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', $v)); }
function wp_unslash($v) { return $v; }
function add_action($h, $cb, $p = 10) { global $hooks; $hooks[] = [$h, $p]; }
function remove_action($h, $cb, $p = 10) { global $removed; $removed[] = [$h, get_class($cb[0]) . '::' . $cb[1], $p]; return true; }
class Sess {} class W { public $session; } $W = new W(); $W->session = new Sess(); function WC() { global $W; return $W; }
function check($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }
require dirname(__DIR__) . '/includes/class-session-guard.php';

$_REQUEST = ['action' => 'as_async_request_queue_runner'];
(new SuperWoo_Session_Guard())->hooks();
check($hooks === [['shutdown', 19]], 'runner request must schedule the save removal before WooCommerce saves at 20');
SuperWoo_Session_Guard::skip_session_save();
check($removed === [['shutdown', 'Sess::save_data', 20]], 'runner request must remove WooCommerce session save');

foreach ([['superwoo_add_product_to_cart', true], ['heartbeat', true], ['as_async_request_queue_runner', false]] as [$action, $isAjax]) {
    $hooks = []; $ajax = $isAjax; $_REQUEST = ['action' => $action];
    (new SuperWoo_Session_Guard())->hooks();
    check($hooks === [], "$action (ajax=" . var_export($isAjax, true) . ') must keep normal session saving');
}
echo "PASS: only Action Scheduler runner requests skip the WooCommerce session save\n";
