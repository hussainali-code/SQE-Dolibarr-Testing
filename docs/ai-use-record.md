# AI-Use Record

The brief allows generative AI only when every output is checked and disclosed here (tool, purpose, output, what we
checked or changed). Prompts are kept by each member (`docs/ai-prompts/<roll-no>/`). Each member adds their own rows.

| # | Date | Member | Tool | Purpose / prompt summary | Output produced | What we checked / changed |
|---|---|---|---|---|---|---|
| 1 | 2026-11-27 | 24i-3073 | Claude Code (Anthropic) | Read the project brief, our implementation plan and the repo; start Member 2's phases (setup, test basis, Phase 3 API + data generation) | `scripts/setup.sh`, `scripts/setup-dolibarr.php`, fixes in `scripts/seed.sh`; `docs/test-plan/*`, `docs/risk-register/risk-register.md`, `docs/defects/defect-log.md`; `tests/team/data-generator/*`; `tests/team/api/*`; CI job `api-tests` | *To fill by 24i-3073 after review:* e.g. re-ran `reset → setup → seed → pytest` myself; read every test and can explain its assertions; checked each defect against the Dolibarr source lines cited; changed … |
| 2 | 2026-11-27 | 24i-3029 | Claude Code (Anthropic) in VS Code | Review of my implementation plan against the brief | List of gaps (unit tests not calling Dolibarr, wrong API facts, area-3 split, CI escape hatch, missing AI record) | *(fill in: which points I verified myself in the brief / Dolibarr source)* |
| 3 | 2026-11-27 | 24i-3073 | Claude Code (Anthropic) | Phase 4: use cases, Playwright E2E, keyboard test, access matrix, axe-core scan, accessibility fix | `docs/use-cases/use-cases.md`, `tests/team/e2e/*`, `tests/team/accessibility/a11y-fix.sh` + diff, `docs/accessibility/accessibility-report.md`, CI `e2e-tests` job rewrite | *To fill by 24i-3073:* ran before/after myself; ran Lighthouse myself; checked selectors against the real form … |
| 4 | 2026-11-27 | 24i-3029 | Claude Code | Unit-test harness for the real Dolibarr classes without a database | `tests/team/unit/bootstrap.php`, `support/ScriptedDB.php`, `support/DolibarrTestCase.php` | *(fill in: e.g. read `_create()` line by line, re-ran the tests, can explain how ScriptedDB scripts and records SQL)* |
| 5 | 2026-11-27 | 24i-3029 | Claude Code | Unit tests for WF1/WF2 (EP, BVA, decision tables, state transitions, MCC/MC-DC) and per-method coverage gate | `tests/team/unit/*Test.php` (151 tests), `coverage_gate.php`, `phpunit.xml` | *(fill in: which tests / tables I re-derived by hand, e.g. the BR-2 MCC table)* |
| 6 | 2026-11-27 | 24i-3029 | Claude Code | Mutation testing: scoped Infection config, 4 custom operators, survivor analysis, mutant-killing tests | `tests/team/mutation/*`, `infection.json5`, `docs/mutation/mutation-analysis.md` | *(fill in: e.g. checked equivalence claims E1–E20 against the source)* |
| 7 | 2026-11-27 | 24i-3029 | Claude Code | CI quality gate, SonarQube config, pinned baseline script; merge of both members' CI jobs | `.github/workflows/ci.yml`, `sonar-project.properties`, `scripts/get-dolibarr-src.sh` | *(fill in)* |
| 8 | 2026-11-27 | 24i-3029 | Claude Code | Drafts: white-box test basis, unit-test report, CC worksheet, defect write-ups (D-09, D-10) with RCA, revised plan | `docs/unit-testing/*`, `docs/static-analysis/*`, `docs/defects/defects-found-by-unit-tests.md`, `docs/implementation-plan.md` | *(fill in: what I rewrote in my own words)* |
| 9 | 2026-11-27 | 24i-3073 | Claude Code (Anthropic) | Phase 5: ZAP passive scan script, security controls review, dependency audit script, k6 load script, recovery tests, concurrency test | `tests/team/security/*`, `tests/team/performance/*`, `tests/team/api/test_concurrency.py`, `docs/security/security-report.md`, `docs/performance/performance-report.md`, defects D-11…D-15 | *To fill by 24i-3073:* ran the 4 official k6 runs myself; ran ZAP desktop/script myself; checked the lost-update cause at mouvementstock.class.php:514-565 … |
| | | | | | | |

## Notes on how the AI output was verified

- Behaviour was not assumed from the implementation plan: the plan said a dispatch is `type: 3` and that qty 0 returns 400/422. Probing the running API and reading `api_stockmovements.class.php` showed a dispatch is a **negative qty** and qty 0 returns **503**. Tests were written against the real behaviour and the differences became defects.
- Every `xfail` in the API tests is linked to a defect with evidence; `xfail_strict = true` makes a fixed defect show up as a failure, so nothing is silently hidden.
- Unit tests execute the **real** Dolibarr 20.0.0 classes (no re-implementation of the rules); coverage was measured with Xdebug and the mutation score re-measured after every round of added tests.
- Screenshots and tool reports (SonarQube, ZAP, Lighthouse, k6, Playwright HTML report, GitHub PR checks) are produced by the member running the tools, not by AI.
