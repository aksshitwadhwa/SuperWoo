<?php
/** Stubbed WordPress render of the shop filters shortcode, for browser tests. */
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

require dirname(__DIR__, 2).'/includes/class-shop-filters.php';
$_GET = [];
echo SuperWoo_Shop_Filters::render([]);
