<?php
defined('ABSPATH') || exit;

class SuperWoo_Cart_Drawer {
    private $active_add_protection = [];
    private $recommendation_heading = '';
    private $recommendation_is_explicit = false;

    public function hooks() {
        $settings = superwoo_get_settings();
        if (empty($settings['enable_cart_drawer'])) {
            return;
        }

        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_footer', [$this, 'render']);
        add_filter('body_class', [$this, 'body_classes']);
        add_filter('woocommerce_add_to_cart_fragments', [$this, 'fragments']);
        add_filter('woocommerce_cart_fragment_name', [$this, 'versioned_fragment_name']);
        add_action('wp_ajax_superwoo_update_cart_item', [$this, 'ajax_update_cart_item']);
        add_action('wp_ajax_nopriv_superwoo_update_cart_item', [$this, 'ajax_update_cart_item']);
        add_action('wp_ajax_superwoo_refresh_cart_nonce', [$this, 'ajax_refresh_cart_nonce']);
        add_action('wp_ajax_nopriv_superwoo_refresh_cart_nonce', [$this, 'ajax_refresh_cart_nonce']);
        add_action('wp_ajax_superwoo_remove_cart_item', [$this, 'ajax_remove_cart_item']);
        add_action('wp_ajax_nopriv_superwoo_remove_cart_item', [$this, 'ajax_remove_cart_item']);
        add_action('wp_ajax_superwoo_apply_cart_coupon', [$this, 'ajax_apply_cart_coupon']);
        add_action('wp_ajax_nopriv_superwoo_apply_cart_coupon', [$this, 'ajax_apply_cart_coupon']);
        add_action('wp_ajax_superwoo_remove_cart_coupon', [$this, 'ajax_remove_cart_coupon']);
        add_action('wp_ajax_nopriv_superwoo_remove_cart_coupon', [$this, 'ajax_remove_cart_coupon']);
        add_action('wc_ajax_superwoo_apply_cart_coupon', [$this, 'ajax_apply_cart_coupon']);
        add_action('wc_ajax_superwoo_remove_cart_coupon', [$this, 'ajax_remove_cart_coupon']);
        add_action('wp_ajax_superwoo_refresh_cart_drawer', [$this, 'ajax_refresh_cart_drawer']);
        add_action('wp_ajax_nopriv_superwoo_refresh_cart_drawer', [$this, 'ajax_refresh_cart_drawer']);
        add_action('wc_ajax_superwoo_update_cart_item', [$this, 'ajax_update_cart_item']);
        add_action('wc_ajax_superwoo_remove_cart_item', [$this, 'ajax_remove_cart_item']);
        add_action('wc_ajax_superwoo_add_product_to_cart', [$this, 'ajax_add_product_to_cart']);
        add_action('wc_ajax_superwoo_add_cross_sell', [$this, 'ajax_add_cross_sell']);
        add_action('wc_ajax_superwoo_refresh_cart_drawer', [$this, 'ajax_refresh_cart_drawer']);
        add_action('wp_ajax_superwoo_add_cross_sell', [$this, 'ajax_add_cross_sell']);
        add_action('wp_ajax_nopriv_superwoo_add_cross_sell', [$this, 'ajax_add_cross_sell']);
        add_action('wp_ajax_superwoo_add_product_to_cart', [$this, 'ajax_add_product_to_cart']);
        add_action('wp_ajax_nopriv_superwoo_add_product_to_cart', [$this, 'ajax_add_product_to_cart']);
        // WooCommerce's form handler (wp_loaded, priority 20) adds any request
        // carrying `add-to-cart`, including SuperWoo's own AJAX adds. Strip the
        // field first so a product is added once, by SuperWoo only.
        add_action('wp_loaded', [__CLASS__, 'neutralize_native_add_for_superwoo_ajax'], 1);
    }

    /** AJAX actions that add products themselves and must not also trigger WC_Form_Handler. */
    const SELF_ADDING_ACTIONS = ['superwoo_add_product_to_cart', 'superwoo_add_cross_sell'];

    public static function neutralize_native_add_for_superwoo_ajax() {
        $action = '';
        if (isset($_GET['wc-ajax']) && is_scalar($_GET['wc-ajax'])) {
            $action = sanitize_key(wp_unslash($_GET['wc-ajax']));
        } elseif (wp_doing_ajax() && isset($_REQUEST['action']) && is_scalar($_REQUEST['action'])) {
            $action = sanitize_key(wp_unslash($_REQUEST['action']));
        }
        if (!in_array($action, self::SELF_ADDING_ACTIONS, true) || !isset($_REQUEST['add-to-cart'])) {
            return;
        }

        $native_id = is_scalar($_REQUEST['add-to-cart']) ? absint(wp_unslash($_REQUEST['add-to-cart'])) : 0;
        if ($native_id && empty($_POST['product_id'])) {
            $_POST['product_id'] = (string) $native_id;
        }
        unset($_REQUEST['add-to-cart'], $_POST['add-to-cart'], $_GET['add-to-cart']);
    }

