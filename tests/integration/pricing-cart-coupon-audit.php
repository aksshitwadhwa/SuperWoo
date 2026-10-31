<?php
/** Pricing/cart/coupon regression checks on a disposable site. */
if (!defined('WP_CLI') || !WP_CLI || !defined('DB_NAME') || !in_array(DB_NAME, ['superwoo_phase14_candidate', 'superwoo_phase2_hpos'], true)
    || get_option('home') !== 'http://127.0.0.1:8770') {
    throw new RuntimeException('Audit restricted to the disposable candidate database and loopback site.');
}
if (class_exists('SuperWoo_Cart_Drawer', false)) {
    throw new RuntimeException('Use --skip-plugins=SuperWoo to audit the current source.');
}
$root = dirname(__DIR__, 2);
foreach (['functions.php', 'class-currency.php', 'class-bundle-offers.php', 'class-cart-drawer.php', 'class-discount-percentage.php'] as $audit_file) {
    require_once $root . '/includes/' . $audit_file;
}
if (!defined('SUPERWOO_VERSION')) { define('SUPERWOO_VERSION', '1.6.35'); }
if (!defined('SUPERWOO_PATH')) { define('SUPERWOO_PATH', $root . '/'); }
class SuperWoo_Audit_Json_Exit extends RuntimeException {}
class SuperWoo_Audit_Drawer extends SuperWoo_Cart_Drawer {
    public function get_inner_html($include_cross_sells = true) { return '<p>Audit cart</p>'; }
}
class SuperWoo_Audit_Session extends WC_Session_Handler {
    public function for_customer($id) { $this->_customer_id = $id; $this->_has_cookie = true; return $this; }
}
add_filter('wp_doing_ajax', '__return_true');
add_filter('wp_die_ajax_handler', static function () {
    return static function () { throw new SuperWoo_Audit_Json_Exit(); };
});
$state = ['rules' => [], 'shop_tax' => 'excl', 'cart_tax' => 'excl', 'taxes' => 'no', 'settings' => ['enable_bundle_offers' => true, 'enable_multi_currency' => false]];
add_filter('pre_option_superwoo_settings', static function () use (&$state) { return $state['settings']; });
add_filter('pre_option_pbi_bundle_rules', static function () use (&$state) { return $state['rules']; });
add_filter('pre_option_woocommerce_currency', static function () { return 'INR'; });
add_filter('pre_option_woocommerce_price_num_decimals', static function () { return 2; });
add_filter('pre_option_woocommerce_enable_coupons', static function () { return 'yes'; });
add_filter('pre_option_woocommerce_calc_taxes', static function () use (&$state) { return $state['taxes']; });
add_filter('pre_option_woocommerce_prices_include_tax', static function () { return 'no'; });
add_filter('pre_option_woocommerce_tax_display_shop', static function () use (&$state) { return $state['shop_tax']; });
add_filter('pre_option_woocommerce_tax_display_cart', static function () use (&$state) { return $state['cart_tax']; });
add_filter('pre_option_woocommerce_tax_based_on', static function () { return 'shipping'; });
add_filter('wc_shipping_enabled', '__return_true');
add_filter('pre_option_woocommerce_ship_to_countries', static function () { return 'all'; });
$old_cart = WC()->cart;
$old_session = WC()->session;
$old_customer = WC()->customer;
$session_id = 't_' . bin2hex(random_bytes(12));
WC()->session = (new SuperWoo_Audit_Session())->for_customer($session_id);
WC()->customer = new WC_Customer(0, true);
WC()->customer->set_shipping_country('IN');
WC()->customer->set_billing_country('IN');
WC()->customer->set_shipping_state('');
WC()->customer->set_shipping_postcode('');
WC()->cart = new WC_Cart();
$offers = new SuperWoo_Bundle_Offers();
$offers->hooks();
$drawer = new SuperWoo_Audit_Drawer();
$drawer->hooks();
$created = [];
$coupon_ids = [];
$tax_id = 0;
$tax_slug = '';
$output = [];
$checks = 0;
$assert = static function ($condition, $message) use (&$checks) {
    $checks++;
    if (!$condition) { throw new RuntimeException($message); }
};
$record = static function ($name, $value) use (&$output) { $output[$name] = $value; };
$product = static function ($price, $sale = null, $stock = null) use (&$created) {
    $p = new WC_Product_Simple();
    $p->set_name('Synthetic pricing audit ' . bin2hex(random_bytes(4)));
    $p->set_status('publish');
    $p->set_virtual(true);
    $p->set_tax_status('none');
    $p->set_regular_price((string) $price);
    if ($sale !== null) { $p->set_sale_price((string) $sale); }
    $p->set_price((string) ($sale ?? $price));
    if ($stock !== null) { $p->set_manage_stock(true); $p->set_stock_quantity($stock); }
    $p->save();
    $created[] = $p;
    return $p;
};
$reset = static function ($rules = []) use (&$state) {
    $state['rules'] = $rules;
    $state['taxes'] = 'no';
    $state['shop_tax'] = 'excl';
    $state['cart_tax'] = 'excl';
    WC()->cart->empty_cart(false);
    wc_clear_notices();
};
$ajax = static function ($method, $action, $data) {
    // Each real AJAX request creates a fresh module. Do not carry its private
    // per-request add protection into a later synthetic request in this CLI run.
    $request_drawer = new SuperWoo_Audit_Drawer();
    $_GET = [];
    $_POST = array_merge($data, ['action' => $action, 'nonce' => wp_create_nonce('superwoo_cart_nonce')]);
    ob_start();
    try { $request_drawer->$method(); } catch (SuperWoo_Audit_Json_Exit $done) {}
    return json_decode(ob_get_clean(), true);
};
$ten_percent = ['id' => 'audit-ten', 'title' => 'Audit 10%', 'enabled' => true, 'priority' => 1, 'offer_type' => 'price_discount', 'applies_to' => 'global', 'min_amount' => 0, 'max_amount' => 0, 'discount' => 10];
try {
    // F1: a quantity mutated during the first totals pass is reconciled and
    // recalculated before the cart/session fragments are persisted.
    $reset();
    $a = $product(100);
    $b = $product(50);
    $b_key = WC()->cart->add_to_cart($b->get_id(), 1);
    $change_once = true;
    $reentry_attempts = 0;
    $external_quantity_hook = static function ($cart) use ($b_key, &$change_once) {
        if ($change_once && !doing_action('woocommerce_add_to_cart')) { $change_once = false; $cart->cart_contents[$b_key]['quantity'] = 2; }
    };
    $external_setter_reentry = static function ($cart_item_key, $quantity, $cart) use ($b, $b_key, &$reentry_attempts) {
        if ($cart_item_key === $b_key && 0 === $reentry_attempts) {
            $reentry_attempts++;
            $cart->add_to_cart($b->get_id(), 1);
        }
    };
    add_action('woocommerce_before_calculate_totals', $external_quantity_hook, 30);
    add_action('woocommerce_cart_item_set_quantity', $external_setter_reentry, 10, 3);
    $reply = $ajax('ajax_add_product_to_cart', 'superwoo_add_product_to_cart', ['product_id' => $a->get_id(), 'quantity' => 1]);
    remove_action('woocommerce_before_calculate_totals', $external_quantity_hook, 30);
    remove_action('woocommerce_cart_item_set_quantity', $external_setter_reentry, 10);
    $before = (float) WC()->cart->get_total('edit');
    $b_quantity = WC()->cart->get_cart()[$b_key]['quantity'];
    WC()->cart->calculate_totals();
    $after = (float) WC()->cart->get_total('edit');
    $assert(!empty($reply['success']) && $reentry_attempts === 1 && $b_quantity === 1 && abs($before - 150) < .001 && abs($after - 150) < .001, 'F1 quantity re-entry was not suppressed or final totals differ: ' . wp_json_encode([$reply, $reentry_attempts, $b_quantity, $before, $after]));
    $record('PASS_F1_totals_match_reconciled_quantities', ['setter_callback_attempted_reentry' => $reentry_attempts, 'displayed_quantity_B' => $b_quantity, 'reported_total' => $before, 'recalculated_total' => $after]);

    // F2: cross-sell additions use the same WooCommerce validation filter.
    $reset();
    $validation_calls = 0;
    $deny_add = static function ($passed) use (&$validation_calls) { $validation_calls++; return false; };
    add_filter('woocommerce_add_to_cart_validation', $deny_add);
    $reply = $ajax('ajax_add_cross_sell', 'superwoo_add_cross_sell', ['product_id' => $a->get_id()]);
    $assert(empty($reply['success']) && $validation_calls === 1 && WC()->cart->get_cart_contents_count() === 0, 'F2 cross-sell did not honor add validation');
    $control = $ajax('ajax_add_product_to_cart', 'superwoo_add_product_to_cart', ['product_id' => $b->get_id(), 'quantity' => 1]);
    remove_filter('woocommerce_add_to_cart_validation', $deny_add);
    $assert(empty($control['success']) && $validation_calls === 2, 'F2 native-validation control did not reject');
    $record('PASS_F2_cross_sell_validation', ['cross_sell_success' => $reply['success'], 'validation_calls' => $validation_calls, 'normal_add_success' => $control['success']]);

    // F3a: quantity validation implemented by WooCommerce/extensions is honored.
    $reset();
    $key = WC()->cart->add_to_cart($a->get_id(), 1);
    $update_calls = 0;
    $deny_update = static function ($passed) use (&$update_calls) { $update_calls++; return false; };
    add_filter('woocommerce_update_cart_validation', $deny_update);
    $reply = $ajax('ajax_update_cart_item', 'superwoo_update_cart_item', ['cart_item_key' => $key, 'quantity' => 3]);
    remove_filter('woocommerce_update_cart_validation', $deny_update);
    $assert(empty($reply['success']) && $update_calls === 1 && WC()->cart->get_cart()[$key]['quantity'] === 1, 'F3a quantity validation was bypassed or cart was not preserved');
    $record('PASS_F3a_quantity_validation', ['success' => $reply['success'], 'validation_calls' => $update_calls, 'quantity' => WC()->cart->get_cart()[$key]['quantity']]);

    // F3b: shared stock across cart lines blocks an invalid update and rolls back.
    $reset();
    $stock = $product(100, null, 3);
    $one = WC()->cart->add_to_cart($stock->get_id(), 1, 0, [], ['audit_line' => 'a']);
    $two = WC()->cart->add_to_cart($stock->get_id(), 1, 0, [], ['audit_line' => 'b']);
    $assert((bool) $one && (bool) $two, 'stock fixtures could not be added');
    $reply = $ajax('ajax_update_cart_item', 'superwoo_update_cart_item', ['cart_item_key' => $one, 'quantity' => 3]);
    $stock_check = WC()->cart->check_cart_item_stock();
    $assert(empty($reply['success']) && WC()->cart->get_cart_contents_count() === 2 && !is_wp_error($stock_check), 'F3b aggregate stock update was not rejected and rolled back: ' . wp_json_encode([$reply, WC()->cart->get_cart_contents_count(), $stock_check]));
    $record('PASS_F3b_aggregate_stock_rollback', ['stock' => 3, 'retained_cart_quantity' => WC()->cart->get_cart_contents_count(), 'ajax_success' => $reply['success'], 'woocommerce_stock_check' => 'valid_after_rollback']);

    // F4: a newly supplied external price is not frozen by the offers module.
    $reset();
    $custom_price = 110;
    $dynamic_price = static function ($cart) use ($a, &$custom_price) {
        foreach ($cart->get_cart() as $entry) {
            if ((int) $entry['product_id'] === $a->get_id()) { $entry['data']->set_price($custom_price); }
        }
    };
    add_action('woocommerce_before_calculate_totals', $dynamic_price, 10);
    $key = WC()->cart->add_to_cart($a->get_id(), 1);
    WC()->cart->calculate_totals();
    $custom_price = 120;
    WC()->cart->calculate_totals();
    $with_offers = (float) WC()->cart->get_total('edit');
    remove_action('woocommerce_before_calculate_totals', [$offers, 'apply_discounts'], 20);
    WC()->cart->calculate_totals();
    $without_offers = (float) WC()->cart->get_total('edit');
    remove_action('woocommerce_before_calculate_totals', $dynamic_price, 10);
    add_action('woocommerce_before_calculate_totals', [$offers, 'apply_discounts'], 20);
    $assert(abs($with_offers - 120) < .001 && abs($without_offers - 120) < .001, 'F4 dynamic price was overwritten by the offers module: ' . wp_json_encode([$with_offers, $without_offers]));
    $record('PASS_F4_external_custom_price_preserved', ['custom_price_requested' => 120, 'total_with_superwoo_offers' => $with_offers, 'control_without_offer_hook' => $without_offers]);

    $rule = $ten_percent;
    $rule['min_amount'] = 0;
    $reset([$rule]);
    $custom_price = 110;
    $dynamic_price = static function ($cart) use ($a, &$custom_price) {
        foreach ($cart->get_cart() as $entry) {
            if ((int) $entry['product_id'] === $a->get_id()) { $entry['data']->set_price($custom_price); }
        }
    };
    add_action('woocommerce_before_calculate_totals', $dynamic_price, 10);
    WC()->cart->add_to_cart($a->get_id(), 1);
    $custom_price = 120;
    WC()->cart->calculate_totals();
    $dynamic_offer_total = (float) WC()->cart->get_total('edit');
    WC()->cart->calculate_totals();
    $dynamic_offer_repeat_total = (float) WC()->cart->get_total('edit');
    $dynamic_item = reset(WC()->cart->get_cart());
    remove_action('woocommerce_before_calculate_totals', $dynamic_price, 10);
    $assert(abs($dynamic_offer_total - 108) < .001 && abs($dynamic_offer_repeat_total - 108) < .001
        && abs((float) $dynamic_item['_superwoo_offer_base_price'] - 120) < .001,
        'F4 updated custom price did not receive a stable single offer discount: ' . wp_json_encode([$dynamic_offer_total, $dynamic_offer_repeat_total, $dynamic_item]));
    $record('PASS_F4_external_custom_price_with_offer', ['external_price' => 120, 'discount_percent' => 10, 'total' => $dynamic_offer_total, 'repeated_total' => $dynamic_offer_repeat_total]);

    // F5: cart summary uses explicit cart tax display context.
    $reset();
    $tax_slug = 'swaudit' . bin2hex(random_bytes(4));
    $class = WC_Tax::create_tax_class($tax_slug, $tax_slug);
    $assert(!is_wp_error($class), 'could not create disposable tax class');
    $tax_id = WC_Tax::_insert_tax_rate(['tax_rate_country' => 'IN', 'tax_rate_state' => '', 'tax_rate' => '18.0000', 'tax_rate_name' => 'Synthetic audit 18%', 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 0, 'tax_rate_order' => 0, 'tax_rate_class' => $tax_slug]);
    $taxable = $product(100);
    $taxable->set_tax_status('taxable');
    $taxable->set_tax_class($tax_slug);
    $taxable->save();
    $state['taxes'] = 'yes'; $state['shop_tax'] = 'incl'; $state['cart_tax'] = 'excl';
    WC()->cart->add_to_cart($taxable->get_id(), 1);
    WC()->cart->calculate_totals();
    $summary = superwoo_cart_summary_amounts(WC()->cart);
    $assert(abs((float) WC()->cart->get_total('edit') - 118) < .001, 'tax fixture did not calculate 18%');
    $assert(abs($summary['subtotal'] - 100) < .001 && abs($summary['discount']) < .001, 'F5 cart excluding tax shows a phantom discount');
    $record('PASS_F5_tax_display_exclusive_cart', ['shop' => 'incl', 'cart' => 'excl', 'no_discount_applied' => true, 'drawer' => $summary, 'woocommerce_total' => (float) WC()->cart->get_total('edit')]);
    $state['shop_tax'] = 'excl'; $state['cart_tax'] = 'incl'; $state['rules'] = [$ten_percent];
    WC()->cart->calculate_totals();
    $summary = superwoo_cart_summary_amounts(WC()->cart);
    $assert(abs((float) WC()->cart->get_total('edit') - 106.2) < .001 && abs($summary['subtotal'] - 118) < .001 && abs($summary['discount'] - 11.8) < .001, 'F5 inclusive-cart offer summary is incorrect');
    $record('PASS_F5_tax_display_inclusive_cart_offer', ['drawer' => $summary, 'expected_subtotal' => 118, 'expected_discount' => 11.8, 'woocommerce_total' => 106.2]);

    // Positive control: the reported 3745 INR case is stable; native coupon
    // stacking adds an explicit second discount and removal restores the offer.
    $rule = $ten_percent; $rule['min_amount'] = 3000;
    $reset([$rule]);
    $sale = $product(1035, 749);
    $key = WC()->cart->add_to_cart($sale->get_id(), 5);
    WC()->cart->calculate_totals();
    $assert(abs((float) WC()->cart->get_total('edit') - 3370.5) < .001, '3745 INR one-time 10% control failed');
    $coupon = new WC_Coupon();
    $coupon->set_code('swaudit-' . bin2hex(random_bytes(6)));
    $coupon->set_discount_type('percent'); $coupon->set_amount(10); $coupon->save();
    $coupon_ids[] = $coupon->get_id();
    $assert(WC()->cart->apply_coupon($coupon->get_code()), 'valid native coupon failed');
    for ($i = 0; $i < 4; $i++) { WC()->cart->calculate_totals(); }
    $assert(abs((float) WC()->cart->get_total('edit') - 3033.45) < .001, 'offer/coupon stacking or repeated totals control failed');
    WC()->cart->remove_coupon($coupon->get_code()); WC()->cart->calculate_totals();
    $assert(abs((float) WC()->cart->get_total('edit') - 3370.5) < .001, 'coupon removal control failed');
    WC()->cart->set_quantity($key, 4);
    $assert(abs((float) WC()->cart->get_total('edit') - 2996) < .001, 'dropping below offer threshold control failed');
    $record('PASS_offer_coupon_controls', ['base_5_items' => 3745, 'offer_only' => 3370.5, 'offer_plus_10_percent_coupon' => 3033.45, 'after_coupon_removal' => 3370.5, 'below_offer_threshold_4_items' => 2996]);

    // Free gift remains distinct from a purchased copy of that same product.
    $gift = $product(269);
    $gift_rule = ['id' => 'audit-gift', 'title' => 'Audit gift', 'enabled' => true, 'priority' => 1, 'offer_type' => 'price_gift', 'applies_to' => 'global', 'min_amount' => 2000, 'max_amount' => 2999, 'free_product_ids' => [$gift->get_id()]];
    $reset([$gift_rule]);
    $paid_key = WC()->cart->add_to_cart($gift->get_id(), 1);
    WC()->cart->add_to_cart($sale->get_id(), 3);
    WC()->cart->calculate_totals();
    $gifts = array_filter(WC()->cart->get_cart(), static function ($item) { return !empty($item['superwoo_free_gift']); });
    $assert(count($gifts) === 1 && (float) reset($gifts)['line_total'] === 0.0, 'free gift was charged');
    $assert(abs((float) WC()->cart->get_cart()[$paid_key]['line_total'] - 269) < .001, 'free gift zeroed purchased copy');
    $record('PASS_gift_and_paid_copy', ['free_gift_line_total' => 0, 'paid_copy_total' => 269, 'cart_total' => (float) WC()->cart->get_total('edit')]);

    // Exercise the public coupon handlers, not only source-boundary assertions.
    $make_coupon = static function ($type, $amount, $properties = []) use (&$coupon_ids) {
        $coupon = new WC_Coupon();
        $coupon->set_code('swaudit-' . bin2hex(random_bytes(6)));
        $coupon->set_discount_type($type); $coupon->set_amount($amount);
        foreach ($properties as $name => $value) { $setter = 'set_' . $name; $coupon->$setter($value); }
        $coupon->save(); $coupon_ids[] = $coupon->get_id();
        return $coupon;
    };
    foreach ([['percent', 10, 270], ['fixed_cart', 50, 250], ['fixed_product', 10, 270]] as [$type, $amount, $expected]) {
        $reset(); WC()->cart->add_to_cart($a->get_id(), 3); WC()->cart->calculate_totals();
        $coupon = $make_coupon($type, $amount);
        $reply = $ajax('ajax_apply_cart_coupon', 'superwoo_apply_cart_coupon', ['coupon_code' => $coupon->get_code()]);
        $assert(!empty($reply['success']) && abs((float) WC()->cart->get_total('edit') - $expected) < .001, 'native ' . $type . ' application failed');
        $reply = $ajax('ajax_remove_cart_coupon', 'superwoo_remove_cart_coupon', ['coupon_code' => $coupon->get_code()]);
        $assert(!empty($reply['success']) && abs((float) WC()->cart->get_total('edit') - 300) < .001, 'native ' . $type . ' removal failed');
    }
    foreach ([
        'expired' => ['date_expires' => time() - 86400],
        'minimum_spend' => ['minimum_amount' => 301],
        'maximum_spend' => ['maximum_amount' => 299],
        'usage_limit' => ['usage_limit' => 1, 'usage_count' => 1],
        'wrong_product' => ['product_ids' => [$b->get_id()]],
    ] as $label => $properties) {
        $reset(); WC()->cart->add_to_cart($a->get_id(), 3); WC()->cart->calculate_totals();
        $coupon = $make_coupon('percent', 10, $properties);
        $reply = $ajax('ajax_apply_cart_coupon', 'superwoo_apply_cart_coupon', ['coupon_code' => $coupon->get_code()]);
        $assert(empty($reply['success']) && !WC()->cart->has_discount($coupon->get_code()), 'native coupon restriction bypassed: ' . $label);
    }
    $reset(); WC()->cart->add_to_cart($sale->get_id(), 1); WC()->cart->calculate_totals();
    $coupon = $make_coupon('percent', 10, ['exclude_sale_items' => true]);
    $reply = $ajax('ajax_apply_cart_coupon', 'superwoo_apply_cart_coupon', ['coupon_code' => $coupon->get_code()]);
    $assert(empty($reply['success']), 'native exclude-sale restriction bypassed');
    $reset(); WC()->cart->add_to_cart($a->get_id(), 3); WC()->cart->calculate_totals();
    $ordinary = $make_coupon('percent', 10);
    $individual = $make_coupon('fixed_cart', 20, ['individual_use' => true]);
    $ajax('ajax_apply_cart_coupon', 'superwoo_apply_cart_coupon', ['coupon_code' => $ordinary->get_code()]);
    $reply = $ajax('ajax_apply_cart_coupon', 'superwoo_apply_cart_coupon', ['coupon_code' => $individual->get_code()]);
    $assert(!empty($reply['success']) && array_values(WC()->cart->get_applied_coupons()) === [$individual->get_code()] && abs((float) WC()->cart->get_total('edit') - 280) < .001, 'individual-use coupon did not replace other coupons: ' . wp_json_encode([$reply, WC()->cart->get_applied_coupons(), WC()->cart->get_total('edit')]));
    $reply = $ajax('ajax_apply_cart_coupon', 'superwoo_apply_cart_coupon', ['coupon_code' => $ordinary->get_code()]);
    $assert(empty($reply['success']) && abs((float) WC()->cart->get_total('edit') - 280) < .001, 'individual-use coupon allowed an extra coupon');
    $record('PASS_native_coupon_matrix', ['types' => ['percent', 'fixed_cart', 'fixed_product'], 'restrictions' => ['expiry', 'min_spend', 'max_spend', 'usage_limit', 'product_scope', 'exclude_sale', 'individual_use'], 'apply_remove_handlers' => 'passed']);

    // Real WooCommerce shipping calculation with synthetic in-memory rates.
    $reset();
    $physical = $product(500); $physical->set_virtual(false); $physical->save();
    WC()->customer->set_shipping_address_1('Synthetic audit address');
    WC()->customer->set_shipping_city('Mumbai'); WC()->customer->set_shipping_postcode('400001');
    WC()->customer->set_shipping_state('MH'); WC()->customer->set_calculated_shipping(true);
    $audit_rates = static function () { return ['flat_rate:999' => new WC_Shipping_Rate('flat_rate:999', 'Synthetic audit shipping', 75, [], 'flat_rate', 999)]; };
    $audit_method_count = static function () { return ['legacy' => 0, 'enabled' => 1, 'disabled' => 0, 'version' => WC_Cache_Helper::get_transient_version('shipping')]; };
    add_filter('pre_transient_wc_shipping_method_count', $audit_method_count);
    add_filter('woocommerce_package_rates', $audit_rates, 10000);
    WC()->session->set('chosen_shipping_methods', ['flat_rate:999']);
    WC()->cart->add_to_cart($physical->get_id(), 1); WC()->cart->calculate_totals();
    $assert(abs((float) WC()->cart->get_shipping_total() - 75) < .001 && abs((float) WC()->cart->get_total('edit') - 575) < .001, 'shipping control failed: ' . wp_json_encode([WC()->cart->get_shipping_total(), WC()->cart->get_total('edit'), WC()->cart->needs_shipping(), WC()->cart->show_shipping()]));
    $record('PASS_shipping', ['merchandise' => 500, 'shipping' => 75, 'total' => (float) WC()->cart->get_total('edit')]);
    remove_filter('woocommerce_package_rates', $audit_rates, 10000);
    remove_filter('pre_transient_wc_shipping_method_count', $audit_method_count);

    foreach ([10, -10] as $fee_amount) {
        $reset();
        $audit_fee = static function ($cart) use ($fee_amount) { $cart->add_fee('Synthetic audit fee', $fee_amount, false); };
        add_action('woocommerce_cart_calculate_fees', $audit_fee);
        WC()->cart->add_to_cart($a->get_id(), 1); WC()->cart->calculate_totals();
        $summary = superwoo_cart_summary_amounts(WC()->cart);
        $assert(abs((float) WC()->cart->get_total('edit') - (100 + $fee_amount)) < .001 && abs($summary['subtotal'] - $summary['discount'] + $summary['fees'] - (100 + $fee_amount)) < .001, 'fee summary did not reconcile');
        remove_action('woocommerce_cart_calculate_fees', $audit_fee);
    }
    $record('PASS_fee_summary', ['positive_fee' => 10, 'negative_fee_discount' => 10, 'totals_reconcile' => true]);

    // A non-sale variation has an empty sale-price string, not a zero sale.
    $reset();
    $parent = new WC_Product_Variable();
    $parent->set_name('Synthetic pricing audit variable ' . bin2hex(random_bytes(4)));
    $parent->set_status('publish');
    $attribute = new WC_Product_Attribute();
    $attribute->set_name('Pack'); $attribute->set_options(['One', 'Two']);
    $attribute->set_visible(true); $attribute->set_variation(true);
    $parent->set_attributes([$attribute]); $parent->save();
    foreach ([[100, 80, 'One'], [200, null, 'Two']] as [$regular, $sale_price, $pack]) {
        $variation = new WC_Product_Variation();
        $variation->set_parent_id($parent->get_id()); $variation->set_status('publish');
        $variation->set_regular_price((string) $regular);
        $variation->set_sale_price($sale_price === null ? '' : (string) $sale_price);
        $variation->set_price((string) ($sale_price ?? $regular));
        $variation->set_attributes(['pack' => $pack]); $variation->save();
        $created[] = $variation;
    }
    $created[] = $parent;
    WC_Product_Variable::sync($parent);
    $parent = wc_get_product($parent->get_id());
    $state['settings']['show_discount_percentage'] = true;
    $percentage_html = (new SuperWoo_Discount_Percentage())->append_percentage('Audit price', $parent);
    $assert($parent->is_on_sale() && strpos($percentage_html, '-100%') === false && strpos($percentage_html, '-20%') !== false, 'mixed-variation discount badge is incorrect');
    $record('PASS_F6_variable_discount_badge', ['real_sale_variation_discount' => 20, 'other_variation' => 'not on sale', 'displayed_badge' => '-20%']);

    // F7: legacy multi-currency settings remain inert; summaries always use
    // WooCommerce's actual store currency and do not convert prices.
    $state['settings'] = ['enable_bundle_offers' => true, 'enable_multi_currency' => true, 'enabled_currency_codes' => ['INR', 'USD'], 'default_currency' => 'USD', 'manual_exchange_rates' => ['USD' => 0.01]];
    $assert(!superwoo_currency()->is_enabled() && superwoo_format_selected_currency_amount(3000) === wc_price(3000), 'F7 legacy currency settings still format a converted amount');
    $assert(superwoo_cart_item_pre_offer_price(['data' => $a, '_superwoo_base_inr_price' => 3000]) === (float) $a->get_price('edit'), 'F7 legacy currency marker altered a cart price');
    $record('PASS_F7_store_currency_only', ['legacy_setting_requested' => 'USD', 'currency_feature_enabled' => superwoo_currency()->is_enabled(), 'display' => strip_tags(superwoo_format_selected_currency_amount(3000))]);
} finally {
    if ($tax_id) { WC_Tax::_delete_tax_rate($tax_id); }
    if ($tax_slug) { WC_Tax::delete_tax_class_by('slug', $tax_slug); }
    foreach ($coupon_ids as $id) { (new WC_Coupon($id))->delete(true); }
    foreach ($created as $p) { $p->delete(true); }
    (new SuperWoo_Audit_Session())->delete_session($session_id);
    WC()->cart = $old_cart; WC()->session = $old_session; WC()->customer = $old_customer;
}
echo wp_json_encode(['checks' => $checks, 'results' => $output], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
