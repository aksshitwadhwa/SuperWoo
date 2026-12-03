/** Before shop-filters.js runs (e.g. WP Rocket delays it), mobile shows the Filter pill, not the full panel. */
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync, execSync } = require('child_process');
const { pathToFileURL } = require('url');
const chrome = process.env.SUPERWOO_TEST_CHROME || (fs.existsSync('/Applications/Google Chrome.app/Contents/MacOS/Google Chrome') ? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' : '');
if (!chrome || !fs.existsSync(chrome)) { console.error('UNVERIFIED: configure SUPERWOO_TEST_CHROME'); process.exit(2); }

// Render the real shortcode markup through the PHP test stubs.
const markup = execSync('php ' + JSON.stringify(path.join(__dirname, 'fixtures', 'render-shop-filters.php')), { encoding: 'utf8' });
const css = pathToFileURL(path.resolve(__dirname, '../public/css/shop-filters.css')).href;
const html = `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="${css}"></head><body>
${markup}<pre id="result">PENDING</pre><script>
window.addEventListener('load', function () {
  var form = document.querySelector('.superwoo-shop-filters');
  var pill = document.querySelector('.superwoo-shop-filters__mobile-toggle');
  var ok = getComputedStyle(form).display === 'none' && getComputedStyle(pill).display !== 'none' && getComputedStyle(pill).position === 'fixed';
  document.getElementById('result').textContent = ok ? 'PASS: mobile shows the Filter pill and hides the panel before shop-filters.js runs'
    : 'FAIL: form=' + getComputedStyle(form).display + ' pill=' + getComputedStyle(pill).display + '/' + getComputedStyle(pill).position;
});
</script></body></html>`;
const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'superwoo-filters-prejs-'));
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'superwoo-filters-prejs-profile-'));
try {
    const fixture = path.join(dir, 'fixture.html');
    fs.writeFileSync(fixture, html, 'utf8');
    const out = execFileSync(chrome, ['--headless=new', '--disable-gpu', '--allow-file-access-from-files', '--no-first-run', '--user-data-dir=' + profile, '--window-size=500,900', '--virtual-time-budget=3000', '--dump-dom', pathToFileURL(fixture).href], { encoding: 'utf8', timeout: 30000 });
    const m = out.match(/<pre id="result">([^<]*)<\/pre>/);
    if (!m || !m[1].startsWith('PASS:')) { console.error(m ? m[1] : 'FAIL: result missing'); process.exitCode = 1; } else { console.log(m[1]); }
} finally {
    fs.rmSync(dir, { recursive: true, force: true });
    fs.rmSync(profile, { recursive: true, force: true, maxRetries: 10, retryDelay: 200 });
}
