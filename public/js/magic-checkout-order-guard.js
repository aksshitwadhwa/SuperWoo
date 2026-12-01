/*
 * Razorpay Magic Checkout amount guard.
 *
 * Razorpay's WooCommerce script opens the Magic Checkout sheet as soon as the
 * cart is fetched, then attaches the order with `set('order_id')` when the
 * order request finishes. If the sheet renders first, it shows Razorpay's
 * minimum amount (₹1) and never refreshes, although the order itself is for
 * the correct total. On heavier pages (product page, cart drawer) the order
 * arrives ~0.5s after open(), so customers saw "Pay ₹1".
 *
 * This wraps window.Razorpay so a one-click (Magic) checkout opened without an
 * order_id/amount waits until order_id is set, then opens. A fallback opens
 * the sheet anyway after FALLBACK_MS so checkout can never be blocked.
 */
(function () {
    'use strict';

    var FALLBACK_MS = 8000;
    var MARK = '__superwooOrderGuard';
    var CHECKOUT_SELECTOR = '#btn-1cc, #btn-1cc-mini-cart, #btn-1cc-pdp, magic-checkout-btn, .xoo-wsc-ft-btn-checkout, .woofc-action-checkout';

    function needsGuard(options) {
        return !!options && typeof options === 'object'
            && !!options.one_click_checkout
            && !options.order_id
            && !options.amount;
    }

    function wrap() {
        var Original = window.Razorpay;
        if (typeof Original !== 'function' || Original[MARK]) {
            return;
        }

        var Guarded = function (options) {
            var instance = new Original(options);
            if (!needsGuard(options) || !instance || typeof instance.open !== 'function' || typeof instance.set !== 'function') {
                return instance;
            }

            var realOpen = instance.open.bind(instance);
            var realSet = instance.set.bind(instance);
            var hasOrder = false;
            var pending = false;
            var timer = null;

            function openNow() {
                if (!pending) {
                    return;
                }
                pending = false;
                if (timer) {
                    window.clearTimeout(timer);
                    timer = null;
                }
                realOpen();
            }

            instance.open = function () {
                if (hasOrder) {
                    return realOpen();
                }
                pending = true;
                timer = window.setTimeout(openNow, FALLBACK_MS);
                return instance;
            };

            instance.set = function (key, value) {
                var result = realSet(key, value);
                if ('order_id' === key && value) {
                    hasOrder = true;
                    openNow();
                }
                return result;
            };

            // A failed order request makes Razorpay redirect to /checkout.
            // Never open a stale sheet while the page is leaving.
            window.addEventListener('pagehide', function () {
                pending = false;
                if (timer) {
                    window.clearTimeout(timer);
                }
            }, { once: true });

            return instance;
        };

        Object.keys(Original).forEach(function (key) {
            try {
                Guarded[key] = Original[key];
            } catch (error) {
                // Read-only statics are reachable through the prototype chain.
            }
        });
        Guarded.prototype = Original.prototype;
        Guarded[MARK] = true;
        window.Razorpay = Guarded;
    }

    // Wrap as soon as Razorpay is available, and again right before any Magic
    // Checkout click in case Razorpay loaded late (deferred/delayed scripts).
    wrap();
    document.addEventListener('DOMContentLoaded', wrap);
    window.addEventListener('load', wrap);
    window.addEventListener('click', function (event) {
        var target = event.target;
        if (target && target.closest && target.closest(CHECKOUT_SELECTOR)) {
            wrap();
        }
    }, true);
}());
