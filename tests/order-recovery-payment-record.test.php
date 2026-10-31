<?php
define('ABSPATH', __DIR__ . '/');
class WP_Error {
    private $code;
    public function __construct($code, $message = '') { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error($value) { return $value instanceof WP_Error; }
function __($value, $domain = '') { return $value; }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function _n_noop($one, $many, $domain = '') { return [$one, $many]; }
function absint($value) { return abs((int) $value); }
function sanitize_key($value) { return strtolower(preg_replace('/[^a-z0-9_\-]/', '', (string) $value)); }
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
function is_email($value) { return (bool) filter_var($value, FILTER_VALIDATE_EMAIL); }
function current_user_can($capability) { return !empty($GLOBALS['payment_record_admin']); }
function wp_json_encode($value) { return json_encode($value); }
$GLOBALS['payment_record_options'] = [];
$GLOBALS['payment_record_admin'] = true;
function get_option($key, $default = false) { return $GLOBALS['payment_record_options'][$key] ?? $default; }
function add_option($key, $value, $deprecated = '', $autoload = false) {
    if (array_key_exists($key, $GLOBALS['payment_record_options'])) { return false; }
    $GLOBALS['payment_record_options'][$key] = $value;
    return true;
}
function update_option($key, $value, $autoload = false) { $GLOBALS['payment_record_options'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['payment_record_options'][$key]); return true; }
$GLOBALS['payment_record_existing_order'] = false;
function wc_get_orders($args) { return (object) ['orders' => [], 'max_num_pages' => 1]; }
function wc_get_order($id) { return $GLOBALS['payment_record_existing_order']; }
class SuperWoo_Order_Recovery_Provider {
    public static $next;
    public static $verify_calls = 0;
    public function verify($payment_id) { self::$verify_calls++; return self::$next; }
    public static function correlate($record, $result, $match) { return $result; }
}
class SuperWoo_Order_Recovery_Repository {
    public static $fresh;
    public static $records = [];
    public static $verified = [];
    public static $recovered = [];
    public function transaction($id) { return self::$records[$id] ?? self::$fresh; }
    public function save_provider_verification($id, $provider) { self::$verified[$id] = $provider; }
    public function mark_recovered($id, $order_id) { self::$recovered[$id] = $order_id; return 1; }
}
class WC_Order {
    public static $created = [];
    public static $throw_after_save = false;
    public $fields = [];
    public $meta = [];
    public $id = 0;
    public function set_status($value) { $this->fields['status'] = $value; }
    public function set_created_via($value) { $this->fields['created_via'] = $value; }
    public function set_currency($value) { $this->fields['currency'] = $value; }
    public function set_payment_method($value) { $this->fields['payment_method'] = $value; }
    public function set_payment_method_title($value) { $this->fields['payment_method_title'] = $value; }
    public function set_transaction_id($value) { $this->fields['transaction_id'] = $value; }
    public function set_total($value) { $this->fields['total'] = $value; }
    public function set_billing_email($value) { $this->fields['billing_email'] = $value; }
    public function set_billing_phone($value) { $this->fields['billing_phone'] = $value; }
    public function update_meta_data($key, $value) { $this->meta[$key] = $value; }
    public function get_meta($key, $single = true) { return $this->meta[$key] ?? ''; }
    public function get_id() { return $this->id; }
    public function get_transaction_id() { return $this->fields['transaction_id'] ?? ''; }
    public function get_currency() { return $this->fields['currency'] ?? ''; }
    public function get_total() { return $this->fields['total'] ?? 0; }
    public function get_billing_email() { return $this->fields['billing_email'] ?? ''; }
    public function get_billing_phone() { return $this->fields['billing_phone'] ?? ''; }
    public function save() { if (!$this->id) { self::$created[] = $this; $this->id = 9000 + count(self::$created); } if (self::$throw_after_save) { throw new Exception('simulated post-save interruption'); } return $this->id; }
}
require dirname(__DIR__) . '/includes/order-recovery/class-order-recovery-classifier.php';
require dirname(__DIR__) . '/includes/order-recovery/class-order-recovery-payment-record.php';
require dirname(__DIR__) . '/includes/order-recovery/class-order-recovery-admin.php';

$checks = 0;
$assert = static function ($ok, $message) use (&$checks) { $checks++; if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); } };
$record = ['id'=>7,'payment_id'=>'pay_abc12345','razorpay_order_id'=>'order_abc12345','wc_order_id'=>8051,'wc_order_number'=>'8051','source_row_hash'=>str_repeat('a',64),'reported_status'=>'captured','currency'=>'INR','gross_minor'=>384500,'refund_minor'=>0,'refund_status'=>'','paid_at_utc'=>'2026-10-05 16:32:22','notes_json'=>'{}','description'=>'Order 8051','duplicate_count'=>0,'customer_email'=>'buyer@example.test','customer_phone'=>'+911234567890'];
$provider = ['state'=>'verified','status'=>'captured','captured'=>true,'refund_evidence_complete'=>true,'amount_refunded_minor'=>0,'refunds'=>[],'currency'=>'INR','amount_minor'=>384500,'created_at_utc'=>'2026-10-05 16:32:22'];
SuperWoo_Order_Recovery_Provider::$next = $provider;
SuperWoo_Order_Recovery_Repository::$fresh = $record;
$GLOBALS['payment_record_admin'] = false;
$forbidden = SuperWoo_Order_Recovery_Payment_Record::create($record, [], 19);
$assert(is_wp_error($forbidden) && $forbidden->get_error_code() === 'payment_record_forbidden', 'a non-admin cannot create a review order');
$GLOBALS['payment_record_admin'] = true;
$created = SuperWoo_Order_Recovery_Payment_Record::create($record, [], 19);
$assert($created === 9001 && count(WC_Order::$created) === 1, 'a verified captured payment creates one review order');
$order = WC_Order::$created[0];
$assert($order->fields['status'] === 'superwoo-review' && $order->fields['total'] === '3845.00' && $order->fields['transaction_id'] === $record['payment_id'], 'review order keeps exact provider amount and payment ID');
$assert($order->meta['_superwoo_recovery_historical_order_id'] === 8051 && $order->meta['_superwoo_recovery_items_missing'] === 'yes' && $order->meta['_superwoo_recovery_payment_only'] === 'yes', 'historical reference and missing items are explicit');
$assert($order->meta['_superwoo_recovery_razorpay_status'] === 'captured' && $order->meta['_superwoo_recovery_razorpay_refunded_minor'] === 0 && SuperWoo_Order_Recovery_Repository::$recovered[7] === 9001, 'exact verified provider status is stored and the recovered record leaves the missing list');
ob_start(); SuperWoo_Order_Recovery_Payment_Record::render_hpos_order_list_column('superwoo_razorpay_status', $order); $shown_status = ob_get_clean();
$assert($shown_status === 'captured (verified)', 'WooCommerce order list displays the exact verified Razorpay status');
$assert(!property_exists($order, 'items') && SuperWoo_Order_Recovery_Payment_Record::claim($record['payment_id'])['order_id'] === 9001, 'no item is fabricated and the claim records the new order ID');
$same_history = $record; $same_history['payment_id'] = 'pay_samehistory123';
$blocked = SuperWoo_Order_Recovery_Payment_Record::create($same_history, [], 19);
$assert(is_wp_error($blocked) && $blocked->get_error_code() === 'payment_record_historical_id_claimed' && count(WC_Order::$created) === 1, 'another payment cannot create a second review order for the same historical ID');
$assert(false === SuperWoo_Order_Recovery_Payment_Record::claim($same_history['payment_id']), 'a rejected historical-ID collision left a payment-only claim behind');
$again = SuperWoo_Order_Recovery_Payment_Record::create($record, [], 19);
$assert(is_wp_error($again) && $again->get_error_code() === 'payment_record_already_claimed' && count(WC_Order::$created) === 1, 'repeat approval cannot create a duplicate');
$workshop = $record; $workshop['payment_id'] = 'pay_workshop123'; $workshop['description'] = 'Workshop Purchase';
$blocked = SuperWoo_Order_Recovery_Payment_Record::create($workshop, [], 19);
$assert(is_wp_error($blocked) && $blocked->get_error_code() === 'payment_record_not_missing_store_order', 'Workshop payment remains outside order creation');
$unreferenced = $record; $unreferenced['payment_id'] = 'pay_unref123'; $unreferenced['wc_order_id'] = 0;
$blocked = SuperWoo_Order_Recovery_Payment_Record::create($unreferenced, [], 19);
$assert(is_wp_error($blocked) && $blocked->get_error_code() === 'payment_record_missing_reference', 'payment without a historical order ID is held for manual review');
$refunded = $record; $refunded['payment_id'] = 'pay_refund123'; SuperWoo_Order_Recovery_Provider::$next = array_merge($provider, ['amount_refunded_minor'=>100]);
$blocked = SuperWoo_Order_Recovery_Payment_Record::create($refunded, [], 19);
$assert(is_wp_error($blocked) && $blocked->get_error_code() === 'payment_record_provider_conflict', 'refunded payment cannot create a review order');
SuperWoo_Order_Recovery_Provider::$next = $provider;
$changed = $record; $changed['payment_id'] = 'pay_changed123'; $changed['wc_order_id'] = 8052; SuperWoo_Order_Recovery_Repository::$fresh = array_merge($changed, ['source_row_hash'=>str_repeat('b',64)]);
$blocked = SuperWoo_Order_Recovery_Payment_Record::create($changed, [], 19);
$assert(is_wp_error($blocked) && $blocked->get_error_code() === 'payment_record_source_changed' && false === SuperWoo_Order_Recovery_Payment_Record::claim($changed['payment_id']), 'changed import did not release its preflight claim');
$assert(count(WC_Order::$created) === 1, 'blocked preflight case does not create an order');
SuperWoo_Order_Recovery_Repository::$fresh = $changed;
$retry = SuperWoo_Order_Recovery_Payment_Record::create($changed, [], 19);
$assert($retry === 9002 && SuperWoo_Order_Recovery_Payment_Record::claim($changed['payment_id'])['state'] === 'created', 'a corrected source could not be retried after a failed preflight');
$interrupted = $record; $interrupted['payment_id'] = 'pay_interrupt123'; $interrupted['wc_order_id'] = 8053; SuperWoo_Order_Recovery_Repository::$fresh = $interrupted;
WC_Order::$throw_after_save = true;
$blocked = SuperWoo_Order_Recovery_Payment_Record::create($interrupted, [], 19);
WC_Order::$throw_after_save = false;
$assert(is_wp_error($blocked) && $blocked->get_error_code() === 'payment_record_save_failed' && SuperWoo_Order_Recovery_Payment_Record::claim($interrupted['payment_id'])['state'] === 'claimed', 'post-save interruption leaves a persistent claim');
$again = SuperWoo_Order_Recovery_Payment_Record::create($interrupted, [], 19);
$assert(is_wp_error($again) && $again->get_error_code() === 'payment_record_already_claimed', 'interrupted approval cannot blindly create a duplicate');
$bulk_valid = $record; $bulk_valid['id'] = 20; $bulk_valid['payment_id'] = 'pay_bulkvalid123'; $bulk_valid['wc_order_id'] = 9010;
$bulk_valid['enrichment_json'] = wp_json_encode(['payment_id'=>'pay_bulkvalid123','wc_order_id'=>9010,'razorpay_order_id'=>'order_abc12345','gross_minor'=>384500,'currency'=>'INR','payment_method'=>'upi','description'=>'Order 9010','shipping_method_name'=>'Standard Shipping','fee_minor'=>1874,'fee_gst_minor'=>286,'credit_minor'=>380626,'settlement_id'=>'setl_future','settled_at'=>'07-10-2026','settled'=>true]);
$bulk_valid['enrichment_source_hash'] = str_repeat('e', 64);
$bulk_workshop = $record; $bulk_workshop['id'] = 21; $bulk_workshop['payment_id'] = 'pay_bulkshop123'; $bulk_workshop['wc_order_id'] = 9011; $bulk_workshop['description'] = 'Workshop Purchase';
SuperWoo_Order_Recovery_Repository::$records = [20 => $bulk_valid, 21 => $bulk_workshop];
SuperWoo_Order_Recovery_Provider::$next = new WP_Error('credentials_unavailable');
$calls_before_csv = SuperWoo_Order_Recovery_Provider::$verify_calls;
$bulk_results = SuperWoo_Order_Recovery_Admin::recover_selected([20, 21], new SuperWoo_Order_Recovery_Repository(), [], 19);
$assert(count($bulk_results) === 2 && $bulk_results[0]['order_id'] > 0 && $bulk_results[1]['order_id'] === 0 && $bulk_results[1]['reason'] === 'payment_record_not_missing_store_order', 'bulk recovery creates an eligible order and individually skips a Workshop payment');
$assert(SuperWoo_Order_Recovery_Provider::$verify_calls === $calls_before_csv && WC_Order::$created[count(WC_Order::$created)-1]->meta['_superwoo_recovery_payment_evidence'] === 'csv', 'CSV-only bulk recovery creates without API credentials or provider requests');
$assert(WC_Order::$created[count(WC_Order::$created)-1]->meta['_superwoo_recovery_csv_settlement_id'] === 'setl_future' && WC_Order::$created[count(WC_Order::$created)-1]->meta['_superwoo_recovery_csv_shipping_method_name'] === 'Standard Shipping', 'previously matched CSV details are used on future recovered orders');
ob_start(); SuperWoo_Order_Recovery_Payment_Record::render_hpos_order_list_column('superwoo_razorpay_status', WC_Order::$created[count(WC_Order::$created)-1]); $csv_status = ob_get_clean();
$assert($csv_status === 'captured (CSV)', 'WooCommerce visibly labels the captured status as CSV-reported');
$csv_refunded = $bulk_valid; $csv_refunded['id'] = 22; $csv_refunded['payment_id'] = 'pay_csvrefund123'; $csv_refunded['wc_order_id'] = 9022; $csv_refunded['refund_minor'] = 100;
$assert(is_wp_error(SuperWoo_Order_Recovery_Payment_Record::create($csv_refunded, [], 19, 'csv')), 'CSV-only recovery refuses a reported refund');
$recovered_order = WC_Order::$created[count(WC_Order::$created)-1];
$GLOBALS['payment_record_existing_order'] = $recovered_order;
$enrich_row = $bulk_valid;
$enrich_row['payment_method'] = 'upi'; $enrich_row['fee_minor'] = 1874; $enrich_row['fee_gst_minor'] = 286;
$enrich_row['credit_minor'] = 77526; $enrich_row['settlement_id'] = 'setl_test'; $enrich_row['settled_at'] = '25-08-2026'; $enrich_row['settled'] = true;
$enrich_row['notes'] = ['shipping_method_name'=>'Standard Shipping']; $enrich_row['description'] = 'Order 9010';
$enriched = SuperWoo_Order_Recovery_Payment_Record::enrich_from_csv_row($enrich_row, str_repeat('c',64));
$assert(!is_wp_error($enriched) && $enriched['changed'] && $recovered_order->meta['_superwoo_recovery_csv_method'] === 'upi' && $recovered_order->meta['_superwoo_recovery_csv_shipping_method_name'] === 'Standard Shipping', 'matching recovered order receives exact method and shipping method name from CSV');
$assert($recovered_order->meta['_superwoo_recovery_csv_gateway_fee_minor'] === 1874 && $recovered_order->meta['_superwoo_recovery_csv_gateway_fee_tax_minor'] === 286 && !property_exists($recovered_order, 'items'), 'gateway charges stay in metadata and no item is fabricated');
$assert($recovered_order->meta['_superwoo_recovery_csv_net_credit_minor'] === 77526 && $recovered_order->meta['_superwoo_recovery_csv_settlement_id'] === 'setl_test', 'settlement credit and ID are stored separately from the customer payment');
$repeat_enrich = SuperWoo_Order_Recovery_Payment_Record::enrich_from_csv_row($enrich_row, str_repeat('c',64));
$assert(!is_wp_error($repeat_enrich) && !$repeat_enrich['changed'], 'repeat enrichment with the same CSV row is idempotent');
$wrong_amount = $enrich_row; $wrong_amount['gross_minor'] = 99900;
$rejected_enrich = SuperWoo_Order_Recovery_Payment_Record::enrich_from_csv_row($wrong_amount, str_repeat('d',64));
$assert(is_wp_error($rejected_enrich) && $rejected_enrich->get_error_code() === 'recovery_enrich_order_mismatch', 'CSV enrichment rejects mismatched order totals');
echo "PASS: {$checks} payment-only recovery checks\n";
