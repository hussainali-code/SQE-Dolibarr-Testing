"""
AT-GEN — EP and 3-point BVA on every API input, driven by the generator output.

The cases are NOT written by hand: they come from
tests/team/data-generator/generated-test-cases.json, which generator.py builds
from openapi-spec.json. Regenerate after a spec change and these tests change.

For every case we check two things:
  1. Contract   - the HTTP status is the one the spec documents.
  2. Read-back  - for a stock movement, the shared record (stock of the product in
                  the warehouse) and the history changed only if the request was
                  accepted, and by exactly qty.

Known deviations of Dolibarr from the spec are marked xfail(strict=True) with the
defect id from docs/defects/defect-log.md. strict=True means: if Dolibarr is fixed
the test turns into an "XPASS" failure and tells us to remove the mark.
"""
import json
from pathlib import Path

import pytest

GENERATED = Path(__file__).resolve().parents[1] / "data-generator" / "generated-test-cases.json"
DATA = json.loads(GENERATED.read_text(encoding="utf-8"))

# case id -> defect that explains why Dolibarr does not answer as the spec says.
# Observed on Dolibarr 20.0.0 (baseline 697bf019). Details: docs/defects/defect-log.md
D03 = "D-03: client error answered with HTTP 503 instead of 4xx"
D04 = "D-03/D-04: 503 and raw SQL error text returned to the client"
D05 = "D-05: qty range / whole units / type enum are not validated (request accepted)"
D05_NEG = "D-05 + D-01: out-of-range dispatch accepted even with no stock (negative stock)"
D06 = "D-06: query/path parameter outside its range is not rejected with 400"

KNOWN_DEVIATIONS = {
    "createStockMovement.qty.EP.invalid-excluded-0": D03,
    "createStockMovement.qty.BVA.excluded0": D03,
    "createStockMovement.product_id.EP.invalid-does-not-exist": D03,
    "createStockMovement.warehouse_id.EP.invalid-does-not-exist": D04,
    "createStockMovement.warehouse_id.BVA.min+1": D04,          # warehouse 2 does not exist
    "createStockMovement.movementlabel.EP.invalid-too-long": D04,
    "createStockMovement.movementlabel.BVA.maxLength+1": D04,
    "createStockMovement.qty.EP.invalid-above-maximum": D05,
    "createStockMovement.qty.BVA.max+1": D05,
    "createStockMovement.qty.EP.invalid-fractional": D05,
    "createStockMovement.qty.EP.invalid-below-minimum": D05_NEG,
    "createStockMovement.qty.BVA.min-1": D05_NEG,
    "createStockMovement.type.EP.invalid-not-in-enum": D05,
    "createStockMovement.type.BVA.min-1": D05,
    "createStockMovement.type.BVA.max+1": D05,
    "listStockMovements.limit.EP.invalid-below-minimum": D06,
    "listStockMovements.limit.EP.invalid-above-maximum": D06,
    "listStockMovements.limit.BVA.min-1": D06,
    "listStockMovements.limit.BVA.max+1": D06,
    "listStockMovements.page.EP.invalid-below-minimum": D06,
    "listStockMovements.page.BVA.min-1": D06,
    "listStockMovements.sortorder.EP.invalid-not-in-enum": D06,
    "getProduct.id.EP.invalid-below-minimum": D06,               # answers 404, not 400
    "getProduct.includestockdata.EP.invalid-not-in-enum": D06,
    "getProduct.includestockdata.BVA.min-1": D06,
    "getProduct.includestockdata.BVA.max+1": D06,
}


def _params():
    out = []
    for case in DATA["cases"]:
        marks = []
        if case["id"] in KNOWN_DEVIATIONS:
            marks.append(pytest.mark.xfail(reason=KNOWN_DEVIATIONS[case["id"]], strict=True))
        out.append(pytest.param(case, id=case["id"], marks=marks))
    return out


def _fill(value, product_id, warehouse_id):
    """Replace {{PRODUCT_ID}} / {{WAREHOUSE_ID}} placeholders with real ids."""
    if value == "{{PRODUCT_ID}}":
        return product_id
    if value == "{{WAREHOUSE_ID}}":
        return warehouse_id
    return value


def _expected(case):
    exp = case["expected_status"]
    return exp if isinstance(exp, list) else [exp]


def _build(case, product_id, warehouse_id):
    """Start from the valid base request and change ONLY the field under test."""
    base = DATA["base_requests"][case["operation"]]
    path_params = {k: _fill(v, product_id, warehouse_id) for k, v in base["path_params"].items()}
    query = {k: _fill(v, product_id, warehouse_id) for k, v in base["query"].items()}
    body = {k: _fill(v, product_id, warehouse_id) for k, v in base["body"].items()}
    target = {"path": path_params, "query": query, "body": body}[case["location"]]
    if case["omit_field"]:
        target.pop(case["field"], None)
    else:
        target[case["field"]] = _fill(case["value"], product_id, warehouse_id)
    path = base["path"]
    for name, value in path_params.items():
        path = path.replace("{" + name + "}", str(value))
    return base["method"], path, query, body


@pytest.mark.parametrize("case", _params())
def test_generated_case(case, api, fresh_product, warehouse_id):
    method, path, query, body = _build(case, fresh_product, warehouse_id)
    is_movement = case["operation"] == "createStockMovement"

    # A valid dispatch needs stock first: receive |qty| so the dispatch itself is allowed (BR-2).
    qty = body.get("qty")
    if is_movement and case["valid"] and isinstance(qty, (int, float)) and qty < 0 \
            and body.get("product_id") == fresh_product:
        assert api.move(fresh_product, warehouse_id, abs(qty), "setup receipt").status_code == 200

    if is_movement:
        stock_before = api.stock(fresh_product, warehouse_id)
        history_before = len(api.movements(fresh_product))

    resp = api.request(method, path, params=query or None, json=body if method == "POST" else None)

    # 1. Contract
    assert resp.status_code in _expected(case), (
        f"{case['id']}: sent {case['field']}={case['value']!r}, expected {case['expected_status']}, "
        f"got {resp.status_code}: {resp.text[:200]}")

    # 2. Read-back of the shared record (only meaningful for the product we own)
    if is_movement:
        stock_after = api.stock(fresh_product, warehouse_id)
        history_after = len(api.movements(fresh_product))
        touches_our_product = body.get("product_id") == fresh_product and \
            body.get("warehouse_id") == warehouse_id
        if resp.status_code == 200 and touches_our_product:
            assert stock_after == pytest.approx(stock_before + float(body["qty"])), "stock changed by wrong amount"
            assert history_after == history_before + 1, "accepted request must add exactly one history row"
        else:
            assert stock_after == stock_before, "rejected request changed the stock"
            assert history_after == history_before, "rejected request wrote a history row"
