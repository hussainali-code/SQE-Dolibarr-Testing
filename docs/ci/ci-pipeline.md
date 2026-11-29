# CI Quality Gate — setup, evidence and the two required pull requests

**Owner:** 24i-3029 · **File:** `.github/workflows/ci.yml`

## 1. Jobs

| Job | Gate | Fails when |
|---|---|---|
| `unit-tests` | PHPUnit (Xdebug path coverage) + `coverage_gate.php` | any test fails, or line/branch coverage of a business-rule method < 100 % |
| `mutation` | Infection (`infection.json5`) | MSI < 90 % or covered MSI < 90 % |
| `sonarqube` | SonarQube scan + quality-gate action | Sonar quality gate red (or Sonar not reachable) |
| `api-tests` | **added by 24i-3073** | any API test fails |
| `e2e-tests` | **added by 24i-3073** (Playwright) | any browser test fails |
| `quality-gate` | aggregates all of the above | any needed job ≠ success → **the only required check** |

No escape hatches: no `continue-on-error`, no `|| true`; `defaults.run.shell: bash` ⇒ `-eo pipefail`, so
`infection … | tee log` fails when Infection fails. Thresholds are justified in docs/mutation/mutation-analysis.md §4.

## 2. One-time manual setup (24i-3029 does this in the browser — take screenshots)

1. **SonarQube Cloud** (free for public repos): sign in at https://sonarcloud.io with GitHub → *Analyze new project*
   → pick `SQE-Dolibarr-Testing` → *With GitHub Actions* → copy the token.
   *Alternative:* your local SonarQube (docker-compose service) + a self-hosted runner — GitHub cannot reach `localhost:9000`.
2. Repo → *Settings → Secrets and variables → Actions*: add `SONAR_TOKEN` and `SONAR_HOST_URL`
   (`https://sonarcloud.io`). For SonarQube Cloud also add `sonar.organization=<org>` and the cloud project key in `sonar-project.properties`.
3. In SonarQube Cloud: *Administration → Analysis method* → **turn OFF Automatic Analysis** (it conflicts with CI analysis).
4. Repo → *Settings → Branches → Add branch protection rule* for `main`:
   ☑ Require a pull request before merging · ☑ Require status checks to pass → select **`quality-gate`** ·
   ☑ Require branches to be up to date · ☑ Do not allow bypassing the above settings.
   *(Screenshot this page — it is the evidence that merge is blocked.)*
5. From now on **work on branches and merge through PRs** (no direct pushes to `main`).

### SonarQube Cloud: why the gate judges *new code* only
SonarQube Cloud: organization `hussainali-code`, project `hussainali-code_SQE-Dolibarr-Testing` (keys passed in `ci.yml`;
`sonar-project.properties` keeps `dolibarr-stock` for the local server). The default gate checks **new code**.
`dolibarr-src/` is git-ignored, so at first SonarQube had no blame dates and treated all ~30k upstream lines as new
(coverage 2.3 %, duplication 21 % → gate permanently red, whatever we changed). Fix in `ci.yml`:
1. on `main`, a local, never-pushed commit adds the analysed upstream files dated with the pinned Dolibarr commit
   (16 Sep 2024), so blame dates are real and only lines changed after the baseline are "new";
2. `sonar.projectVersion=20.0.0-baseline` starts a fresh new-code period, because issues created by the first
   (undated) analyses are not re-dated.
Result: gate green on the unchanged baseline; a PR that changes Dolibarr code (e.g. the D-01 fix) is judged on its own
lines. Overall upstream values (coverage 2.3 %, 48 vulnerabilities, duplication 21 %) are still reported — see
docs/static-analysis/sonarqube-report.md.

## 3. Pull request #A — a PR the pipeline BLOCKED (required)

1. `git checkout -b demo/blocked-weak-test`
2. Make a change that lowers quality, e.g. delete the over-dispatch case `'UT-22 just above (31) rejected'` from
   `DispatchStockTest::br1Boundary()` (removes the test that kills BR-1 mutants) **or** remove the assertion
   `assertSame(1, $this->db->rollbacks)` in UT-22.
3. Commit, push, open the PR → `mutation` (MSI drops) or `unit-tests` (branch < 100 %) goes red → `quality-gate` red →
   **Merge button disabled**. Screenshot the PR checks + the Infection log line with the MSI.
4. Close the PR without merging (keep it in the history — the brief asks for it).

## 4. Pull request #B — one documented fix (fails before, passes after) (required)

Recommended: **fix D-01** as a patch applied to the baseline in CI, driven by a test.
1. Branch `fix/def-01-negative-stock`.
2. Commit 1 — *test first*: change UT-29 to assert the **expected** behaviour (`assertSame(-8, $result)` and no
   `INSERT INTO llx_product_stock`). Push → `unit-tests` fails (**"fails before"** — screenshot).
3. Commit 2 — *fix*: add `patches/D-01-negative-stock-without-line.patch` (the one-line change in
   docs/defects/defects-found-by-unit-tests.md) and apply it in `scripts/get-dolibarr-src.sh` after checkout
   (`git -C dolibarr-src apply ../patches/*.patch`). Push → all green (**"passes after"** — screenshot).
4. Merge the PR; close the GitHub issue of D-01 referencing the PR ("Fixes #n").
5. Record the change in the test completion report (deviation from baseline = local patch).

(Do these two PRs **after** 24i-3073 has added the API/E2E jobs so the gate is complete.)

## 5. Running the same gates locally

```bash
composer test:coverage && composer coverage:gate
composer mutate                       # Infection, same thresholds as CI
sonar-scanner -Dsonar.host.url=http://localhost:9000 -Dsonar.token=$SONAR_TOKEN
```
