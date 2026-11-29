# Defensive Security Assessment

**Owner: 24i-3029 (Member 1)** — area-3 split agreed on 2026-11-27. The first version of the scripts and this report was drafted by 24i-3073 (Member 2) before the split; see the handover notes in §7. The owner re-runs every check and replaces the evidence with their own.

Local copy only (Docker, synthetic data, test accounts `admin` / `operator`). Techniques: passive inspection (OWASP ZAP passive), source/configuration review, normal application actions (Playwright, API tests). No active scanning or exploitation.

## 1. Attack surface of the two workflows

| Route | Method | Workflow | Data in / out | Protection observed |
|---|---|---|---|---|
| `/index.php` (login) | POST | both | `username`, `password`, `token` → session cookie `DOLSESSID_*` | CSRF `token`, cookie `HttpOnly; SameSite=Lax` |
| `/product/stock/product.php?id=<p>&action=correction` | GET | WF1/WF2 | correction form | right 1005 (`stock->mouvement->creer`) |
| `/product/stock/product.php?id=<p>` (`action=correct_stock`) | POST | WF1/WF2 | `id_entrepot`, `mouvement` (0 add / 1 remove), `nbpiece`, `unitprice`, `label`, `inventorycode`, `token` | CSRF token (stale token → **HTTP 403**), right 1005 |
| `/product/stock/movement_list.php` | GET | both | movement history | right 1004 |
| `/api/index.php/stockmovements` | POST | WF1/WF2 | JSON `product_id`, `warehouse_id`, `qty`, `type`, `movementlabel` → movement id | header `DOLAPIKEY`, right **1002** (should be 1005 → D-02) |
| `/api/index.php/stockmovements` | GET | both | history (`sqlfilters`, `limit`, `sortorder`) | `DOLAPIKEY`, right 1001 |
| `/api/index.php/products/{id}` | GET | both | `stock_reel`, `stock_warehouse` (shared record) | `DOLAPIKEY` |
| `/api/index.php/explorer` | GET | – | Swagger-UI 2.2.10 of the whole API | public page |

Shared record: `llx_product_stock.reel` (and `llx_product.stock`), history `llx_stock_mouvement`.

## 2. Access matrix (role checks) — verified automatically

UI checks: `tests/team/e2e/access-matrix.spec.js` (screenshot evidence attached per row in the Playwright report; table in `build/logs/access-matrix.json`). API checks: `tests/team/api/test_access_control.py`.

| ID | Role | Action | Expected | Observed | Evidence |
|---|---|---|---|---|---|
| ACC-01 | Warehouse Clerk | View product stock tab | allowed | allowed | report ACC-01-evidence |
| ACC-02 | Warehouse Clerk | Receive stock via *Correct stock* (UI) | allowed | allowed | ACC-02-evidence; stock read back = 2 |
| ACC-03 | Warehouse Clerk | Create warehouse | denied | denied ("Access denied") | ACC-03-evidence |
| ACC-04 | Warehouse Clerk | Setup → Modules | denied | denied | ACC-04-evidence |
| ACC-05 | Warehouse Clerk | Create user | denied | denied | ACC-05-evidence |
| ACC-06 | Stock Manager | Create warehouse | allowed | allowed | ACC-06-evidence |
| ACC-07 | Stock Manager | Setup → Modules | allowed | allowed | ACC-07-evidence |
| ACC-08 | Stock Manager | Receive stock (UI) | allowed | allowed | ACC-08-evidence |
| AT-22 | Warehouse Clerk | Read movements (API) | allowed | 200 | pytest |
| AT-23 | Warehouse Clerk | Create movement (API) | allowed | **403** | pytest xfail → **D-02** |
| AT-24 | Warehouse Clerk | Create warehouse (API) | denied | 403 | pytest |
| AT-25 | Warehouse Clerk | Delete product (API) | denied | 403 | pytest |
| AT-20/21 | anonymous / wrong key | Any API call | denied | 401 | pytest |

