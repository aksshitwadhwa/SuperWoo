<?php
/** Stored cart fragments must be keyed by SuperWoo version so an update never reuses the previous drawer markup. */
define('ABSPATH', __DIR__ . '/');
function check($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

$src = file_get_contents(dirname(__DIR__) . '/includes/class-cart-drawer.php');
check(preg_match("/add_filter\\('woocommerce_cart_fragment_name',\\s*\\[\\\$this,\\s*'versioned_fragment_name'\\]\\)/", $src) === 1, 'fragment name filter is not registered');

$start = strpos($src, 'public function versioned_fragment_name(');
check(false !== $start, 'versioned_fragment_name() missing');
$end = strpos($src, "\n    }\n", $start);
$method = substr($src, $start, $end - $start + 6);

define('SUPERWOO_VERSION', '1.6.53');
eval('class SuperWoo_Fragment_Name_Probe { ' . $method . ' }');
$probe = new SuperWoo_Fragment_Name_Probe();
$base = 'wc_fragments_6e149e558d08afe45e232b49e69efc02';
$named = $probe->versioned_fragment_name($base);
check(0 === strpos($named, $base), 'the WooCommerce site-specific key must be kept');
check(false !== strpos($named, '1.6.53'), 'the key must change with the SuperWoo version');
check($named !== $base, 'an update must not reuse the previous stored drawer');
echo "PASS: stored cart fragments are keyed by SuperWoo version\n";
