# SonarQube — metrics and interpretation (template)

**Owner:** 24i-3029. **Fill every "…" from YOUR own SonarQube run and add your own screenshots** in
`docs/static-analysis/img/` (dashboard, Measures → Complexity, Issues list, file view of `api_stockmovements.class.php`).

Run: `composer test:coverage` (produces clover.xml) → `sonar-scanner` (local) or the CI `sonarqube` job.
Scope: `htdocs/product/stock/**` + `htdocs/product/class/product.class.php` (see `sonar-project.properties`).

| Metric | Value | What it shows / why it matters for our workflows |
|---|---|---|
| Lines of code (ncloc) | … | size of the analysed module |
| Cyclomatic complexity (total / `_create()` / `post()`) | … / … / … | `_create()` is a ~460-line function → many independent paths → high test effort; justifies it as the **critical module** for MCC/MC-DC and mutation |
| Cognitive complexity | … | nesting in the lot-handling block of `_create()` makes it hard to understand → defect-prone (DEF-01 sits there) |
| Duplications (% / blocks) | … | e.g. eat-by and sell-by blocks of `_create()` are near-copies → a fix in one may be forgotten in the other |
| Code smells | … | maintainability debt; list the top 3 rules |
| Bugs | … | reliability; check if any is in our 5 methods |
| Vulnerabilities / Security hotspots | … / … | e.g. SQL built by string concatenation (mitigated by `(int)` casts — verified by UT-132/133 and mutation) |
| Coverage (overall / on our 5 methods) | … / 100 % | overall is low because the files contain hundreds of out-of-scope functions; our gate measures the business-rule methods |
| Technical debt (time) / debt ratio | … | effort to fix all smells |
| Reliability / Security / Maintainability rating | … / … / … | A–E grades |

## Interpretation (write in your own words)
- Where are the risks? (complexity + duplication in `_create()` ↔ risk register R-P01..R-P03)
- Which findings matter for the two workflows, which are upstream debt we do not own?
- Compare hand-calculated V(G) of `post()` (12, see cyclomatic-complexity.md) with Sonar's value.
