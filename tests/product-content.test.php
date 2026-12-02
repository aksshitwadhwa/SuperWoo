<?php
/** Product content blocks: line parsing, save %, and escaped block output. */
define('ABSPATH', __DIR__ . '/');

$meta = [];
class WC_Product {
    private $id;
    public function __construct($id) { $this->id = $id; }
    public function get_id() { return $this->id; }
    public function get_name() { return 'GGM CardioCare – Advanced Cardiovascular Wellness Support'; }
    public function get_short_description() { return '<p>Short description.</p>'; }
    public function get_review_count() { return 0; }
    public function get_reviews_allowed() { return true; }
    public function get_description() { return '<p>Long description.</p>'; }
}
function __($t, $d = '') { return $t; }
function esc_html__($t, $d = '') { return $t; }
function esc_html_e($t, $d = '') { echo $t; }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); }
function esc_attr($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); }
function wp_kses_post($t) { return $t; }
function wpautop($t) { return '<p>' . $t . '</p>'; }
function wp_strip_all_tags($t) { return trim(strip_tags((string) $t)); }
function do_shortcode($t) { return $t; }
function shortcode_atts($defaults, $atts) { return array_merge($defaults, is_array($atts) ? $atts : []); }
function absint($v) { return abs((int) $v); }
function get_the_ID() { return 7; }
function wc_get_product($id) { return new WC_Product($id); }
function get_post_meta($id, $key, $single = false) { global $meta; return $meta[$id][$key] ?? ''; }
define('SUPERWOO_PATH', dirname(__DIR__) . '/');
define('SUPERWOO_URL', 'https://example.test/wp-content/plugins/SuperWoo/');
define('SUPERWOO_VERSION', 'test');
$enqueued = [];
function wp_style_is($h, $l = 'enqueued') { global $enqueued; return isset($enqueued[$h]); }
function wp_enqueue_style($h, ...$a) { global $enqueued; $enqueued[$h] = true; }
function wp_enqueue_script($h, ...$a) { global $enqueued; $enqueued['js:' . $h] = true; }
function wp_localize_script(...$a) {}
function get_woocommerce_currency_symbol() { return '₹'; }
function wc_get_price_decimals() { return 0; }
function wc_get_price_thousand_separator() { return ','; }
function wc_get_price_decimal_separator() { return '.'; }
function get_option($k, $d = false) { return $d; }
function html_entity_decode_stub($s) { return $s; }
function check($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

require_once dirname(__DIR__) . '/includes/class-product-content.php';
$c = 'SuperWoo_Product_Content';

// lines(): trims and drops blanks across line endings
check($c::lines("  a \r\n\r\nb\n \n c ") === ['a', 'b', 'c'], 'lines() did not trim/skip blanks');

// benefit rows: title | text, extra pipes stay in text
$b = $c::benefit_rows("Healthy cholesterol | Supports lipid metabolism\nCirculation\n | orphan text\nA | b | c");
check(count($b) === 3, 'benefit rows count');
check($b[0] === ['title' => 'Healthy cholesterol', 'text' => 'Supports lipid metabolism'], 'benefit row split');
check($b[1] === ['title' => 'Circulation', 'text' => ''], 'benefit without text');
check($b[2]['text'] === 'b | c', 'benefit text keeps later pipes');

// ingredient rows: 3 cells, 2 cells with dose, 2 cells with note, name only
$i = $c::ingredient_rows("Arjuna Bark Extract | Heart herb | 125 mg\nCoQ10 | 50 mg\nGrape Seed | 95% proanthocyanidins standardised\nNeem leaf");
check($i[0] === ['name' => 'Arjuna Bark Extract', 'note' => 'Heart herb', 'dose' => '125 mg'], 'ingredient 3 cells');
check($i[1] === ['name' => 'CoQ10', 'note' => '', 'dose' => '50 mg'], 'ingredient dose detected');
check($i[2]['note'] === '95% proanthocyanidins standardised' && $i[2]['dose'] === '', 'non-dose second cell is a note');
check($i[3] === ['name' => 'Neem leaf', 'note' => '', 'dose' => ''], 'ingredient name only');

// save percent
check($c::save_percent(849, 1350) === 37, 'save 37%');
check($c::save_percent(2250, 4050) === 44, 'save 44%');
check($c::save_percent(500, 500) === 0 && $c::save_percent(600, 500) === 0 && $c::save_percent(0, 500) === 0, 'no bogus savings');

// Blocks render only with data, and escape user text
$o = new $c();
check('' === $o->shortcode_benefits([]), 'benefits must hide when empty');
check('' === $o->shortcode_ingredients([]), 'ingredients must hide when empty');
$meta[7]['_superwoo_pdp'] = [
    'benefits_heading' => 'Everyday <script>x</script>',
    'benefits' => "Healthy cholesterol | Supports <b>lipids</b>\nCirculation | Blood flow",
    'ingredients' => "Arjuna | Heart herb | 125 mg",
    'ingredients_highlight' => '500 mg',
];
$html = $o->shortcode_benefits([]);
check(strpos($html, '&lt;script&gt;') !== false && strpos($html, '<script>') === false, 'benefits heading not escaped');
check(substr_count($html, 'swpdp-benefit"') === 2 && strpos($html, '>01<') !== false && strpos($html, '>02<') !== false, 'benefit cards/numbers');
check(strpos($html, '&lt;b&gt;lipids') !== false, 'benefit text not escaped');
$ing = $o->shortcode_ingredients([]);
check(strpos($ing, '125 mg') !== false && strpos($ing, '500 mg') !== false && strpos($ing, 'Key ingredients') !== false, 'ingredients panel content/default heading');
check('' === $o->shortcode_description([]), 'description must hide once structured content exists');
$meta[7]['_superwoo_pdp'] = [];
check(strpos($o->shortcode_description([]), 'Long description') !== false, 'description fallback missing for unfilled products');

check(isset($enqueued["superwoo-product-content"]) && isset($enqueued["js:superwoo-product-content"]), "blocks must load their own assets (Elementor editor/preview)");
echo "PASS: product content parsing, save %, empty-state hiding, escaping and description fallback\n";
