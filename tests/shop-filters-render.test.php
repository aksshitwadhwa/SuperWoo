<?php
/** Shop filters render active-filter chips that each remove one value, collapsible sections, counts and a mobile sheet header. */
define('ABSPATH', __DIR__ . '/'); define('SUPERWOO_URL', ''); define('SUPERWOO_VERSION', 'x');
$GLOBALS['wp'] = (object) ['request' => 'shop'];
function __($s){return $s;} function esc_html__($s){return $s;} function esc_attr__($s){return $s;} function esc_html_e($s){echo htmlspecialchars($s);} function esc_attr_e($s){echo htmlspecialchars($s, ENT_QUOTES);} function _n($a,$b,$n){return $n==1?$a:$b;}
function esc_html($s){return htmlspecialchars((string)$s);} function esc_attr($s){return htmlspecialchars((string)$s, ENT_QUOTES);} function esc_url($s){return htmlspecialchars((string)$s, ENT_QUOTES);} function wp_kses_post($s){return $s;}
function wp_parse_args($a,$d){return array_merge($d,$a);} function superwoo_get_settings(){ return array_fill_keys(array_map(fn($k)=>'shop_filter_show_'.$k, ['categories','price','attributes','stock','rating']), 1); }
function wp_enqueue_style(){} function wp_enqueue_script(){} function function_exists_wc(){return true;} function wc_get_page_permalink(){return '/shop/';}
function get_terms($a){ if($a['taxonomy']==='product_cat'){ $o=[]; foreach(['Combo Offer'=>9,'Daily Essentials'=>6,'Detox'=>11,'Energy Tools'=>3,'Hair Care'=>5,'Herbal Powders'=>8,'Herbal Teas'=>12,'Pain Relief'=>4,'Raw Honey'=>2,'Spiritual Books'=>3] as $n=>$c){ $o[]=(object)['slug'=>strtolower(str_replace(' ','-',$n)),'name'=>$n,'count'=>$c]; } return $o;} $t=['pa_pcs'=>['1 set','1pcs','2pcs','3pcs','5pcs'],'pa_weight'=>['100gms','110gms','200gms','210gms','250gms','500gms']][$a['taxonomy']]??[]; return array_map(fn($n)=>(object)['slug'=>strtolower($n),'name'=>$n,'count'=>1],$t); }
function is_wp_error($x){return false;} function wp_unique_id($p){return $p.'1';} function wc_price($v,$a=[]){return '₹'.number_format((float)$v, 0);} function get_woocommerce_currency(){return 'INR';}
function wc_get_attribute_taxonomies(){ return [(object)['attribute_name'=>'pcs','attribute_label'=>'Pcs'],(object)['attribute_name'=>'weight','attribute_label'=>'Weight']]; } function wc_attribute_taxonomy_name($n){return 'pa_'.$n;} function taxonomy_exists($t){return true;} function wc_attribute_label($t){return $t;}
function checked($a,$b=true,$e=true){ if((string)$a===(string)$b) echo ' checked'; } function selected($a,$b){ if((string)$a===(string)$b) echo ' selected'; }
function sanitize_text_field($s){return $s;} function wp_unslash($s){return $s;} function sanitize_title($s){return strtolower($s);} function absint($v){return abs((int)$v);} function is_product_category(){return false;} function wp_list_pluck($l,$f){return array_map(fn($o)=>$o->$f,$l);}
function home_url($p){return 'https://shop.test'.$p;} function trailingslashit($s){return rtrim($s,'/').'/';} function add_query_arg($q,$u){return $u.'?'.http_build_query($q);} function wp_strip_all_tags($s){return strip_tags($s);} function get_term_by($f,$v,$t){return (object)['name'=>$v];}
$GLOBALS['wpdb']=(object)[];

function check($c,$m){ if(!$c){ fwrite(STDERR,"FAIL: $m\n"); exit(1);} }
require dirname(__DIR__).'/includes/class-shop-filters.php';

$_GET = ['superwoo_product_cat'=>['detox','herbal-teas'],'min_price'=>'300','superwoo_filter_pa_weight'=>['200gms'],'superwoo_rating'=>'4'];
$html = SuperWoo_Shop_Filters::render([]);
preg_match_all('/class="superwoo-shop-filters__chip" href="([^"]+)"/', $html, $m);
check(count($m[1]) === 5, 'expected 5 active chips (2 categories, price, weight, rating), got '.count($m[1]));
$detox = html_entity_decode($m[1][0]);
check(strpos($detox,'herbal-teas')!==false && strpos($detox,'=detox')===false && strpos($detox,'200gms')!==false && strpos($detox,'superwoo_rating=4')!==false, 'removing one category must keep every other filter');
$price = html_entity_decode($m[1][2]);
check(strpos($price,'min_price')===false && strpos($price,'detox')!==false, 'removing the price chip must drop only the price');
check(strpos($html,'superwoo-shop-filters__clear-all')!==false, 'active filters must offer Clear all');
check(preg_match('/Categories<span class="superwoo-shop-filters__badge">2</', $html)===1, 'category section must show how many are selected');
check(strpos($html,'superwoo-shop-filters__count">11<')!==false, 'categories must show product counts');
check(strpos($html,'is-collapsible is-collapsed')!==false && strpos($html,'Show all (10)')!==false, 'long lists must collapse behind Show all');
check(substr_count($html,'<details class="superwoo-shop-filters__section"')>=5, 'sections must be collapsible');
check(strpos($html,'data-superwoo-filter-close')!==false, 'mobile sheet needs a close control');
check(strpos($html,'class="superwoo-shop-filters-shell is-mobile-ready"')!==false, 'shell must start collapsed on mobile before scripts run');
check(strpos($html,'superwoo-shop-filters__mobile-count">5<')!==false, 'mobile Filter button must show the active count');
check(preg_match('/<legend class="screen-reader-text">Categories<\/legend>/', $html)===1, 'fieldsets keep an accessible legend');

$_GET = [];
$plain = SuperWoo_Shop_Filters::render([]);
check(strpos($plain,'superwoo-shop-filters__chip')===false && strpos($plain,'superwoo-shop-filters__clear-all')===false, 'no chips or Clear all without filters');
check(preg_match('/<details class="superwoo-shop-filters__section" >\s*<summary>Pcs/', $plain)===1, 'unused attribute sections start collapsed');

$css = file_get_contents(dirname(__DIR__).'/public/css/shop-filters.css');
check(strpos($css,'max-height: 180px')===false, 'option lists must not be clipped in a small scroll box');
echo "PASS: shop filters render chips, collapsible sections, counts and the mobile sheet controls\n";
