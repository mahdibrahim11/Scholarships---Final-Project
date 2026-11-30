const { chromium, newCtx, short, fs } = require('./harness'); const { execSync } = require('child_process');
const { cases } = require('./cases');
const sql = q => execSync(`mysql -uroot pts_e2e -N -e ${JSON.stringify(q)}`).toString().trim();
const phpUser = (email, role) => execSync(`php -d opcache.enable=0 -r ${JSON.stringify(`require '/tmp/e2e_site/includes/bootstrap.php'; require '/tmp/e2e_site/includes/users.php'; create_user(db(), ['display_name'=>'Lock Me','email'=>'${email}','role'=>'${role}'], 'E2e-Pass-2026x', false);`)}`);
(async () => {
  const only = process.argv[2]; const browser = await chromium.launch(); const env = { browser, sql, phpUser }; env.env0 = env;
  for (const [k, n] of [['v', 'v'], ['s', 's'], ['pa', 'pa'], ['a', 'a'], ['sa', 'sa']]) { const c = await newCtx(browser); env[k] = await c.newPage(); env[k].on('dialog', d => { env.dialogSeen = true; d.accept().catch(() => {}); }); env[k].on('pageerror', e => (env.jsErrors ||= []).push(n + ': ' + e)); }
  const results = [];
  for (const c of cases) {
    if (only && !c.id.startsWith(only)) { continue; }
    if (c.manual) { results.push({ ...c, actual: 'Not run by the script: a person must do this (see steps).', result: 'TO DO' }); continue; }
    let actual, result;
    try { actual = await c.run(env); result = 'PASS'; } catch (e) { actual = (e.constructor.name === 'Fail' ? '' : 'Script error: ') + short(String(e.message || e).replace(/\s+/g, ' '), 260); result = 'FAIL'; }
    results.push({ ...c, actual, result }); console.log(`${result} ${c.id} ${c.title} -> ${short(actual, 150)}`);
  }
  console.log('JS page errors:', env.jsErrors ? env.jsErrors.length + ' ' + env.jsErrors.slice(0, 3).join(' | ') : 'none');
  fs.writeFileSync('results.json', JSON.stringify(results.map(({ run, ...r }) => r), null, 1));
  const p = results.filter(r => r.result === 'PASS').length, f = results.filter(r => r.result === 'FAIL').length, t = results.filter(r => r.result === 'TO DO').length;
  console.log(`\n${p} passed, ${f} failed, ${t} for a person`); await browser.close();
})();
