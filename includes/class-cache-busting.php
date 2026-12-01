<?php
defined('ABSPATH') || exit;

/**
 * Drops page-optimizer caches once after SuperWoo's version changes.
 *
 * WP Rocket keeps minified copies of plugin scripts in
 * wp-content/cache/min/ and kept serving them after SuperWoo updates, so
 * stores ran old cart-drawer.js / buy-now-cart.js against new markup. On the
 * first request after an update we clear those caches, then remember the
 * version so it runs only once per release.
 */
class SuperWoo_Cache_Busting {
    const OPTION = 'superwoo_cache_busted_version';

    public function hooks() {
        add_action('init', [$this, 'maybe_clear_after_update'], 20);
    }

    public function maybe_clear_after_update() {
        if (get_option(self::OPTION) === SUPERWOO_VERSION) {
            return;
        }
        // Record first so concurrent requests do not all purge.
        update_option(self::OPTION, SUPERWOO_VERSION, true);
        self::clear_optimizer_caches();
    }

    /** @return string[] Names of the cache layers that were cleared. */
    public static function clear_optimizer_caches() {
        $cleared = [];

        if (function_exists('rocket_clean_minify')) {
            rocket_clean_minify();
            $cleared[] = 'wp-rocket-minify';
        }
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
            $cleared[] = 'wp-rocket-pages';
        }
        if (has_action('litespeed_purge_all')) {
            do_action('litespeed_purge_all');
            $cleared[] = 'litespeed';
        }

        do_action('superwoo_after_cache_clear', $cleared);

        if ($cleared && function_exists('superwoo_log')) {
            superwoo_log('Cleared optimizer caches after SuperWoo update', ['version' => SUPERWOO_VERSION, 'cleared' => $cleared]);
        }

        return $cleared;
    }
}
