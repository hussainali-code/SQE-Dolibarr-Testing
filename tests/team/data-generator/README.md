# Test-data generator (Member 2 — 24i-3073)

```
openapi-spec.json  ──►  generator.py  ──►  generated-test-cases.json  ──►  tests/team/api/*.py
   (contract)          (EP + 3-pt BVA)        (89 + 3 cases)                (pytest reads it)
```

## Run

```bash
python tests/team/data-generator/generator.py
python -m pytest            # API tests now use the new cases
```

## What it produces for each input

| Input schema | EP classes | BVA (3 points per limit) |
|---|---|---|
| number/integer with `minimum`/`maximum` | valid (split in negative/positive when 0 is excluded), below-min, above-max, fractional (whole units), wrong type, missing (if required) | min−1, min, min+1, max−1, max, max+1 |
| `x-excluded-values: [0]` | the excluded value | −1, 0, 1 |
| `x-must-exist` (ids) | existing id, id that does not exist (→ 404) | 0, 1, 2 (1 and 2 must pass validation: 200 or 404) |
| `enum` | each allowed value, a value outside the enum, wrong type | first−1, first, first+1, last−1, last, last+1 |
| string `maxLength` | normal text, too long | length max−1, max, max+1 |

Every case changes **one** input; all others keep the valid `example` from the spec. The expected status comes from the spec's `responses` (200 valid, 400 invalid, 404 unknown reference). The BR-2 boundary depends on live data, so the spec's `x-business-rules` gives offsets (balance−1, balance, balance+1) and the test reads the balance at run time.

## Demonstrating a spec change (brief: "change two constraints, regenerate, show the effect")

One command does all the steps below and saves the evidence: `bash tests/team/data-generator/spec-change-drill.sh` → [docs/evidence/m2/generator-drill/](../../../docs/evidence/m2/generator-drill/README.md) (qty ±999 999 → ±500, label 255 → 100).

1. Keep the current output: `cp tests/team/data-generator/generated-test-cases.json build/cases-before.json`
2. Edit `openapi-spec.json`, for example:
   - `qty.minimum` −999999 → **−500** and `qty.maximum` 999999 → **500**
   - `movementlabel.maxLength` 255 → **100**
3. Regenerate: `python tests/team/data-generator/generator.py`
4. Show the effect: `python tests/team/data-generator/generator.py --diff build/cases-before.json tests/team/data-generator/generated-test-cases.json`
   - `~` lines = case whose value/expectation changed (e.g. `qty.BVA.max+1: 1000000 → 501`), `+`/`−` = cases added/removed.
5. Run `python -m pytest` and explain which tests now fail and why: e.g. Dolibarr accepts `qty: 501` and a 101-character label, so those cases still do not get the 400 the new spec asks for.
6. Revert with `git checkout tests/team/data-generator/`.

## Screenshots (generator and API tests)

Taken by 24i-3073; full index: [docs/evidence/m2/screenshots](../../../docs/evidence/m2/screenshots/README.md).

**07 — generator.py: 89 input cases + 3 business-rule cases, BVA values per input**

![generator.py: 89 input cases + 3 business-rule cases, BVA values per input](../../../docs/evidence/m2/screenshots/07-generator-output.png)

**09c — API suite summary: 86 passed, 31 xfailed**

![API suite summary: 86 passed, 31 xfailed](../../../docs/evidence/m2/screenshots/09c-api-tests-summary.png)

Also: [08a python -m pytest: API suite collected 117 items, XFAIL reasons linked to defects](../../../docs/evidence/m2/screenshots/08a-api-tests-run.png) · [08b API suite, continued](../../../docs/evidence/m2/screenshots/08b-api-tests-run-part2.png)