    public function enqueue_assets() {
        if (is_admin()) {
            return;
        }

        $deps = ['jquery'];
        if (wp_script_is('wc-cart-fragments', 'registered')) {
            $deps[] = 'wc-cart-fragments';
        }

        wp_enqueue_style('superwoo-cart-drawer', SUPERWOO_URL . 'public/css/cart-drawer.css', [], SUPERWOO_VERSION . '.' . filemtime(SUPERWOO_PATH . 'public/css/cart-drawer.css'));
        wp_enqueue_style('superwoo-bundle-offers', SUPERWOO_URL . 'public/css/bundle-offers.css', [], SUPERWOO_VERSION);

        wp_enqueue_script('superwoo-cart-drawer', SUPERWOO_URL . 'public/js/cart-drawer.js', $deps, SUPERWOO_VERSION . '.' . filemtime(SUPERWOO_PATH . 'public/js/cart-drawer.js'), true);
        wp_enqueue_script('superwoo-cart-cross-sell', SUPERWOO_URL . 'public/js/cart-cross-sell.js', ['superwoo-cart-drawer'], SUPERWOO_VERSION . '.' . filemtime(SUPERWOO_PATH . 'public/js/cart-cross-sell.js'), true);

        $settings = superwoo_get_settings();

        wp_localize_script('superwoo-cart-drawer', 'SuperWooCart', [
            'ajaxUrl'       => admin_url('admin-ajax.php'),
            // These handlers are also registered on wc-ajax. This storefront
            // route avoids the admin bootstrap for frequent cart edits.
            'wcAjaxUrls'    => class_exists('WC_AJAX') ? [
                'superwoo_update_cart_item' => WC_AJAX::get_endpoint('superwoo_update_cart_item'),
                'superwoo_remove_cart_item' => WC_AJAX::get_endpoint('superwoo_remove_cart_item'),
                'superwoo_apply_cart_coupon' => WC_AJAX::get_endpoint('superwoo_apply_cart_coupon'),
                'superwoo_remove_cart_coupon' => WC_AJAX::get_endpoint('superwoo_remove_cart_coupon'),
                'superwoo_add_product_to_cart' => WC_AJAX::get_endpoint('superwoo_add_product_to_cart'),
                'superwoo_add_cross_sell' => WC_AJAX::get_endpoint('superwoo_add_cross_sell'),
                'superwoo_refresh_cart_drawer' => WC_AJAX::get_endpoint('superwoo_refresh_cart_drawer'),
            ] : [],
            'nonce'         => wp_create_nonce('superwoo_cart_nonce'),
            'cartUrl'       => wc_get_cart_url(),
            'checkoutUrl'   => wc_get_checkout_url(),
            'cartApiUrl'    => rest_url('wc/store/v1/cart'),
            'cartCount'     => superwoo_cart_count(),
            'autoOpen'      => !empty($settings['cart_auto_open']),
            'dashboardPage' => $this->is_dashboard_page(),
            'offerState'    => superwoo_cart_offer_state(),
            'addToCartDiagnostics' => !empty($settings['enable_add_to_cart_diagnostics']),
            'headerCartIcon' => sanitize_key($settings['header_cart_icon'] ?? 'outline-bag'),
            'i18n'          => [
                'updating'      => __('Updating...', 'superwoo'),
                'error'         => __('Could not update the cart. Please try again.', 'superwoo'),
                'quantityNotSaved' => __('The requested quantity was not saved. The cart shows the current quantity and price.', 'superwoo'),
                'cartItems'     => __('Cart items', 'superwoo'),
                'chooseOptions' => __('Please choose product options before adding this product to your cart.', 'superwoo'),
                'adding'       => __('Adding to your cart…', 'superwoo'),
                'loading'      => __('Loading your cart…', 'superwoo'),
            ],
        ]);
    }

    public function render() {
        if (is_checkout() || !superwoo_get_cart()) {
            return;
        }

        echo superwoo_template('cart-drawer.php', [ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            'drawer' => $this,
        ]);
    }

    public function body_classes($classes) {
        $is_dashboard_page = $this->is_dashboard_page();

        if ($is_dashboard_page) {
            $classes[] = 'superwoo-dashboard-page';
        }

        if ($this->should_render_mobile_bottom_nav()) {
            $classes[] = 'superwoo-has-mobile-bottom-nav';
        }

        if (is_singular('product') && !is_checkout()) {
            $classes[] = 'superwoo-mobile-cart-enabled';
        }

        return $classes;
    }

    public function should_render_mobile_bottom_nav() {
        if (is_checkout() || $this->is_dashboard_page()) {
            return false;
        }

        $settings = superwoo_get_settings();
        $hidden_pages = array_map('absint', (array) ($settings['mobile_bottom_nav_hidden_pages'] ?? []));
        $page_id = is_singular('page') ? get_queried_object_id() : 0;
        if (is_home()) {
            $page_id = (int) get_option('page_for_posts');
        } elseif (function_exists('is_shop') && is_shop()) {
            $page_id = wc_get_page_id('shop');
        }

        return !$page_id || !in_array((int) $page_id, $hidden_pages, true);
    }

    /**
     * WooCommerce keeps the drawer HTML in sessionStorage and reuses it until the
     * cart changes, so shoppers with a cart kept the previous release's markup
     * after an update. Keying the stored copy by SuperWoo version makes
     * cart-fragments.js find no saved copy after an update and fetch fresh HTML.
     */
    public function versioned_fragment_name($name) {
        return (string) $name . '_superwoo_' . preg_replace('/[^0-9A-Za-z.]/', '', (string) SUPERWOO_VERSION);
    }

    public function fragments($fragments) {
        foreach (superwoo_cart_drawer_fragments() as $selector => $html) {
            $fragments[$selector] = $html;
        }

        return $fragments;
    }

    public function get_inner_html($include_cross_sells = true) {
        $cart = superwoo_get_cart();
        if (!$cart) {
            return '';
        }

        return superwoo_template('cart-drawer-inner.php', [
            'drawer'    => $this,
            'cart'      => $cart,
            'settings'  => superwoo_get_settings(),
            'crosssell' => $include_cross_sells ? $this->get_cross_sell_products() : [],
        ]);
    }

