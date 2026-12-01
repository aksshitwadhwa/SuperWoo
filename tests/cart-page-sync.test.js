// After a drawer quantity change on the WooCommerce /cart page, the page's own
// table and totals must refresh (WooCommerce's wc_update_cart), or its +/-
// buttons act on stale quantities.
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const source = fs.readFileSync(path.join(__dirname, '..', 'public', 'js', 'cart-drawer.js'), 'utf8');

// 1. The successful-response path refreshes the page for mutations only.
const doneStart = source.indexOf('syncProductQuantityFromDrawer();\n                    if (action !== \'superwoo_refresh_cart_drawer\')');
assert.ok(doneStart > 0, 'drawer mutations do not refresh the WooCommerce cart page');
assert.ok(/if \(action !== 'superwoo_refresh_cart_drawer'\) \{\s*refreshWooCartPage\(\);/.test(source), 'refresh must skip plain drawer reads (avoids refresh loops)');

// 2. Exercise the helper itself with a minimal jQuery stand-in.
const start = source.indexOf('var cartPageRefreshTimer = null;');
const end = source.indexOf('function post(action, data, $item, options)');
assert.ok(start > 0 && end > start, 'refreshWooCartPage helper not found');
const helper = source.slice(start, end);

function run(onCartPage, hasForm) {
    const triggered = [];
    const timers = [];
    const $ = sel => {
        if (sel === 'body') { return { hasClass: c => c === 'woocommerce-cart' && onCartPage }; }
        if (sel === '.woocommerce-cart-form') { return { length: hasForm ? 1 : 0 }; }
        return { trigger: ev => triggered.push(ev) };
    };
    const window = {
        setTimeout: (fn, ms) => { timers.push({ fn, ms, cleared: false }); return timers.length - 1; },
        clearTimeout: id => { if (timers[id]) { timers[id].cleared = true; } },
    };
    const ctx = { $, window, document: { body: 'body-el' } };
    vm.runInNewContext(helper + '\nthis.refresh = refreshWooCartPage;', ctx);
    return { refresh: ctx.refresh, triggered, timers };
}

{
    const t = run(true, true);
    t.refresh(); t.refresh(); t.refresh();
    const live = t.timers.filter(x => !x.cleared);
    assert.strictEqual(live.length, 1, 'rapid drawer edits must coalesce into one page refresh');
    live[0].fn();
    assert.deepStrictEqual(t.triggered, ['wc_update_cart'], 'cart page was not asked to refresh');
}
{
    const t = run(false, true);
    t.refresh();
    assert.strictEqual(t.timers.length, 0, 'non-cart pages must not trigger wc_update_cart');
}
{
    const t = run(true, false);
    t.refresh();
    assert.strictEqual(t.timers.length, 0, 'empty-cart page (no form) must not trigger wc_update_cart');
}

console.log('PASS: drawer edits refresh the WooCommerce /cart table once, only on the cart page');
