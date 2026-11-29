#!/usr/bin/env python3
"""
Builds the GitHub issue bodies for defects #1-#13 (D-01 ... D-08, D-11 ... D-15) from one
template, so every issue has the same fields the brief asks for: severity, priority,
status, steps to reproduce, expected / actual, evidence, root cause, fishbone category,
corrective / preventive action, triage decision and the linked risk.

Output: docs/defects/issues/issue-<n>-<D-id>.md  (upload: scripts/update-issue-bodies.sh)
Environment for every defect: Dolibarr 20.0.0 Docker image, baseline 697bf019, MariaDB 10.11,
after scripts/reset.sh + setup.sh + seed.sh, negative stock disabled.
"""
from pathlib import Path

HERE = Path(__file__).resolve().parent
ENV = ("Dolibarr 20.0.0 (Docker `dolibarr/dolibarr:20.0.0`, baseline `697bf019`), MariaDB 10.11, "
       "after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`, "
       "`STOCK_ALLOW_NEGATIVE_TRANSFER = 0`. API calls use header `DOLAPIKEY` (admin unless stated).")

DEFECTS = [
    dict(n=1, id="D-01", sev="Critical", prio="P1", status="Closed — fixed in our patched baseline (PR #18); upstream Dolibarr still affected",
         wf="WF2 Dispatch", tests="AT-07 (`test_AT07_disallowed_empty_never_stocked_to_negative`, `test_AT07_disallowed_emptied_to_negative`), E2E-UC2-E2, UT-29",
         risk="R01", cat="Code logic",
         steps=["`POST /stockmovements {\"product_id\":P,\"warehouse_id\":1,\"qty\":18}` → 200 (balance 18)",
                "`POST /stockmovements {… \"qty\":-18}` → 200 (balance 0)",
                "`POST /stockmovements {… \"qty\":-1}`"],
         expected="Rejected with \"not enough stock\"; balance stays 0.",
         actual="HTTP 200; the balance becomes **−1**. The same happens for a product that was never stocked in the warehouse.",
         evidence="pytest XFAIL D-01 (AT-07), Playwright E2E-UC2-E2 (`test.fail`), unit test UT-29 (M1).",
         rca=["The \"not enough stock\" check in `MouvementStock::_create()` did not run.",
              "It is guarded by `isset($product->stock_warehouse[$entrepot_id])` (`mouvementstock.class.php:449`).",
              "`load_stock()` only loads warehouses with a non-zero stock row; at 0 (or never stocked) there is no row.",
              "A missing row was not treated as \"stock = 0\" — only the \"row too small\" case was handled.",
              "No upstream test covers the boundary at 0 (dispatch from an empty warehouse)."],
         fishbone="Code (wrong condition) · Test (boundary 0 not tested) · Requirement (\"no row\" not specified)",
         corrective="Treat a missing row as 0 (`empty(...->real) || ...->real < abs($qty)`); done in `patches/` via PR #18.",
         preventive="Keep the disallowed-transition tests (AT-07, UT-29) in CI; every BVA includes the value 0.",
         triage="Fix (in our baseline) · report upstream"),
    dict(n=2, id="D-02", sev="Major", prio="P2", status="Open", wf="WF1 + WF2", tests="AT-23 (xfail), ACC-02 (UI allows the same action)",
         risk="R04", cat="Permissions",
         steps=["Use the API key of `operator` (rights 31, 1001, 1004, 1005 — *Create/modify stock movements*)",
                "`POST /stockmovements {\"product_id\":1,\"warehouse_id\":1,\"qty\":1}`",
                "Log in as `operator` in the UI → product → Stock → *Correct stock* → Add 2 → Save"],
         expected="Both allowed: the user has right 1005, and the UI uses exactly that right.",
         actual="API: **403 Forbidden** (`api_stockmovements.class.php:179`). UI: allowed. The same user gets two different decisions.",
         evidence="pytest XFAIL AT-23; Playwright ACC-02 (stock read back = 2).",
         rca=["The API returns 403 for a user who has the movement right.",
              "`post()` checks `hasRight('stock','creer')` = right 1002 (*Create/Modify stocks* = warehouses).",
              "The UI checks `hasRight('stock','mouvement','creer')` = 1005 (`product/stock/product.php:121`).",
              "API and UI were written separately and nobody compared the right keys.",
              "Tests upstream run as admin (all rights), so the mismatch is invisible."],
         fishbone="Code (wrong right key) · Test (admin-only testing) · Requirement (API right not specified)",
         corrective="Check `hasRight('stock','mouvement','creer')` in `post()` (and `mouvement->lire` in `index()`).",
         preventive="Role-based access tests on API and UI for every role (AT-20…26, ACC-01…08).",
         triage="Defer (upstream)"),
    dict(n=3, id="D-03", sev="Major", prio="P2", status="Open", wf="WF1 + WF2", tests="AT-04b, AT-GEN `qty.*excluded*`, `*.invalid-does-not-exist`",
         risk="R05", cat="API contract",
         steps=["`POST /stockmovements {… \"qty\":0}`",
                "`POST /stockmovements {\"product_id\":999999,\"warehouse_id\":1,\"qty\":5}`",
                "With balance 18: `POST /stockmovements {… \"qty\":-19}`"],
         expected="Client errors: 400 (qty 0), 404 (unknown product), 409 (not enough stock).",
         actual="All three return **503 Service Unavailable**.",
         evidence="pytest XFAIL AT-04b and the AT-GEN cases listed above (D-03 reason).",
         rca=["Clients see 503 for their own mistakes.",
              "`post()` throws `RestException(503, …)` for qty 0 (line 183) and for every failure of `_create()` (line 205).",
              "The return code of `_create()` (−8 not enough stock, 0 unknown product, …) is not mapped to an HTTP status.",
              "The API layer was written as a thin wrapper without an error contract.",
              "No contract tests on status codes upstream."],
         fishbone="Code (no error mapping) · Requirement (no API error contract)",
         corrective="Map `_create()` results: −8 → 409, not found → 404, validation → 400.",
         preventive="Contract assertions on status codes in the API tests (AT-GEN expected_status).",
         triage="Defer (upstream)"),
    dict(n=4, id="D-04", sev="Major", prio="P2", status="Open", wf="WF1", tests="AT-GEN `warehouse_id.EP.invalid-does-not-exist`, `movementlabel.*.too-long / maxLength+1`",
         risk="R05, R09", cat="Security (information disclosure)",
         steps=["`POST /stockmovements {\"product_id\":1,\"warehouse_id\":999999,\"qty\":5}`",
                "`POST /stockmovements {… \"movementlabel\": <256 characters>}`"],
         expected="400/404 with a generic message.",
         actual="503 with raw SQL text: `Cannot add or update a child row: a foreign key constraint fails (`dolibarr`.`llx_product_stock`, CONSTRAINT `fk_entrepot_entrepot_rowid` …)` and `Data too long for column 'label' at row 1`.",
         evidence="pytest XFAIL (D-03/D-04 reason) on the AT-GEN cases; response bodies quoted above.",
         rca=["The client sees database internals (DB, table, constraint, column names).",
              "`$this->db->lasterror()` is copied into the movement error and returned by `post()` (line 205).",
              "Warehouse existence and label length are not validated before the INSERT.",
              "Error messages were written for administrators, not API clients.",
              "No security review of API error bodies."],
         fishbone="Code (no input validation, raw error) · Requirement (no error policy)",
         corrective="Validate warehouse id and label length first; return a generic message and log details server-side.",
         preventive="API tests assert error bodies contain no SQL keywords; ZAP passive scan of API responses.",
         triage="Defer (upstream)"),
    dict(n=5, id="D-05", sev="Minor", prio="P3", status="Open", wf="WF1 + WF2", tests="AT-GEN `qty.*above/below*`, `qty.EP.invalid-fractional`, `type.*`",
         risk="R03", cat="Input validation",
         steps=["`POST /stockmovements {… \"qty\":1000000}`", "`POST /stockmovements {… \"qty\":1.5}` (unit product SQE-CBL-05)",
                "`POST /stockmovements {… \"qty\":1, \"type\":4}` and `\"type\":-1`"],
         expected="400 — outside the team limit A1 (|qty| ≤ 999 999), whole units (A4), type ∈ {0,1,2,3}.",
         actual="All accepted with **200**.",
         evidence="pytest XFAIL (D-05 reason) on the listed AT-GEN cases.",
         rca=["Invalid values are stored.", "Restler annotations give only `{@type int}` / `float`, no `{@min}`, `{@max}`, `{@choice}`.",
              "Dolibarr has no business maximum per movement.", "Units of measure are not checked for whole-unit products.",
              "Not considered a validation concern upstream."],
         fishbone="Code (missing validation) · Requirement (limits are our assumptions A1/A4)",
         corrective="Add `{@choice 0,1,2,3}` for type and range / whole-unit checks for qty.",
         preventive="Generated EP/BVA tests from the OpenAPI spec.",
         triage="Won't fix upstream — documented as an endpoint weakness"),
    dict(n=6, id="D-06", sev="Trivial", prio="P4", status="Open", wf="Both (history read-back)", tests="AT-GEN `listStockMovements.*`, `getProduct.*`",
         risk="R03", cat="Input validation",
         steps=["`GET /stockmovements?limit=-9`, `?limit=510`, `?page=-1`, `?sortorder=INVALID`",
                "`GET /products/1?includestockdata=2`", "`GET /products/-9`"],
         expected="400 for parameters outside the spec.", actual="200 for all list/query cases; 404 (not 400) for id −9.",
         evidence="pytest XFAIL (D-06 reason).",
         rca=["Out-of-range parameters are silently accepted.", "Restler annotations have no ranges for these parameters.",
              "Dolibarr sanitises `sortorder` before SQL, so no harm results.", "-", "-"],
         fishbone="Code (missing validation)", corrective="Add range annotations.", preventive="Generated BVA on query parameters.",
         triage="Won't fix — no harm found"),
    dict(n=7, id="D-07", sev="Major", prio="P2", status="Fixed in our build (`a11y-fix.sh`), verified by AXE-01 after the fix", wf="WF1 + WF2 (task screen)",
         tests="AXE-01 (`tests/team/e2e/accessibility.spec.js`)", risk="R10", cat="UI / accessibility",
         steps=["Product → Stock → *Correct stock*", "Run `npx playwright test accessibility.spec.js` (axe-core, WCAG 2.1 A/AA)"],
         expected="Every form field has an accessible name.",
         actual="axe `label` (critical) on `#nbpiece`, `#unitprice`, `input[name=label]`, `#inventorycode`.",
         evidence="`docs/evidence/m2/axe/axe-correct-stock-form-before.json` → `…-after.json`.",
         rca=["Screen readers announce the fields as \"edit text\".", "Captions are printed in a separate `<td>` without `<label for>` (`stockcorrection.tpl.php`).",
              "Dolibarr templates rely on the visual table layout.", "-", "-"],
         fishbone="Code (template markup)", corrective="`tests/team/accessibility/a11y-fix.sh` adds `<label for>` (diff committed).",
         preventive="AXE-01 in CI fails on any critical axe violation (EC-6).", triage="Fix"),
    dict(n=8, id="D-08", sev="Minor", prio="P3", status="Open", wf="WF2", tests="E2E-UC2-E1", risk="R10", cat="UI / usability",
         steps=["Product with stock 18 → *Correct stock* → Delete 19 → Save"],
         expected="The message says how many units are available (e.g. \"Only 18 in stock\").",
         actual="\"You don't have enough stock from your source warehouse and your setup does not allow negative stocks.\" — no available quantity.",
         evidence="Playwright UC2-E1 console log.",
         rca=["The user must open the Stock tab to know what to type.", "The lang key `qtyToTranferIsNotEnough` has no placeholder for the available quantity.", "-", "-", "-"],
         fishbone="Requirement (message content)", corrective="Add the available quantity to the message.", preventive="Task tests check error-message content.",
         triage="Defer"),
    dict(n=9, id="D-11", sev="Critical", prio="P1", status="Open", wf="WF1 + WF2", tests="k6 `lost_writes` threshold (5vu-run1/run2), AT-10 `test_concurrency.py`",
         risk="R02, R06", cat="Code logic (concurrency)",
         steps=["New product; 10 clients send `POST /stockmovements {… \"qty\":1}` at the same moment, 3 times",
                "Compare balance, number of accepted requests and the sum of the movement history",
                "Or: `VUS=5 LABEL=5vu-run1 bash tests/team/performance/k6-run.sh`"],
         expected="Balance = accepted requests = sum of history.",
         actual="AT-10: 23 accepted, 23 history rows, **balance 9**; some first requests fail with `Duplicate entry … for key` (503). k6 5 users: 330 history rows but balance 155 / 157 → **175 and 173 lost writes**.",
         evidence="`docs/evidence/m2/k6/k6-5vu-run1.txt`, `k6-5vu-run2.txt`; pytest XFAIL AT-10.",
         rca=["Some updates write a stale balance.", "`_create()` reads `reel` with a plain `SELECT` (line 514) and writes `SET reel = <old> + qty` (line 565).",
              "Without `FOR UPDATE` two transactions read the same snapshot (REPEATABLE READ).", "Each request succeeds alone, so the error is invisible to single users.",
              "Upstream tests are single-user; no integrity check after load."],
         fishbone="Code (non-atomic update) · Test (no concurrency tests) · Environment (multi-user use)",
         corrective="`UPDATE … SET reel = reel + qty` and `INSERT … ON DUPLICATE KEY UPDATE`, or `SELECT … FOR UPDATE`.",
         preventive="k6 integrity threshold `lost_writes == 0` and AT-10 kept in the suite.", triage="Defer (upstream) — fix proposed; blocks release (HOLD)"),
    dict(n=10, id="D-12", sev="Major", prio="P2", status="Open", wf="WF1", tests="REC-01b (`test_recovery.py`)", risk="R05, R06", cat="API contract",
         steps=["`docker stop sqe_dolibarr_db`", "`POST /stockmovements {… \"qty\":5}`", "`docker start sqe_dolibarr_db`"],
         expected="503 with a JSON error (service unavailable).", actual="**202 Accepted** with an HTML maintenance page; nothing written.",
         evidence="pytest XFAIL REC-01b; REC-01 prints `During outage: HTTP 202`.",
         rca=["A 2xx tells clients the request may have succeeded.", "When the DB connection fails, Dolibarr prints its generic error page with `dol_print_error()`.",
              "`dol_print_error()` deliberately sets `http_response_code(202)` (`core/lib/functions.lib.php:5931`; comment: 500 would hide the message from command-line tools).",
              "The REST entry point does not handle a missing DB connection itself, so the API inherits that page and status.", "-"],
         fishbone="Code (error page status) · Requirement (no outage contract)", corrective="Return 503 + JSON when the DB is unavailable.",
         preventive="Recovery tests in CI (`api-tests` job).", triage="Defer (upstream)"),
    dict(n=11, id="D-13", sev="Major", prio="P2", status="Open", wf="WF1", tests="REC-02b (`test_recovery.py`)", risk="R06", cat="API contract",
         steps=["`docker pause sqe_dolibarr_db`", "`POST /stockmovements {… \"qty\":5}` with a 5 s client timeout → timeout",
                "`docker unpause sqe_dolibarr_db`", "Send the same request again (blind retry)"],
         expected="One movement (+5).", actual="Two movements (+10): the first write committed after the client gave up.",
         evidence="pytest XFAIL REC-02b; REC-02 (read back before retry) passes.",
         rca=["A retry duplicates the movement.", "The first request's transaction completes after the DB resumes.",
              "The API has no idempotency key, so it cannot detect a repeated request.", "-", "-"],
         fishbone="Requirement (no idempotency) · Code", corrective="Accept an idempotency key (e.g. `movementcode`) and reject duplicates.",
         preventive="Document: clients must read back before retrying (REC-02).", triage="Won't fix upstream — documented"),
    dict(n=12, id="D-14", sev="Major", prio="P2", status="Open", wf="Platform", tests="`tests/team/security/dependency_audit.py` (OSV), ZAP passive", risk="R11",
         cat="Security (dependencies)",
         steps=["`python tests/team/security/dependency_audit.py`", "Check `X-Powered-By` header (PHP version)"],
         expected="No bundled library with known high/critical advisories.",
         actual="Swagger-UI 2.2.10 (CVE-2019-17495, serves the API explorer), TCPDF 6.3.2 (CVE-2024-56521/56522), PhpSpreadsheet 1.12.0 (several high/critical), PHP 8.2.7.",
         evidence="`build/logs/dependency-audit.json`; `docs/security/security-report.md` §5 (owner 24i-3029).",
         rca=["Old vendored copies are shipped.", "Libraries are copied into `htdocs/includes` with no lock file or update automation.", "-", "-", "-"],
         fishbone="Environment / Code (dependency management)", corrective="Upgrade (Swagger-UI ≥ 4.1.3, TCPDF ≥ 6.8.0, …) or disable the API explorer.",
         preventive="Dependency audit in the pipeline.", triage="Defer (upstream)"),
    dict(n=13, id="D-15", sev="Minor", prio="P3", status="Open", wf="Platform", tests="ZAP passive (`tests/team/security/zap-passive.sh`)", risk="R09",
         cat="Security (configuration)",
         steps=["`curl -D - -H 'Origin: https://evil.example' http://localhost:8080/api/index.php/status`", "`curl -D - http://localhost:8080/index.php`"],
         expected="Restricted CORS origin, a Content-Security-Policy header, no version headers.",
         actual="`Access-Control-Allow-Origin: *` (`api/index.php`), no CSP, `X-Powered-By: PHP/8.2.7` and `Luracast Restler v3.1.0`.",
         evidence="ZAP report (`tests/team/security/zap-report.html`, owner 24i-3029); headers above.",
         rca=["Headers are permissive by default.", "CORS `*` is hard-coded; CSP (`MAIN_SECURITY_FORCECSP`) is empty by default.", "-", "-", "-"],
         fishbone="Environment (configuration)", corrective="Origin allow-list, set CSP, `expose_php=Off`.", preventive="ZAP passive scan in each release.",
         triage="Defer (production configuration)"),
]


def body(d):
    steps = "\n".join(f"{i}. {s}" for i, s in enumerate(d["steps"], 1))
    whys = "\n".join(f"{i}. {w}" for i, w in enumerate(d["rca"], 1) if w != "-")
    return f"""**Defect:** {d['id']} · **Severity:** {d['sev']} · **Priority:** {d['prio']} · **Status:** {d['status']}
**Workflow:** {d['wf']} · **Tests:** {d['tests']} · **Risk:** {d['risk']} · **Pareto category:** {d['cat']}

**Environment:** {ENV}

### Steps to reproduce
{steps}

**Expected:** {d['expected']}
**Actual:** {d['actual']}
**Evidence:** {d['evidence']}

### Root cause (5 Whys)
{whys}

**Fishbone category:** {d['fishbone']}
**Corrective action:** {d['corrective']}
**Preventive action:** {d['preventive']}

**Triage decision:** {d['triage']}

Full write-up: `docs/defects/defect-log.md` ({d['id']}).
"""


if __name__ == "__main__":
    for d in DEFECTS:
        f = HERE / f"issue-{d['n']:02d}-{d['id']}.md"
        f.write_text(body(d), encoding="utf-8")
        print("wrote", f.name)
