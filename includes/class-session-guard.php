<?php
defined('ABSPATH') || exit;

/**
 * Keep background job requests from overwriting a shopper's cart.
 *
 * Action Scheduler runs queued jobs (WP Rocket preload, Facebook batches, ...)
 * through a loopback request to admin-ajax.php?action=as_async_request_queue_runner
 * that carries the cookies of the visitor whose request dispatched it. That
 * request loads the visitor's WooCommerce session, runs jobs for up to ~30
 * seconds, then WooCommerce saves the session it loaded at the start. Any cart
 * change the shopper made meanwhile was overwritten (seen on GGM: an item added
 * at 18:21:57 vanished when a runner finished at 18:22:09). Background jobs
 * never need to change a shopper's cart, so do not save the session there.
 */
class SuperWoo_Session_Guard {
    public function hooks() {
        if (!self::is_background_runner()) {
            return;
        }
        // WooCommerce saves the session on shutdown at priority 20.
        add_action('shutdown', [__CLASS__, 'skip_session_save'], 19);
    }

    public static function is_background_runner() {
        if (!function_exists('wp_doing_ajax') || !wp_doing_ajax()) {
            return false;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check; Action Scheduler verifies its own nonce.
        $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
        return 'as_async_request_queue_runner' === $action;
    }

    public static function skip_session_save() {
        if (function_exists('WC') && WC()->session) {
            remove_action('shutdown', [WC()->session, 'save_data'], 20);
        }
    }
}
