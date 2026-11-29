#!/bin/bash
# ============================================================
#  spec-change-drill.sh — brief §2: "change two constraints, regenerate and show the effect"
#
#  Change 1: qty range  -999999..999999  ->  -500..500   (BR-1 upper/lower limit)
#  Change 2: movementlabel maxLength 255 ->  100
#
#  Steps: keep the current generated cases -> edit the spec -> regenerate -> diff the
#  generated data -> run the API tests on the new data -> restore the original spec.
#  Evidence is written to docs/evidence/m2/generator-drill/.
#  Usage (repo root, Dolibarr running + seeded):  bash tests/team/data-generator/spec-change-drill.sh
# ============================================================
set -e
ROOT="$(cd "$(dirname "$0")/../../.." && pwd)"
GEN="$ROOT/tests/team/data-generator"
OUT="$ROOT/docs/evidence/m2/generator-drill"
PY=$(command -v python3 || command -v python)
mkdir -p "$OUT"
cd "$ROOT"

restore() { git checkout -- tests/team/data-generator/openapi-spec.json tests/team/data-generator/generated-test-cases.json; }
trap restore EXIT

echo "[1/5] Keep current generated cases"
cp "$GEN/generated-test-cases.json" "$OUT/cases-before.json"

echo "[2/5] Change two constraints in openapi-spec.json"
"$PY" - "$GEN/openapi-spec.json" <<'EOF'
import json, sys
p = sys.argv[1]
spec = json.load(open(p, encoding="utf-8"))
props = spec["components"]["schemas"]["StockMovementCreate"]["properties"]
props["qty"]["minimum"], props["qty"]["maximum"] = -500, 500
props["movementlabel"]["maxLength"] = 100
spec["info"]["version"] = "1.1.0-drill"
json.dump(spec, open(p, "w", encoding="utf-8"), indent=2)
EOF
git diff --no-color -- tests/team/data-generator/openapi-spec.json > "$OUT/spec-change.diff"
cat "$OUT/spec-change.diff"

echo "[3/5] Regenerate"
"$PY" "$GEN/generator.py" | tee "$OUT/generator-output-after.txt"
cp "$GEN/generated-test-cases.json" "$OUT/cases-after.json"

echo "[4/5] Effect on the generated data (~ changed, + added, - removed)"
"$PY" "$GEN/generator.py" --diff "$OUT/cases-before.json" "$OUT/cases-after.json" | tee "$OUT/generated-cases.diff"

echo "[5/5] API tests on the regenerated data"
"$PY" -m pytest tests/team/api/test_generated_inputs.py -q -p no:cacheprovider -o addopts="" -rfX 2>&1 \
  | tail -25 | tee "$OUT/pytest-after.txt" || true

echo "Done. Spec and generated data restored (git checkout). Evidence: docs/evidence/m2/generator-drill/"
