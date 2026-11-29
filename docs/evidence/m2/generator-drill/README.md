# Generator drill — two constraints changed, data regenerated (brief §2)

Script: `bash tests/team/data-generator/spec-change-drill.sh`. It edits the spec, regenerates, diffs, runs the API tests and then restores the original spec with `git checkout`.

| File | Content |
|---|---|
| `spec-change.diff` | The two constraint changes in `openapi-spec.json` |
| `cases-before.json` / `cases-after.json` | Generator output before / after |
| `generator-output-after.txt` | Generator console output (BVA values per input) |
| `generated-cases.diff` | Effect on the generated data (`~` = changed value or expectation) |
| `pytest-after.txt` | API test run on the regenerated data |

## Changes

1. `qty`: minimum/maximum −999 999 / 999 999 → **−500 / 500** (BR-1 limit, assumption A1)
2. `movementlabel`: maxLength 255 → **100**

## Effect

- 12 generated cases changed value, and no case was added or removed (same EP classes, new boundaries):
  - qty BVA: ±999 998 / ±999 999 / ±1 000 000 → **±499 / ±500 / ±501**
  - qty EP out-of-range: ±1 000 009 → **±510**
  - label BVA: lengths 254 / 255 / 256 → **99 / 100 / 101**
  - label EP too-long: length 305 → **150**
- Valid/invalid classification and expected status (200 / 400) follow the new limits automatically, so the tests needed no code change.
- **Test result: 63 passed, 26 xfailed.** This is the same count as before, but for a different reason in one place:
  - `qty: 501` / `−501` / `±510`: Dolibarr has no limit of its own, so it accepts them (200 instead of 400). These are still xfail under **D-05**.
  - Label of **101** characters: before the change, 256 characters failed with 503 plus SQL text (D-04). Now 101 characters is **accepted (200)** because the DB column holds 255. The test still fails (xfail), but the cause is now "no length validation" (D-05), not the SQL error.

## What to predict in the viva

If the spec tightens a limit that Dolibarr does not enforce itself, the new invalid cases fail the contract check (they are accepted with 200). The API gate stays green only because those cases are known deviations (`xfail`, strict). A limit that Dolibarr *does* enforce would turn the cases into real passes. If the spec loosened a limit beyond what the database allows (e.g. label > 255), new valid cases would fail with 503, and that would turn the gate red.

## Screenshots of the drill

Taken by 24i-3073; full index: [docs/evidence/m2/screenshots](../screenshots/README.md).

**09a — Generator drill: qty +-500 and label 100 in the spec, regenerate, --diff shows 12 changed cases**

![Generator drill: qty +-500 and label 100 in the spec, regenerate, --diff shows 12 changed cases](../screenshots/09a-spec-change-diff.png)

**09b — Generator drill: API tests on the regenerated data**

![Generator drill: API tests on the regenerated data](../screenshots/09b-spec-change-pytest.png)
