# AI-use record

Required by section 7 of the brief: tool, purpose, output, what was checked or changed. Prompts are kept.
Each member records their own use. **24i-3073 adds their own section below.**

## 24i-3029 (Member 1)

| Date | Tool | Purpose | Output produced | What I checked / changed |
|---|---|---|---|---|
| 2026-11-27 | Claude Code (Anthropic, model Claude Sonnet) in VS Code | Review of my implementation plan against the brief | List of gaps (fake unit tests, wrong API facts, area-3 split, CI escape hatch, missing AI record) | *(fill in: which points you verified yourself in the brief / Dolibarr source)* |
| 2026-11-27 | Claude Code | Build a unit-test harness for the real Dolibarr classes | `tests/team/unit/bootstrap.php`, `support/ScriptedDB.php`, `support/DolibarrTestCase.php` | *(fill in: e.g. read `_create()` line by line, re-ran tests, understood how ScriptedDB scripts/records SQL)* |
| 2026-11-27 | Claude Code | Unit tests for WF1/WF2 business rules (EP, BVA, decision table, state transition, MCC/MC-DC) | `tests/team/unit/*Test.php` (150 tests) | *(fill in: which tests you re-derived by hand, e.g. the BR-2 MCC table)* |
| 2026-11-27 | Claude Code | Per-method 100 % line/branch coverage gate | `tests/team/unit/coverage_gate.php`, `phpunit.xml` | *(fill in)* |
| 2026-11-27 | Claude Code | Mutation testing set-up, 4 custom operators, survivor analysis, mutant-killing tests | `tests/team/mutation/*`, `infection.json5`, `docs/mutation/mutation-analysis.md` | *(fill in: e.g. checked equivalence claims E1–E20 against the source)* |
| 2026-11-27 | Claude Code | CI workflow, SonarQube config, pinned baseline script | `.github/workflows/ci.yml`, `sonar-project.properties`, `scripts/get-dolibarr-src.sh` | *(fill in)* |
| 2026-11-27 | Claude Code | Drafts: test basis, unit-test report, CC worksheet, defect drafts + RCA, revised plan | `docs/**` | *(fill in: what you rewrote in your own words)* |

**Not done by AI (performed by me):** running SonarQube and taking screenshots, drawing the CFG by hand,
reproducing defects in the running application, filing GitHub issues, configuring branch protection and
secrets, opening the blocked PR and the fix PR, all evidence screenshots.

**Prompts:** exported conversation saved in `docs/ai-prompts/24i-3029/` *(export your Claude Code chat history there)*.

## 24i-3073 (Member 2)

| Date | Tool | Purpose | Output produced | What I checked / changed |
|---|---|---|---|---|
| | | | | |
