# SE3002 SQE Final Project — Dolibarr Stock Management Testing
**Group:** 24i-3029 & 24i-3073
**Section:** B
**Upstream MIS:** https://github.com/Dolibarr/dolibarr
**Baseline Commit:** `697bf01970740a3339cd99cf055b4428fc5e051c` (upstream tag `20.0.0`, same code as the Docker image)
**Licence:** GNU GPL v3
**Dolibarr Version:** 20.0.0
**Module:** Stock Management
**Workflow 1:** Receive Stock
**Workflow 2:** Dispatch Stock

---

## Quick Start

### 1. Prerequisites
- [Docker Desktop](https://www.docker.com/products/docker-desktop/) installed and running
- Python 3 (`python3 --version`)
- Node.js 20+ (`node --version`)
- PHP 8.2 + Composer (for unit/mutation tests)
- k6 and OWASP ZAP run from Docker images (no install needed)

### 2. Clone & Configure

```bash
git clone https://github.com/hussainali-code/SQE-Dolibarr-Testing.git
cd SQE-Dolibarr-Testing
cp .env.example .env
```

### 3. Start Dolibarr

```bash
bash scripts/start.sh
# or for a clean slate:
bash scripts/reset.sh
```

### 4. Configure Dolibarr (once after every fresh start / reset)

The Docker image installs Dolibarr automatically. The rest is scripted so every machine (and CI) gets the same baseline:

```bash
bash scripts/setup.sh
```

It enables the **Products**, **Stocks** and **API REST** modules, sets *Allow negative stock* = **No** (`STOCK_ALLOW_NEGATIVE_TRANSFER=0`), generates the admin API key and creates the second role `operator` / `Operator@12345` (Warehouse Clerk: read products, read stock, read + create stock movements). Keys are written to `.env`.
The same steps can be done by hand in the UI (Setup → Modules; Setup → Products/Stocks; user card → API key; Users & Groups → New user).

### 5. Seed Test Data

```bash
bash scripts/seed.sh
# Note the PRODUCT_ID and WAREHOUSE_ID printed — they are auto-saved to .env
```

### 6. Run Tests

```bash
# Unit tests (Member 1)
vendor/bin/phpunit

# Unit tests with coverage report
composer run test:coverage
open build/logs/html-coverage/index.html

# Test data generation + API tests (Member 2) — Python 3 + pytest + requests
pip install -r tests/team/api/requirements.txt
python tests/team/data-generator/generator.py
python -m pytest                      # report: build/logs/api-junit.xml

# Playwright E2E tests (Member 2) — use cases, keyboard, access matrix, axe-core
cd tests/team/e2e && npm install && npx playwright install chromium
npx playwright test                       # "before": AXE-01 fails on purpose (critical label issue D-07)
bash ../accessibility/a11y-fix.sh apply   # fix the Correct stock form
AXE_LABEL=after npx playwright test       # "after": all pass
npx playwright show-report ../../../build/playwright-report

# Security (Member 2): ZAP passive scan during Playwright run + dependency audit
bash tests/team/security/zap-passive.sh            # -> tests/team/security/zap-report.html
python tests/team/security/dependency_audit.py     # Dolibarr bundled libs vs OSV
pip install pip-audit && pip-audit -r tests/team/api/requirements.txt

# Performance + recovery (Member 2): k6 via Docker (grafana/k6:2.4.0)
VUS=1 LABEL=1vu-run1 bash tests/team/performance/k6-run.sh    # also 1vu-run2, 5vu-run1, 5vu-run2
python -m pytest tests/team/performance -v                    # stops/pauses the DB on purpose

# Mutation testing (Member 1)
vendor/bin/infection --threads=4
open build/logs/infection.html

```

### 7. Reset Between Runs

```bash
bash scripts/reset.sh   # wipes DB volumes and restarts
bash scripts/setup.sh   # modules, negative stock off, API keys, operator user
bash scripts/seed.sh    # re-seeds test data
```

---

## Tool Versions

| Tool | Version |
|---|---|
| Dolibarr ERP | 20.0.0 |
| MariaDB | 10.11 |
| PHP | 8.2 |
| PHPUnit | 11.x |
| infection/infection | 0.29.x |
| Python (generator + API tests) | 3.12+ · pytest 8+ · requests 2.31+ |
| Node.js | 20.x |
| Playwright | 1.x |
| @axe-core/playwright | latest |
| k6 | latest |
| SonarQube | Community Edition |
| OWASP ZAP | latest |

---

## Repository Structure

```
SQE-Dolibarr-Testing/
├── .github/workflows/ci.yml     # GitHub Actions CI pipeline
├── scripts/
│   ├── start.sh                 # Start containers (keeps data)
│   ├── stop.sh                  # Stop containers (keeps data)
│   ├── reset.sh                 # Full reset (wipes DB)
│   ├── setup.sh                 # Modules, settings, API keys, operator user
│   ├── setup-dolibarr.php       # (run by setup.sh inside the container)
│   └── seed.sh                  # Create test warehouse + product
├── tests/team/
│   ├── unit/                    # PHPUnit tests (Member 1)
│   ├── api/                     # REST API tests (Member 2)
│   ├── e2e/                     # Playwright E2E (Member 2)
│   ├── mutation/                # Custom mutation operators (M1)
│   ├── security/                # ZAP findings (Member 2)
│   ├── performance/             # k6 scripts (Member 2)
│   ├── accessibility/           # Lighthouse / axe reports (M2)
│   └── data-generator/          # OpenAPI + EP/BVA generator (M2)
├── docs/
│   ├── test-plan/               # Test plan + traceability
│   ├── risk-register/           # Risk register
│   ├── weekly-reports/          # Weekly progress reports
│   └── defects/                 # RCA, Pareto (GitHub Issues)
├── build/logs/                  # Generated reports (CI artifacts)
├── composer.json                # PHPUnit + Infection
├── phpunit.xml                  # PHPUnit config
├── infection.json5              # Infection config
├── sonar-project.properties     # SonarQube config
├── docker-compose.yml           # Full stack
└── .env.example                 # Environment template
```

---

## Member Responsibilities

| Area | Member |
|---|---|
| Static analysis (SonarQube) | 24i-3029 |
| White-box unit testing (PHPUnit) | 24i-3029 |
| Mutation testing (Infection) | 24i-3029 |
| CI pipeline (GitHub Actions) | 24i-3029 |
| API testing + data generation | 24i-3073 |
| Playwright E2E + use cases | 24i-3073 |
| Accessibility (Lighthouse + axe) | 24i-3073 |
| Security (OWASP ZAP) | 24i-3073 |
| Performance (k6) | 24i-3073 |
| Test plan, risk register, defects, reports | Both |

---

## CI/CD Pipeline

Every pull request runs:
1. **PHPUnit** — 100% branch coverage gate
2. **Infection** — ≥80% mutation score gate
3. **SonarQube** — Quality Gate pass required
4. **Playwright E2E** — all flows must pass
5. **Quality Gate** — blocks merge if any step fails

---

*SE3002 Software Quality Engineering · Fall 2026*
