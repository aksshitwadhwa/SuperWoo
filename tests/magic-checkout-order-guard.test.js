// Razorpay Magic Checkout must not open (and render ₹1) before its order exists.
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const source = fs.readFileSync(path.join(__dirname, '..', 'public', 'js', 'magic-checkout-order-guard.js'), 'utf8');

function makeWindow() {
    const timers = [];
    const listeners = {};
    const events = [];
    function FakeRazorpay(options) {
        if (!(this instanceof FakeRazorpay)) { return new FakeRazorpay(options); }
        this.options = Object.assign({}, options);
    }
    FakeRazorpay.prototype.open = function () { events.push({ open: Object.assign({}, this.options) }); return this; };
    FakeRazorpay.prototype.set = function (k, v) { this.options[k] = v; events.push({ set: k }); return this; };
    FakeRazorpay.config = { integration: 'magic-wooc' };
    const win = {
        Razorpay: FakeRazorpay,
        setTimeout: (fn, ms) => { const t = { fn, ms, done: false }; timers.push(t); return t; },
        clearTimeout: t => { if (t) { t.done = true; } },
        addEventListener: (type, fn) => { (listeners[type] = listeners[type] || []).push(fn); },
    };
    const doc = { addEventListener: (type, fn) => { (listeners['doc:' + type] = listeners['doc:' + type] || []).push(fn); } };
    win.window = win;
    vm.runInNewContext(source, { window: win, document: doc });
    return { win, timers, events, FakeRazorpay };
}

// 1. Magic Checkout with no order yet: open waits for order_id.
{
    const { win, events, timers } = makeWindow();
    assert.notStrictEqual(win.Razorpay, undefined);
    assert.strictEqual(win.Razorpay.config.integration, 'magic-wooc', 'static config must survive wrapping');
    const sheet = new win.Razorpay({ one_click_checkout: true, cart: { total_price: 134700 } });
    sheet.open();
    assert.strictEqual(events.filter(e => e.open).length, 0, 'sheet opened before the order existed (renders ₹1)');
    sheet.set('order_id', 'order_TEST');
    const opens = events.filter(e => e.open);
    assert.strictEqual(opens.length, 1, 'sheet did not open once the order arrived');
    assert.strictEqual(opens[0].open.order_id, 'order_TEST', 'sheet opened without its order_id');
    assert.ok(timers[0].done, 'fallback timer was not cleared');
}

// 2. Order request never resolves: the fallback still opens the sheet.
{
    const { win, events, timers } = makeWindow();
    const sheet = new win.Razorpay({ one_click_checkout: true });
    sheet.open();
    assert.strictEqual(timers.length, 1);
    assert.ok(timers[0].ms <= 10000, 'fallback must be bounded');
    timers[0].fn();
    assert.strictEqual(events.filter(e => e.open).length, 1, 'checkout must never be blocked');
}

// 3. Order already known: open immediately.
{
    const { win, events } = makeWindow();
    const sheet = new win.Razorpay({ one_click_checkout: true });
    sheet.set('order_id', 'order_EARLY');
    sheet.open();
    assert.strictEqual(events.filter(e => e.open).length, 1);
}

// 4. Normal (non-Magic) checkouts and checkouts with an order/amount are untouched.
{
    const { win, events } = makeWindow();
    new win.Razorpay({ key: 'k', amount: 50000 }).open();
    new win.Razorpay({ one_click_checkout: true, order_id: 'order_X' }).open();
    assert.strictEqual(events.filter(e => e.open).length, 2);
}

// 5. Wrapping is idempotent.
{
    const { win } = makeWindow();
    const first = win.Razorpay;
    vm.runInNewContext(source, { window: win, document: { addEventListener() {} } });
    assert.strictEqual(win.Razorpay, first, 'guard wrapped Razorpay twice');
}

console.log('PASS: Magic Checkout waits for order_id before opening, falls back after a bounded wait, and leaves other checkouts untouched');
