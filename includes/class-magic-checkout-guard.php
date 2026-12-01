<?php
defined('ABSPATH') || exit;

/**
 * Loads the Magic Checkout amount guard on the storefront when Razorpay Magic
 * Checkout (1CC) is active. See public/js/magic-checkout-order-guard.js.
 */
class SuperWoo_Magic_Checkout_Guard {
    const HANDLE = 'superwoo-magic-checkout-order-guard';

    public function hooks() {
        add_action('wp_enqueue_scripts', [$this, 'enqueue']);
        add_filter('script_loader_tag', [$this, 'exempt_from_optimizers'], 10, 2);
    }

    public static function enabled() {
        $active = function_exists('is1ccEnabled') && is1ccEnabled();
        return (bool) apply_filters('superwoo_magic_checkout_order_guard', $active);
    }

    public function enqueue() {
        if (is_admin() || !self::enabled()) {
            return;
        }
        $path = SUPERWOO_PATH . 'public/js/magic-checkout-order-guard.js';
        wp_enqueue_script(self::HANDLE, SUPERWOO_URL . 'public/js/magic-checkout-order-guard.js', [], SUPERWOO_VERSION . '.' . filemtime($path), false);
    }

    /**
     * Page optimizers that delay JavaScript until user interaction could load
     * the guard after the customer's first checkout click. Mark it so WP Rocket
     * (nowprocket) and similar tools leave it alone; it is tiny and idempotent.
     */
    public function exempt_from_optimizers($tag, $handle) {
        if (self::HANDLE !== $handle || false !== strpos($tag, 'nowprocket')) {
            return $tag;
        }
        return str_replace('<script ', '<script nowprocket data-no-optimize="1" data-no-defer="1" data-cfasync="false" ', $tag);
    }
}
