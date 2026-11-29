**Defect:** D-14 · **Severity:** Major · **Priority:** P2 · **Status:** Open
**Workflow:** Platform · **Tests:** `tests/team/security/dependency_audit.py` (OSV), ZAP passive · **Risk:** R11 · **Pareto category:** Security (dependencies)

**Environment:** Dolibarr 20.0.0 (Docker `dolibarr/dolibarr:20.0.0`, baseline `697bf019`), MariaDB 10.11, after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`, `STOCK_ALLOW_NEGATIVE_TRANSFER = 0`. API calls use header `DOLAPIKEY` (admin unless stated).

### Steps to reproduce
1. `python tests/team/security/dependency_audit.py`
2. Check `X-Powered-By` header (PHP version)

**Expected:** No bundled library with known high/critical advisories.
**Actual:** Swagger-UI 2.2.10 (CVE-2019-17495, serves the API explorer), TCPDF 6.3.2 (CVE-2024-56521/56522), PhpSpreadsheet 1.12.0 (several high/critical), PHP 8.2.7.
**Evidence:** `build/logs/dependency-audit.json`; `docs/security/security-report.md` §5 (owner 24i-3029).

### Root cause (5 Whys)
1. Old vendored copies are shipped.
2. Libraries are copied into `htdocs/includes` with no lock file or update automation.

**Fishbone category:** Environment / Code (dependency management)
**Corrective action:** Upgrade (Swagger-UI ≥ 4.1.3, TCPDF ≥ 6.8.0, …) or disable the API explorer.
**Preventive action:** Dependency audit in the pipeline.

**Triage decision:** Defer (upstream)

Full write-up: `docs/defects/defect-log.md` (D-14).
