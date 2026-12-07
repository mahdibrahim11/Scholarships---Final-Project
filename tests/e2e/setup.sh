#!/bin/bash
# Fresh scratch site + database for the Iteration 10 end-to-end run. Port 8093.
set -e
SRC="$(cd "$(dirname "$0")/../.." && pwd)"
pkill -f "127.0.0.1:8093" 2>/dev/null || true
mysql -uroot -e "DROP DATABASE IF EXISTS pts_e2e; CREATE DATABASE pts_e2e CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
for f in 001_schema 002_seed_reference 003_seed_assignments; do mysql -uroot pts_e2e < $SRC/sql/$f.sql; done
rm -rf /tmp/e2e_site; mkdir -p /tmp/e2e_site; rsync -a --exclude config/config.php --exclude storage/logs --exclude docs --exclude .git $SRC/ /tmp/e2e_site/
mkdir -p /tmp/e2e_site/storage/logs
cat > /tmp/e2e_site/config/config.php <<'PHP'
<?php
return ['db' => ['host' => '127.0.0.1', 'name' => 'pts_e2e', 'user' => 'root', 'pass' => '', 'charset' => 'utf8mb4'],
 'app' => ['name' => 'Pathways to Scholarships', 'base_url' => '', 'env' => 'production', 'session_timeout' => 1800, 'max_upload_mb' => 5, 'https_only' => false, 'trust_proxy' => false]];
PHP
cd /tmp/e2e_site
php tools/demo_data.php add | tail -1
cat > /tmp/e2e_users.php <<'PHP'
<?php
require_once '/tmp/e2e_site/includes/bootstrap.php'; require_once '/tmp/e2e_site/includes/users.php';
$pdo = db();
foreach ([['student','E2E Student'],['parent','E2E Parent'],['administrator','E2E Admin'],['super_admin','E2E Super']] as [$r,$n]) {
  create_user($pdo, ['display_name'=>$n,'email'=>"$r@e2e.invalid",'role'=>$r], 'E2e-Pass-2026x', false);
}
echo "users ok\n";
PHP
php -d opcache.enable=0 /tmp/e2e_users.php
(nohup php -d opcache.enable=0 -S 127.0.0.1:8093 -t /tmp/e2e_site >/tmp/e2e_server.log 2>&1 &)
sleep 1; curl -s -o /dev/null -w "home %{http_code}\n" http://127.0.0.1:8093/index.php
