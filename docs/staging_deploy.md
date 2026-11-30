# Deploying a staging copy (Iteration 9)

Staging is safe now because every admin page needs a login (Iteration 7) and every family page checks ownership (Iteration 8). **Staging must still use fake or class data only, never real students' details.**

The hosting account and its login belong to the team, so this deployment is done by a team member with that access. Everything below is written so it can be done in about 30 minutes, and `tools/preflight.php` tells you whether it worked.

## 0. Before you start (5 minutes)
- Hosting needs PHP 8.1+ (8.3 preferred), MySQL/MariaDB, Apache with `AllowOverride All` (cPanel hosts have this), HTTPS on.
- Write the staging URL here when it exists: **STAGING URL: ________________** (goes in the sign-off sheet).

## 1. Make the package
Use `scholarships_iter9.zip`. **Do not upload** `tests/`, `docs/`, `sql/` (run the SQL from your own computer through phpMyAdmin instead), `tools/` (except `preflight.php` for the first check), or your own `config/config.php`. If you upload them by accident, `.htaccess` blocks them, but delete them anyway.

## 2. Create the database
In cPanel > MySQL Databases: create a database and a **new user with a strong password**, give it the privileges SELECT, INSERT, UPDATE, DELETE only (add CREATE/ALTER/INDEX while you run migrations, then remove them).
In phpMyAdmin select that database, then Import these files from `sql/` in this order: `001_schema.sql`, `002_seed_reference.sql`, `003_seed_assignments.sql`. That is all a **fresh** install needs, because `001` already contains the later changes (users, profiles, indexes). Skip the `004` sample-scholarship file. Only a database made from an older version needs `005`...`009` run in order; each is safe to run twice. If your hosting prints an error about `DELIMITER` or "procedure", tell the team: none of these files use them.

## 3. Upload and configure
1. Upload the site files into the folder that will be the site (for example `public_html/scholarships`).
2. Copy `config/config.sample.php` to `config/config.php` on the server and set:
   - `db` host/name/user/pass = the values you just made (host is usually `localhost` on cPanel).
   - `base_url` = `'/scholarships'` (the folder; `''` if the site is at the domain root).
   - `env` = `'production'`
   - `https_only` = `true`
   - `trust_proxy` = `true` only if the host's support page says HTTPS is terminated by a proxy and `https_only` causes a redirect loop.
3. Make `storage/` and `storage/logs/` writable by the web server (cPanel File Manager > Permissions 755; 775 if 755 does not work). Never 777.
4. Set `config/config.php` permissions to 640 (or 600).

## 4. Create your own Super-admin
In cPanel Terminal or SSH: `php tools/create_superadmin.php you@yourdomain.org "Your Name"` (prints a one-time password; you must change it at first sign-in). If you have no terminal, upload `tools/` temporarily, run it through the host's "PHP CLI"/Cron feature once, then delete it. Then sign in and **deactivate the shared `superadmin@pathways.local`** on Admin > Users.

## 5. Check it
On the server: `php tools/preflight.php --url=https://YOUR-STAGING-URL/scholarships`. It checks the PHP version and extensions, the production config, the database tables, that no test accounts exist, and then tries to open `/config/config.php`, `/sql/`, `/tests/`, `/tools/`, `/docs/`, logs and `.git` over the internet and expects them to be blocked, checks HTTPS, HSTS, CSP, cookie flags, that admin pages need a login, and that bad input shows no error text. **Every line must say PASS** (WARN is allowed with a reason).
No terminal? Run `php tools/preflight.php --url=https://YOUR-STAGING-URL/scholarships` on your own computer: the `--url` half works from anywhere (the config and database half will report your local settings; ignore those lines).
Then delete `tools/` from the server.

## 6. Click through (10 minutes)
Public: home, search with a state and grade, a scholarship page, Facts, Contact. Register a parent, add a child, save a scholarship, see Deadlines. Sign in as your Super-admin: Dashboard, Usage statistics, Users, Audit log. Try `https://YOUR-STAGING-URL/admin/dashboard.php` in a private window: it must send you to sign-in. Put `http://` in front of the URL: it must redirect to `https://`.

## 7. Then
- Paste the staging URL into the sign-off sheet and your report.
- Optionally load class data: Admin > Import (upload the real CSVs from there).
- Send the instructor the URL **and** a Super-admin or administrator account only if they ask, by a private channel, not in the repository.

## If something is wrong
| Symptom | Likely cause |
|---|---|
| Blank page or "Something went wrong" | PHP error: read `storage/logs/php-error.log` (File Manager). |
| Redirect loop on https | Host uses a proxy: set `trust_proxy` = true. |
| Every page shows "Please sign in" after login | `storage/` or the host's session folder not writable; or `https_only` true while visiting by `http://`. |
| `/config/config.php` or `/sql/` opens in the browser | `.htaccess` ignored: ask the host to enable `AllowOverride All`, or delete the folders. |
| Preflight says extension zip is off | Enable `zip` in cPanel > Select PHP Version > Extensions. |
| "Access denied for user" | The database user is not attached to the database in cPanel. |