    public function ajax_update_cart_item() {
        $this->verify_ajax();

        $cart_item_key = isset($_POST['cart_item_key']) ? sanitize_text_field(wp_unslash($_POST['cart_item_key'])) : '';
        $quantity = isset($_POST['quantity']) ? max(1, absint($_POST['quantity'])) : 1;

        $cart_item = $cart_item_key ? $this->get_cart_item($cart_item_key) : null;
        if (!$cart_item) {
            superwoo_log('Cart drawer quantity update rejected: invalid cart item', [], 'warning');
            $this->send_stale_cart_error();
        }
        if (!empty($cart_item['superwoo_free_gift'])) {
            wp_send_json_error(['message' => __('Free gift quantities cannot be changed.', 'superwoo')], 400);
        }

        $product = $cart_item['data'] ?? null;
        if ($product instanceof WC_Product) {
            if ($product->is_sold_individually() && $quantity > 1) {
                wp_send_json_error(['message' => __('This product can only be purchased one at a time.', 'superwoo')], 400);
            }
            $max_quantity = (int) $product->get_max_purchase_quantity();
            if ($max_quantity >= 0 && $quantity > $max_quantity) {
                wp_send_json_error(['message' => __('The requested quantity is not available in stock.', 'superwoo')], 400);
            }
        }

        $previous_quantity = max(1, absint($cart_item['quantity'] ?? 1));
        $passed = apply_filters('woocommerce_update_cart_validation', true, $cart_item_key, $cart_item, $quantity);
        if (!$passed) {
            wp_send_json_error(['message' => $this->get_cart_error_message()], 400);
        }

        $previous_offer_state = $this->get_offer_state();

        if (!$this->set_cart_item_quantity_safely(WC()->cart, $cart_item_key, $quantity, false)) {
            superwoo_log('Cart drawer quantity update failed', ['quantity' => $quantity], 'error');
            wp_send_json_error(['message' => __('This item could not be updated.', 'superwoo')], 400);
        }

        // Match WooCommerce's cart-level stock validation as well as the
        // per-line limit above. This catches separate variation/cart lines
        // which share one managed stock quantity and held-stock reservations.
        $stock_result = WC()->cart->check_cart_item_stock();
        if (is_wp_error($stock_result)) {
            $this->set_cart_item_quantity_safely(WC()->cart, $cart_item_key, $previous_quantity, false);
            WC()->cart->calculate_totals();
            $this->persist_cart_session();
            wp_send_json_error(['message' => $stock_result->get_error_message()], 400);
        }

        $this->send_fragments($previous_offer_state, $this->get_customer_cart_quantities(), null, [$cart_item_key => $quantity], $cart_item_key);
    }

    /**
     * The drawer showed a line the session cart no longer has (changed in
     * another tab, by an external checkout, or after the session expired).
     * Return the current cart so the browser can redraw instead of leaving the
     * customer stuck on a stale list that rejects every edit.
     */
    private function send_stale_cart_error() {
        // The cart is untouched; render it from the loaded session totals.
        wp_send_json_error([
            'code'      => 'superwoo_cart_changed',
            'message'   => __('Your cart was updated, so we refreshed it. Please try again.', 'superwoo'),
            'fragments' => ['.superwoo-cart-drawer__inner' => superwoo_cart_drawer_inner_fragment_html($this, false)],
            'preserveCrossSells' => true,
            'count'     => superwoo_cart_count(),
        ], 409);
    }

    /** A cached product page may carry an expired guest cart nonce. */
    public function ajax_refresh_cart_nonce() {
        nocache_headers();
        wp_send_json_success(['nonce' => wp_create_nonce('superwoo_cart_nonce')]);
    }

    public function ajax_remove_cart_item() {
        $this->verify_ajax();

        $cart_item_key = isset($_POST['cart_item_key']) ? sanitize_text_field(wp_unslash($_POST['cart_item_key'])) : '';

        if (!$cart_item_key || !$this->get_cart_item($cart_item_key)) {
            superwoo_log('Cart drawer removal rejected: invalid cart item', [], 'warning');
            $this->send_stale_cart_error();
        }

        $previous_offer_state = $this->get_offer_state();

        if (!WC()->cart->remove_cart_item($cart_item_key)) {
            superwoo_log('Cart drawer item removal failed', [], 'error');
            wp_send_json_error(['message' => __('This item could not be removed from the cart.', 'superwoo')], 400);
        }

        // A cart removal is already a complete WooCommerce state change. Do
        // not restore a SuperWoo quantity snapshot afterwards.
        $this->send_fragments($previous_offer_state);
    }

    /** Apply a coupon through WooCommerce's native cart validation. */
    public function ajax_apply_cart_coupon() {
        $this->verify_ajax();

        if (!function_exists('wc_coupons_enabled') || !wc_coupons_enabled()) {
            wp_send_json_error(['message' => __('Coupons are not available.', 'superwoo')], 400);
        }

        $posted_code = isset($_POST['coupon_code']) && is_scalar($_POST['coupon_code'])
            ? (string) wp_unslash($_POST['coupon_code']) : '';
        $code = '' !== $posted_code ? wc_format_coupon_code($posted_code) : '';
        if ('' === $code || strlen($code) > 100) {
            wp_send_json_error(['message' => __('Enter a valid coupon code.', 'superwoo')], 400);
        }

        $previous_offer_state = $this->get_offer_state();
        wc_clear_notices();
        if (!WC()->cart->apply_coupon($code)) {
            $notices = wc_get_notices('error');
            $message = !empty($notices[0]['notice']) ? wp_strip_all_tags($notices[0]['notice']) : __('This coupon could not be applied.', 'superwoo');
            wc_clear_notices();
            wp_send_json_error(['message' => $message], 400);
        }

        $this->send_fragments($previous_offer_state, null, null, [], null, __('Coupon applied.', 'superwoo'));
    }

    /** Remove an applied coupon through WooCommerce's native cart API. */
    public function ajax_remove_cart_coupon() {
        $this->verify_ajax();

        $posted_code = isset($_POST['coupon_code']) && is_scalar($_POST['coupon_code'])
            ? (string) wp_unslash($_POST['coupon_code']) : '';
        $code = '' !== $posted_code ? wc_format_coupon_code($posted_code) : '';
        $applied = WC()->cart->get_applied_coupons();
        if ('' === $code || !in_array($code, $applied, true)) {
            wp_send_json_error(['message' => __('That coupon is not applied to this cart.', 'superwoo')], 400);
        }

        $previous_offer_state = $this->get_offer_state();
        if (!WC()->cart->remove_coupon($code)) {
            wp_send_json_error(['message' => __('This coupon could not be removed.', 'superwoo')], 400);
        }

        $this->send_fragments($previous_offer_state, null, null, [], null, __('Coupon removed.', 'superwoo'));
    }