**Finding:** the same user gets different decisions for the same action in UI (allowed) and API (denied) because the API checks a different right (source: `product/stock/product.php:121` vs `api_stockmovements.class.php:178`). The reverse case — a user with only "Create/Modify stocks" (1002) — can create movements through the API although the UI refuses. See D-02.

## 3. OWASP ZAP passive scan

Run: `bash tests/team/security/zap-passive.sh` — ZAP 2.17.0 (Docker, daemon, **no spider, no active scan**) as proxy while Playwright ran **UC1–UC4 and the access matrix (33 tests, all passed)**. Run by 24i-3029 on 29 Nov 2026 (evidence `docs/evidence/m1/26-zap-summary.png`). Report: `tests/team/security/zap-report.html`, raw alerts `build/logs/zap-alerts.json`. **370 alert instances, 14 distinct alerts** (instance counts in brackets). The first draft run by 24i-3073 (UC1, UC2, access matrix; 247 instances) found the same 14 alerts.

| Risk | Alert (CWE) | Where / evidence | Assessment (corroborated by source/config) | Fix | Risk reg. |
|---|---|---|---|---|---|
| High | PHP Version with Known Vulnerabilities (1395) | `X-Powered-By: PHP/8.2.7` (×1) | True: image ships PHP 8.2.7 (June 2023); later 8.2.x releases fix CVEs. Also discloses version | Rebuild image on current PHP 8.2.x; `expose_php=Off` | R11 |
| Medium | Cross-Domain Misconfiguration (264) | API: `Access-Control-Allow-Origin: *` (×24) | True: hard-coded in `api/index.php:76-80` for every API call (and `:61-67` for preflight `OPTIONS`; checked by 24i-3029). Restler's own CORS option (`Defaults::$crossOriginResourceSharing`) is off, so the header comes from Dolibarr. Auth is a header key (not a cookie) so a foreign site cannot ride a session, but any page holding a stolen key can call the API from a browser | Allow-list origins via config | S-1 |
| Medium | CSP Header Not Set (693) | all pages (×16) | True: `main.inc.php:1663-1752` sets nosniff, X-Frame-Options, Referrer-Policy but no CSP | Set Dolibarr's `MAIN_SECURITY_FORCECSP` / `MAIN_SECURITY_FORCECSPRO` (report-only at `main.inc.php:1683-1718`, enforced at `:1720-1752`; both empty by default) | S-2 |
| Medium | Absence of Anti-CSRF Tokens (352) | login + correction / transfer forms (×37) | **False positive**: forms carry a field named `token` (not in ZAP's default token-name list); server checks it — a POST with a stale token returned **403** | Add `token` to ZAP's anti-CSRF token names | – |
| Low | X-Content-Type-Options missing (693) | API JSON responses (×24) and static CSS/JS files (×16) | True for `/api/*` and for static files served directly by Apache (`includes/jquery/…`, `core/js/dst.js`); PHP pages send `nosniff` from `main.inc.php:1664` | Send header from Restler responses | S-2 |
| Low | X-Powered-By leak (497) | `Luracast Restler v3.1.0`, `PHP/8.2.7` (×45) | True | Remove header | S-3 |
| Low | Private IP Disclosure (497) | admin page shows the container IP `172.18.0.4` (×15) | True (setup info page) | Admin-only page; acceptable | – |
| Low | Timestamp Disclosure (497) | API `datem` (×10) | Expected data (movement date) | none | – |
| Info | Session Management / Auth request / Modern app / Suspicious comments / User-controllable attribute / Sensitive info in URL | various | Informational; the "XSS" one is a hint only (values are escaped by `dol_escape_htmltag`) | none | – |

## 4. Security controls reviewed

| Control | Observation (normal use) | Source / config corroboration | Verdict |
|---|---|---|---|
| Session cookie | `DOLSESSID_…; path=/; HttpOnly; SameSite=Lax` — **no `Secure`** | `main.inc.php:419-430`: `secure` only when HTTPS or `$dolibarr_main_force_https` | OK for local HTTP; in production force HTTPS (finding S-4, low) |
| CSRF protection | Every form has `token`; replaying a stale token → 403 | `main.inc.php` token check, `newToken()` | Verified |
| Role checks UI | Clerk denied warehouse/setup/user pages; allowed stock correction | `accessforbidden()` + `hasRight()` in each page | Verified (ACC-01…08) |
| Role checks API | Movement creation checks wrong right | `api_stockmovements.class.php:178` | **Defect D-02** |
| Error handling | SQL error text returned by API | `api_stockmovements.class.php:201-205` (errors of `_create()` are joined into the 503 message) | **Defect D-04** |
| Security headers | nosniff, X-Frame-Options SAMEORIGIN, Referrer-Policy same-origin present; CSP absent | `main.inc.php:1663-1752` | Partly (S-2) |

## 5. Dependency audit

Dolibarr ships its libraries inside `htdocs/includes` with no lock file; the versions are listed in its `COPYRIGHT` file. `tests/team/security/dependency_audit.py` reads that file at the baseline commit and queries the open-source **OSV** database (GitHub Security Advisories, FriendsOfPHP, NVD). Versions were corroborated in the running container for TCPDF 6.3.2, jQuery 3.6.4 and CKEditor 4.22.1. Raw output: `build/logs/dependency-audit.json`.

**Run by 24i-3029 on 29 Nov 2026** (evidence `docs/evidence/m1/27-dependency-audit.png`): **55 advisories in 7 of the 26 checked packages** — PhpSpreadsheet 32 (2 critical, 17 high), TCPDF 7 (2 high), Swagger-UI 6 (1 critical), CKEditor 5, Swift Mailer 2 (1 critical), PHPDebugBar 2, php-imap 1 (critical). The other 19 packages: none. OSV is updated continuously, so counts can grow between runs (the first draft listed 33 for PhpSpreadsheet).

**Checked (26):** Escpos-php 3.0, MathPHP 2.8.1, Mobiledetect 2.8.41, NuSoap 0.9.16, PEAR Mail_MIME 1.8.9, ParseDown 1.7.4, PCLZip 2.8.4, PHPDebugBar 1.18.2, PhpSpreadsheet 1.12.0, PHP-Iban 4.1.1, PHP-Imap 2.7.2, PHPoAuthLib 0.8.2, Restler 3.1.1, Sabre 4.6.0, Swift Mailer 5.4.2-DEV, Stripe 10.7.0, TCPDF 6.3.2, Ace 1.4.14, Chart.js 3.7.1, CKEditor 4.22.1, jQuery 3.6.4, jQuery UI 1.13.2, select2 4.0.13, blockUI 2.70.0, jsGanttImproved 2.8.10, Swagger-UI 2.2.10. **Not checkable** (no published package): EvalMath, GeoIP2, GeoPHP, PHPPrintIPP, PrestaShop-WS-Lib, PSR/Log, TCPDI, small jQuery plugins, fonts.
**Our own test dependencies:** `pip-audit 2.10.1` on `tests/team/api/requirements.txt` → no known vulnerabilities; `npm audit` on `tests/team/e2e` (Playwright 1.65.1, axe-core/playwright 4.14.1) → 0 vulnerabilities.

| Component (version) | Advisories (examples) | Relevant to our workflows? | Likely impact | Recommended correction |
|---|---|---|---|---|
| Swagger-UI 2.2.10 | 6 advisories: CVE-2019-17495 (critical, CSS injection), CVE-2018-25031, 4 GHSA | **Yes** — serves `/api/index.php/explorer`, the API used by both workflows | Phishing / UI spoofing on the API explorer page | Upgrade to ≥ 4.1.3 (fixes all 6 listed) or disable the explorer in production |
| TCPDF 6.3.2 | 7 advisories: CVE-2024-56521, CVE-2024-56522 (high), CVE-2024-32489, CVE-2024-22640 … | Indirect (PDF of stock/inventory docs) | Crafted content → file read / DoS while generating PDFs | Upgrade to ≥ 6.8.0 (fixes all 7) |
| PhpSpreadsheet 1.12.0 | 32 advisories incl. CVE-2026-45034 and CVE-2026-34084 (critical; CVE-2026-45034 fixed in 1.30.5), CVE-2024-45290 / CVE-2024-45293 (high) | Indirect (stock export/import) | XXE / file read when importing a crafted spreadsheet | Upgrade to a maintained branch (2.4.8 / 3.10.8 / 5.10.0 per OSV) |
| webklex/php-imap 2.7.2 | CVE-2023-35169 (critical, path traversal) | No (email collector module disabled) | – while module disabled | Upgrade ≥ 5.3.0 if module enabled |
| Swift Mailer 5.4.2-DEV | CVE-2016-10074 (critical, RCE via sender), CVE-2024-28859 | No (mail not used by stock workflows) | RCE only with attacker-controlled sender | ≥ 5.4.13 (fixes both) or replace with Symfony Mailer |
| CKEditor 4.22.1 | 5 advisories: CVE-2024-24815, CVE-2024-24816 (XSS), CVE-2024-43407, CVE-2024-43411, CVE-2023-4771 | Low (rich text fields elsewhere) | Stored XSS in rich-text fields | Upgrade to CKEditor ≥ 4.25.0 (LTS) |
| PHPDebugBar 1.18.2 | bundled old jQuery (CVE-2019-11358, CVE-2020-11022) | No (debugbar module disabled) | – | Keep module disabled |

All are upstream defects (triage: **Defer + report upstream**). Linked to new risk **R11** in the risk register.

## 6. Findings summary (→ defect log)

| ID | Finding | Severity | Root cause | Fix | Risk |
|---|---|---|---|---|---|
| D-02 | API create-movement checks wrong right | Major | `hasRight('stock','creer')` instead of `('stock','mouvement','creer')` | change right key | R04 |
| D-04 | SQL error text in API responses | Major | DB error copied into response | generic message, validate first | R05/R09 |
| S-1 | `Access-Control-Allow-Origin: *` on API | Minor | hard-coded header | origin allow-list | R09 |
| S-2 | No CSP; API without nosniff | Minor | header not configured | set CSP / nosniff | R09 |
| S-3 | Version disclosure (PHP, Restler) | Trivial | default headers | remove `X-Powered-By` | R09 |
| S-4 | Session cookie without `Secure` over HTTP | Minor (local) | HTTPS not forced | `$dolibarr_main_force_https=1` in prod | R09 |
| S-5 | Vulnerable bundled libraries (Swagger-UI, TCPDF, PhpSpreadsheet, PHP 8.2.7) | Major | old vendored copies, no lock file | upgrade / disable explorer | R11 |

## 7. Handover notes (24i-3073 → 24i-3029)

What exists and how to take it over:

| Item | File | Status | What the owner still has to do |
|---|---|---|---|
| Browser access matrix (8 decisions, 2 roles) | `tests/team/e2e/access-matrix.spec.js` (writes `build/logs/access-matrix.json`, screenshots attached in the Playwright report) | 8/8 pass | Re-run, check each expected decision against your role definitions, take the screenshots |
| API permission tests | `tests/team/api/test_access_control.py` | stays with **24i-3073** (area 2, API testing); reuse its results in §2 | – |
| ZAP passive scan | `tests/team/security/zap-passive.sh` (ZAP 2.17.0 in Docker, proxies the Playwright run) | script works; **no report committed** | Run it yourself, commit `tests/team/security/zap-report.html`, update §3 with your numbers (or use ZAP Desktop and export) |
| Dependency audit | `tests/team/security/dependency_audit.py` (COPYRIGHT → OSV), plus `pip-audit` / `npm audit` | works | Re-run, check the advisories you report, take screenshots |
| Controls review (§4) | this file | written from source lines cited | Open each cited source line and confirm in your own words |
| Defects | D-02, D-04 (API side, found by 24i-3073), **D-14**, **D-15** (security) | drafted in `docs/defects/defect-log.md` | Raise GitHub issues for D-14/D-15 |

