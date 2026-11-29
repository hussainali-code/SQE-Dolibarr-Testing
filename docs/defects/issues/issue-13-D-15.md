**Defect:** D-15 · **Severity:** Minor · **Priority:** P3 · **Status:** Open
**Workflow:** Platform · **Tests:** ZAP passive (`tests/team/security/zap-passive.sh`) · **Risk:** R09 · **Pareto category:** Security (configuration)

**Environment:** Dolibarr 20.0.0 (Docker `dolibarr/dolibarr:20.0.0`, baseline `697bf019`), MariaDB 10.11, after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`, `STOCK_ALLOW_NEGATIVE_TRANSFER = 0`. API calls use header `DOLAPIKEY` (admin unless stated).

### Steps to reproduce
1. `curl -D - -H 'Origin: https://evil.example' http://localhost:8080/api/index.php/status`
2. `curl -D - http://localhost:8080/index.php`

**Expected:** Restricted CORS origin, a Content-Security-Policy header, no version headers.
**Actual:** `Access-Control-Allow-Origin: *` (`api/index.php`), no CSP, `X-Powered-By: PHP/8.2.7` and `Luracast Restler v3.1.0`.
**Evidence:** ZAP report (`tests/team/security/zap-report.html`, owner 24i-3029); headers above.

### Root cause (5 Whys)
1. Headers are permissive by default.
2. CORS `*` is hard-coded; CSP (`MAIN_SECURITY_FORCECSP`) is empty by default.

**Fishbone category:** Environment (configuration)
**Corrective action:** Origin allow-list, set CSP, `expose_php=Off`.
**Preventive action:** ZAP passive scan in each release.

**Triage decision:** Defer (production configuration)

Full write-up: `docs/defects/defect-log.md` (D-15).
