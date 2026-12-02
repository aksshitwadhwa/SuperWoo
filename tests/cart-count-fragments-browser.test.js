/** Page views must not fetch the Store API cart when WooCommerce fragments already carry the count. */
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');
const { pathToFileURL } = require('url');

const chrome = process.env.SUPERWOO_TEST_CHROME || (fs.existsSync('/Applications/Google Chrome.app/Contents/MacOS/Google Chrome') ? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' : 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe');
const localJquery = path.join(os.homedir(), 'superwoo-meta-test', 'wp-includes', 'js', 'jquery', 'jquery.min.js');
const jquery = process.env.SUPERWOO_TEST_JQUERY || (fs.existsSync(localJquery) ? localJquery : '');
if (!fs.existsSync(chrome) || !jquery || !fs.existsSync(jquery)) {
    console.error('UNVERIFIED: Chrome or local WordPress jQuery is unavailable');
    process.exit(2);
}

const drawerScript = pathToFileURL(path.resolve(__dirname, '../public/js/cart-drawer.js')).href;
const html = `<!doctype html><html><head><meta charset="utf-8"></head><body>
<a href="#superwoo-cart" data-superwoo-open-cart id="cart-opener">Cart <span class="superwoo-cart-count">0</span></a>
<div data-superwoo-cart-shell class="superwoo-cart-shell" aria-hidden="true">
  <div class="superwoo-cart-drawer" role="dialog" aria-modal="true" tabindex="-1"><div class="superwoo-cart-drawer__inner">
    <div class="superwoo-cart-drawer__header"><span class="superwoo-cart-count">0</span></div>
    <div class="superwoo-cart-live"></div><div data-superwoo-cart-error hidden></div>
  </div></div>
</div><pre id="result">PENDING</pre>
<script src="${pathToFileURL(jquery).href}"></script>
<script>
window.SuperWooCart = { ajaxUrl: 'mock-admin-ajax', wcAjaxUrls: {}, cartApiUrl: 'mock-store-cart', cartCount: 0, nonce: 'n',
  offerState: {discounts:{}, gifts:{}}, i18n: { updating:'Updating', error:'Error', cartItems:'Cart items', loading:'Loading' } };
window.storeCartFetches = 0;
window.fetch = function () {
  window.storeCartFetches += 1;
  return Promise.resolve({ ok:true, headers:{get:function(){return '';}}, json:function(){ return Promise.resolve({items_count: 5}); } });
};
jQuery.ajax = function () { return jQuery.Deferred().reject({status:0}, 'error', 'blocked').promise(); };
</script>
<script src="${drawerScript}"></script>
<script>
function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
function applyFragments(count) {
  // What WooCommerce cart-fragments does before firing its event.
  jQuery('.superwoo-cart-count').replaceWith('<span class="superwoo-cart-count">' + count + '</span>');
}
function counts() { return jQuery('.superwoo-cart-count').map(function(){ return jQuery(this).text(); }).get(); }
async function run() {
  await wait(80);
  var before = window.storeCartFetches;

  // Session-storage fragments (every later page of a visit).
  applyFragments(3);
  jQuery(document.body).trigger('wc_fragments_loaded');
  await wait(80);
  if (window.storeCartFetches !== before) { throw new Error('wc_fragments_loaded still fetched the Store API cart'); }
  if (counts().some(function (c) { return c !== '3'; })) { throw new Error('badge count not taken from fragments: ' + counts().join(',')); }

  // Fresh fragments from get_refreshed_fragments (first page of a visit).
  applyFragments(4);
  jQuery(document.body).trigger('wc_fragments_refreshed');
  await wait(80);
  if (window.storeCartFetches !== before) { throw new Error('wc_fragments_refreshed still fetched the Store API cart'); }
  if (counts().some(function (c) { return c !== '4'; })) { throw new Error('refreshed count not applied: ' + counts().join(',')); }

  // No usable count on the page: fall back to the Store API once.
  jQuery('.superwoo-cart-count').text('');
  jQuery(document.body).trigger('wc_fragments_refreshed');
  await wait(120);
  if (window.storeCartFetches !== before + 1) { throw new Error('missing count did not fall back to the Store API'); }
  if (counts()[0] !== '5') { throw new Error('fallback count not applied: ' + counts().join(',')); }

  // Cart-page totals updates still re-read the authoritative count.
  jQuery(document.body).trigger('updated_cart_totals');
  await wait(120);
  if (window.storeCartFetches !== before + 2) { throw new Error('updated_cart_totals no longer refreshes the count'); }

  document.getElementById('result').textContent = 'PASS: fragment events reuse the applied cart count (no Store API request per page view), with Store API fallback and cart-totals refresh kept';
}
run().catch(function (e) { document.getElementById('result').textContent = 'FAIL: ' + e.message; });
</script></body></html>`;

const fixture = path.join(os.tmpdir(), `superwoo-cart-count-${process.pid}.html`);
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'superwoo-cart-count-profile-'));
try {
    fs.writeFileSync(fixture, html, 'utf8');
    const output = execFileSync(chrome, ['--headless=new', '--disable-gpu', '--disable-background-networking',
        '--allow-file-access-from-files', '--no-first-run', '--user-data-dir=' + profile, '--virtual-time-budget=3000',
        '--dump-dom', pathToFileURL(fixture).href], { encoding:'utf8', windowsHide:true, timeout:20000, maxBuffer:1024*1024*10 });
    const result = output.match(/<pre id="result">([^<]*)<\/pre>/);
    if (!result || !result[1].startsWith('PASS:')) {
        console.error(result ? result[1] : 'FAIL: browser result missing');
        process.exitCode = 1;
    } else {
        console.log(result[1]);
    }
} finally {
    if (fs.existsSync(fixture)) { fs.unlinkSync(fixture); }
    fs.rmSync(profile, { recursive:true, force:true, maxRetries:10, retryDelay:200 });
}