    /**
     * Read-only endpoint used after WooCommerce Store API cart mutations.
     */
    public function ajax_refresh_cart_drawer() {
        $this->verify_ajax();
        // This endpoint also runs in the background while Buy Now is active.
        // Keep recovery available for late gateway requests. A regular cart
        // edit or storefront navigation finalizes the snapshot instead.
        if (class_exists('SuperWoo_Buy_Now_Cart')) {
            SuperWoo_Buy_Now_Cart::restore_pending(false);
        }
        superwoo_log('Cart drawer refresh requested', ['cart_count' => superwoo_cart_count()]);
        $this->send_fragments();
    }

    public function ajax_add_cross_sell() {
        $this->verify_ajax();

        $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        if (!$product_id) {
            superwoo_log('Cross-sell add rejected: missing product ID', [], 'warning');
            wp_send_json_error(['message' => __('Invalid product.', 'superwoo')], 400);
        }

        $passed = apply_filters('woocommerce_add_to_cart_validation', true, $product_id, 1, 0, []);
        if (!$passed) {
            wp_send_json_error(['message' => $this->get_cart_error_message()], 400);
        }

        $previous_offer_state = $this->get_offer_state();

        $added = WC()->cart->add_to_cart($product_id, 1);
        superwoo_log('Cross-sell add attempted', ['product_id' => $product_id, 'success' => (bool) $added]);
        if (!$added) {
            superwoo_log('Cross-sell add failed', ['product_id' => $product_id], 'error');
            wp_send_json_error(['message' => __('Product could not be added.', 'superwoo')], 400);
        }

        $allowed_quantities = $this->get_customer_cart_quantities();

        $this->send_fragments($previous_offer_state, $allowed_quantities);
    }

    public function ajax_add_product_to_cart() {
        $this->verify_ajax();

        $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        if (!$product_id && isset($_POST['add-to-cart'])) {
            $product_id = absint($_POST['add-to-cart']);
        }

        $variation_id = isset($_POST['variation_id']) ? absint($_POST['variation_id']) : 0;
        $quantity = isset($_POST['quantity']) && !is_array($_POST['quantity']) ? wc_stock_amount(wp_unslash($_POST['quantity'])) : 1;
        $quantity = max(1, $quantity);
        $variation = [];

        foreach ($_POST as $key => $value) {
            if (0 !== strpos($key, 'attribute_') || is_array($value)) {
                continue;
            }
            $variation[sanitize_key(wp_unslash($key))] = wc_clean(wp_unslash($value));
        }

        if (!$product_id && $variation_id) {
            $variation_product = wc_get_product($variation_id);
            $product_id = $variation_product ? $variation_product->get_parent_id() : 0;
        }

        $product = wc_get_product($variation_id ?: $product_id);
        if (!$product || !$product_id || in_array($product->get_type(), ['external', 'grouped'], true)) {
            wp_send_json_error(['message' => __('This product cannot be added with AJAX.', 'superwoo')], 400);
        }

        $action_id = isset($_POST['superwoo_action_id']) ? sanitize_key(wp_unslash($_POST['superwoo_action_id'])) : '';
        $before_quantity = $this->get_matching_cart_quantity($product_id, $variation_id);
        if ($this->is_duplicate_product_add_action($action_id)) {
            $this->send_fragments(null, null, $this->get_product_add_diagnostic_data($action_id, $product_id, $variation_id, $quantity, $before_quantity, $before_quantity, 'duplicate_skipped'));
        }

        $add_signature = $this->get_product_add_signature($product_id, $variation_id, $quantity, $variation);
        if ($this->is_recent_product_add_signature($add_signature)) {
            $this->send_fragments(null, null, $this->get_product_add_diagnostic_data($action_id, $product_id, $variation_id, $quantity, $before_quantity, $before_quantity, 'duplicate_skipped'));
        }

        $passed = apply_filters('woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variation);
        if (!$passed) {
            wp_send_json_error(['message' => $this->get_cart_error_message()], 400);
        }

        $previous_offer_state = $this->get_offer_state();
        // The product-page Add button adds the submitted quantity once. If the
        // page could not show inline controls (cached HTML, or a variation
        // chosen after load), the line may already be in the cart: that Add
        // must increase the existing line, never reset it to the submitted
        // amount and silently drop units the customer already had.
        // Subsequent +/- actions use the dedicated cart quantity endpoint.
        $expected_quantity = max(1, $quantity);
        $quantities_before_add = [];
        foreach (WC()->cart->get_cart() as $existing_key => $existing_item) {
            $quantities_before_add[$existing_key] = absint($existing_item['quantity'] ?? 0);
        }
        $this->active_add_protection = [
            'product_id' => $product_id,
            'variation_id' => $variation_id,
            'quantity' => $expected_quantity,
            'primary_add_seen' => false,
        ];
        $active_add_guard = [$this, 'guard_active_add_reentry'];
        add_filter('woocommerce_add_to_cart_validation', $active_add_guard, PHP_INT_MIN, 6);
        try {
            $added = WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variation);
        } finally {
            remove_filter('woocommerce_add_to_cart_validation', $active_add_guard, PHP_INT_MIN);
            $this->active_add_protection = [];
        }
        if (!$added) {
            wp_send_json_error(['message' => $this->get_cart_error_message()], 400);
        }
        if (!empty($quantities_before_add[$added])) {
            $expected_quantity = $quantities_before_add[$added] + max(1, $quantity);
        }

        // Some variation/bundle integrations mutate line quantities from cart
        // hooks even though this request was submitted once. The cart line
        // returned by WooCommerce belongs to this request, so lock it to the
        // exact customer-requested result before totals and fragments run.
        $current_added_quantity = isset(WC()->cart->cart_contents[$added]['quantity'])
            ? max(1, absint(WC()->cart->cart_contents[$added]['quantity']))
            : 0;
        if ($current_added_quantity !== $expected_quantity) {
            $this->set_cart_item_quantity_safely(WC()->cart, $added, $expected_quantity, false);
        }
        $protected_quantities = [$added => $expected_quantity];
        $allowed_quantities = $this->get_customer_cart_quantities();
        $allowed_quantities[$added] = $expected_quantity;

        $this->remember_product_add_action($action_id);
        $this->remember_product_add_signature($add_signature);
        $this->log_product_add_diagnostic('added', $product_id, $variation_id, $quantity, $action_id);
        do_action('woocommerce_ajax_added_to_cart', $product_id);

        $this->send_fragments(
            $previous_offer_state,
            $allowed_quantities,
            $this->get_product_add_diagnostic_data($action_id, $product_id, $variation_id, $quantity, $before_quantity, $this->get_matching_cart_quantity($product_id, $variation_id), 'added'),
            $protected_quantities
        );
    }

