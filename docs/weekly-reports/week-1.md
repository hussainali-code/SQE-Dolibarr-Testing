# Weekly progress report — Week 1 (22 – 28 Nov 2026)

**Group:** 24i-3029 (M1) & 24i-3073 (M2) · Section B · Plan: [test-plan.md §6](../test-plan/test-plan.md)
Facts below are taken from the Git history, GitHub Actions and GitHub Issues of the repository.

## 1. Progress against the plan

| Planned for week 1 (test plan §6) | Owner | Status | Evidence |
|---|---|---|---|
| Repo, Docker stack, pinned baseline `697bf019` | M1 | ✅ done (22 Nov) | commit `09dcc76`, `scripts/get-dolibarr-src.sh` |
| SonarQube scan, CC by hand | M1 | ✅ done (28 Nov) | `docs/static-analysis/*`, evidence 05–11 |
| Reproducible setup / seed / reset | M2 | ✅ done (27 Nov) | `scripts/setup.sh`, `seed.sh`, `reset.sh` |
| OpenAPI spec + EP/BVA generator, API tests | M2 | ✅ done (27 Nov) | `tests/team/data-generator`, `tests/team/api` |
| Test plan, risk register, test basis, traceability | both | ✅ first version (27 Nov) | `docs/test-plan/*`, `docs/risk-register/*` |
| *Ahead of plan:* unit tests (151), 100 % line + branch, Infection 92.3 %, CI quality gate | M1 | ✅ (planned for weeks 2–3) | `tests/team/unit`, `tests/team/mutation`, `ci.yml` |
| *Ahead of plan:* UC1/UC2 + Playwright, axe, ZAP / k6 / recovery scripts | M2 | ✅ scripts (planned week 2) | `tests/team/e2e`, `security`, `performance` |

## 2. Problems and control actions

| Problem (deviation) | Effect | Control action taken |
|---|---|---|
| Unit tests could not load Dolibarr classes outside the app (risk **P03** materialised) | no white-box tests possible | built `ScriptedDB` test double + bootstrap that runs the real classes without a database |
| PHP 8.6 on the laptop not supported by Xdebug / Dolibarr 20 (risk **P01**) | no branch coverage | pinned PHP 8.2 tool-chain (`composer.json` platform 8.2.7) |
| CI red on every run: 8 / 8 runs on 27 Nov, 9 / 9 on 28 Nov | merge gate unusable | Infection timeout 30 → 180 s (412 mutants were skipped on slow runners); SonarQube Cloud keys + secrets; scanner skipped git-ignored `dolibarr-src/` → `sonar.scm.exclusions.disabled` |
| `reset.sh` deleted SonarQube's volumes; `seed.sh` read an empty API key on macOS bash 3.2 (risk **P01**) | lost local Sonar analysis, seed failed on M1's Mac | reset only the Dolibarr volumes; load `.env` with `eval` instead of `source <(...)` |
| Two defects numbered D-09 / D-10 by both members | clash in defect log | renumbered M1's to D-09 / D-10 and merged logs |
| Area-3 split unclear | duplicate work risk (**P02**) | agreed: M1 security + UC3/UC4, M2 usability/accessibility + performance (security handed over 27 Nov) |

## 3. GQM metrics (end of week 1)

| Goal | Question | Metric | Value | Reading |
|---|---|---|---|---|
| Find defects early in the stock module | How defect-dense is the code under test? | **Defect density** = defects / kLOC (SonarQube ncloc 20,284) | 15 / 20.3 = **0.74 per kLOC** | all 15 defects were found in week 1, most by API and unit tests; high for a mature product but expected for edge cases nobody tested (NONE→NEGATIVE, concurrency) |
| Cover the test basis | Are all requirements tested? | **Requirements coverage** = FRs with ≥ 1 executed test / all FRs | 9 / 9 = **100 %** executed; 5 / 9 passing | FR-4, FR-6, FR-7, FR-8 fail because of open defects (D-01, D-02, D-03, D-05), not missing tests |
| Fix defects for good | Do fixed defects come back? | **Reopen rate** = reopened / closed | 0 / 0 (nothing closed yet) | not yet meaningful |

## 4. Plan for week 2

M1: blocked PR + documented fix PR (D-01), SonarQube Cloud gate green, security area (ZAP, access matrix, audit), UC3/UC4.
M2: official k6 runs, Lighthouse before/after, recovery evidence. Both: GitHub issue bodies, RCA, Pareto, weekly report 2.

## 5. Effort this week (hours, filled in by each member)

| Member | Planned (test plan §10, share of week 1) | Actual |
|---|---|---|
| 24i-3029 | Area 1 4 hours| Area 1 completed half 3 hours|
| 24i-3073 |Area 2  5 hours| Area 2 completed full 5 hours|
