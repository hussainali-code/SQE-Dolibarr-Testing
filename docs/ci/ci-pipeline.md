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

## 3. Pull request #A — a PR the pipeline BLOCKED (required)

1. `git checkout -b demo/blocked-weak-test`
2. Make a change that lowers quality, e.g. delete the over-dispatch case `'UT-22 just above (31) rejected'` from
   `DispatchStockTest::br1Boundary()` (removes the test that kills BR-1 mutants) **or** remove the assertion
   `assertSame(1, $this->db->rollbacks)` in UT-22.
3. Commit, push, open the PR → `mutation` (MSI drops) or `unit-tests` (branch < 100 %) goes red → `quality-gate` red →
   **Merge button disabled**. Screenshot the PR checks + the Infection log line with the MSI.
4. Close the PR without merging (keep it in the history — the brief asks for it).

## 4. Pull request #B — one documented fix (fails before, passes after) (required)

Recommended: **fix DEF-01** as a patch applied to the baseline in CI, driven by a test.
1. Branch `fix/def-01-negative-stock`.
2. Commit 1 — *test first*: change UT-29 to assert the **expected** behaviour (`assertSame(-8, $result)` and no
   `INSERT INTO llx_product_stock`). Push → `unit-tests` fails (**"fails before"** — screenshot).
3. Commit 2 — *fix*: add `patches/DEF-01-negative-stock-without-line.patch` (the one-line change in
   docs/defects/defects-found-by-unit-tests.md) and apply it in `scripts/get-dolibarr-src.sh` after checkout
   (`git -C dolibarr-src apply ../patches/*.patch`). Push → all green (**"passes after"** — screenshot).
4. Merge the PR; close the GitHub issue of DEF-01 referencing the PR ("Fixes #n").
5. Record the change in the test completion report (deviation from baseline = local patch).

(Do these two PRs **after** 24i-3073 has added the API/E2E jobs so the gate is complete.)

## 5. Running the same gates locally

```bash
composer test:coverage && composer coverage:gate
composer mutate                       # Infection, same thresholds as CI
sonar-scanner -Dsonar.host.url=http://localhost:9000 -Dsonar.token=$SONAR_TOKEN
```
