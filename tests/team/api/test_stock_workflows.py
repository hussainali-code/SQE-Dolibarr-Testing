"""
AT-01 … AT-09 — Workflow, business-rule and cross-workflow API tests.

WF1 Receive stock  = POST /stockmovements with qty > 0
WF2 Dispatch stock = POST /stockmovements with qty < 0
Shared record      = stock of the product in the warehouse (read back with GET /products/{id}).

Business rules (docs/test-plan/test-basis.md):
  BR-2  reject dispatch when  C1 qty<0  AND  C2 negative stock disabled  AND  NOT C3 stock >= |qty|
  BR-3  states EMPTY / IN_STOCK; NEGATIVE must not be reachable while negative stock is disabled
"""
import pytest

D01 = ("D-01: when the product has no stock row in the warehouse (never stocked, or emptied "
       "to exactly 0) Dolibarr skips the 'not enough stock' check and the dispatch is accepted")


def _receive(api, product, wh, qty):
    r = api.move(product, wh, qty, "AT setup receipt")
    assert r.status_code == 200, r.text


# ─────────────────────────────── WF1 Receive ──────────────────────────────────
def test_AT01_receipt_increases_stock_by_qty(api, fresh_product, warehouse_id):
    """FR-1, FR-2: start at 0, receive 30 -> movement id returned, balance 30."""
    assert api.stock(fresh_product, warehouse_id) == 0
    r = api.move(fresh_product, warehouse_id, 30, "AT-01 receipt")
    assert r.status_code == 200
    assert isinstance(r.json(), int) and r.json() > 0, "API must return the new movement id"
    assert api.stock(fresh_product, warehouse_id) == 30
    assert api.total_stock(fresh_product) == 30


def test_AT02_receipt_is_logged_in_history(api, fresh_product, warehouse_id):
    """FR-3: the history row holds product, warehouse, qty, increase type, label, date, author."""
    movement_id = api.move(fresh_product, warehouse_id, 30, "AT-02 audit").json()
    rows = api.movements(fresh_product)
    assert len(rows) == 1
    row = rows[0]
    assert int(row["id"]) == movement_id
    assert int(row["product_id"]) == fresh_product
    assert int(row["warehouse_id"]) == warehouse_id
    assert float(row["qty"]) == 30
    assert int(row["type"]) == 3, "type 3 = stock increase"
    assert row["label"] == "AT-02 audit"
    assert int(row["datem"]) > 0, "movement must be timestamped"
    assert int(row["fk_user_author"]) > 0, "movement must record who made it"


# ─────────────────────────────── WF2 Dispatch ─────────────────────────────────
def test_AT03_dispatch_decreases_stock_and_is_logged(api, fresh_product, warehouse_id):
    """FR-5, FR-3 + cross-workflow: dispatch reads the balance created by WF1 (30 -> 18)."""
    _receive(api, fresh_product, warehouse_id, 30)
    r = api.move(fresh_product, warehouse_id, -12, "AT-03 dispatch")
    assert r.status_code == 200
    assert api.stock(fresh_product, warehouse_id) == 18
    latest = api.movements(fresh_product)[0]
    assert float(latest["qty"]) == -12
    assert int(latest["type"]) == 2, "type 2 = stock decrease"


def test_AT04_over_dispatch_rejected_and_balance_kept(api, fresh_product, warehouse_id):
    """FR-6, FR-7 (main scenario): balance 18, dispatch 19 (= balance + 1) -> rejected, still 18, no history row."""
    _receive(api, fresh_product, warehouse_id, 30)
    _receive(api, fresh_product, warehouse_id, -12)
    history_before = len(api.movements(fresh_product))

    r = api.move(fresh_product, warehouse_id, -19, "AT-04 over-dispatch")

    assert r.status_code >= 400, "over-dispatch must be rejected"
    assert "enough stock" in r.text.lower(), f"message must say what is wrong, got: {r.text[:200]}"
    assert api.stock(fresh_product, warehouse_id) == 18, "balance must be unchanged after rejection"
    assert len(api.movements(fresh_product)) == history_before, "no history row for a rejected dispatch"


@pytest.mark.xfail(reason="D-03: business-rule rejection answered with 503 (server error) instead of 409",
                   strict=True)
def test_AT04b_over_dispatch_uses_client_error_status(api, fresh_product, warehouse_id):
    """API contract (assumption A2): a business-rule rejection is the client's fault -> 409."""
    _receive(api, fresh_product, warehouse_id, 18)
    assert api.move(fresh_product, warehouse_id, -19).status_code == 409


# ─────────────────────── BR-2 boundary (generated offsets) ────────────────────
def _br2_cases():
    from test_generated_inputs import DATA
    return [pytest.param(c, id=c["id"]) for c in DATA["business_rule_cases"]]


@pytest.mark.parametrize("case", _br2_cases())
def test_AT05_dispatch_boundary_around_balance(case, api, fresh_product, warehouse_id):
    """3-point BVA on BR-2: dispatch balance-1, balance, balance+1 (offsets come from the generator)."""
    balance = 18
    _receive(api, fresh_product, warehouse_id, balance)
    qty = balance + case["dispatch_offset_from_balance"]

    r = api.move(fresh_product, warehouse_id, -qty, f"AT-05 {case['id']}")

    if case["valid"]:
        assert r.status_code == 200
        assert api.stock(fresh_product, warehouse_id) == balance - qty
    else:
        assert r.status_code >= 400
        assert api.stock(fresh_product, warehouse_id) == balance


