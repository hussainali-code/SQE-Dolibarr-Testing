# Test Plan — Dolibarr 20.0.0 Stock Module

**Group:** 24i-3029 (M1) · 24i-3073 (M2) · Section B
**Version:** 1.0 (keep the change log at the bottom updated)
**Test basis:** [test-basis.md](test-basis.md) · **Risks:** [risk-register.md](../risk-register/risk-register.md) · **Traceability:** [traceability.md](traceability.md)

## 1. Scope

**In scope**
- WF1 Receive stock and WF2 Dispatch stock in the Products & Stocks module (UI + REST API `stockmovements`, `products`, `warehouses`).
- Business rules BR-1 … BR-4 and requirements FR-1 … FR-9.
- Server-side business logic in `htdocs/product/stock/class/` (unit, mutation, static analysis).
- Usability/accessibility of the *Correct stock* screen, security of the two workflows, performance of `POST /stockmovements`.

**Out of scope** — other Dolibarr modules, lots/serial numbers (`productbatch` module disabled), multi-company, stock transfers between two warehouses, upstream Dolibarr tests (earn no marks), active security attacks.

## 2. Approach by risk level

Risk score = likelihood × impact (see risk register). The score decides technique and depth:

| Risk level | Score | Techniques | Depth |
|---|---|---|---|
| High | ≥ 12 | Unit (statement + branch, MCC, MC/DC) + mutation + API with EP/BVA/decision table/state transition + E2E | Every condition combination, every boundary, read-back of the shared record after success and rejection |
| Medium | 6 – 11 | API EP/BVA + E2E happy path and main alternatives | Each partition once, each boundary 3-point |
| Low | ≤ 5 | Automated scan (axe, Lighthouse, ZAP passive) | One pass, issues triaged |

## 3. Roles and ownership

| Area | Owner |
|---|---|
| Static analysis (SonarQube), white-box unit tests, mutation testing, CI quality gate | M1 — 24i-3029 |
| OpenAPI spec, test-data generator, API & integration tests | M2 — 24i-3073 |
| Use cases UC1/UC2 + Playwright E2E, usability & accessibility, performance & recovery | M2 — 24i-3073 |
| Use cases UC-03/UC-04, defensive security (browser access matrix, ZAP passive, dependency audit) | M1 — 24i-3029 (area-3 split agreed 2026-11-27) |
| Test plan, risk register, traceability, defects, weekly reports, completion report | Both |

## 4. Environment

| Component | Version |
|---|---|
| Dolibarr | 20.0.0 (`dolibarr/dolibarr:20.0.0`, PHP 8.2.7, Apache 2.4.59) |
| Database | MariaDB 10.11 |
| Static analysis | SonarQube Community (Docker) |
| API tests | Python 3 + pytest + requests |
| E2E | Playwright (Chromium) + @axe-core/playwright, Lighthouse |
| Performance | Grafana k6 OSS |
| Security | OWASP ZAP (passive), dependency audit |
| CI | GitHub Actions |

Start / configure / seed / reset: `scripts/start.sh` → `scripts/setup.sh` → `scripts/seed.sh`; reset with `scripts/reset.sh`.

## 5. Test data

Synthetic only. `scripts/seed.sh` creates warehouse **WH-TEST** and product **SQE-CBL-05** (USB-C cable 2 m, type product, zero stock). `scripts/setup.sh` creates the users `admin` (Stock Manager) and `operator` (Warehouse Clerk). API tests create their own extra product/warehouse per test where they need a known starting balance, so tests do not depend on run order. API input values come from `tests/team/data-generator/generated-test-cases.json` produced by the generator from the OpenAPI spec.

## 6. Schedule

| Week | Dates (2026) | M1 | M2 | Both |
|---|---|---|---|---|
| 1 | 22 – 28 Nov | Repo + Docker setup, SonarQube scan, CC by hand | Reproducible setup/seed, OpenAPI spec, generator, API tests | Test plan, risk register, traceability |
| 2 | 29 Nov – 5 Dec | Unit tests to 100 %, Infection, 15 mutants | Use cases + Playwright E2E, axe/Lighthouse, ZAP, k6, recovery | Defects in GitHub Issues, weekly reports |
| 3 | 6 – 12 Dec | CI gate, blocked PR, documented fix PR | Accessibility fix before/after, findings write-up | RCA, Pareto, completion report, final PDF |

## 7. Entry criteria

1. `docker compose ps` shows `sqe_dolibarr_db` healthy and `sqe_dolibarr_web` answering HTTP 200.
2. `scripts/setup.sh` and `scripts/seed.sh` finished without errors; `.env` has `DOLAPIKEY`, `DOLAPIKEY_OPERATOR`, `PRODUCT_ID`, `WAREHOUSE_ID`.
3. Generator has been run on the current spec (`generated-test-cases.json` is up to date).
4. SonarQube reachable on :9000 (static analysis only).

## 8. Exit criteria (measurable)

| ID | Criterion | Target | Tied to risk |
|---|---|---|---|
| EC-1 | Statement **and** branch coverage of business-rule functions in `product/stock/class` | 100 % (uncovered lines justified) | R01, R02 |
| EC-2 | Infection mutation score (MSI) on the business-rule module | ≥ 90 % (v1.1; was 80 %) | R01, R02 |
| EC-3 | `POST /stockmovements` p95 response time at 5 concurrent users, unexpected failure rate | p95 ≤ 500 ms and < 1 % failures | R08 |
| EC-4 | Open **Critical** defects against BR-2 / BR-3 (negative stock) | 0 | R01 |
| EC-5 | Requirements coverage: FRs with at least one executed test | 9 / 9 = 100 % | all |
| EC-6 | Critical axe-core violations on the *Correct stock* screen | 0 | R10 |

