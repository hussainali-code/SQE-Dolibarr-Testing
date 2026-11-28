# SonarQube — metrics and interpretation

**Owner:** 24i-3029 · **Tool:** SonarQube Community Build 26.11.0.134175 (local, Docker), SonarScanner CLI 8.1.0
**Analysed:** 28 Nov 2026, baseline Dolibarr 20.0.0 (`697bf019`) · **Scope:** `htdocs/product/stock/**` +
`htdocs/product/class/product.class.php` (42 PHP source files, see `sonar-project.properties`), coverage imported from
PHPUnit `build/logs/clover.xml`, test results from `build/logs/junit.xml`.

Run: `composer test:coverage` → `sonar-scanner -Dsonar.host.url=http://localhost:9000 -Dsonar.token=…`
(Note: `dolibarr-src/` is git-ignored, so `sonar.scm.exclusions.disabled=true` is needed; without it the first scan
indexed 0 files.)

Because this is the first analysis, SonarQube counts every line as "new code" (*New Code: since November 28, 2026*),
so new-code and overall values are the same.

## Metrics

| Metric | Value | What it shows / why it matters for our workflows | Evidence |
|---|---|---|---|
| Lines of code (ncloc) | ≈ 20 k | size of the analysed module; one class, `product.class.php`, is the largest file (largest bubble, > 4,000 LOC) | 05, 07 |
| Cyclomatic complexity (total / `api_stockmovements.class.php` / `post()`) | 5,006 / 27 / 12 (by hand) | Sonar reports complexity per file, not per function. The whole API file has 27; `post()` alone has V(G) = 12 by hand (cyclomatic-complexity.md), so it holds almost half the file's decisions. `_create()` (~460 lines, one function) is the main contributor in `mouvementstock.class.php` → many independent paths → high test effort, which is why it is our critical module for MCC/MC-DC and mutation | 06, 11 |
| Cognitive complexity (total / API file) | 10,153 / 31 | about twice the cyclomatic value: the code is deeply nested (lot / batch handling inside `_create()`), which makes it hard to read — D-01 sits in exactly such a nested guard | 06, 11 |
| Duplications (density / lines / blocks) | 21.1 % / 6,450 / 338 | one line in five is copied. Example in our scope: the eat-by and sell-by blocks of `_create()` are near-copies, so a fix in one may be forgotten in the other (compare D-10, where the two dates are mixed up) | 07 |
| Issues (all types) | 2 open, 0 accepted | very low because the "Sonar way" PHP profile is lenient on legacy style; both issues are reliability issues in `dolibarr-src/htdocs/product` | 05, 10 |
| Reliability (bugs) | 2 issues · rating **C** · remediation 17 min | the two reliability issues are in upstream Dolibarr code; they set the rating to C | 09 |
| Maintainability | 0 issues · debt 0 · debt ratio 0.0 % · rating **A** | the profile raised no maintainability rule on this code; this does **not** mean the code is easy to maintain — complexity and duplication above say otherwise | 08 |
| Security / hotspots | not captured in screenshots | — | — |
| Coverage (overall / our 5 methods) | 2.3 % / 100 % | overall is low because the 42 files contain hundreds of functions that are out of scope; our own gate (`coverage_gate.php`) measures the 5 business-rule methods at 100 % line and branch | 05, 01 |
| Quality gate ("Sonar way") | **Failed — 3 conditions** | consistent with the values above: coverage 2.3 % (< 80 %), duplication 21.1 % (> 3 %), reliability rating C (worse than A) | 05 |

Screenshots (taken by 24i-3029 from the local run):

![Overview](../evidence/m1/05-sonar-overview.png)
![Complexity](../evidence/m1/06-sonar-complexity.png)
![Duplications](../evidence/m1/07-sonar-duplications.png)
![Maintainability](../evidence/m1/08-sonar-maintainability.png)
![Reliability](../evidence/m1/09-sonar-reliability-security.png)
![Issues](../evidence/m1/10-sonar-issues.png)
![api_stockmovements.class.php complexity](../evidence/m1/11-sonar-file-complexity.png)

## Comparison with the hand calculation

By hand, `StockMovements::post()` has **V(G) = E − N + 2P = 35 − 25 + 2 = 12** (11 decisions + 1); the drawn control-flow
graph is in [cfg-post.jpeg](cfg-post.jpeg) and the worksheet in [cyclomatic-complexity.md](cyclomatic-complexity.md).
SonarQube gives **27** for the whole file `api_stockmovements.class.php`, which also contains the constructor, `get()`, `index()`,
`put()`, `delete()`, `_cleanObjectDatas()` and `_validate()`. The two values agree: `post()` (12) plus the other methods make up the file total, so `post()` is
the most complex method in the API class and our 12 basis paths are the minimum number of tests for it.

## Interpretation

- **Where the risk is.** Complexity and duplication are concentrated in a few very large files —
  `product.class.php` and `mouvementstock.class.php`. `_create()` is one function of about 460 lines with deep nesting,
  and it carries all four business rules of our workflows. This matches risk-register entries R01 and R02 and is why we
  chose it for MC/DC and mutation testing. Two of our defects (D-01 and D-09) are in exactly this code.
- **What matters for our workflows.** The high cognitive complexity and the duplicated date blocks matter, because they make
  the stock rules hard to check by reading. The two reliability issues and the low overall coverage are upstream debt in
  Dolibarr that we do not own; we did not fix them, but our 100 % gate covers the methods we do own.
- **Limits of the tool.** Sonar shows maintainability A with 0 issues while the same code has a cognitive complexity of
  10,153 and 21 % duplication. A rating alone is not a quality verdict; the measures behind it have to be read too. Sonar
  also found none of our functional defects (D-01, D-09, D-10) — those needed the white-box tests.
