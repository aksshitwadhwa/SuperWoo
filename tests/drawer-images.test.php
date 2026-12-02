<?php
/** Cart-drawer images must not request anything until the drawer opens, and should prefer small WebP copies. */
define('ABSPATH', __DIR__ . '/');

$uploads_dir = sys_get_temp_dir() . '/superwoo-drawer-images-' . getmypid();
@mkdir($uploads_dir . '/2026/09', 0777, true);
foreach (['photo-100x100.jpg', 'photo-300x300.jpg', 'photo-600x600.jpg'] as $f) {
    file_put_contents("$uploads_dir/2026/09/$f", 'x');
}
// EWWW made WebP copies for two sizes only.
file_put_contents("$uploads_dir/2026/09/photo-100x100.jpg.webp", 'x');
file_put_contents("$uploads_dir/2026/09/photo-300x300.jpg.webp", 'x');

const UP = 'https://shop.test/wp-content/uploads';
class WC_Product {
    public $image_id; public $parent = 0; public $name;
    public function __construct($image_id, $name = 'Raw Honey') { $this->image_id = $image_id; $this->name = $name; }
    public function get_image_id() { return $this->image_id; }
    public function get_parent_id() { return $this->parent; }
    public function get_name() { return $this->name; }
    public function get_image($size) { return '<img src="placeholder.png" class="woocommerce-placeholder">'; }
}
function wc_get_product($id) { return null; }
function wp_attachment_is_image($id) { return 7 === $id; }
function wp_get_attachment_image_src($id, $size) {
    return 'woocommerce_gallery_thumbnail' === $size ? [UP . '/2026/09/photo-100x100.jpg', 100, 100] : [UP . '/2026/09/photo-600x600.jpg', 600, 600];
}
function wp_get_attachment_image_srcset($id, $size) {
    return 'woocommerce_gallery_thumbnail' === $size
        ? UP . '/2026/09/photo-100x100.jpg 100w'
        : UP . '/2026/09/photo-600x600.jpg 600w, ' . UP . '/2026/09/photo-300x300.jpg 300w, ' . UP . '/2026/09/photo-100x100.jpg 100w';
}
function get_post_meta($id, $key, $single) { return ''; }
function wp_get_upload_dir() { global $uploads_dir; return ['baseurl' => UP, 'basedir' => $uploads_dir, 'error' => false]; }
function set_url_scheme($url) { return $url; }
function esc_attr($v) { return htmlspecialchars((string) $v, ENT_QUOTES); }
function esc_url($v) { return (string) $v; }
function check($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

$src = file_get_contents(dirname(__DIR__) . '/includes/functions.php');
$start = strpos($src, 'function superwoo_drawer_image_html(');
check(false !== $start, 'superwoo_drawer_image_html() missing');
eval('?><?php ' . substr($src, strrpos(substr($src, 0, $start), '/**')));

$line = superwoo_drawer_image_html(new WC_Product(7), 'line');
check(false !== strpos($line, 'src="data:image/gif;base64,'), 'closed-drawer image must not reference a real file in src');
check(!preg_match('/\ssrcset="/', $line), 'closed-drawer image must not carry an active srcset');
check(false !== strpos($line, 'data-superwoo-src="' . UP . '/2026/09/photo-100x100.jpg"'), 'cart line must use the small gallery thumbnail');
check(false !== strpos($line, '<source type="image/webp" data-superwoo-srcset="' . UP . '/2026/09/photo-100x100.jpg.webp 100w"'), 'cart line must offer the WebP copy');
check(false !== strpos($line, 'sizes="76px"'), 'cart line sizes must match its 76px slot');
check(false !== strpos($line, 'data-no-lazy="1"'), 'lazy-load plugins must not rewrite the deferred image');
check(false !== strpos($line, 'alt="Raw Honey"'), 'alt text must fall back to the product name');

$cross = superwoo_drawer_image_html(new WC_Product(7), 'cross-sell');
check(false !== strpos($cross, '<source type="image/webp" data-superwoo-srcset="' . UP . '/2026/09/photo-600x600.jpg 600w, ' . UP . '/2026/09/photo-300x300.jpg.webp 300w, ' . UP . '/2026/09/photo-100x100.jpg.webp 100w"'), 'WebP source must use WebP where a copy exists and keep the original size where it does not, so no size is skipped');

// No WebP copy for any size: no <source>, the img srcset alone is used.
unlink("$uploads_dir/2026/09/photo-100x100.jpg.webp");
unlink("$uploads_dir/2026/09/photo-300x300.jpg.webp");
$none = superwoo_drawer_image_html(new WC_Product(7), 'cross-sell');
check(false === strpos($none, '<source'), 'images without any WebP copy must not get a WebP source');
check(false !== strpos($none, 'data-superwoo-srcset="' . UP . '/2026/09/photo-600x600.jpg 600w'), 'images without WebP keep their normal srcset');
check(false !== strpos($cross, 'sizes="(max-width: 480px) 40vw, 185px"'), 'cross-sell sizes must match its ~185px slot');

$placeholder = superwoo_drawer_image_html(new WC_Product(0), 'line');
check(false !== strpos($placeholder, 'woocommerce-placeholder'), 'products without images keep the WooCommerce placeholder');

array_map('unlink', glob("$uploads_dir/2026/09/*"));
rmdir("$uploads_dir/2026/09"); rmdir("$uploads_dir/2026"); rmdir($uploads_dir);
echo "PASS: drawer images are deferred, small, WebP-first and keep alt/placeholder behaviour\n";
