# Raw tool reports (24i-3029, local runs of 29 Nov 2026)

The tools write these files to `build/`, which is git-ignored because every run regenerates it. Copies of the reports
from 24i-3029's own local runs are kept here, so they can be read without setting up the environment. The same jobs
also run in CI on every pull request ([Actions](https://github.com/hussainali-code/SQE-Dolibarr-Testing/actions)).
Member 2's reports are in [../m2/](../m2/): Lighthouse, axe before/after, raw k6 output and the generator drill.

| File | Activity | Produced by | Run (local time) | Result |
|---|---|---|---|---|
| [unit-junit.xml](unit-junit.xml) | White-box unit tests | `composer test` (PHPUnit 11.5) | 29 Nov 14:51 | 151 tests, 0 failures |
| [unit-clover.xml](unit-clover.xml) | Coverage, same run | PHPUnit + Xdebug | 29 Nov 14:51 | totals are per **file** (3 large Dolibarr files) — the gate below is per **method** |
| [coverage-gate.txt](coverage-gate.txt) | Coverage gate (EC-1) | `composer coverage:gate` on `build/logs/coverage.cov` of the 14:51 run | 29 Nov 14:51 data | 5 / 5 methods 100 % lines and 100 % branches — PASSED |
| [infection.log](infection.log), [infection-summary.log](infection-summary.log) | Mutation testing | `composer mutate` (Infection 0.29) | 29 Nov 14:55 | 829 mutants, 90 ignored → 739; 681 killed + 1 time-out, 57 escaped (all documented equivalent) → **MSI 92.3 %** |
| [playwright-report-uc3-uc4.html](playwright-report-uc3-uc4.html) | UC3 / UC4 use-case tests (open in a browser) | `npx playwright test uc3 uc4` | 29 Nov 15:44 | 13 tests, 0 failures |
| [e2e-junit-uc3-uc4.xml](e2e-junit-uc3-uc4.xml) | Same run, JUnit format | Playwright | 29 Nov 15:44 | 13 / 13 passed |
| [access-matrix.json](access-matrix.json) | Security: access decisions | `tests/team/e2e/access-matrix.spec.js` | 29 Nov 16:02 | 8 decisions, observed = expected for 8 / 8 |
| [zap-alerts.json](zap-alerts.json) | Security: ZAP passive scan, all alert instances | `tests/team/security/zap-passive.sh` | 29 Nov 16:02 | HTML version: [zap-report.html](../../../tests/team/security/zap-report.html) |
| [dependency-audit.json](dependency-audit.json) | Security: dependency audit | `tests/team/security/dependency_audit.py` | 29 Nov 16:06 | see [security report](../../security/security-report.md) §5 |

**Mutation numbers.** [mutation-analysis.md](../../mutation/mutation-analysis.md) run 3 (27 Nov) has 742 mutants, with 684
killed. This run (29 Nov) has 739, with 681 killed. Between the two runs the D-01 patch (PR #18) removed `isset(...) &&` from
the stock check in `_create()`. With less code to mutate, Infection generates 3 fewer mutants. The MSI stays 92.3 %,
with the same 57 equivalent mutants.

**Not copied:** `infection.json` (119 MB), `coverage.cov` (53 MB), the HTML coverage site (58 MB) and the coverage XML.
They are too large for the repository, and the commands in the [README](../../../README.md) regenerate them.