    public function guard_active_add_reentry($passed, $product_id, $quantity, $variation_id = 0, $variation = [], $cart_item_data = []) {
        if (empty($this->active_add_protection)) {
            return $passed;
        }

        if (
            absint($product_id) !== absint($this->active_add_protection['product_id'] ?? 0)
            || absint($variation_id) !== absint($this->active_add_protection['variation_id'] ?? 0)
        ) {
            return $passed;
        }

        // The first matching validation belongs to the customer's request.
        // Reject recursive adds of the same line in the same AJAX call.
        if (empty($this->active_add_protection['primary_add_seen'])) {
            $this->active_add_protection['primary_add_seen'] = true;
            return $passed;
        }

        return false;
    }

    /**
     * Set a cart line through WooCommerce while temporarily rejecting a
     * recursive same-product add from quantity-update callbacks.
     */
    private function set_cart_item_quantity_safely($cart, $cart_item_key, $quantity, $refresh = true) {
        if (!is_object($cart) || empty($cart->cart_contents[$cart_item_key])) {
            return false;
        }

        $cart_item = $cart->cart_contents[$cart_item_key];
        $product_id = absint($cart_item['product_id'] ?? 0);
        $variation_id = absint($cart_item['variation_id'] ?? 0);
        $reentry_guard = static function ($passed, $candidate_product_id, $candidate_quantity, $candidate_variation_id = 0) use ($product_id, $variation_id) {
            if (absint($candidate_product_id) === $product_id && absint($candidate_variation_id) === $variation_id) {
                return false;
            }
            return $passed;
        };

        add_filter('woocommerce_add_to_cart_validation', $reentry_guard, PHP_INT_MIN, 6);
        try {
            return $cart->set_quantity($cart_item_key, max(1, absint($quantity)), $refresh);
        } finally {
            remove_filter('woocommerce_add_to_cart_validation', $reentry_guard, PHP_INT_MIN);
        }
    }

    public function get_cross_sell_products() {
        $settings = superwoo_get_settings();
        if (empty($settings['cart_drawer_crosssell']) || !WC()->cart || WC()->cart->is_empty()) {
            return [];
        }

        $ids = [];
        foreach (WC()->cart->get_cart() as $item) {
            if (empty($item['data']) || !($item['data'] instanceof WC_Product)) {
                continue;
            }

            $ids = array_merge($ids, $item['data']->get_cross_sell_ids());
        }

        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        $has_explicit_cross_sells = !empty($ids);
        $this->recommendation_is_explicit = $has_explicit_cross_sells;
        if (empty($ids)) {
            $cart_product_ids = array_map(static function ($item) {
                return absint($item['product_id'] ?? 0);
            }, WC()->cart->get_cart());

            $ids = wc_get_related_products(reset($cart_product_ids), 6, $cart_product_ids);
        }

        $ids = array_slice($ids, 0, 6);
        $products = [];

        $cart_product_ids = array_map(static function ($item) {
            return absint($item['product_id'] ?? 0);
        }, WC()->cart->get_cart());
        foreach ($ids as $id) {
            $product = wc_get_product($id);
            if ($product && !in_array($id, $cart_product_ids, true) && $product->is_visible() && $product->is_purchasable() && $product->is_in_stock() && 'simple' === $product->get_type()) {
                $products[] = $product;
            }
        }

        $this->recommendation_heading = $has_explicit_cross_sells
            ? __('You may also like', 'superwoo')
            : __('Related products', 'superwoo');
        return $products;
    }

    public function get_recommendation_heading($custom_heading = '') {
        if ($this->recommendation_is_explicit && is_string($custom_heading) && '' !== trim($custom_heading)) {
            return sanitize_text_field($custom_heading);
        }

        return $this->recommendation_heading ?: __('You may also like', 'superwoo');
    }

    public function get_free_shipping_message() {
        return '';
    }

    public function get_cart_notice_message() {
        if (function_exists('superwoo_cart_offer_state')) {
            $state = superwoo_cart_offer_state();
            if (is_array($state)) {
                foreach (['gifts', 'discounts'] as $type) {
                    $items = isset($state[$type]) && is_array($state[$type]) ? $state[$type] : [];
                    foreach ($items as $item) {
                        if (is_array($item) && !empty($item['message'])) {
                            return wp_strip_all_tags((string) $item['message']);
                        }
                    }
                }
            }
        }

        return '';
    }

    /**
     * True once WooCommerce has a chosen shipping rate for this cart. Rates exist
     * as soon as the shopper's location (or the store's default customer location)
     * matches a shipping zone; an address typed at checkout is not required.
     */
    public static function cart_has_shipping_rate($cart) {
        if (!is_object($cart) || !method_exists($cart, 'get_shipping_methods')) {
            return false;
        }
        if (method_exists($cart, 'show_shipping') && !$cart->show_shipping()) {
            return false;
        }
        return !empty($cart->get_shipping_methods());
    }

