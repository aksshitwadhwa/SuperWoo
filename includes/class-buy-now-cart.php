<?php
defined('ABSPATH') || exit;

/**
 * Keep a Razorpay Magic Checkout product-page purchase separate from the shop cart.
 * Razorpay creates its draft order from WC()->cart before opening its modal.
 */
class SuperWoo_Buy_Now_Cart {
    private const SESSION_KEY = 'superwoo_buy_now_saved_cart_v1';
    private const DISABLED_RECOVERY_WINDOW = 1800;
    private const USER_BACKUP_KEY = '_superwoo_buy_now_backup';
    private const USER_BACKUP_WINDOW = 172800; // WooCommerce's 48h session lifetime.
    private $request_snapshot = null;
    private $request_customer_id = null;
    private $gateway_request = false;
    private $preparing_product = false;

    public function hooks() {
        add_action('wp_ajax_superwoo_snapshot_buy_now_cart', [$this, 'ajax_snapshot_cart']);
        add_action('wp_ajax_nopriv_superwoo_snapshot_buy_now_cart', [$this, 'ajax_snapshot_cart']);
        add_action('wp_ajax_superwoo_refresh_buy_now_nonce', [$this, 'ajax_refresh_snapshot_nonce']);
        add_action('wp_ajax_nopriv_superwoo_refresh_buy_now_nonce', [$this, 'ajax_refresh_snapshot_nonce']);
        // Runs after REST authentication and before any 1cc permission check
        // or callback can start WooCommerce's session.
        add_filter('rest_pre_dispatch', [$this, 'shield_signed_in_session_from_gateway_request'], 1, 3);
        add_filter('rest_dispatch_request', [$this, 'restore_before_regular_cart_api'], 4, 4);
        add_filter('rest_dispatch_request', [$this, 'remember_before_razorpay_request'], 3, 4);
        add_filter('rest_dispatch_request', [$this, 'prepare_razorpay_order'], 5, 4);
        add_filter('rest_request_after_callbacks', [$this, 'restore_after_razorpay_request'], PHP_INT_MAX, 3);
        add_filter('woocommerce_add_to_cart_validation', [$this, 'restore_before_customer_add'], 1);
        add_action('template_redirect', [$this, 'restore_before_cart_fragments'], -10);
        add_action('template_redirect', [$this, 'restore_on_storefront'], 0);
        // WooCommerce empties the cart on the order-received page at
        // template_redirect priority 20. Restore the shopper's original cart
        // only after that, or the Buy Now payment wipes it.
        add_action('template_redirect', [$this, 'restore_after_order_received'], 30);
        add_action('wp_loaded', [$this, 'restore_before_native_cart_form'], 19);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function enqueue_assets() {
        if (!self::feature_enabled() || !is_product()) {
            return;
        }
        wp_enqueue_script('superwoo-buy-now-cart', SUPERWOO_URL . 'public/js/buy-now-cart.js', [], SUPERWOO_VERSION . '.' . filemtime(SUPERWOO_PATH . 'public/js/buy-now-cart.js'), true);
        wp_localize_script('superwoo-buy-now-cart', 'SuperWooBuyNowCart', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('superwoo_buy_now_snapshot'),
            'error' => __('Buy Now could not preserve your cart. Please try again.', 'superwoo'),
        ]);
    }