# ─────────────────────────── BR-2 decision table ──────────────────────────────
@pytest.mark.parametrize("rule,qty,expect_ok", [
    ("R1 receipt (C1=F)", +12, True),
    ("R2 C1=T C2=T C3=T", -12, True),
    ("R3 C1=T C2=T C3=F", -19, False),
])
def test_AT06_decision_table_negative_disabled(rule, qty, expect_ok, api, fresh_product, warehouse_id):
    """BR-2 rows with negative stock DISABLED (C2 = true). Starting balance 18."""
    _receive(api, fresh_product, warehouse_id, 18)
    r = api.move(fresh_product, warehouse_id, qty, f"AT-06 {rule}")
    assert (r.status_code == 200) is expect_ok, f"{rule}: got {r.status_code} {r.text[:150]}"
    assert api.stock(fresh_product, warehouse_id) == (18 + qty if expect_ok else 18)


@pytest.mark.parametrize("rule,qty", [
    ("R4 C1=T C2=F C3=T", -12),
    ("R5 C1=T C2=F C3=F", -19),
])
def test_AT06_decision_table_negative_allowed(rule, qty, negative_stock_allowed, api,
                                              fresh_product, warehouse_id):
    """BR-2 rows with negative stock ALLOWED (C2 = false): every dispatch is accepted."""
    _receive(api, fresh_product, warehouse_id, 18)
    r = api.move(fresh_product, warehouse_id, qty, f"AT-06 {rule}")
    assert r.status_code == 200, r.text
    assert api.stock(fresh_product, warehouse_id) == 18 + qty


# ─────────────────────────── BR-3 state transitions ───────────────────────────
def test_AT07_allowed_transitions(api, fresh_product, warehouse_id):
    """EMPTY -receipt-> IN_STOCK -receipt-> IN_STOCK -partial-> IN_STOCK -exact-> EMPTY."""
    steps = [(+30, 30), (+5, 35), (-12, 23), (-23, 0)]
    for qty, expected_balance in steps:
        assert api.move(fresh_product, warehouse_id, qty, "AT-07").status_code == 200
        assert api.stock(fresh_product, warehouse_id) == expected_balance


def test_AT07_disallowed_in_stock_to_negative(api, fresh_product, warehouse_id):
    """IN_STOCK -over-dispatch-> rejected, stays IN_STOCK."""
    _receive(api, fresh_product, warehouse_id, 18)
    assert api.move(fresh_product, warehouse_id, -19).status_code >= 400
    assert api.stock(fresh_product, warehouse_id) == 18


@pytest.mark.xfail(reason=D01, strict=True)
def test_AT07_disallowed_empty_never_stocked_to_negative(api, fresh_product, warehouse_id):
    """EMPTY (never stocked) -dispatch 1-> must be rejected and stay at 0."""
    r = api.move(fresh_product, warehouse_id, -1, "AT-07 empty")
    assert r.status_code >= 400
    assert api.stock(fresh_product, warehouse_id) == 0


@pytest.mark.xfail(reason=D01, strict=True)
def test_AT07_disallowed_emptied_to_negative(api, fresh_product, warehouse_id):
    """IN_STOCK -dispatch all-> EMPTY -dispatch 1-> must be rejected and stay at 0."""
    _receive(api, fresh_product, warehouse_id, 18)
    _receive(api, fresh_product, warehouse_id, -18)
    r = api.move(fresh_product, warehouse_id, -1, "AT-07 emptied")
    assert r.status_code >= 400
    assert api.stock(fresh_product, warehouse_id) == 0


# ─────────────────────────── FR-9 repeated requests ───────────────────────────
def test_AT08_repeated_identical_request_creates_one_record_each(api, fresh_product, warehouse_id):
    """FR-9: same payload twice -> exactly two rows, two different ids, balance +2q (no lost/extra writes)."""
    first = api.move(fresh_product, warehouse_id, 2, "AT-08 duplicate")
    second = api.move(fresh_product, warehouse_id, 2, "AT-08 duplicate")
    assert first.status_code == second.status_code == 200
    assert first.json() != second.json()
    rows = [r for r in api.movements(fresh_product) if r["label"] == "AT-08 duplicate"]
    assert len(rows) == 2
    assert api.stock(fresh_product, warehouse_id) == 4


def test_AT09_rejected_reference_leaves_shared_record_unchanged(api, fresh_product, warehouse_id):
    """FR-4 cross-check: a movement for a non-existing warehouse must not touch the product's stock."""
    _receive(api, fresh_product, warehouse_id, 5)
    history_before = len(api.movements(fresh_product))
    r = api.move(fresh_product, 999999, 5)
    assert r.status_code >= 400
    assert api.stock(fresh_product, warehouse_id) == 5
    assert api.total_stock(fresh_product) == 5
    assert len(api.movements(fresh_product)) == history_before