    /** Delivery belongs to the shared progress card, never the top banner. */
    public function get_delivery_progress() {
        $threshold = $this->get_free_delivery_threshold();
        if ($threshold <= 0 || !WC()->cart || WC()->cart->is_empty()) {
            return [];
        }

        if (!WC()->cart->needs_shipping()) {
            return [];
        }
        $subtotal = $this->get_notice_cart_subtotal();
        // Only announce unlocked delivery after WooCommerce has calculated a
        // real zero-cost shipping rate for this cart.
        if (self::cart_has_shipping_rate(WC()->cart) && (float) WC()->cart->get_shipping_total() <= 0 && (float) WC()->cart->get_shipping_tax() <= 0) {
            return ['message' => __('Free delivery is applied to this order.', 'superwoo'), 'current' => $subtotal, 'target' => $threshold, 'applied' => true];
        }

        if ($subtotal >= $threshold) {
            return [];
        }

        $remaining = max(0, $threshold - $subtotal);
        /* translators: %s: amount remaining before free delivery is unlocked. */
        $message = sprintf(
            __('Add %1$s more to unlock free delivery.', 'superwoo'),
            wp_strip_all_tags(superwoo_format_selected_currency_amount($remaining))
        );
        return ['message' => $message, 'current' => $subtotal, 'target' => $threshold, 'applied' => false];
    }

    private function get_free_delivery_threshold() {
        return (float) get_option('superwoo_offer_free_delivery_threshold', 0);
    }

    private function get_notice_cart_subtotal() {
        if (!WC()->cart) {
            return 0;
        }

        $subtotal = 0;
        foreach (WC()->cart->get_cart() as $item) {
            if (!empty($item['superwoo_free_gift'])) {
                continue;
            }

            $subtotal += isset($item['line_subtotal']) ? (float) $item['line_subtotal'] : 0;
        }

        return max(0, $subtotal);
    }

    public function get_mobile_nav_items() {
        return [
            [
                'key'   => 'home',
                'label' => __('Home', 'superwoo'),
                'url'   => home_url('/'),
                'active' => is_front_page() || is_home(),
            ],
            [
                'key'    => 'search',
                'label'  => __('Search', 'superwoo'),
                'url'    => add_query_arg(['s' => '', 'post_type' => 'product'], home_url('/')),
                'button' => true,
                'active' => is_search(),
            ],
            [
                'key'   => 'account',
                'label' => __('Account', 'superwoo'),
                'url'   => home_url('/dashboard/'),
                'active' => $this->is_dashboard_page(),
            ],
            [
                'key'    => 'cart',
                'label'  => __('Cart', 'superwoo'),
                'url'    => wc_get_cart_url(),
                'button' => true,
                'active' => is_cart(),
            ],
        ];
    }

    public function mobile_nav_icon($key) {
        $icons = [
            'home' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10.8 12 3l9 7.8"/><path d="M5 9.5V21h14V9.5M9 21v-7h6v7"/></svg>',
            'search' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 4.5 4.5"/></svg>',
            'account' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="7.5" r="4"/><path d="M4.5 21v-1.5a7.5 7.5 0 0 1 15 0V21"/></svg>',
            'cart' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l1 13H4L5 8Z"/><path d="M8 8V6a4 4 0 0 1 8 0v2"/></svg>',
        ];

        return $icons[$key] ?? '';
    }

