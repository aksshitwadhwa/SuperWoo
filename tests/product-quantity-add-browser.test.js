/** The first product-page add uses the quantity the shopper chose, but ignores a stale restored value. */
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');
const { pathToFileURL } = require('url');
const chrome = process.env.SUPERWOO_TEST_CHROME || (fs.existsSync('/Applications/Google Chrome.app/Contents/MacOS/Google Chrome') ? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' : '');
const jquery = process.env.SUPERWOO_TEST_JQUERY;
if (!chrome || !jquery || !fs.existsSync(chrome) || !fs.existsSync(jquery)) {
    console.error('UNVERIFIED: configure SUPERWOO_TEST_CHROME and SUPERWOO_TEST_JQUERY'); process.exit(2);
}
const script = pathToFileURL(path.resolve(__dirname, '../public/js/cart-drawer.js')).href;
const html = `<!doctype html><html><head><meta charset="utf-8"></head><body class="single-product">
<div class="product"><form class="cart" method="post">
  <div class="quantity"><button type="button" class="qty-btn" data-superwoo-product-qty-minus>-</button><input type="number" class="qty" name="quantity" value="4" min="1" step="1"><button type="button" class="qty-btn" data-superwoo-product-qty-plus>+</button></div>
  <button type="submit" name="add-to-cart" value="1253" class="single_add_to_cart_button button alt" id="add">Add to cart</button>
</form></div>
<div class="superwoo-cart-shell" data-superwoo-cart-shell aria-hidden="true"><div class="superwoo-cart-drawer"><div class="superwoo-cart-drawer__inner"><span class="superwoo-cart-count">0</span><div class="superwoo-cart-live"></div><div data-superwoo-cart-error hidden></div><div data-superwoo-cart-scroll></div></div></div></div>
<pre id="result">PENDING</pre>
<script src="${pathToFileURL(jquery).href}"></script>
<script>
window.SuperWooCart={ajaxUrl:'mock-admin',wcAjaxUrls:{},autoOpen:false,cartCount:0,nonce:'n',offerState:{discounts:{},gifts:{}},i18n:{adding:'Adding',loading:'Loading',updating:'Updating',error:'Error',cartItems:'Cart items',chooseOptions:'Choose'}};
window.sent=[];
window.fetch=function(){return Promise.resolve({ok:true,headers:{get:function(){return ''}},json:function(){return Promise.resolve({items_count:0})}})};
jQuery.ajax=function(o){ var d=jQuery.Deferred(); if(o.data.action==='superwoo_add_product_to_cart'){ sent.push(String(o.data.quantity)); }
  setTimeout(function(){ d.resolve({success:true,data:{fragments:{},count:1,offerState:{discounts:{},gifts:{}}}}); },20); return d.promise(); };
</script>
<script src="${script}"></script>
<script>
function wait(ms){return new Promise(function(r){setTimeout(r,ms)})}
function reset(value){ var f=jQuery('form.cart'); f.removeClass('superwoo-product-quantity-active').removeData('superwoo-qty-chosen'); f.find('input.qty').val(value); }
async function run(){
  await wait(300);
  // 1. A restored/stale value the shopper never touched: one unit.
  document.getElementById('add').click(); await wait(250);
  // 2. Shopper used + twice from 1: three units.
  reset(1); await wait(50);
  document.querySelector('[data-superwoo-product-qty-plus]').click();
  document.querySelector('[data-superwoo-product-qty-plus]').click();
  document.getElementById('add').click(); await wait(250);
  // 3. Script-triggered change (not the shopper): still one unit.
  reset(1); jQuery('form.cart input.qty').val(5).trigger('change'); await wait(50);
  document.getElementById('add').click(); await wait(250);
  var expected=['1','3','1'];
  document.getElementById('result').textContent = JSON.stringify(sent)===JSON.stringify(expected)
    ? 'PASS: product-page add sends the chosen quantity and ignores untouched or script-set values'
    : 'FAIL: sent '+JSON.stringify(sent)+' expected '+JSON.stringify(expected);
}
run().catch(function(e){document.getElementById('result').textContent='FAIL: '+e.message});
</script></body></html>`;
const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'superwoo-qty-add-'));
const fixture = path.join(dir, 'fixture.html');
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'superwoo-qty-add-profile-'));
try {
    fs.writeFileSync(fixture, html, 'utf8');
    const out = execFileSync(chrome, ['--headless=new', '--disable-gpu', '--allow-file-access-from-files', '--no-first-run', '--user-data-dir=' + profile, '--window-size=1280,900', '--virtual-time-budget=5000', '--dump-dom', pathToFileURL(fixture).href], { encoding: 'utf8', timeout: 30000, maxBuffer: 1024 * 1024 * 10 });
    const m = out.match(/<pre id="result">([^<]*)<\/pre>/);
    if (!m || !m[1].startsWith('PASS:')) { console.error(m ? m[1] : 'FAIL: result missing'); process.exitCode = 1; } else { console.log(m[1]); }
} finally {
    fs.rmSync(dir, { recursive: true, force: true });
    fs.rmSync(profile, { recursive: true, force: true, maxRetries: 10, retryDelay: 200 });
}
