# SE3002 — Completion plan (v3, 29 Nov 2026)

**Dolibarr 20.0.0 · Stock module · 24i-3029 (M1) & 24i-3073 (M2) · Section B**
Repo (public): https://github.com/hussainali-code/SQE-Dolibarr-Testing · baseline `697bf01970740a3339cd99cf055b4428fc5e051c`

Legend: ✅ done · 🟡 partly · ⬜ to do · 👤 must be done by the person (screenshot / tool run / own words)

> Rules that still apply: every screenshot and tool run is done by the member who owns it; every AI-assisted part is in
> `docs/ai-use-record.md`; everything in the repo must be explainable in the viva (brief §7, viva rule).
> `main` is protected: **all changes go through a pull request** that passes `quality-gate`.

---

## 1. Status against the marking rubric

| Component (marks) | Owner | Status | What is left |
|---|---|---|---|
| System and scope (5) | both | ✅ | – (check: section sheet registration done) |
| Static analysis (5) | M1 | ✅ | M1 rephrases the interpretation in own words |
| Test plan, estimation, traceability (7) | both | 🟡 | actual effort, EC-2 threshold, final traceability status |
| Risk register, exit criteria (5) | both | 🟡 | residual risk per risk |
| White-box unit testing (16) | M1 | ✅ | viva drill |
| API and integration (10) | M2 | ✅ | viva drill |
| Automated test data generation (7) | M2 | 🟡 | committed "change two constraints → regenerate → diff" evidence |
| Use case specification (3) | both | ✅ | UC1–UC2 (M2), UC3–UC4 (M1) |
| Use case test automation (6) | both | ✅ | UC1–UC4 green in CI; stabilise flaky E2E-UC1-KB (M2) |
| Mutation and CI (8) | M1 | ✅ | blocked PR #17, fix PR #18 done |
| Usability and accessibility (5) | M2 | 🟡 | **Lighthouse before/after numbers** still "(fill in)" |
| Defensive security (6) | M1 | ✅ | after PR #21 merges |
| Performance and recovery (5) | M2 | 🟡 | **4 official k6 runs** — results table empty |
| Defects and RCA (7) | both | 🟡 | issue bodies empty (15 issues), Pareto %, final statuses |
| Monitoring and completion report (5) | both | ⬜ | **weekly reports, GQM, completion report, release/hold** |
| Viva, live task, AI-use record (20) | each | 🟡 | AI-record "(fill in)" cells, prompts folder, rehearsal |

---

## 2. Member 1 (24i-3029)

| # | Task | Type | Output |
|---|---|---|---|
| M1-1 | Merge PR #21 (security evidence) | 👤 | – |
| M1-2 | Fill the last column of **your** AI-use rows (2, 4–8, 10–12): what you checked or changed, in your words | 👤 | `docs/ai-use-record.md` |
| M1-3 | Export your prompts (this Claude Code conversation) to `docs/ai-prompts/24i-3029/` (brief §7 "keep your prompts") | 👤 | prompts file(s) |
| M1-4 | Rewrite in your own words: Interpretation in `sonarqube-report.md`; skim `mutation-analysis.md` §3 (E1–E20) and `white-box-test-basis.md` | 👤 | updated docs |
| M1-5 | Draft **test completion report** (shared doc, M2 adds perf/a11y rows) | write | `docs/test-plan/test-completion-report.md` |
| M1-6 | Final **Pareto** (counts, cumulative %, bar chart) after M2's last defects | write | `defect-log.md` § Pareto + image |
| M1-7 | Viva drills (see §5) | 👤 | – |

## 3. Member 2 (24i-3073)

| # | Task | Type | Output |
|---|---|---|---|
| M2-1 | **k6: 4 official runs** (1 VU ×2, 5 VU ×2, ≥ 60 s steady) on one machine; fill §3 table + interpretation vs limits; commit raw output | 👤 | `performance-report.md`, `build/logs/k6-*` → `docs/evidence/m2/` |
| M2-2 | **Lighthouse** (Accessibility / Best Practices / SEO) on S1 and S2, before and after the a11y fix; fill the "(fill in)" cells; save the HTML/JSON reports | 👤 | `accessibility-report.md`, reports in `docs/evidence/m2/` |
| M2-3 | Paste each defect's description, steps, expected/actual and triage into the **empty GitHub issue bodies** (#2–#13; #1, #14, #15 have M1's comment) | 👤 | GitHub issues |
| M2-4 | Generator drill evidence: change 2 constraints in the OpenAPI spec, regenerate, commit the diff of generated data (then revert) | 👤 | commit / short note in API docs |
| M2-5 | Stabilise **E2E-UC1-KB** (failed once in CI on timing) | code | `uc1-receive.spec.js` |
| M2-6 | Fill your AI-use rows (1, 3, 9) + export prompts to `docs/ai-prompts/24i-3073/` | 👤 | AI record |
| M2-7 | Risk register: residual likelihood/impact after testing for each risk | write | `risk-register.md` |

