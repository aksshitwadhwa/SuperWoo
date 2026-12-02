/** A closed cart drawer must download no product images; opening it loads the WebP copies. */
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

const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'superwoo-drawer-images-'));
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', 'base64');
const webp = Buffer.from('UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==', 'base64');
fs.writeFileSync(path.join(dir, 'line-100x100.png'), png);
fs.writeFileSync(path.join(dir, 'line-100x100.png.webp'), webp);
fs.writeFileSync(path.join(dir, 'cross-300x300.png'), png);
fs.writeFileSync(path.join(dir, 'cross-300x300.png.webp'), webp);
const u = f => pathToFileURL(path.join(dir, f)).href;
const blank = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
const picture = (file, w, sizes) => `<picture class="superwoo-drawer-picture"><source type="image/webp" data-superwoo-srcset="${u(file)}.webp ${w}w" sizes="${sizes}"><img src="${blank}" data-superwoo-src="${u(file)}" data-superwoo-srcset="${u(file)} ${w}w" sizes="${sizes}" width="${w}" height="${w}" alt="x" class="superwoo-drawer-image" decoding="async" data-no-lazy="1"></picture>`;

const drawerScript = pathToFileURL(path.resolve(__dirname, '../public/js/cart-drawer.js')).href;
const html = `<!doctype html><html><head><meta charset="utf-8"></head><body>
<a href="#superwoo-cart" data-superwoo-open-cart id="cart-opener">Cart <span class="superwoo-cart-count">1</span></a>
<div data-superwoo-cart-shell class="superwoo-cart-shell" aria-hidden="true">
  <div class="superwoo-cart-drawer" role="dialog" aria-modal="true" tabindex="-1"><div class="superwoo-cart-drawer__inner">
    <div class="superwoo-cart-drawer__header"><span class="superwoo-cart-count">1</span></div>
    <div class="superwoo-cart-live"></div><div data-superwoo-cart-error hidden></div>
    <div class="superwoo-cart-item"><div class="superwoo-cart-item__image">${picture('line-100x100.png', 100, '76px')}</div></div>
    <div class="superwoo-cross-sell"><a class="superwoo-cross-sell__image" href="#p">${picture('cross-300x300.png', 300, '185px')}</a></div>
  </div></div>
</div><pre id="result">PENDING</pre>
<script>
// file:// loads are not in Resource Timing; record real image load/error events instead.
window.imageEvents = [];
document.addEventListener('load', function (e) { if (e.target.tagName === 'IMG') { imageEvents.push('load:' + (e.target.currentSrc || e.target.src).split('/').pop()); } }, true);
document.addEventListener('error', function (e) { if (e.target.tagName === 'IMG') { imageEvents.push('error:' + (e.target.currentSrc || e.target.src).split('/').pop()); } }, true);
</script>
<script src="${pathToFileURL(jquery).href}"></script>
<script>
window.SuperWooCart = { ajaxUrl: 'mock-admin-ajax', wcAjaxUrls: {}, cartApiUrl: 'mock-store-cart', cartCount: 1, nonce: 'n',
  offerState: {discounts:{}, gifts:{}}, i18n: { updating:'Updating', error:'Error', cartItems:'Cart items', loading:'Loading' } };
window.fetch = function () { return Promise.resolve({ ok:true, headers:{get:function(){return '';}}, json:function(){ return Promise.resolve({items_count:1}); } }); };
jQuery.ajax = function () { return jQuery.Deferred().reject({status:0}, 'error', 'blocked').promise(); };
</script>
<script src="${drawerScript}"></script>
<script>
function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
function imageRequests() { return imageEvents.filter(function (e) { return /\\.(png|webp)$/.test(e); }).map(function (e) { return e.replace(/^(load|error):/, ''); }); }
async function run() {
  await wait(300);
  if (imageRequests().length) { throw new Error('closed drawer downloaded images: ' + imageRequests().join(',')); }
  jQuery(document.body).trigger('wc_fragments_loaded');
  await wait(200);
  if (imageRequests().length) { throw new Error('fragment events on a closed drawer downloaded images'); }

  document.getElementById('cart-opener').click();
  await wait(400);
  var imgs = Array.prototype.slice.call(document.querySelectorAll('.superwoo-drawer-image'));
  if (imgs.some(function (i) { return i.hasAttribute('data-superwoo-src'); })) { throw new Error('opened drawer did not hydrate its images'); }
  var loaded = imgs.map(function (i) { return (i.currentSrc || '').split('/').pop(); });
  if (!loaded.every(function (n) { return /\\.png\\.webp$/.test(n); })) { throw new Error('opened drawer did not use the WebP copies: ' + loaded.join(',')); }
  // naturalWidth is density-scaled for w-descriptors (a 1px fixture at 100w/76px rounds to 0),
  // so check the actual downloads instead.
  var fetched = imageRequests();
  if (!imgs.every(function (i) { return i.complete; }) || fetched.indexOf('line-100x100.png.webp') < 0 || fetched.indexOf('cross-300x300.png.webp') < 0) { throw new Error('drawer WebP images were not downloaded after opening: ' + fetched.join(',')); }
  if (imageEvents.some(function (e) { return /^error:/.test(e); })) { throw new Error('drawer image failed to load: ' + imageEvents.join(',')); }
  if (fetched.some(function (n) { return /\\.png$/.test(n); })) { throw new Error('original PNGs were downloaded alongside WebP: ' + fetched.join(',')); }
  document.getElementById('result').textContent = 'PASS: closed drawer requests no images; opening loads the small WebP copies (' + loaded.join(', ') + ')';
}
run().catch(function (e) { document.getElementById('result').textContent = 'FAIL: ' + e.message; });
</script></body></html>`;

const fixture = path.join(dir, 'fixture.html');
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'superwoo-drawer-images-profile-'));
try {
    fs.writeFileSync(fixture, html, 'utf8');
    const output = execFileSync(chrome, ['--headless=new', '--disable-gpu', '--disable-background-networking',
        '--allow-file-access-from-files', '--no-first-run', '--user-data-dir=' + profile, '--virtual-time-budget=4000',
        '--dump-dom', pathToFileURL(fixture).href], { encoding:'utf8', windowsHide:true, timeout:20000, maxBuffer:1024*1024*10 });
    const result = output.match(/<pre id="result">([^<]*)<\/pre>/);
    if (!result || !result[1].startsWith('PASS:')) {
        console.error(result ? result[1] : 'FAIL: browser result missing');
        process.exitCode = 1;
    } else {
        console.log(result[1]);
    }
} finally {
    fs.rmSync(dir, { recursive:true, force:true });
    fs.rmSync(profile, { recursive:true, force:true, maxRetries:10, retryDelay:200 });
}
