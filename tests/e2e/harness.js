// End-to-end runner for the written test plan. Usage: node run.js   (site on http://127.0.0.1:8093, fresh DB from setup.sh)
const { chromium } = require('playwright'); const path = require('path'); const fs = require('fs');
const nm = path.join(__dirname, 'node_modules');
const B = 'http://127.0.0.1:8093';
const PW = 'E2e-Pass-2026x';
async function newCtx(browser, vp = { width: 1280, height: 900 }) {
  const ctx = await browser.newContext({ viewport: vp, acceptDownloads: true });
  await ctx.route('https://code.jquery.com/**', r => r.fulfill({ path: path.join(nm, 'jquery/dist/jquery.min.js'), contentType: 'application/javascript' }));
  await ctx.route('https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/**', r => r.fulfill({ path: path.join(nm, 'bootstrap/dist/js/bootstrap.bundle.min.js'), contentType: 'application/javascript' }));
  await ctx.route('https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/**', r => r.fulfill({ path: path.join(nm, 'bootstrap/dist/css/bootstrap.min.css'), contentType: 'text/css' }));
  await ctx.route('https://cdn.jsdelivr.net/npm/chart.js@4.4.3/**', r => r.fulfill({ path: path.join(nm, 'chart.js/dist/chart.umd.js'), contentType: 'application/javascript' }));
  await ctx.route(/cdn\.datatables\.net/, r => r.abort()); await ctx.route(/fonts\.(googleapis|gstatic)\.com/, r => r.abort());
  return ctx;
}
async function signIn(page, email, pw = PW) {
  await page.goto(B + '/login.php'); await page.fill('#email', email); await page.fill('#password', pw);
  await Promise.all([page.waitForLoadState(), page.click('main button[type=submit]')]); await page.waitForLoadState();
}
const main = async page => (await page.locator('main').innerText()).replace(/\s+/g, ' ').trim();
const short = (s, n = 140) => (s.length > n ? s.slice(0, n) + '...' : s);
class Fail extends Error {}
const expect = (cond, msg) => { if (!cond) { throw new Fail(msg); } };
module.exports = { chromium, B, PW, newCtx, signIn, main, short, Fail, expect, fs, path };