## 4. Shared (decide who writes each; both must be able to explain all)

| # | Task | Suggested owner | Notes |
|---|---|---|---|
| S-1 | ⚠️ **Replace the brief's example data** (keyboard, 10 / 4 / 6 / 7) in `test-basis.md`, `seed.sh` (`KBD-001`) and UC1/UC2 + API tests | M2 (their files) | Brief: the ERPNext example is "illustration only" and work is compared across groups — identical numbers are an avoidable plagiarism flag. Suggest 30 / 12 / 18 / 31 as M1 uses |
| S-2 | **Weekly reports** `docs/weekly-reports/week-1.md` (22–28 Nov) and `week-2.md` (29 Nov – submission): progress vs plan, control actions taken (e.g. Sonar new-code fix, Infection timeout, reset.sh/seed.sh macOS fixes, area-3 handover), GQM | M1 drafts, M2 adds | GQM now: defect density = 15 defects / 20.3 kLOC ≈ 0.74 per kLOC; requirements coverage 9 / 9 FR; reopen rate 0 / 15 |
| S-3 | Test plan: **actual effort** column from the weekly reports; set **EC-2 to ≥ 90 %** (CI gate is 90 %, plan says 80 %); change log v1.1 | M1 | |
| S-4 | Traceability: final status per FR (FR-6/FR-7 note: D-01 fixed in our patched source, still open in the Docker app) | M1 | |
| S-5 | Defect log: final statuses (D-01 *Fixed in baseline*, issue #1 closed), triage comment on every issue | M2 | |
| S-6 | **Test completion report** with release criteria EC-1, EC-3, EC-4 (actual vs target) and a **release / hold** decision. Current evidence points to **HOLD**: EC-1 met (100 %), EC-3 pending k6, EC-4 not met (D-11 *lost update* is Critical and open) | M1 drafts | |
| S-7 | README final check: upstream URL + licence + baseline, setup/reset commands, tool versions table, links to the blocked PR (#17) and documented fix (#18) | M1 | |
| S-8 | **PDF report** (scope, risk register, traceability, results per activity, area ownership, AI-use record, evidence links, test management docs, per-finding root cause / severity / risk / fix, release decision) | both | file `Project_24I-3029_24I-3073_B.pdf` |
| S-9 | **ZIP of the repo including `.git`** after the last merge, CI green on `main` | M1 | `Project_24I-3029_24I-3073_B.zip` |

---

## 5. Viva preparation (each member, individually)

- Re-run one of your tests and explain each assertion (M1: UT-22 / MCC-1 / UT-29; M2: an AT-GEN case and AT-23).
- Live task drill, e.g. "negative stock now allowed down to −5": predict which tests fail (UT-20..22, MCC rows, UT-140,
  custom operator BR-2, API AT-04/AT-07, E2E UC2-E1/UC3-E1) and which gate goes red (`unit-tests`, `mutation`,
  `api-tests`, `e2e-tests` → `quality-gate`), make the change on a branch, show the PR.
- Updated-spec drill (M2): change a constraint in the OpenAPI spec, regenerate, show the new BVA values and failing tests.
- Know every component, including the other member's: the viva can reduce any component to zero.

## 6. Order of work

1. Today: merge #21 · M2 starts M2-1 (k6) and M2-2 (Lighthouse) — longest tasks · decide S-1.
2. Next: S-1 data change (if agreed) → CI green · issue bodies (M2-3) · AI-record cells + prompts (M1-2/3, M2-6).
3. Then: weekly reports, Pareto, residual risk, actual effort, completion report (S-2 … S-6).
4. Last: README check, PDF, final CI run on `main`, ZIP with `.git`, submit; rehearse the viva together.