    /** Save the normal cart before Razorpay can start any checkout request. */
    public function ajax_snapshot_cart() {
        if (!self::feature_enabled()) {
            wp_send_json_error(['code' => 'superwoo_buy_now_disabled'], 410);
        }
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'superwoo_buy_now_snapshot')) {
            wp_send_json_error(['code' => 'superwoo_buy_now_invalid_nonce'], 403);
        }
        if (!function_exists('wc_load_cart') || !function_exists('WC')) {
            wp_send_json_error(['code' => 'superwoo_buy_now_cart_unavailable'], 503);
        }
        $cart_was_missing = null === WC()->cart;
        wc_load_cart();
        if ($cart_was_missing && WC()->cart) {
            // admin-ajax runs after wp_loaded. A newly created WC_Cart will
            // otherwise miss WooCommerce's session hydration action.
            WC()->cart->get_cart_from_session();
        }
        if (!WC()->cart || !WC()->session) {
            wp_send_json_error(['code' => 'superwoo_buy_now_cart_unavailable'], 503);
        }

        // A second attempt must not snapshot a temporary product left behind
        // by the first attempt. Normal cart edits finalize recovery first.
        self::restore_pending();
        $saved = $this->snapshot();
        WC()->session->set(self::SESSION_KEY, $saved);
        $stored = WC()->session->get(self::SESSION_KEY);
        if (!is_array($stored) || !isset($stored['cart']) || $stored['cart'] !== $saved['cart']) {
            wp_send_json_error(['code' => 'superwoo_buy_now_snapshot_not_saved'], 503);
        }
        if (is_callable([WC()->session, 'set_customer_session_cookie'])) {
            WC()->session->set_customer_session_cookie(true);
        }
        // wp_send_json_success exits before WooCommerce's shutdown save. The
        // browser may start its next request as soon as it receives that JSON.
        // Commit the recovery copy before acknowledging the snapshot.
        if (!self::persist_snapshot($saved)) {
            wp_send_json_error(['code' => 'superwoo_buy_now_snapshot_not_saved'], 503);
        }
        wp_send_json_success(['saved' => true, 'count' => count($saved['cart'])]);
    }

    public function ajax_refresh_snapshot_nonce() {
        if (!self::feature_enabled()) {
            wp_send_json_error(['code' => 'superwoo_buy_now_disabled'], 410);
        }
        nocache_headers();
        wp_send_json_success(['nonce' => wp_create_nonce('superwoo_buy_now_snapshot')]);
    }

    /**
     * Razorpay sends /1cc/v1/abandoned-cart without the X-WP-Nonce header, so
     * WordPress runs it as a logged-out request. WooCommerce then sees a
     * signed-in shopper's session cookie with no signed-in user and destroys
     * that session: the cart, SuperWoo's Buy Now snapshot and the cart cookies.
     * The next page load rebuilt the cart from the persistent cart, which still
     * held the temporary Buy Now product. Hide that cookie from this one
     * request so WooCommerce starts a throwaway guest session instead.
     */
    public function shield_signed_in_session_from_gateway_request($result, $server, $request) {
        if (null !== $result || !is_object($request) || !method_exists($request, 'get_route')
            || 0 !== strpos((string) $request->get_route(), '/1cc/v1/') || get_current_user_id()) {
            return $result;
        }
        self::hide_signed_in_session_cookie();
        return $result;
    }

    /** Remove a registered customer's WooCommerce session cookie from the current request only. */
    public static function hide_signed_in_session_cookie() {
        $cookie_name = apply_filters('woocommerce_cookie', 'wp_woocommerce_session_' . (defined('COOKIEHASH') ? COOKIEHASH : ''));
        if (empty($_COOKIE[$cookie_name]) || !is_string($_COOKIE[$cookie_name])) {
            return false;
        }
        $customer_id = explode('||', wp_unslash($_COOKIE[$cookie_name]))[0];
        // WooCommerce gives signed-in customers their numeric user id and
        // guests a generated id ("t_" prefixed or a 32-character hash).
        if (!ctype_digit($customer_id) || (int) $customer_id < 1) {
            return false;
        }
        unset($_COOKIE[$cookie_name]);
        return true;
    }

    /** A normal Store API cart read must never expose Razorpay's temporary cart. */
    public function restore_before_regular_cart_api($result, $request, $route, $handler) {
        $method = $request->get_method();
        if (null !== $result || !preg_match('#^/wc/store/v1/cart(?:/|$)#', $route)
            || !in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true) || !function_exists('wc_load_cart')) {
            return $result;
        }
        wc_load_cart();
        self::restore_pending('GET' !== $method);
        return $result;
    }

    /** Retain the original independently of a gateway replacing its WC session object. */
    public function remember_before_razorpay_request($result, $request, $route, $handler) {
        if (null !== $result || 0 !== strpos($route, '/1cc/v1/') || !function_exists('wc_load_cart')) {
            return $result;
        }
        wc_load_cart();
        // A cart-drawer checkout (no pdpCheckout) must be built from the
        // customer's real cart. If an earlier Buy Now request ended before its
        // restore ran, the session can still hold the temporary product; put
        // the original cart back and end that Buy Now flow before Razorpay
        // creates its order.
        if ('/1cc/v1/order/create' === $route && 'POST' === $request->get_method()) {
            $params = $request->get_params();
            if (empty($params['pdpCheckout']) && WC()->session && WC()->cart) {
                self::restore_pending();
            }
        }
        $this->gateway_request = true;
        $this->request_snapshot = null;
        $this->request_customer_id = null;
        if (WC()->session) {
            $this->request_snapshot = WC()->session->get(self::SESSION_KEY);
            $this->request_customer_id = is_callable([WC()->session, 'get_customer_id']) ? (string) WC()->session->get_customer_id() : null;
        }
        return $result;
    }

    /** A regular customer add resumes the original cart before WooCommerce changes it. */
    public function restore_before_customer_add($passed) {
        if (!$this->gateway_request && !$this->preparing_product && $passed) {
            self::restore_pending() || self::restore_from_user_backup();
        }
        return $passed;
    }

    public function restore_before_cart_fragments() {
        $action = isset($_GET['wc-ajax']) ? sanitize_key(wp_unslash($_GET['wc-ajax'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (in_array($action, ['get_refreshed_fragments', 'superwoo_update_cart_item', 'superwoo_remove_cart_item'], true)) {
            self::restore_pending(false) || self::restore_from_user_backup();
        } elseif (in_array($action, ['apply_coupon', 'remove_coupon', 'update_shipping_method'], true)) {
            // Native WooCommerce cart edits: finalize recovery first so the
            // edit lands on the real cart and is not reverted by a later
            // Razorpay callback restoring the older snapshot.
            self::restore_pending();
        }
    }

    /**
     * WooCommerce's cart form handlers (update quantities, remove/undo item,
     * apply coupon) run on wp_loaded at priority 20, before the storefront
     * restore on template_redirect. Finalize a pending Buy Now snapshot first
     * so the edit applies to the real cart instead of being overwritten.
     */
    public function restore_before_native_cart_form() {
        if (is_admin() || wp_doing_ajax() || !function_exists('WC') || !WC()->cart) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification -- read-only detection; WooCommerce verifies its own nonce.
        $is_cart_edit = !empty($_POST['update_cart']) || !empty($_POST['apply_coupon']) || !empty($_POST['proceed'])
            || isset($_GET['remove_item']) || isset($_GET['undo_item']) || isset($_GET['remove_coupon']);
        // phpcs:enable
        if ($is_cart_edit) {
            self::restore_pending();
        }
    }

    public function prepare_razorpay_order($result, $request, $route, $handler) {
        if (null !== $result || '/1cc/v1/order/create' !== $route || 'POST' !== $request->get_method()) {
            return $result;
        }

        $params = $request->get_params();
        if (empty($params['pdpCheckout'])) {
            return $result;
        }
        if (!wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) {
            return new WP_Error('superwoo_buy_now_nonce', __('Buy Now session could not be verified.', 'superwoo'), ['status' => 401]);
        }
        if (!function_exists('wc_load_cart') || !function_exists('WC')) {
            return new WP_Error('superwoo_buy_now_cart', __('Cart is unavailable. Please try again.', 'superwoo'), ['status' => 503]);
        }

        $cart_was_missing = null === WC()->cart;
        wc_load_cart();
        if ($cart_was_missing && WC()->cart) {
            WC()->cart->get_cart_from_session();
        }
        if (!WC()->cart || !WC()->session) {
            return new WP_Error('superwoo_buy_now_cart', __('Cart is unavailable. Please try again.', 'superwoo'), ['status' => 503]);
        }

        // The kill switch is authoritative for every new order request. A
        // pending snapshot is handled separately by recovery hooks; it never
        // authorizes this request to start a new temporary SuperWoo cart.
        if (!self::feature_enabled()) {
            return $result;
        }

        $product_id = isset($params['productId']) ? absint($params['productId']) : 0;
        $variation_id = isset($params['variationId']) ? absint($params['variationId']) : 0;
        $quantity = isset($params['quantity']) ? wc_stock_amount($params['quantity']) : 1;
        $product = wc_get_product($variation_id ?: $product_id);
        if (!$product_id || !$product || $quantity < 1 || $quantity > 1000 || !$product->is_purchasable()) {
            return new WP_Error('superwoo_buy_now_product', __('Please choose a valid product and quantity.', 'superwoo'), ['status' => 400]);
        }
        if ($variation_id && (int) $product->get_parent_id() !== $product_id) {
            return new WP_Error('superwoo_buy_now_variation', __('The selected variation does not belong to this product.', 'superwoo'), ['status' => 400]);
        }
        if (!$variation_id && $product->is_type('variable')) {
            return new WP_Error('superwoo_buy_now_variation', __('Please choose product options before buying.', 'superwoo'), ['status' => 400]);
        }

        $variations = [];
        if (!empty($params['variations'])) {
            $decoded = is_array($params['variations']) ? $params['variations'] : json_decode((string) $params['variations'], true);
            if (!is_array($decoded)) {
                return new WP_Error('superwoo_buy_now_variation', __('Invalid product options.', 'superwoo'), ['status' => 400]);
            }
            foreach ($decoded as $key => $value) {
                if (is_scalar($value)) {
                    $variations[sanitize_key($key)] = wc_clean((string) $value);
                }
            }
        }
        // The installed Razorpay integration forwards product-page custom
        // fields in fieldObj when it builds its temporary cart. Preserve those
        // same selected values before its draft order is created.
        if (!empty($params['fieldObj']) && is_array($params['fieldObj'])) {
            foreach ($params['fieldObj'] as $key => $value) {
                if (is_scalar($value) && '' !== (string) $value) {
                    $variations[sanitize_text_field((string) $key)] = wc_clean((string) $value);
                }
            }
        }

        $saved = WC()->session->get(self::SESSION_KEY);
        if (!is_array($saved) || !isset($saved['cart']) || !is_array($saved['cart'])) {
            // The original cart can be empty. It still must replace the
            // temporary Buy Now product after the gateway builds its order.
            $saved = $this->snapshot();
            WC()->session->set(self::SESSION_KEY, $saved);
            if (!self::persist_snapshot($saved)) {
                return new WP_Error('superwoo_buy_now_snapshot_not_saved', __('Buy Now could not safely preserve your cart. Please try again.', 'superwoo'), ['status' => 503]);
            }
        } elseif (!self::persisted_snapshot_matches(WC()->session, $saved)) {
            // A concurrent cart request may have finalized or replaced this
            // flow since its in-memory session was loaded. Never start a
            // temporary checkout from an uncommitted/stale recovery copy.
            return new WP_Error('superwoo_buy_now_snapshot_stale', __('Your cart changed during Buy Now. Please try again.', 'superwoo'), ['status' => 409]);
        }
        $this->request_snapshot = $saved;
        $this->request_customer_id = is_callable([WC()->session, 'get_customer_id']) ? (string) WC()->session->get_customer_id() : null;

        WC()->cart->empty_cart(false);
        $this->preparing_product = true;
        try {
            $added = WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variations);
        } finally {
            $this->preparing_product = false;
        }
        if (!$added) {
            self::restore_pending();
            return new WP_Error('superwoo_buy_now_add_failed', __('The selected product could not be added to Buy Now.', 'superwoo'), ['status' => 400]);
        }
        WC()->cart->calculate_totals();
        WC()->cart->set_session();
        self::save_user_backup($saved, WC()->cart->get_cart_for_session());
        return null;
    }

    private function snapshot() {
        $keys = ['applied_coupons', 'chosen_shipping_methods', 'shipping_method_counts', 'previous_shipping_methods'];
        $saved = [
            'created_at' => time(),
            'flow_id' => wp_generate_uuid4(),
            'cart' => WC()->cart->get_cart_for_session(),
        ];
        foreach ($keys as $key) {
            $saved[$key] = WC()->session->get($key);
        }
        return $saved;
    }

    private static function persist_snapshot($saved) {
        $session = WC()->session;
        if (!is_callable([$session, 'save_data'])) {
            return false;
        }
        $session->save_data();
        if (is_callable([$session, 'get_session']) && is_callable([$session, 'get_customer_id'])) {
            $persisted = $session->get_session($session->get_customer_id(), false);
            $persisted_snapshot = is_array($persisted) ? ($persisted[self::SESSION_KEY] ?? null) : null;
            // WC_Session stores each value serialized inside the session row.
            if (is_string($persisted_snapshot)) {
                $persisted_snapshot = maybe_unserialize($persisted_snapshot);
            }
            return is_array($persisted_snapshot) && hash_equals(hash('sha256', serialize($saved)), hash('sha256', serialize($persisted_snapshot)));
        }
        return true;
    }

    /** Read the current durable session row rather than trusting a request-local copy. */
    private static function persisted_session_data($session) {
        if (!is_object($session) || !is_callable([$session, 'get_session']) || !is_callable([$session, 'get_customer_id'])) {
            return null;
        }
        $data = $session->get_session($session->get_customer_id(), false);
        if (is_string($data)) {
            $data = maybe_unserialize($data);
        }
        if (!is_array($data)) {
            return null;
        }
        foreach (['cart', 'applied_coupons', 'chosen_shipping_methods', 'shipping_method_counts', 'previous_shipping_methods', self::SESSION_KEY] as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $data[$key] = maybe_unserialize($data[$key]);
            }
        }
        return $data;
    }

    private static function persisted_snapshot_matches($session, $snapshot) {
        $data = self::persisted_session_data($session);
        $persisted = is_array($data) ? ($data[self::SESSION_KEY] ?? null) : null;
        if (is_string($persisted)) {
            $persisted = maybe_unserialize($persisted);
        }
        return is_array($persisted)
            && !empty($snapshot['flow_id'])
            && isset($persisted['flow_id'])
            && hash_equals((string) $snapshot['flow_id'], (string) $persisted['flow_id']);
    }

    private static function feature_enabled() {
        $settings = function_exists('superwoo_get_settings') ? superwoo_get_settings() : [];
        // Old settings arrays do not contain this key. The compatibility
        // default is on so existing stores retain their current behavior.
        return !array_key_exists('enable_buy_now_cart_preservation', $settings)
            || !empty($settings['enable_buy_now_cart_preservation']);
    }

    private static function snapshot_is_current_and_recent($session, $snapshot) {
        if (!is_array($snapshot) || empty($snapshot['flow_id']) || empty($snapshot['created_at'])) {
            return false;
        }
        $created_at = absint($snapshot['created_at']);
        if ($created_at > time() || (time() - $created_at) > self::DISABLED_RECOVERY_WINDOW) {
            return false;
        }
        $data = self::persisted_session_data($session);
        $persisted = is_array($data) ? ($data[self::SESSION_KEY] ?? null) : null;
        if (is_string($persisted)) {
            $persisted = maybe_unserialize($persisted);
        }
        if (!is_array($persisted) || empty($persisted['flow_id'])
            || !hash_equals((string) $snapshot['flow_id'], (string) $persisted['flow_id'])
            || !isset($data['cart'], $snapshot['cart']) || !is_array($data['cart']) || !is_array($snapshot['cart'])) {
            return false;
        }

        // A matching flow id alone is insufficient: another request may have
        // committed a cart edit while leaving the recovery marker untouched.
        // In the disabled state, only treat a snapshot as current when the
        // durable cart still equals the cart captured with that snapshot.
        return hash_equals(hash('sha256', serialize($snapshot['cart'])), hash('sha256', serialize($data['cart'])));
    }

    /** Rehydrate the newest committed cart after another request superseded this Buy Now flow. */
    private static function restore_persisted_cart($session, $data, $discard_snapshot_flow_id = '') {
        if (!$data || !isset($data['cart']) || !is_array($data['cart']) || !WC()->cart) {
            return false;
        }
        WC()->cart->empty_cart(false);
        foreach (['cart', 'applied_coupons', 'chosen_shipping_methods', 'shipping_method_counts', 'previous_shipping_methods', self::SESSION_KEY] as $key) {
            $value = $data[$key] ?? null;
            if (self::SESSION_KEY === $key && '' !== $discard_snapshot_flow_id
                && is_array($value) && isset($value['flow_id'])
                && hash_equals((string) $discard_snapshot_flow_id, (string) $value['flow_id'])) {
                $value = null;
            }
            if (array_key_exists($key, $data) && null !== $value) {
                $session->set($key, $value);
            } else {
                $session->set($key, null);
            }
        }
        WC()->cart->get_cart_from_session();
        WC()->cart->calculate_totals();
        WC()->cart->set_session();
        self::sync_persistent_cart();
        return true;
    }

    public static function restore_pending($clear_snapshot = true) {
        if (!function_exists('WC') || !WC()->session || !WC()->cart) {
            return false;
        }
        $saved = WC()->session->get(self::SESSION_KEY);
        if (!is_array($saved) || !isset($saved['cart']) || !is_array($saved['cart'])) {
            return false;
        }

        if (!self::feature_enabled()) {
            if (!self::snapshot_is_current_and_recent(WC()->session, $saved)) {
                // A concurrently committed cart/session always wins. Never
                // replay a stale in-memory Buy Now snapshot after the feature
                // has been disabled.
                $latest = self::persisted_session_data(WC()->session);
                if (is_array($latest) && isset($latest['cart']) && is_array($latest['cart'])) {
                    self::restore_persisted_cart(WC()->session, $latest, (string) ($saved['flow_id'] ?? ''));
                } else {
                    WC()->session->__unset(self::SESSION_KEY);
                    if (is_callable([WC()->session, 'save_data'])) {
                        WC()->session->save_data();
                    }
                }
                return false;
            }
        }

        // Keep the saved snapshot until WooCommerce has rehydrated the cart.
        WC()->cart->empty_cart(false);
        foreach (['cart', 'applied_coupons', 'chosen_shipping_methods', 'shipping_method_counts', 'previous_shipping_methods'] as $key) {
            WC()->session->set($key, $saved[$key] ?? null);
        }
        WC()->cart->get_cart_from_session();
        WC()->cart->calculate_totals();
        WC()->cart->set_session();
        // Razorpay calls empty_cart() with its default argument in some later
        // callbacks. That deletes a logged-in shopper's persistent cart, so
        // restore it from the same original snapshot as the session cart.
        self::sync_persistent_cart();
        if ($clear_snapshot) {
            WC()->session->__unset(self::SESSION_KEY);
            self::delete_user_backup();
        }
        return true;
    }

    /**
     * Signed-in shoppers: keep a copy of the original cart in user meta too.
     * Razorpay's nonce-less /1cc/v1/abandoned-cart request can make WooCommerce
     * discard the shopper's session (and with it SESSION_KEY); their cart then
     * came back as only the temporary Buy Now product.
     */
    private static function save_user_backup($saved, $buy_now_cart) {
        $user_id = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($user_id < 1 || !is_array($saved) || !isset($saved['cart']) || !is_array($buy_now_cart)) {
            return false;
        }
        $saved['buy_now_lines'] = self::cart_lines($buy_now_cart);
        $saved['backup_at'] = time();
        return (bool) update_user_meta($user_id, self::USER_BACKUP_KEY, $saved);
    }

    private static function delete_user_backup() {
        $user_id = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($user_id > 0) {
            delete_user_meta($user_id, self::USER_BACKUP_KEY);
        }
    }

    /**
     * Write the restored cart to a signed-in shopper's persistent cart.
     *
     * Razorpay's create-cart empties the cart and adds the Buy Now product,
     * and WooCommerce mirrors that into the persistent cart user meta. The
     * restore used to call WC()->cart->session->persistent_cart_update(), but
     * WC_Cart::$session is protected, so isset() was always false and the
     * persistent cart kept the Buy Now product. Whenever a later request found
     * no cart in the session it loaded that persistent cart and the shopper's
     * cart turned into the abandoned Buy Now product minutes later.
     */
    private static function sync_persistent_cart() {
        $user_id = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($user_id < 1 || !function_exists('update_user_meta') || !WC()->cart) {
            return;
        }
        if (function_exists('apply_filters') && !apply_filters('woocommerce_persistent_cart_enabled', true)) {
            return;
        }
        $blog_id = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 1;
        update_user_meta($user_id, '_woocommerce_persistent_cart_' . $blog_id, ['cart' => WC()->cart->get_cart_for_session()]);
    }

    /** Product/variation/quantity lines, order-independent, for comparing carts. */
    private static function cart_lines($cart) {
        $lines = [];
        foreach ((array) $cart as $item) {
            if (is_array($item)) {
                $lines[] = absint($item['product_id'] ?? 0) . ':' . absint($item['variation_id'] ?? 0) . ':' . absint($item['quantity'] ?? 0);
            }
        }
        sort($lines);
        return $lines;
    }

    /**
     * Restore a signed-in shopper's original cart from the user-meta backup when
     * their cart is still exactly the temporary Buy Now product. Any other cart
     * means they moved on, so the backup is discarded instead.
     */
    public static function restore_from_user_backup($allow_empty_cart = false) {
        $user_id = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($user_id < 1 || !function_exists('WC') || !WC()->session || !WC()->cart) {
            return false;
        }
        $backup = get_user_meta($user_id, self::USER_BACKUP_KEY, true);
        if (!is_array($backup) || !isset($backup['cart'], $backup['buy_now_lines']) || !is_array($backup['cart'])) {
            return false;
        }
        $age = time() - absint($backup['backup_at'] ?? 0);
        $current = self::cart_lines(WC()->cart->get_cart_for_session());
        $is_buy_now_cart = $current === $backup['buy_now_lines'] || ($allow_empty_cart && !$current);
        if ($age < 0 || $age > self::USER_BACKUP_WINDOW || !$is_buy_now_cart) {
            delete_user_meta($user_id, self::USER_BACKUP_KEY);
            return false;
        }
        WC()->cart->empty_cart(false);
        foreach (['cart', 'applied_coupons', 'chosen_shipping_methods', 'shipping_method_counts', 'previous_shipping_methods'] as $key) {
            WC()->session->set($key, $backup[$key] ?? null);
        }
        WC()->session->__unset(self::SESSION_KEY);
        WC()->cart->get_cart_from_session();
        WC()->cart->calculate_totals();
        WC()->cart->set_session();
        self::sync_persistent_cart();
        delete_user_meta($user_id, self::USER_BACKUP_KEY);
        return true;
    }

    /**
     * Razorpay's order and shipping callbacks can replace or empty the cart.
     * Keep their response/order intact, then put the original cart back before
     * WooCommerce saves the request's session. Retain the snapshot until the
     * shopper returns to the normal storefront or edits their normal cart.
     */
    public function restore_after_razorpay_request($response, $handler, $request) {
        if (method_exists($request, 'get_route') && 0 === strpos($request->get_route(), '/1cc/v1/')) {
            $same_customer = null !== $this->request_customer_id
                && function_exists('WC') && WC()->session && is_callable([WC()->session, 'get_customer_id'])
                && $this->request_customer_id === (string) WC()->session->get_customer_id();
            if ($same_customer && is_array($this->request_snapshot) && isset($this->request_snapshot['cart'])
                && !self::persisted_snapshot_matches(WC()->session, $this->request_snapshot)) {
                // A different request already committed a normal cart edit or
                // began a newer Buy Now flow. Do not write this request's stale
                // cart snapshot back over that state during Woo shutdown save.
                $latest = self::persisted_session_data(WC()->session);
                self::restore_persisted_cart(WC()->session, $latest);
                $this->gateway_request = false;
                return $response;
            }
            if (function_exists('WC') && WC()->session && is_array($this->request_snapshot) && isset($this->request_snapshot['cart'])
                && $same_customer) {
                $current = WC()->session->get(self::SESSION_KEY);
                if (!is_array($current) || !isset($current['cart'])) {
                    WC()->session->set(self::SESSION_KEY, $this->request_snapshot);
                }
            }
            self::restore_pending(false);
            $this->gateway_request = false;
        }
        return $response;
    }

    public function restore_on_storefront() {
        if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || !empty($_GET['wc-api'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        if (is_checkout()) {
            // Checkout keeps the temporary cart; order-received is handled
            // by restore_after_order_received() once WooCommerce has cleared
            // the paid cart.
            return;
        }
        self::restore_pending() || self::restore_from_user_backup();
    }

    public function restore_after_order_received() {
        if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return;
        }
        if (!function_exists('is_order_received_page') || !is_order_received_page()) {
            return;
        }
        // WooCommerce has just emptied the paid cart, so an empty cart also
        // counts as "still the Buy Now cart" here.
        self::restore_pending() || self::restore_from_user_backup(true);
    }
}
