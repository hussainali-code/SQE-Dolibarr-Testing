# AI-Use Record

The brief allows generative AI only when every output is checked and disclosed here (tool, purpose, output, what we checked or changed). Prompts are kept by each member. Each member adds their own rows.

| # | Date | Member | Tool | Purpose / prompt summary | Output produced | What we checked / changed |
|---|---|---|---|---|---|---|
| 1 | 2026-11-27 | 24i-3073 | Claude Code (Anthropic) | Read the project brief, our implementation plan and the repo; start Member 2's phases (setup, test basis, Phase 3 API + data generation) | `scripts/setup.sh`, `scripts/setup-dolibarr.php`, fixes in `scripts/seed.sh`; `docs/test-plan/*`, `docs/risk-register/risk-register.md`, `docs/defects/defect-log.md`; `tests/team/data-generator/*`; `tests/team/api/*`; CI job `api-tests` | *To fill by 24i-3073 after review:* e.g. re-ran `reset → setup → seed → pytest` myself; read every test and can explain its assertions; checked each defect against the Dolibarr source lines cited; changed … |
| 2 | 2026-11-27 | 24i-3073 | Claude Code (Anthropic) | Phase 4: use cases, Playwright E2E, keyboard test, access matrix, axe-core scan, accessibility fix | `docs/use-cases/use-cases.md`, `tests/team/e2e/*`, `tests/team/accessibility/a11y-fix.sh` + diff, `docs/accessibility/accessibility-report.md`, CI `e2e-tests` job rewrite | *To fill by 24i-3073:* ran before/after myself; ran Lighthouse myself; checked selectors against the real form … |
| 3 | 2026-11-27 | 24i-3073 | Claude Code (Anthropic) | Phase 5: ZAP passive scan script, security controls review, dependency audit script, k6 load script, recovery tests, concurrency test | `tests/team/security/*`, `tests/team/performance/*`, `tests/team/api/test_concurrency.py`, `docs/security/security-report.md`, `docs/performance/performance-report.md`, defects D-09…D-13 | *To fill by 24i-3073:* ran the 4 official k6 runs myself; ran ZAP desktop/script myself; checked the lost-update cause at mouvementstock.class.php:514-565 … |
| | | | | | | |

## Notes on how the AI output was verified

- Behaviour was not assumed from the implementation plan: the plan said a dispatch is `type: 3` and that qty 0 returns 400/422. Probing the running API and reading `api_stockmovements.class.php` showed a dispatch is a **negative qty** and qty 0 returns **503**. Tests were written against the real behaviour and the differences became defects.
- Every `xfail` in the API tests is linked to a defect with evidence; `xfail_strict = true` makes a fixed defect show up as a failure, so nothing is silently hidden.
- Screenshots and tool reports (ZAP, Lighthouse, k6, Playwright HTML report) are produced by the member running the tools, not by AI.
