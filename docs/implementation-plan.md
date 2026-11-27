# SE3002 — Implementation Plan (revised)

**Dolibarr 20.0.0 · Stock Management · Group 24i-3029 (M1) & 24i-3073 (M2) · Section B**
Repo: https://github.com/hussainali-code/SQE-Dolibarr-Testing · Baseline `697bf01970740a3339cd99cf055b4428fc5e051c`

> **Integrity rules (teacher's announcement + brief §7)**
> - Every screenshot / report / pipeline run must come from **you** performing the task — not from an AI agent.
> - Every AI-assisted output must be in `docs/ai-use-record.md`, and **you must be able to explain every line** in the viva.
> - Write analyses in your own words; do **not** reuse the brief's ERPNext example data (keyboards 10/4/7). Our data: product `SQE-KB-01`, warehouses `WH-A`/`WH-B`, quantities 30/29/31 etc.
> - Each member commits **their own work from their own GitHub account** (history is checked).

Legend: ✅ done · 🟡 in progress · ⬜ to do · 👤 manual task for a human (screenshots / browser / GitHub settings)

---

## 0. Ownership

| Area | Owner | Viva examined on |
|---|---|---|
| (1) SonarQube, CC by hand, white-box unit tests, MCC/MC-DC, mutation, CI | **M1** | M1 |
| (2) OpenAPI spec, EP/BVA generator, API & integration tests | **M2** | M2 |
| (3a) UC-03 *Transfer stock between warehouses*, UC-04 *Review stock & movement history* (+Playwright), **Security** | **M1** | M1 |
| (3b) UC-01 *Receive stock*, UC-02 *Dispatch stock* (+Playwright), **Usability/accessibility**, **Performance & recovery** | **M2** | M2 |
| Test plan, estimates, risk register, exit criteria, traceability, defects + RCA + Pareto, weekly reports, completion report | **both** | both |

(Brief §6: "Pairs split area 3" and "two use cases per member" — this split satisfies both. **M2 to confirm.**)

---

## Phase 0 — Set-up (both) ✅/👤

- ✅ Docker stack (`docker-compose.yml`), scripts `start/stop/reset/seed.sh`, `get-dolibarr-src.sh` (pins and verifies baseline).
- ✅ Baseline recorded: tag 20.0.0, commit `697bf019…` (same as Docker image).
- 👤 Each member: install wizard, enable Products + Stocks, negative stock **off**, API key in `.env`.
- 👤 Create test users **Stock Manager** (stock read + create) and **Warehouse Viewer** (stock read only).
- 👤 Register the repository in the section's Google Sheet (if not done).

## Phase 1 — Test basis & test management (both) 🟡

- 🟡 `docs/test-basis/test-basis.md` — workflows, shared record, FR-01..FR-12, BR-1..BR-4, roles, assumptions (**draft by M1, M2 review**).
- ⬜ `docs/test-plan/test-plan.md` — scope, approach **by risk level**, roles, environment, test data, schedule,
  entry / exit / suspension / resumption criteria, risks. Keep updated (version table).
- ⬜ Three-point estimates per area (O, M, P, PERT=(O+4M+P)/6) **and** actual effort column filled at the end.
- ⬜ `docs/risk-register/risk-register.md` — **≥ 8 product risks** (about Dolibarr behaviour) + **≥ 2 project risks**,
  likelihood × impact (1–5), 5×5 matrix, risk level → technique & depth. Suggested product risks:
  R-P01 stock goes negative (DEF-01) · R-P02 over-dispatch accepted · R-P03 AWP wrong after receipt · R-P04 partial write
  (no rollback) · R-P05 lot dates wrong (DEF-03) · R-P06 unauthorised user changes stock · R-P07 API contract/status codes
  · R-P08 duplicate movements on retry · R-P09 UI error message unclear · R-P10 slow movement creation under load.
  Project risks: R-J01 tool set-up time (Xdebug/PHP 8.6), R-J02 member availability / integration delays, R-J03 deadline.
- ⬜ Exit criteria (≥ 3, measurable, ≥ 2 tied to top risks), e.g.: 100 % branch coverage of business-rule methods (R-P01/02);
  MSI ≥ 90 % (R-P01/02/03); 0 open Major defects without triage decision; p95 ≤ chosen limit (R-P10); 0 denied-action
  violations in the access matrix (R-P06).
- ⬜ `docs/test-plan/traceability.md` — FR/BR → test IDs (UT-xx, AT-xx, E2E-xx, SEC-xx, PERF-xx) + coverage %.
- ⬜ Weekly reports `docs/weekly-reports/week-N.md` — progress vs plan, control actions, GQM (defect density,
  requirements coverage, reopen rate).

## Phase 2 — M1: static analysis + white-box (✅ code done, 👤 evidence)

- ✅ Harness: real Dolibarr classes + `ScriptedDB` (no DB) — `tests/team/unit/`.
- ✅ 150 tests: EP, 3-point BVA, decision tables, state transitions, **MCC (8) + MC/DC pairs** for BR-2.
- ✅ **100 % statement and 100 % branch** coverage (Xdebug) of `_create`, `livraison`, `reception`, `correct_stock`, `post`.
- ✅ Defects DEF-01, DEF-02, DEF-03, EW-01 found — drafts in `docs/defects/defects-found-by-unit-tests.md`.
- ✅ CC worksheet for `StockMovements::post()` (V(G) = 12) — `docs/static-analysis/cyclomatic-complexity.md`.
- 👤 Run SonarQube yourself, fill `docs/static-analysis/sonarqube-report.md`, screenshots.
- 👤 Redraw the CFG by hand, compare with Sonar's value.
- 👤 Reproduce DEF-01 and DEF-03 in the running app (UI / API), screenshot, **file GitHub issues** (severity, priority, status, triage).

## Phase 3 — M1: mutation + CI (✅ code done, 👤 evidence)

- ✅ Infection scoped to the 5 methods; **4 custom operators** (BR-1..BR-4); 3 iterations 72 % → 89.6 % → **92.3 %**.
- ✅ Survivor analysis (149 killed after analysis, 57 equivalent with reasons) — `docs/mutation/mutation-analysis.md`.
- ✅ `ci.yml`: unit + coverage gate, mutation gate, SonarQube + quality gate, aggregating `quality-gate`; no escape hatches.
- 👤 SonarQube Cloud project + secrets `SONAR_TOKEN`, `SONAR_HOST_URL`; branch protection on `main` requiring `quality-gate`.
- ⬜ (after M2 adds API/E2E jobs) **blocked PR** + **fix PR (fails before / passes after)** — `docs/ci/ci-pipeline.md` §3–4.

## Phase 4 — M2: OpenAPI + generator + API tests ⬜

- OpenAPI 3 spec for `POST/GET /stockmovements`, `GET /products/{id}`, `GET /warehouses/{id}` — **check the facts**:
  qty is **signed** (negative = dispatch), `type` 0/3 = increase, 1/2 = decrease, qty 0 → **503**, over-dispatch → **503**,
  missing right → 403, `product_id`/`warehouse_id` `{@min 1}`. There is **no** max qty in Dolibarr — any max is an assumption.
- Generator (Python) reads the spec → EP classes + 3-point BVA per constrained input → JSON consumed by the API tests.
  Viva: change two constraints (e.g. `minimum` of warehouse_id, a `maxLength` of `movementlabel`), regenerate, show diff.
- API tests (pytest + requests or node:test): EP/BVA on **every** input with **one invalid value per test**, rule
  rejections (BR-1, BR-4), repeated identical request (document: Dolibarr creates duplicates — no idempotency key),
  **read-back** of the shared record (`GET /products/{id}` stock / `GET /stockmovements`) after success **and** after rejection,
  DEF-01 scenario as an API test (expected behaviour), endpoint weaknesses (EW-01 503, no idempotency, swapped dates DEF-03).
- Add `api-tests` job to `ci.yml` (service containers or docker compose) and add it to `quality-gate.needs`.

## Phase 5 — Use cases + Playwright (M1: UC-03, UC-04 · M2: UC-01, UC-02) ⬜

Each use case: actor, pre/postconditions, main flow, **≥ 2 alternative + ≥ 2 exception flows**; every flow automated in
Playwright (Chromium) asserting the **message shown and the postcondition** (read back via UI or API).
Real UI: `product/stock/product.php?id=<id>` → *Correct stock* (`action=correction`) / *Transfer stock* (`action=transfert`),
movement list `product/stock/movement_list.php`.
- UC-01 Receive (M2) · UC-02 Dispatch incl. BR-1 rejection then correction (M2)
- UC-03 Transfer between WH-A and WH-B (M1): alt — transfer all stock; transfer with label/inventory code · exc — qty > stock; same source & target warehouse
- UC-04 Review stock & history (M1): alt — filter by warehouse; filter by date · exc — Warehouse Viewer cannot see *Correct stock*; unknown product id
- Add `e2e-tests` job to CI (M2) using a seeded Dolibarr service container.

## Phase 6 — Usability & accessibility (M2) ⬜

- Two Playwright task tests (one per workflow); one submits a value the rule rejects, checks the error explains the fix,
  corrects and succeeds; one drives the form **by keyboard only** (Tab order → required fields → submit with Enter) — do
  **not** call `.focus()` directly.
- Lighthouse (accessibility, best practices, SEO) on each key screen + full axe-core scan; de-duplicate issues; per issue:
  element, user impact, fix. Fix one screen (own HTML copy is allowed), rerun both tools, before/after table.

## Phase 7 — Security (M1) ⬜

- Routes & data of both workflows; access matrix (Stock Manager vs Warehouse Viewer × view / receive / dispatch / correct / API POST).
- Playwright verifies **≥ 4 access decisions** (≥ 1 allowed, ≥ 1 denied): role, action, expected, observed, evidence (screenshot/trace).
- OWASP ZAP **passive** while Playwright runs (ZAP proxy on **:8090**, Playwright `use.proxy`), review ≥ 2 controls
  (session cookie flags HttpOnly/SameSite/Secure, CSRF token on the form, role checks) and corroborate in source.
- Dependency audit (OWASP Dependency-Check or `composer audit` on Dolibarr's `composer.json` + JS libs): packages, versions,
  component, evidence, impact, correction. A documented set of verified controls also earns credit.

## Phase 8 — Performance & recovery (M2) ⬜

- Operation: `POST /stockmovements` (receipt). Set limits **before** running (e.g. p95 ≤ 800 ms, < 1 % unexpected failures) and justify.
- k6: 1 VU and ≥ 5 VUs, **each twice**, ≥ 60 s measured after ramp-up, same build/machine/data; report p95, req/s, failure %.
- Recovery: test double / `docker pause` of the DB before the write completes → verify persisted state, restore, retry,
  assert final stock and **no duplicate** movement — in the API test runner with real assertions (not `console.assert`).

## Phase 9 — Defects, reports, submission (both) ⬜

- GitHub Issues for every defect; RCA (5 Whys + fishbone) for ≥ 2 major ones (DEF-01 done in draft; DEF-03 next); Pareto by category.
- Test completion report: tested / not tested, deviations, open defects, residual risk per risk, **release or hold** with
  actual vs target for the 3 release criteria.
- PDF report (scope, risk register, traceability, results per activity, area ownership, AI-use record, evidence links, per-finding root cause/severity/risk/fix)
  + `Project_24I-3029_24I-3073_B.zip` **including `.git`**.

---

## Dependencies — when M1 must wait for M2

| M1 task | Waits for |
|---|---|
| Blocked PR + fix PR | M2's `api-tests` / `e2e-tests` jobs in `ci.yml` (so "all tests" run) |
| Traceability matrix, risk register, test plan, weekly reports, completion report | M2's test IDs and results |
| Pareto analysis | all defects from both members |
| Final PDF + ZIP | everything |
| UC-03/UC-04 Playwright set-up | nothing — can share M2's `playwright.config` or create it; agree folder `tests/team/e2e/` |
| Security (ZAP) | nothing (but reuse the Playwright flows once they exist) |

## Viva preparation (M1)
Re-run one unit test and explain its assertions (e.g. UT-22 / MCC-1); explain ScriptedDB, the MC/DC pairs, why
57 mutants are equivalent, each custom operator, CI thresholds. Live task drill: "negative stock now allowed up to −5" →
predict: BR-1 BVA tests UT-20..22, MCC rows 1–2, UT-140, custom-operator kills, and the `unit-tests` + `mutation` gates fail.
