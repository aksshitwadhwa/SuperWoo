<?php
defined('ABSPATH') || exit;

/**
 * Temporary diagnostic: records what changes a store administrator's cart.
 *
 * Signed-in carts on GGM revert to an abandoned Buy Now product minutes after
 * the Razorpay sheet has closed, with no request from the browser that we can
 * see. This logs, for requests that belong to a store administrator only
 * (signed in as one, or carrying an administrator's WooCommerce session
 * cookie), the cart at load and at shutdown, cart empties and persistent-cart
 * writes, each with a short call stack. Shoppers' requests are never logged.
 * Product ids and quantities only; no names, addresses, contacts or tokens.
 *
 * Remove once the cause is fixed.
 */
class SuperWoo_Cart_Trace {
    private static $browser_session_id = '';
    private static $loaded_lines = null;
    private static $events = [];

    public function hooks() {
        self::$browser_session_id = self::browser_session_id();
        add_action('woocommerce_cart_loaded_from_session', [$this, 'cart_loaded'], 999);
        add_action('woocommerce_cart_emptied', [$this, 'cart_emptied'], 1);
        add_action('added_user_meta', [$this, 'user_meta_changed'], 10, 4);
        add_action('updated_user_meta', [$this, 'user_meta_changed'], 10, 4);
        add_action('deleted_user_meta', [$this, 'user_meta_deleted'], 10, 4);
        add_action('shutdown', [$this, 'summarize'], 1);
    }

    /** Customer id from the WooCommerce session cookie as the browser sent it. */
    private static function browser_session_id() {
        $name = 'wp_woocommerce_session_' . (defined('COOKIEHASH') ? COOKIEHASH : '');
        if (empty($_COOKIE[$name]) || !is_string($_COOKIE[$name])) {
            return '';
        }
        $id = explode('||', wp_unslash($_COOKIE[$name]))[0];
        return preg_match('/^[A-Za-z0-9_]{1,64}$/', $id) ? $id : '';
    }

    private static function is_admin_id($id) {
        return ctype_digit((string) $id) && (int) $id > 0 && function_exists('user_can') && user_can((int) $id, 'manage_woocommerce');
    }

    private static function applies() {
        static $applies = null;
        if (null === $applies) {
            $user_id = function_exists('get_current_user_id') ? get_current_user_id() : 0;
            $applies = self::is_admin_id($user_id) || self::is_admin_id(self::$browser_session_id);
        }
        return $applies;
    }

    private static function lines($cart) {
        $lines = [];
        foreach ((array) $cart as $item) {
            if (is_array($item)) {
                $lines[] = absint($item['product_id'] ?? 0) . (empty($item['variation_id']) ? '' : '/' . absint($item['variation_id'])) . 'x' . absint($item['quantity'] ?? 0);
            }
        }
        sort($lines);
        return implode(',', $lines);
    }

    private static function stack() {
        $out = [];
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 30) as $frame) {
            $fn = (string) ($frame['class'] ?? '') . (string) ($frame['type'] ?? '') . (string) ($frame['function'] ?? '');
            if (0 === strpos($fn, 'SuperWoo_Cart_Trace') || 0 === strpos($fn, 'WP_Hook') || in_array($fn, ['do_action', 'apply_filters', 'update_metadata', 'add_metadata', 'delete_metadata'], true)) {
                continue;
            }
            $file = isset($frame['file']) ? str_replace(wp_normalize_path(ABSPATH), '', wp_normalize_path((string) $frame['file'])) : '';
            $out[] = $fn . '@' . preg_replace('#^wp-content/plugins/#', '', $file) . ':' . absint($frame['line'] ?? 0);
            if (count($out) >= 10) {
                break;
            }
        }
        return implode(' < ', $out);
    }

    public function cart_loaded($cart) {
        if (self::applies() && null === self::$loaded_lines && is_object($cart) && method_exists($cart, 'get_cart_for_session')) {
            self::$loaded_lines = self::lines($cart->get_cart_for_session());
        }
    }

    public function cart_emptied() {
        if (self::applies()) {
            self::$events[] = 'emptied: ' . self::stack();
        }
    }

    public function user_meta_changed($meta_id, $user_id, $key, $value) {
        if (0 === strpos((string) $key, '_woocommerce_persistent_cart') && (self::applies() || self::is_admin_id($user_id))) {
            self::$events[] = 'persistent cart of user ' . absint($user_id) . ' = [' . self::lines(is_array($value) ? ($value['cart'] ?? []) : []) . ']: ' . self::stack();
        } elseif ('_superwoo_buy_now_backup' === $key && self::is_admin_id($user_id)) {
            self::$events[] = 'buy-now backup saved for user ' . absint($user_id);
        }
    }

    public function user_meta_deleted($meta_ids, $user_id, $key, $value) {
        if (0 === strpos((string) $key, '_woocommerce_persistent_cart') && (self::applies() || self::is_admin_id($user_id))) {
            self::$events[] = 'persistent cart of user ' . absint($user_id) . ' deleted: ' . self::stack();
        } elseif ('_superwoo_buy_now_backup' === $key && self::is_admin_id($user_id)) {
            self::$events[] = 'buy-now backup removed for user ' . absint($user_id);
        }
    }

    public function summarize() {
        if (!self::applies() && !self::$events) {
            return;
        }
        $wc = function_exists('WC') ? WC() : null;
        $now = ($wc && $wc->cart) ? self::lines($wc->cart->get_cart_for_session()) : null;
        if (null === $now && !self::$events) {
            return;
        }
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        $path = (string) wp_parse_url($uri, PHP_URL_PATH);
        parse_str((string) wp_parse_url($uri, PHP_URL_QUERY), $query);
        $user_id = get_current_user_id();
        $persistent = $user_id ? get_user_meta($user_id, '_woocommerce_persistent_cart_' . get_current_blog_id(), true) : null;
        superwoo_log('Cart trace', [
            'path' => substr($path, 0, 120),
            'query_keys' => implode(',', array_slice(array_keys($query), 0, 8)),
            'wc_ajax' => isset($query['wc-ajax']) ? sanitize_key((string) $query['wc-ajax']) : '',
            'method' => isset($_SERVER['REQUEST_METHOD']) ? sanitize_key((string) $_SERVER['REQUEST_METHOD']) : '',
            'user' => $user_id,
            'browser_sess' => self::$browser_session_id,
            'wc_sess' => ($wc && $wc->session && is_callable([$wc->session, 'get_customer_id'])) ? (string) $wc->session->get_customer_id() : '',
            'cart_at_load' => self::$loaded_lines,
            'cart_at_end' => $now,
            'buy_now_snapshot' => ($wc && $wc->session) ? (is_array($wc->session->get('superwoo_buy_now_saved_cart_v1')) ? 'yes' : 'no') : '',
            'persistent_cart' => is_array($persistent) ? self::lines($persistent['cart'] ?? []) : 'none',
            'events' => self::$events,
            'agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 60) : '',
        ]);
    }
}
