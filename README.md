# SE3002 SQE Final Project — Dolibarr Stock Management Testing

| | |
|---|---|
| **Group** | 24i-3029 & 24i-3073 · Section B |
| **Upstream MIS** | https://github.com/Dolibarr/dolibarr (GPL-3.0-or-later) |
| **Baseline** | tag `20.0.0` · commit **`697bf01970740a3339cd99cf055b4428fc5e051c`** (`scripts/get-dolibarr-src.sh` verifies it) |
| **Runtime** | Docker `dolibarr/dolibarr:20.0.0` + MariaDB 10.11 |
| **Module / workflows** | Stocks · WF1 Receive stock · WF2 Dispatch stock (shared record: `llx_product_stock.reel` per product × warehouse) |
| **Test basis** | team: [docs/test-plan/test-basis.md](docs/test-plan/test-basis.md) · code-level refinement (M1): [docs/unit-testing/white-box-test-basis.md](docs/unit-testing/white-box-test-basis.md) |
| **CI evidence** | blocked PR [#17](https://github.com/hussainali-code/SQE-Dolibarr-Testing/pull/17) (mutation gate) · documented fix PR [#18](https://github.com/hussainali-code/SQE-Dolibarr-Testing/pull/18) (D-01, fails before / passes after) · [ci-pipeline.md](docs/ci/ci-pipeline.md) |
| **Test management** | [test plan](docs/test-plan/test-plan.md) · [completion report](docs/test-plan/test-completion-report.md) · [weekly reports](docs/weekly-reports/) · [risk register](docs/risk-register/risk-register.md) · [traceability](docs/test-plan/traceability.md) · [defect log](docs/defects/defect-log.md) |

Our own tests live only in `tests/team/` (upstream tests are not used).

## 1. Prerequisites

| Tool | Version used | Install (macOS) |
|---|---|---|
| Docker Desktop | 4.x | docker.com |
| PHP | **8.2** (Dolibarr 20 + Xdebug do not support 8.6 yet) | `brew install php@8.2` |
| Xdebug | 3.5 (branch coverage; PCOV is line-only) | `$(brew --prefix php@8.2)/bin/pecl install xdebug` |
| Composer | 2.x | `brew install composer` |
| PHPUnit / Infection | 11.5.58 / 0.29.14 (pinned in `composer.lock`) | `composer install` |
| Python | 3.12+ · pytest 8+ · requests 2.31+ (generator + API tests — Member 2) | `pip install -r tests/team/api/requirements.txt` |
| Node.js | 20+ (Playwright E2E) | `brew install node` |
| k6 | 2.4.0 — runs from Docker image `grafana/k6:2.4.0` | nothing to install |
| OWASP ZAP | 2.17.0 — runs from Docker image `ghcr.io/zaproxy/zaproxy:stable` | nothing to install |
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

Configure Dolibarr (once after every fresh start / reset) — scripted so every machine and CI get the same baseline:

```bash
bash scripts/setup.sh
```

It enables the **Products**, **Stocks** and **API REST** modules, sets *Allow negative stock* = **No**
(`STOCK_ALLOW_NEGATIVE_TRANSFER=0`), generates the admin API key and creates the second role
`operator` / `Operator@12345` (Warehouse Clerk: read products, read stock, read + create stock movements).
Keys are written to `.env`. The same steps can be done by hand in the UI.

## 3. Seed and reset test data

```bash
bash scripts/seed.sh      # synthetic warehouse + product via the REST API (IDs saved to .env)
bash scripts/reset.sh     # wipe DB volumes and restart
bash scripts/setup.sh     # then: modules, negative stock off, API keys, operator user
bash scripts/seed.sh      # then: re-seed
```

## 4. Run the tests

```bash
# --- Member 1: white-box unit tests (no database needed — real Dolibarr classes + scripted DB)
composer test                     # 150 tests, ~0.2 s
composer test:coverage            # Xdebug path coverage -> build/logs/html-coverage/index.html
composer coverage:gate            # 100 % line + branch of the business-rule methods (same as CI)
composer mutate                   # Infection, MSI gate 90 % -> build/logs/infection.log

# --- Member 2: test-data generation + API tests (Python 3 + pytest + requests)
pip install -r tests/team/api/requirements.txt
python tests/team/data-generator/generator.py   # OpenAPI spec -> EP classes + 3-point BVA
python -m pytest                                # report: build/logs/api-junit.xml

# --- Member 2: Playwright E2E — use cases UC1/UC2, keyboard, axe-core (access matrix spec: security, 24i-3029)
cd tests/team/e2e && npm install && npx playwright install chromium
npx playwright test                       # "before": AXE-01 fails on purpose (critical label issue D-07)
bash ../accessibility/a11y-fix.sh apply   # fix the Correct stock form
AXE_LABEL=after npx playwright test       # "after": all pass
npx playwright show-report ../../../build/playwright-report

# --- Member 1 (security, area 3a): ZAP passive scan during Playwright run + dependency audit
bash tests/team/security/zap-passive.sh            # -> tests/team/security/zap-report.html
python tests/team/security/dependency_audit.py     # Dolibarr bundled libs vs OSV
pip install pip-audit && pip-audit -r tests/team/api/requirements.txt

# --- Member 2: performance + recovery: k6 via Docker (grafana/k6:2.4.0)
VUS=1 LABEL=1vu-run1 bash tests/team/performance/k6-run.sh    # also 1vu-run2, 5vu-run1, 5vu-run2
python -m pytest tests/team/performance -v                    # stops/pauses the DB on purpose

```

## 5. Results (Member 1)

| Gate | Target | Actual |
|---|---|---|
| Unit tests | all pass | **151** pass |
| Statement coverage — 5 business-rule methods | 100 % | **100 %** (346/346) |
| Branch coverage — 5 business-rule methods | 100 % | **100 %** (259/259) |
| Mutation score (MSI) | ≥ 90 % | **92.3 %** (684/742, 57 equivalent documented) |
| Defects found by unit tests | — | D-01 (also found by API tests; **fixed** by PR #18), D-02 pinned, D-03, **D-09**, **D-10** (see defect log) |
| Use cases UC3 / UC4 (Playwright) | every flow automated | **13 / 13** pass |
| Access matrix (2 roles) | ≥ 4 decisions, ≥ 1 allowed + ≥ 1 denied | **8 / 8** as expected |
| ZAP passive scan | run during the workflows | 33 tests through ZAP, 14 distinct alerts ([report](tests/team/security/zap-report.html)) |
| Dependency audit | packages + versions recorded | 26 checked, 55 advisories in 7 ([security report](docs/security/security-report.md)) |

Details: [unit-test report](docs/unit-testing/unit-test-report.md) ·
[mutation analysis](docs/mutation/mutation-analysis.md) · [CC by hand](docs/static-analysis/cyclomatic-complexity.md) ·
[defects](docs/defects/defects-found-by-unit-tests.md) · [CI](docs/ci/ci-pipeline.md) · [security](docs/security/security-report.md) · [use cases](docs/use-cases/use-cases.md) · [evidence screenshots](docs/evidence/m1/) · [raw tool reports](docs/evidence/reports/) · [AI-use record](docs/ai-use-record.md)

## 5b. Results (Member 2)

| Gate | Target | Actual |
|---|---|---|
| Generated API cases (EP + 3-point BVA from the OpenAPI spec) | every input | **89** input cases + **3** BR-2 boundary cases |
| API & integration tests | all pass or linked to a defect | **86** pass, **31** xfail (strict, each linked to a defect) |
| Spec-change drill (2 constraints) | regenerate + show effect | 12 cases changed, tests re-run ([evidence](docs/evidence/m2/generator-drill/README.md)) |
| Use cases UC1 / UC2 (Playwright) | every flow automated | **12 / 12** flows (UC2-E2 is the expected D-01 failure); keyboard test 10/10 stable |
| Accessibility (axe + Lighthouse, S1) | 0 critical (EC-6) | axe critical 1 → **0**; Lighthouse Accessibility **75 → 79** ([report](docs/accessibility/accessibility-report.md)) |
| k6 `POST /stockmovements` (EC-3) | p95 ≤ 500 ms, < 1 % failures | p95 **31–36 ms**, **0 %** in 4 runs; integrity: **175 / 173 lost writes at 5 users** (D-11) ([report](docs/performance/performance-report.md)) |
| Failure-and-recovery test | correct state, no duplicates | **2 pass** · 2 xfail (D-12 HTTP 202 on outage, D-13 duplicate on blind retry) |
| Defects found (API / E2E / perf) | — | D-01 … D-08, D-11 … D-13 ([defect log](docs/defects/defect-log.md), issue bodies in `docs/defects/issues/`) |
| Screenshot evidence (M2) | taken personally | 25 evidence items, 54 files — [index](docs/evidence/m2/screenshots/README.md) |

## 5c. Building the submission (after the last merge, on `main`)

```bash
cd scripts/report && npm install && npx playwright install chromium && node build-pdf.js && cd ../..
python scripts/report/build_zip.py
# -> build/Project_24I-3029_24I-3073_B.pdf  (all project documents in brief order, evidence links to GitHub)
# -> build/Project_24I-3029_24I-3073_B.zip  (whole repo incl. .git; no .env / node_modules / build output)
```

## 6. Area ownership

| Area (brief §6) | Owner |
|---|---|
| (1) Static analysis, white-box, mutation, CI | 24i-3029 |
| (2) API testing + test-data generation (OpenAPI + generator) | 24i-3073 |
| (3a) Use cases UC-03, UC-04 + their Playwright tests · Security (access matrix, ZAP passive, dependency audit) | 24i-3029 |
| (3b) Use cases UC-01, UC-02 + their Playwright tests · Usability/accessibility (Lighthouse, axe) · Performance & recovery (k6) | 24i-3073 |
| Test management (plan, estimates, risk register, traceability, defects/RCA/Pareto, weekly reports, completion report) | both |

Area-3 split agreed on 27 Nov 2026 (security handed over by 24i-3073, see `docs/security/security-report.md` §7).

## 7. Repository layout

```
.github/workflows/ci.yml          CI quality gate (unit+coverage, mutation, SonarQube, API tests, Playwright E2E)
scripts/                          get-dolibarr-src.sh, start/stop/reset, setup(.sh/-dolibarr.php), seed
tests/team/unit/                  PHPUnit tests, bootstrap, ScriptedDB test double, coverage gate
tests/team/mutation/              4 custom Infection operators + config generator
tests/team/{api,data-generator,e2e,accessibility,security,performance}/
docs/                             test basis, plan, risk register, reports, defects, AI-use record
infection.json5                   generated — edit tests/team/mutation/generate-infection-config.php
```

## 8. Tool versions (used for the reported results)

| Area | Tool | Version |
|---|---|---|
| System under test | Dolibarr (Docker `dolibarr/dolibarr:20.0.0`), MariaDB | 20.0.0 (PHP 8.2.7, Apache 2.4.59) · 10.11 |
| Unit / coverage | PHP CLI · PHPUnit · Xdebug (path coverage) | 8.2.x (local 8.2.36, CI 8.2 via setup-php; `composer.json` platform 8.2.7) · 11.5.58 · 3.5.3 |
| Mutation | Infection | 0.29.14 |
| Static analysis | SonarQube Community Build (local) · SonarScanner CLI · SonarQube Cloud (CI, `sonarqube-scan-action@v6`) | 26.11.0.134175 · 8.1.0.6389 · – |
| API tests / generator | Python · pytest · requests | 3.x (local 3.15.2) · ≥ 8 · ≥ 2.31 |
| Browser tests | Playwright (Chromium) · @axe-core/playwright · Node.js | 1.65.1 · 4.14.1 · 26.0.0 (local) |
| Security | OWASP ZAP (Docker `ghcr.io/zaproxy/zaproxy:stable`) · OSV API (dependency audit) · pip-audit · npm audit | 2.17.0 · – · 2.10.1 · bundled with npm |
| Performance | Grafana k6 OSS (Docker `grafana/k6:2.4.0`) | 2.4.0 |
| CI | GitHub Actions (`ubuntu-latest`) | – |
| Containers | Docker | 29.9.3 (24i-3029) |