    private function is_dashboard_page() {
        if (is_page('dashboard')) {
            return true;
        }

        $path = isset($_SERVER['REQUEST_URI']) ? wp_parse_url(esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])), PHP_URL_PATH) : '';
        $path = strtolower(trim(rawurldecode((string) $path), '/'));
        $home_path = strtolower(trim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/'));

        if ($home_path && (0 === strpos($path, $home_path . '/') || $path === $home_path)) {
            $path = trim(substr($path, strlen($home_path)), '/');
        }

        return 'dashboard' === $path || 0 === strpos($path, 'dashboard/') || false !== strpos('/' . $path . '/', '/dashboard/');
    }

    private function verify_ajax() {
        if (!superwoo_is_woocommerce_active() || !WC()->cart) {
            superwoo_log('Cart drawer AJAX failed: WooCommerce cart unavailable', [], 'error');
            wp_send_json_error(['message' => __('WooCommerce cart is unavailable.', 'superwoo')], 400);
        }

        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!$nonce && isset($_POST['security'])) {
            $nonce = sanitize_text_field(wp_unslash($_POST['security']));
        }

        if (!$nonce || !wp_verify_nonce($nonce, 'superwoo_cart_nonce')) {
            superwoo_log('Cart drawer AJAX failed: invalid security token', [], 'warning');
            wp_send_json_error([
                'code' => 'superwoo_invalid_nonce',
                'message' => __('Security check failed.', 'superwoo'),
            ], 403);
        }
        $action = isset($_POST['action']) ? sanitize_key(wp_unslash($_POST['action'])) : '';
        if (!$action && isset($_GET['wc-ajax'])) {
            $action = sanitize_key(wp_unslash($_GET['wc-ajax'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        if (in_array($action, ['superwoo_update_cart_item', 'superwoo_remove_cart_item', 'superwoo_apply_cart_coupon', 'superwoo_remove_cart_coupon', 'superwoo_add_cross_sell', 'superwoo_add_product_to_cart'], true)
            && class_exists('SuperWoo_Buy_Now_Cart')) {
            SuperWoo_Buy_Now_Cart::restore_pending();
        }
    }

    private function get_cart_item($cart_item_key) {
        $cart = WC()->cart ? WC()->cart->get_cart() : [];
        return isset($cart[$cart_item_key]) ? $cart[$cart_item_key] : null;
    }

    /**
     * Prevent the same browser action from adding a product twice when a
     * theme, Elementor, or a duplicated frontend script submits it again.
     */
    private function is_duplicate_product_add_action($action_id) {
        if (!$action_id || !WC()->session) {
            return false;
        }

        $actions = WC()->session->get('superwoo_product_add_actions', []);
        if (!is_array($actions)) {
            return false;
        }

        $now = time();
        foreach ($actions as $id => $timestamp) {
            if ($now - absint($timestamp) > 300) {
                unset($actions[$id]);
            }
        }

        return isset($actions[$action_id]);
    }

    private function remember_product_add_action($action_id) {
        if (!$action_id || !WC()->session) {
            return;
        }

        $actions = WC()->session->get('superwoo_product_add_actions', []);
        $actions = is_array($actions) ? $actions : [];
        $actions[$action_id] = time();

        if (count($actions) > 20) {
            asort($actions, SORT_NUMERIC);
            $actions = array_slice($actions, -20, null, true);
        }

        WC()->session->set('superwoo_product_add_actions', $actions);
    }

    private function get_product_add_signature($product_id, $variation_id, $quantity, $variation) {
        ksort($variation);

        return md5(wp_json_encode([
            absint($product_id),
            absint($variation_id),
            max(1, absint($quantity)),
            $variation,
        ]));
    }

    private function is_recent_product_add_signature($signature) {
        if (!$signature || !WC()->session) {
            return false;
        }

        $recent = WC()->session->get('superwoo_recent_product_adds', []);
        $recent = is_array($recent) ? $recent : [];
        $now = microtime(true);

        foreach ($recent as $key => $timestamp) {
            if ($now - (float) $timestamp > 5) {
                unset($recent[$key]);
            }
        }

        WC()->session->set('superwoo_recent_product_adds', $recent);

        return isset($recent[$signature]) && $now - (float) $recent[$signature] < 2.5;
    }

    private function remember_product_add_signature($signature) {
        if (!$signature || !WC()->session) {
            return;
        }

        $recent = WC()->session->get('superwoo_recent_product_adds', []);
        $recent = is_array($recent) ? $recent : [];
        $recent[$signature] = microtime(true);
        WC()->session->set('superwoo_recent_product_adds', array_slice($recent, -20, null, true));
    }

    private function log_product_add_diagnostic($stage, $product_id, $variation_id, $requested_quantity, $action_id) {
        $settings = superwoo_get_settings();
        if (empty($settings['enable_add_to_cart_diagnostics']) || !WC()->cart) {
            return;
        }

        superwoo_log('Add-to-cart diagnostic', [
            'action_id' => $action_id,
            'cart_quantity' => $this->get_matching_cart_quantity($product_id, $variation_id),
            'product_id' => absint($product_id),
            'requested_quantity' => absint($requested_quantity),
            'stage' => sanitize_key($stage),
            'variation_id' => absint($variation_id),
        ], 'debug');
    }

    private function get_matching_cart_quantity($product_id, $variation_id) {
        if (!WC()->cart) {
            return 0;
        }

        $matching_quantity = 0;
        foreach (WC()->cart->get_cart() as $item) {
            if (absint($item['product_id'] ?? 0) !== absint($product_id) || absint($item['variation_id'] ?? 0) !== absint($variation_id)) {
                continue;
            }

            $matching_quantity += absint($item['quantity'] ?? 0);
        }

        return $matching_quantity;
    }

    private function get_product_add_diagnostic_data($action_id, $product_id, $variation_id, $requested_quantity, $before_quantity, $after_quantity, $stage, $filtered_quantity = null) {
        if (!$this->should_trace_product_add()) {
            return null;
        }

        return [
            'action_id' => $action_id,
            'after_quantity' => absint($after_quantity),
            'before_quantity' => absint($before_quantity),
            'filtered_quantity' => null === $filtered_quantity ? null : absint($filtered_quantity),
            'product_id' => absint($product_id),
            'requested_quantity' => absint($requested_quantity),
            'stage' => sanitize_key($stage),
            'variation_id' => absint($variation_id),
        ];
    }

    private function should_trace_product_add() {
        $settings = superwoo_get_settings();

        return !empty($settings['enable_add_to_cart_diagnostics']) || !empty($_POST['superwoo_quantity_trace']);
    }

    private function get_cart_error_message() {
        $notices = wc_get_notices('error');
        if (!empty($notices)) {
            $notice = reset($notices);
            $message = is_array($notice) && isset($notice['notice']) ? $notice['notice'] : $notice;
            wc_clear_notices();

            return wp_strip_all_tags((string) $message);
        }

        return __('Product could not be added to the cart.', 'superwoo');
    }

    private function get_offer_state() {
        if (!function_exists('superwoo_cart_offer_state')) {
            return [
                'discounts' => [],
                'gifts'     => [],
            ];
        }

        $state = superwoo_cart_offer_state();

        return is_array($state) ? $state : [
            'discounts' => [],
            'gifts'     => [],
        ];
    }

    private function get_offer_events($previous_offer_state, $next_offer_state) {
        if (!is_array($previous_offer_state) || !is_array($next_offer_state)) {
            return [];
        }

        $events = [];
        foreach (['gifts', 'discounts'] as $type) {
            $previous_items = isset($previous_offer_state[$type]) && is_array($previous_offer_state[$type]) ? $previous_offer_state[$type] : [];
            $next_items = isset($next_offer_state[$type]) && is_array($next_offer_state[$type]) ? $next_offer_state[$type] : [];

            foreach ($next_items as $id => $item) {
                if (array_key_exists($id, $previous_items)) {
                    continue;
                }

                $message = is_array($item) && !empty($item['message']) ? wp_strip_all_tags($item['message']) : '';
                if ('' === $message) {
                    continue;
                }

                $events[] = [
                    'type'    => $type,
                    'id'      => (string) $id,
                    'message' => $message,
                ];
            }
        }

        return $events;
    }

    private function get_customer_cart_quantities() {
        $quantities = [];

        if (!WC()->cart) {
            return $quantities;
        }

        foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
            if (!empty($cart_item['superwoo_free_gift'])) {
                continue;
            }

            $quantities[$cart_item_key] = max(1, absint($cart_item['quantity'] ?? 1));
        }

        return $quantities;
    }

    private function restore_customer_cart_quantities($allowed_quantities) {
        if (!is_array($allowed_quantities) || !WC()->cart) {
            return false;
        }

        $changed = false;
        foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
            if (!empty($cart_item['superwoo_free_gift'])) {
                continue;
            }

            if (!array_key_exists($cart_item_key, $allowed_quantities)) {
                WC()->cart->remove_cart_item($cart_item_key);
                $changed = true;
                continue;
            }

            $allowed_quantity = max(1, absint($allowed_quantities[$cart_item_key]));
            $current_quantity = max(1, absint($cart_item['quantity'] ?? 1));
            if ($current_quantity !== $allowed_quantity) {
                $this->set_cart_item_quantity_safely(WC()->cart, $cart_item_key, $allowed_quantity, false);
                $changed = true;
            }
        }

        return $changed;
    }

    private function persist_cart_session() {
        if (!WC()->cart) {
            return;
        }

        // Let WooCommerce persist the complete cart payload (cart, totals,
        // coupons and chosen shipping), instead of writing an isolated `cart`
        // session key that can leave an older state behind on the next request.
        WC()->cart->set_session();

        if (WC()->session && is_callable([WC()->session, 'set_customer_session_cookie'])) {
            WC()->session->set_customer_session_cookie(true);
        }
    }

    private function send_fragments($previous_offer_state = null, $allowed_quantities = null, $diagnostic = null, $protected_quantities = [], $updated_item_key = null, $cart_notice = '') {
        wc_clear_notices();
        if (null === $allowed_quantities) {
            $allowed_quantities = $this->get_customer_cart_quantities();
        }

        // Some third-party callbacks run during calculate_totals().  Run one
        // calculation only and restore the cart line(s) owned by this request at
        // the end of that hook, before WooCommerce derives totals and fragments.
        $quantity_protector = null;
        $expected_quantities = is_array($allowed_quantities) ? $allowed_quantities : [];
        if (is_array($protected_quantities)) {
            $expected_quantities = array_merge($expected_quantities, $protected_quantities);
        }
        if (!empty($expected_quantities)) {
            $quantity_protector = function ($cart) use ($expected_quantities) {
                if (!is_object($cart)) {
                    return;
                }

                foreach ($expected_quantities as $cart_item_key => $expected_quantity) {
                    $current_quantity = isset($cart->cart_contents[$cart_item_key]['quantity'])
                        ? max(1, absint($cart->cart_contents[$cart_item_key]['quantity']))
                        : 0;
                    if ($current_quantity && $current_quantity !== max(1, absint($expected_quantity))) {
                        $this->set_cart_item_quantity_safely($cart, $cart_item_key, $expected_quantity, false);
                    }
                }
            };
            add_action('woocommerce_before_calculate_totals', $quantity_protector, PHP_INT_MAX);
        }

        WC()->cart->calculate_totals();
        if ($quantity_protector) {
            remove_action('woocommerce_before_calculate_totals', $quantity_protector, PHP_INT_MAX);
        }

        if (null !== $allowed_quantities && $this->restore_customer_cart_quantities($allowed_quantities)) {
            // Quantity reconciliation must be reflected in the same totals
            // snapshot stored in the session and returned to the browser.
            // The end-of-hook guard keeps third-party callbacks from changing
            // the retained customer quantities during this bounded pass.
            $quantity_protector = function ($cart) use ($allowed_quantities, $protected_quantities) {
                if (!is_object($cart)) {
                    return;
                }
                foreach (array_merge($allowed_quantities, is_array($protected_quantities) ? $protected_quantities : []) as $key => $expected) {
                    if (isset($cart->cart_contents[$key]['quantity']) && max(1, absint($cart->cart_contents[$key]['quantity'])) !== max(1, absint($expected))) {
                        $this->set_cart_item_quantity_safely($cart, $key, $expected, false);
                    }
                }
            };
            add_action('woocommerce_before_calculate_totals', $quantity_protector, PHP_INT_MAX);
            WC()->cart->calculate_totals();
            remove_action('woocommerce_before_calculate_totals', $quantity_protector, PHP_INT_MAX);
        }
        $this->persist_cart_session();

        if (null !== $updated_item_key && WC()->session) {
            $saved_cart = WC()->session->get('cart', []);
            $saved_quantity = is_array($saved_cart) && isset($saved_cart[$updated_item_key])
                ? absint($saved_cart[$updated_item_key]['quantity'] ?? 0) : 0;
            $expected_quantity = absint($protected_quantities[$updated_item_key] ?? 0);
            if (!$expected_quantity || $saved_quantity !== $expected_quantity) {
                wp_send_json_error([
                    'code' => 'superwoo_cart_not_persisted',
                    'message' => __('The cart update was not saved. Please try again.', 'superwoo'),
                ], 409);
            }
        }

        $offer_state = $this->get_offer_state();

        $is_quantity_update = null !== $updated_item_key;
        $response = [
            // The inner fragment already contains notices, totals and checkout.
            // Render it once. Quantity edits retain existing recommendations.
            'fragments'   => ['.superwoo-cart-drawer__inner' => superwoo_cart_drawer_inner_fragment_html($this, !$is_quantity_update)],
            'preserveCrossSells' => $is_quantity_update,
            'cart_hash'   => WC()->cart->get_cart_hash(),
            'count'       => superwoo_cart_count(),
            'offerState'  => $offer_state,
            'offerEvents' => null === $previous_offer_state ? [] : $this->get_offer_events($previous_offer_state, $offer_state),
        ];

        if (null !== $updated_item_key) {
            $updated_item = $this->get_cart_item($updated_item_key);
            $response['updatedQuantity'] = $updated_item ? absint($updated_item['quantity'] ?? 0) : 0;
        }

        if ('' !== $cart_notice) {
            $response['cartNotice'] = sanitize_text_field($cart_notice);
        }

        if (is_array($diagnostic)) {
            $response['diagnostic'] = $diagnostic;
        }

        wp_send_json_success($response);
    }
}
