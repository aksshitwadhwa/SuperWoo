<?php
/** Cart icon badges carry their count so an empty cart shows no "0" badge. */
function check($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }
$root = dirname(__DIR__);
$js = file_get_contents("$root/public/js/cart-drawer.js");
$css = file_get_contents("$root/public/css/cart-drawer.css");
check(strpos($js, ".text(nextCount).attr('data-count', nextCount)") !== false, 'setCartCount does not keep data-count in sync');
check(strpos($js, 'superwoo-elementor-cart-count" data-count="0"') !== false, 'injected header badge has no initial data-count');
foreach (['includes/functions.php', 'includes/class-shortcodes.php', 'templates/cart-drawer.php', 'templates/cart-drawer-inner.php'] as $f) {
    check(preg_match('/superwoo-cart-count[^>]*data-count=/', file_get_contents("$root/$f")) === 1, "$f renders a count without data-count");
}
check(preg_match('/\.superwoo-elementor-cart-trigger > \.superwoo-cart-count\[data-count="0"\],\s*\.superwoo-mobile-bottom-nav__icon > \.superwoo-cart-count\[data-count="0"\]\s*\{\s*display: none !important;/', $css) === 1, 'empty-cart badge hide rule missing');
check(strpos($css, '.superwoo-cart-title .superwoo-cart-count[data-count="0"]') === false, 'drawer title count must stay visible at 0');
echo "PASS: cart icon badges hide at 0 (header + bottom nav), drawer title count kept\n";
