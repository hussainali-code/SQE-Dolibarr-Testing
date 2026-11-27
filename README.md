# SE3002 SQE Final Project — Dolibarr Stock Management Testing

| | |
|---|---|
| **Group** | 24i-3029 & 24i-3073 · Section B |
| **Upstream MIS** | https://github.com/Dolibarr/dolibarr (GPL-3.0-or-later) |
| **Baseline** | tag `20.0.0` · commit **`697bf01970740a3339cd99cf055b4428fc5e051c`** (`scripts/get-dolibarr-src.sh` verifies it) |
| **Runtime** | Docker `dolibarr/dolibarr:20.0.0` + MariaDB 10.11 |
| **Module / workflows** | Stocks · WF1 Receive stock · WF2 Dispatch stock (shared record: `llx_product_stock.reel` per product × warehouse) |
| **Test basis** | [docs/test-basis/test-basis.md](docs/test-basis/test-basis.md) |

Our own tests live only in `tests/team/` (upstream tests are not used).

## 1. Prerequisites

| Tool | Version used | Install (macOS) |
|---|---|---|
| Docker Desktop | 4.x | docker.com |
| PHP | **8.2** (Dolibarr 20 + Xdebug do not support 8.6 yet) | `brew install php@8.2` |
| Xdebug | 3.5 (branch coverage; PCOV is line-only) | `$(brew --prefix php@8.2)/bin/pecl install xdebug` |
| Composer | 2.x | `brew install composer` |
| PHPUnit / Infection | 11.5.58 / 0.29.14 (pinned in `composer.lock`) | `composer install` |
| Node.js | 20+ (API/E2E — Member 2) | `brew install node` |
| k6 | latest (performance — area 3) | `brew install k6` |
| SonarQube | Cloud or Community (docker-compose service `sonarqube`) | — |

If `php -v` shows another version: `export PATH="$(brew --prefix php@8.2)/bin:$PATH"`.

## 2. Install and start

```bash
git clone https://github.com/hussainali-code/SQE-Dolibarr-Testing.git
cd SQE-Dolibarr-Testing
cp .env.example .env
bash scripts/get-dolibarr-src.sh      # source of the baseline (for unit/mutation/Sonar)
composer install                      # PHPUnit, Infection
bash scripts/start.sh                 # Dolibarr on http://localhost:8080
```

First start only (manual, in the browser): install wizard → enable **Products** and **Stocks** →
*Setup → Modules → Stocks*: keep "allow negative stock" **off** → *My account → API key* → put it in `.env` (`DOLAPIKEY=`)
→ create the two test users of the test basis (Stock Manager, Warehouse Viewer).

## 3. Seed and reset test data

```bash
bash scripts/seed.sh      # synthetic warehouse + product via the REST API
bash scripts/reset.sh     # wipe DB volumes and restart (then seed again)
```

## 4. Run the tests

```bash
# --- Member 1: white-box unit tests (no database needed — real Dolibarr classes + scripted DB)
composer test                     # 150 tests, ~0.2 s
composer test:coverage            # Xdebug path coverage -> build/logs/html-coverage/index.html
composer coverage:gate            # 100 % line + branch of the business-rule methods (same as CI)
composer mutate                   # Infection, MSI gate 90 % -> build/logs/infection.log

# --- Member 2: API / E2E / performance (see their folders)
```

## 5. Results so far (Member 1)

| Gate | Target | Actual |
|---|---|---|
| Statement coverage — 5 business-rule methods | 100 % | **100 %** (346/346) |
| Branch coverage — 5 business-rule methods | 100 % | **100 %** (259/259) |
| Mutation score (MSI) | ≥ 90 % | **92.3 %** (684/742, 57 equivalent documented) |
| Defects found | — | DEF-01 (Major), DEF-02, DEF-03 (Major), EW-01 |

Details: [unit-test report](docs/unit-testing/unit-test-report.md) ·
[mutation analysis](docs/mutation/mutation-analysis.md) · [CC by hand](docs/static-analysis/cyclomatic-complexity.md) ·
[defects](docs/defects/defects-found-by-unit-tests.md) · [CI](docs/ci/ci-pipeline.md) · [AI-use record](docs/ai-use-record.md)

## 6. Area ownership

| Area (brief §6) | Owner |
|---|---|
| (1) Static analysis, white-box, mutation, CI | 24i-3029 |
| (2) API testing + test-data generation (OpenAPI + generator) | 24i-3073 |
| (3a) Use cases UC-03, UC-04 + their Playwright tests · Security (access matrix, ZAP passive, dependency audit) | 24i-3029 |
| (3b) Use cases UC-01, UC-02 + their Playwright tests · Usability/accessibility (Lighthouse, axe) · Performance & recovery (k6) | 24i-3073 |
| Test management (plan, estimates, risk register, traceability, defects/RCA/Pareto, weekly reports, completion report) | both |

*(Area-3 split proposed by 24i-3029 — confirm with 24i-3073.)*

## 7. Repository layout

```
.github/workflows/ci.yml          CI quality gate (unit+coverage, mutation, SonarQube, + API/E2E by M2)
scripts/                          get-dolibarr-src.sh, start/stop/reset/seed
tests/team/unit/                  PHPUnit tests, bootstrap, ScriptedDB test double, coverage gate
tests/team/mutation/              4 custom Infection operators + config generator
tests/team/{api,data-generator,e2e,accessibility,security,performance}/
docs/                             test basis, plan, risk register, reports, defects, AI-use record
infection.json5                   generated — edit tests/team/mutation/generate-infection-config.php
```