**Release criteria** (shown actual vs target in the final report): EC-1, EC-3, EC-4.

## 9. Suspension and resumption

| Suspend when | Resume when |
|---|---|
| Dolibarr or MariaDB container fails to start / health check fails | `scripts/reset.sh` + `setup.sh` + `seed.sh` complete cleanly |
| API returns 5xx for valid requests that passed before (environment fault, not a defect) | Cause found and logged; environment reset |
| A blocking defect makes > 50 % of a workflow's tests unexecutable | Defect fixed or a documented workaround is agreed |

## 10. Estimation (three-point, PERT = (O + 4M + P) / 6)

| Area | O (h) | M (h) | P (h) | PERT (h) | Actual (h) |
|---|---|---|---|---|---|
| Static analysis | 2 | 4 | 8 | 4.3 | |
| Unit tests | 4 | 8 | 16 | 8.7 | |
| Mutation testing | 2 | 4 | 8 | 4.3 | |
| CI pipeline | 2 | 4 | 8 | 4.3 | |
| Environment setup/seed/reset | 1 | 2 | 5 | 2.3 | |
| OpenAPI spec + generator | 3 | 5 | 10 | 5.5 | |
| API tests | 4 | 8 | 14 | 8.3 | |
| Use cases + Playwright E2E | 4 | 8 | 16 | 8.7 | |
| Accessibility (axe + Lighthouse + fix) | 2 | 4 | 8 | 4.3 | |
| Security (ZAP + access matrix + audit) | 2 | 4 | 8 | 4.3 | |
| Performance + recovery | 2 | 4 | 8 | 4.3 | |
| Test management docs | 3 | 6 | 10 | 6.2 | |

**Estimate vs actual effort.** Actual hours were recorded per member in the weekly reports
([week-1](../weekly-reports/week-1.md) §5, [week-2](../weekly-reports/week-2.md) §4), not per row above, so the comparison is
made per member: each member's PERT is the sum of the rows of the areas they own (UC + Playwright split in half, test
management docs split in half).

| Member | Areas owned (rows above) | PERT (h) | Actual week 1 (h) | Actual week 2 (h) | Actual total (h) | Variance |
|---|---|---|---|---|---|---|
| 24i-3029 | static analysis, unit tests, mutation, CI, ½ use cases + E2E, security, ½ test management | 33.4 | 3 | 8 | 11 | −22.4 h (−67 %) |
| 24i-3073 | environment, OpenAPI + generator, API tests, ½ use cases + E2E, accessibility, performance, ½ test management | 32.1 | 5 | 5 | 10 | −22.1 h (−69 %) |
| **Total** | | **65.5** | 8 | 13 | **21** | **−44.5 h (−68 %)** |

Actual effort is about one third of the estimate. The estimate assumed we would write every script, test and document
by hand; in practice generative AI drafted much of the code and the first versions of the documents (disclosed in the
[AI-use record](../ai-use-record.md)), and our hours went into running the tools, reviewing and correcting the output,
and capturing the evidence. The estimate is therefore kept as the plan baseline and the variance is explained in the
[completion report](test-completion-report.md) §4.

## 11. Risks

See [risk-register.md](../risk-register/risk-register.md). Highest risks (R01, R02) get the deepest testing (section 2).

## Change log

| Date | Change |
|---|---|
| 2026-11-27 | v1.0 — first version; dispatch modelled as negative `qty` (verified against source), automated setup script added |
| 2026-11-29 | v1.1 — EC-2 raised to ≥ 90 % to match the CI gate (achieved 92 %; the blocked PR #17 dropped to 71 %, so 80 % would not catch a weakened suite); area 3 split recorded (M1: UC3/UC4 + security, M2: UC1/UC2 + usability/accessibility + performance); D-01 fixed via patch (PR #18); weekly reports and completion report added |

## Environment evidence (screenshots)

Taken by 24i-3073; full index: [docs/evidence/m2/screenshots](../evidence/m2/screenshots/README.md).

**04 — Setup > Modules: Products and Stocks enabled**

![Setup > Modules: Products and Stocks enabled](../evidence/m2/screenshots/04-modules-products-stocks.png)

**05 — Setup > Modules: REST API enabled**

![Setup > Modules: REST API enabled](../evidence/m2/screenshots/05-module-api-enabled.png)

**06 — Stock setup: negative stock not allowed (BR-2 configuration)**

![Stock setup: negative stock not allowed (BR-2 configuration)](../evidence/m2/screenshots/06-negative-stock-disabled.png)

**22 — seed.sh with the new test product SQE-CBL-05 (USB-C cable 2 m)**

![seed.sh with the new test product SQE-CBL-05 (USB-C cable 2 m)](../evidence/m2/screenshots/22-seed-new-product.png)

Also: [01 scripts/setup.sh: modules enabled, negative stock off, API keys, operator user](../evidence/m2/screenshots/01-setup-script.png) · [02 scripts/seed.sh first run (27 Nov, before the test data was changed)](../evidence/m2/screenshots/02-seed-script-first-run.png) · [21 reset.sh + setup.sh on branch m2/completion (29 Nov)](../evidence/m2/screenshots/21-reset-setup-new-data.png) · [03 Dolibarr product Stock tab (shared record: stock per warehouse)](../evidence/m2/screenshots/03-product-stock-tab.png)
