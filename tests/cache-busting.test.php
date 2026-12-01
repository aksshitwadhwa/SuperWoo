<?php
/** After a SuperWoo update, stale WP Rocket minified scripts must be cleared exactly once. */
define('ABSPATH', __DIR__ . '/');
define('SUPERWOO_VERSION', '9.9.9');

$options = [];
$calls = [];
function get_option($key, $default = false) { global $options; return $options[$key] ?? $default; }
function update_option($key, $value, $autoload = null) { global $options; $options[$key] = $value; return true; }
function add_action($hook, $callback, $priority = 10, $args = 1) {}
function has_action($hook) { return false; }
function do_action($hook, ...$args) { global $calls; $calls[] = $hook; }
function rocket_clean_minify() { global $calls; $calls[] = 'rocket_clean_minify'; }
function rocket_clean_domain() { global $calls; $calls[] = 'rocket_clean_domain'; }
function check($condition, $message) { if (!$condition) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }

require_once dirname(__DIR__) . '/includes/class-cache-busting.php';
$busting = new SuperWoo_Cache_Busting();

// First request after an update: clear minified JS and page cache.
$options[SuperWoo_Cache_Busting::OPTION] = '1.6.37';
$busting->maybe_clear_after_update();
check(in_array('rocket_clean_minify', $calls, true), 'stale minified scripts were not cleared after update');
check(in_array('rocket_clean_domain', $calls, true), 'cached pages still reference old script URLs');
check(SUPERWOO_VERSION === $options[SuperWoo_Cache_Busting::OPTION], 'cleared version was not recorded');

// Later requests on the same version: no repeated purges.
$calls = [];
$busting->maybe_clear_after_update();
check([] === $calls, 'cache was purged again on an unchanged version');

// Fresh install (no stored version) also clears once.
$options = [];
$busting->maybe_clear_after_update();
check(in_array('rocket_clean_minify', $calls, true), 'fresh install did not clear stale optimizer cache');

echo "PASS: optimizer caches are cleared once per SuperWoo version change\n";
