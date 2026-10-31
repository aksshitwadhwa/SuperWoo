<?php
/** Verify WooCommerce order CRUD distinguishes shipping lines from descriptive metadata. */
if (!defined('WP_CLI') || !WP_CLI || !defined('DB_NAME') || !in_array(DB_NAME, ['superwoo_phase14_candidate', 'superwoo_phase2_hpos'], true)
    || get_option('home') !== 'http://127.0.0.1:8770') {
    throw new RuntimeException('Shipping persistence test is restricted to the disposable Phase 14 candidate site/database.');
}

$products = [];
$orders = [];
$hpos_authoritative = 'superwoo_phase2_hpos' === DB_NAME;
if ($hpos_authoritative && 'yes' !== get_option('woocommerce_custom_orders_table_enabled')) {
    throw new RuntimeException('The HPOS fixture database is not configured with HPOS as the authoritative order store.');
}
$assert_hpos_row = static function ($order_id, $expected_total, $expected_status = 'wc-pending') use ($hpos_authoritative) {
    if (!$hpos_authoritative) {
        return;
    }
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT type, status, total_amount FROM {$wpdb->prefix}wc_orders WHERE id = %d",
        absint($order_id)
    ), ARRAY_A);
    if (!is_array($row) || 'shop_order' !== $row['type'] || $expected_status !== $row['status']
        || abs((float) $row['total_amount'] - (float) $expected_total) > 0.0001) {
        throw new RuntimeException('WooCommerce CRUD result is missing or inconsistent in the authoritative HPOS orders table.');
    }
};
$make_product = static function ($name, $price) use (&$products) {
    $product = new WC_Product_Simple();
    $product->set_name('Synthetic shipping persistence ' . $name . ' ' . bin2hex(random_bytes(4)));
    $product->set_status('publish');
    $product->set_tax_status('none');
    $product->set_regular_price((string) $price);
    $product->set_price((string) $price);
    $product->save();
    $products[] = $product;
    return $product;
};

try {
    // Incident-shaped case: metadata mentions a shipping method but no
    // WC_Order_Item_Shipping was attached. Metadata alone is not a charge.
    $metadata_product = $make_product('metadata-only', 833);
    $metadata_order = wc_create_order(['status' => 'pending', 'created_via' => 'superwoo-audit-fixture']);
    if (is_wp_error($metadata_order)) { throw new RuntimeException('Could not create the disposable metadata-only order.'); }
    $orders[] = $metadata_order->get_id();
    $metadata_order->add_product($metadata_product, 1);
    $metadata_order->update_meta_data('_audit_shipping_method_name', 'Standard Shipping');
    $metadata_order->calculate_totals(false);
    $metadata_order->save();
    $assert_hpos_row($metadata_order->get_id(), 833.0);
    $metadata_reload = wc_get_order($metadata_order->get_id());
    if (!$metadata_reload || (float) $metadata_reload->get_total() !== 833.0
        || (float) $metadata_reload->get_shipping_total() !== 0.0
        || count($metadata_reload->get_items('shipping')) !== 0
        || 'Standard Shipping' !== $metadata_reload->get_meta('_audit_shipping_method_name')) {
        throw new RuntimeException('Metadata-only fixture did not preserve its expected no-shipping-line state.');
    }

    // Control case: an actual shipping item is included in the WooCommerce
    // order total and survives a CRUD reload along with synthetic addresses.
    $shipping_product = $make_product('with-shipping', 269);
    $shipping_order = wc_create_order(['status' => 'pending', 'created_via' => 'superwoo-audit-fixture']);
    if (is_wp_error($shipping_order)) { throw new RuntimeException('Could not create the disposable shipping control order.'); }
    $orders[] = $shipping_order->get_id();
    $shipping_order->add_product($shipping_product, 1);
    $shipping_order->set_billing_first_name('Audit');
    $shipping_order->set_billing_last_name('Customer');
    $shipping_order->set_billing_address_1('123 Synthetic Test Street');
    $shipping_order->set_billing_city('Test City');
    $shipping_order->set_billing_country('IN');
    $shipping_order->set_shipping_first_name('Audit');
    $shipping_order->set_shipping_last_name('Customer');
    $shipping_order->set_shipping_address_1('123 Synthetic Test Street');
    $shipping_order->set_shipping_city('Test City');
    $shipping_order->set_shipping_country('IN');
    $shipping_item = new WC_Order_Item_Shipping();
    $shipping_item->set_method_title('Synthetic Standard Shipping');
    $shipping_item->set_method_id('audit_flat_rate');
    $shipping_item->set_total(75);
    $shipping_order->add_item($shipping_item);
    $shipping_order->calculate_totals(false);
    $shipping_order->save();
    $assert_hpos_row($shipping_order->get_id(), 344.0);
    $shipping_reload = wc_get_order($shipping_order->get_id());
    $shipping_lines = $shipping_reload ? $shipping_reload->get_items('shipping') : [];
    $persisted_shipping = $shipping_lines ? (float) reset($shipping_lines)->get_total() : null;
    if (!$shipping_reload || (float) $shipping_reload->get_total() !== 344.0
        || (float) $shipping_reload->get_shipping_total() !== 75.0
        || count($shipping_lines) !== 1 || $persisted_shipping !== 75.0
        || '123 Synthetic Test Street' !== $shipping_reload->get_billing_address_1()
        || '123 Synthetic Test Street' !== $shipping_reload->get_shipping_address_1()) {
        throw new RuntimeException('Shipping control order failed total, line-item, or synthetic-address persistence checks.');
    }

    echo $hpos_authoritative
        ? "PASS: metadata-only shipping label stayed non-chargeable (₹833); actual ₹75 shipping line, ₹344 total, and addresses persisted through Woo CRUD and authoritative HPOS rows\n"
        : "PASS: metadata-only shipping label remained non-chargeable (₹833, no shipping item); actual ₹75 shipping line persisted in Woo total ₹344 with synthetic addresses\n";
} finally {
    foreach ($orders as $order_id) {
        $order = wc_get_order($order_id);
        if ($order) { $order->delete(true); }
    }
    foreach ($products as $product) { $product->delete(true); }
}
