/*
 * SuperWoo product content blocks: live price row, "Add to cart · ₹total",
 * review form toggle and the mobile buy bar. Works on the real WooCommerce
 * add-to-cart form, so Razorpay Buy Now and the cart drawer are untouched.
 */
(function ($) {
    'use strict';

    var cfg = window.SuperWooPdp || {};
    var cur = cfg.currency || { symbol: '₹', decimals: 0, thousand: ',', decimal: '.', position: 'left' };

    function format(amount) {
        var n = Number(amount);
        if (!isFinite(n)) {
            return '';
        }
        var fixed = n.toFixed(Math.max(0, parseInt(cur.decimals, 10) || 0));
        var parts = fixed.split('.');
        var intPart = parts[0];
        // Indian grouping (12,34,567) for INR; standard thousands otherwise.
        if (cur.symbol === '₹' && intPart.replace('-', '').length > 3) {
            var neg = intPart.charAt(0) === '-' ? '-' : '';
            var digits = intPart.replace('-', '');
            var last3 = digits.slice(-3);
            var rest = digits.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, cur.thousand);
            intPart = neg + rest + cur.thousand + last3;
        } else {
            intPart = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, cur.thousand);
        }
        var text = parts.length > 1 && parseInt(cur.decimals, 10) > 0 ? intPart + cur.decimal + parts[1] : intPart;
        switch (cur.position) {
            case 'right': return text + cur.symbol;
            case 'right_space': return text + ' ' + cur.symbol;
            case 'left_space': return cur.symbol + ' ' + text;
            default: return cur.symbol + text;
        }
    }

    function savePercent(price, regular) {
        price = Number(price);
        regular = Number(regular);
        if (!(regular > 0) || !(price > 0) || price >= regular) {
            return 0;
        }
        return Math.round((1 - price / regular) * 100);
    }

    function sprintf(template, a, b) {
        return String(template || '').replace('%1$s', a).replace('%2$s', b).replace('%s', a).replace('%%', '%');
    }

    var state = { price: 0, regular: 0, units: 0, unitName: '', label: '' };

    function readInitial() {
        var el = document.querySelector('[data-swpdp-price]');
        if (!el) {
            return;
        }
        state.price = Number(el.getAttribute('data-price')) || 0;
        state.regular = Number(el.getAttribute('data-regular')) || 0;
        state.units = parseInt(el.getAttribute('data-units'), 10) || 0;
        state.unitName = el.getAttribute('data-unit-name') || '';
    }

    function renderPrice() {
        var el = document.querySelector('[data-swpdp-price]');
        if (el && state.price > 0) {
            var save = savePercent(state.price, state.regular);
            var current = el.querySelector('[data-swpdp-current]');
            var regular = el.querySelector('[data-swpdp-regular]');
            var saveEl = el.querySelector('[data-swpdp-save]');
            var unitEl = el.querySelector('[data-swpdp-unit]');
            if (current) { current.textContent = format(state.price); }
            if (regular) { regular.textContent = format(state.regular); regular.hidden = !(state.regular > state.price); }
            if (saveEl) { saveEl.textContent = sprintf((cfg.i18n || {}).save || 'Save %s%%', save); saveEl.hidden = !save; }
            if (unitEl) {
                var showUnit = state.units > 1 && state.unitName;
                unitEl.textContent = showUnit ? sprintf((cfg.i18n || {}).perUnit || '%1$s per %2$s', format(state.price / state.units), state.unitName) : '';
                unitEl.hidden = !showUnit;
            }
        }
        renderTotals();
    }

    function buyForm() {
        return document.querySelector('.superwoo-pdp-buy form.cart') || document.querySelector('body.single-product form.cart');
    }

    function quantity() {
        var form = buyForm();
        var input = form && form.querySelector('input.qty, input[name="quantity"]');
        var qty = input ? parseInt(input.value, 10) : 1;
        return qty > 0 ? qty : 1;
    }

    function addButton() {
        var form = buyForm();
        if (!form) {
            return null;
        }
        var buttons = form.querySelectorAll('button.single_add_to_cart_button, button[name="add-to-cart"]');
        for (var i = 0; i < buttons.length; i++) {
            if (buttons[i].id !== 'btn-1cc-pdp' && !buttons[i].classList.contains('superwoo-inline-buy-now')) {
                return buttons[i];
            }
        }
        return null;
    }

    function buyNowButton() {
        var form = buyForm();
        return (form && form.querySelector('#btn-1cc-pdp, .superwoo-inline-buy-now')) || document.getElementById('btn-1cc-pdp');
    }

    // "Add to cart · ₹849": the amount is a data attribute shown by CSS, so the
    // button's own text (owned by WooCommerce and SuperWoo) never changes.
    function renderTotals() {
        var button = addButton();
        var total = state.price > 0 ? format(state.price * quantity()) : '';
        if (button && document.querySelector('.superwoo-pdp-buy')) {
            if (total) {
                button.setAttribute('data-swpdp-total', total);
            } else {
                button.removeAttribute('data-swpdp-total');
            }
        }
        var stickyAmount = document.querySelector('[data-swpdp-sticky-amount]');
        if (stickyAmount && total) {
            stickyAmount.textContent = total;
        }
        var stickyLabel = document.querySelector('[data-swpdp-sticky-label]');
        if (stickyLabel && state.label) {
            stickyLabel.textContent = state.label;
        }
    }

    $(document).on('found_variation', 'form.variations_form', function (_event, variation) {
        if (!variation) {
            return;
        }
        state.price = Number(variation.display_price) || state.price;
        state.regular = Number(variation.display_regular_price) || state.price;
        var pack = variation.superwoo_pack || {};
        state.units = parseInt(pack.units, 10) || 0;
        state.unitName = pack.unit_name || state.unitName;
        var attrs = variation.attributes || {};
        var names = Object.keys(attrs).map(function (k) { return attrs[k]; }).filter(Boolean);
        state.label = names.length ? names.join(' · ') : state.label;
        renderPrice();
    });

    $(document).on('change input', 'form.cart input.qty, form.cart input[name="quantity"]', renderTotals);
    $(document).on('click', 'form.cart .qty-btn, form.cart .plus, form.cart .minus', function () {
        window.setTimeout(renderTotals, 0);
    });

    $(document).on('click', '[data-swpdp-toggle-reviews]', function () {
        var target = document.getElementById(this.getAttribute('aria-controls'));
        if (!target) {
            return;
        }
        var open = target.hidden;
        target.hidden = !open;
        this.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            var field = target.querySelector('textarea, input[type="text"], select');
            if (field) {
                field.focus();
            }
        }
    });

    // Mobile buy bar: visible once the real buttons scroll out of view.
    function initSticky() {
        var bar = document.querySelector('[data-swpdp-sticky]');
        var form = buyForm();
        if (!bar || !form) {
            return;
        }
        document.body.classList.add('swpdp-has-sticky');
        var buy = buyNowButton();
        var stickyBuy = bar.querySelector('[data-swpdp-sticky-buy]');
        if (stickyBuy) {
            stickyBuy.hidden = !buy;
        }
        bar.querySelector('[data-swpdp-sticky-add]').addEventListener('click', function () {
            var button = addButton();
            if (button) {
                button.click();
            } else {
                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
        if (stickyBuy) {
            stickyBuy.addEventListener('click', function () {
                var target = buyNowButton();
                if (target) {
                    target.click();
                }
            });
        }
        var mobile = window.matchMedia('(max-width: 767px)');
        var formVisible = true;
        function update() {
            bar.hidden = !(mobile.matches && !formVisible);
        }
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (entries) {
                formVisible = entries[0].isIntersecting;
                update();
            }, { rootMargin: '0px 0px -40px 0px' }).observe(form);
        }
        if (mobile.addEventListener) {
            mobile.addEventListener('change', update);
        }
        update();
    }

    $(function () {
        readInitial();
        renderPrice();
        initSticky();
    });
})(jQuery);
