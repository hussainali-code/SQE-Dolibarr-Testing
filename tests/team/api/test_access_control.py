"""
AT-20 … AT-26 — BR-4 / FR-8 access control on the API.

Roles (created by scripts/setup.sh):
  admin    = Stock Manager   (all rights)
  operator = Warehouse Clerk (31 read products, 1001 read stock,
                              1004 read movements, 1005 create movements)
The browser-side access matrix is checked by Playwright (tests/team/e2e).
"""
import pytest

from conftest import Api


def test_AT20_no_api_key_is_rejected(warehouse_id, seeded_product_id):
    anonymous = Api(None)
    assert anonymous.get("/stockmovements").status_code == 401
    assert anonymous.move(seeded_product_id, warehouse_id, 1).status_code == 401


def test_AT21_wrong_api_key_is_rejected(warehouse_id, seeded_product_id):
    intruder = Api("not-a-real-key-123")
    assert intruder.get("/stockmovements").status_code == 401
    assert intruder.move(seeded_product_id, warehouse_id, 1).status_code == 401


def test_AT22_clerk_can_read_movement_history(api_operator):
    """Allowed: clerk has right 1004 Read stock movements."""
    assert api_operator.get("/stockmovements", params={"limit": 5}).status_code == 200


@pytest.mark.xfail(reason="D-02: API checks right 1002 'Create/Modify stocks' (warehouses) instead of "
                          "1005 'Create/modify stock movements', so the clerk gets 403", strict=True)
def test_AT23_clerk_can_create_movement(api, api_operator, fresh_product, warehouse_id):
    """Allowed by BR-4: clerk has right 1005 and the UI lets the clerk do the same action."""
    r = api_operator.move(fresh_product, warehouse_id, 3, "AT-23 clerk receipt")
    assert r.status_code == 200, r.text
    assert api.stock(fresh_product, warehouse_id) == 3


def test_AT23b_denied_clerk_request_changes_nothing(api, api_operator, fresh_product, warehouse_id):
    """Whatever the decision, a refused request must not change the shared record."""
    r = api_operator.move(fresh_product, warehouse_id, 3)
    if r.status_code != 200:
        assert api.stock(fresh_product, warehouse_id) == 0
        assert api.movements(fresh_product) == []


def test_AT24_clerk_cannot_create_warehouse(api_operator):
    """Denied: clerk lacks right 1002."""
    r = api_operator.post("/warehouses", {"ref": "WH-CLERK", "label": "should not exist", "statut": 1})
    assert r.status_code == 403


def test_AT25_clerk_cannot_delete_product(api_operator, fresh_product):
    """Denied: clerk only has read on products."""
    assert api_operator.delete(f"/products/{fresh_product}").status_code == 403


def test_AT26_manager_can_create_and_delete_warehouse(api):
    """Allowed: Stock Manager has all stock rights."""
    created = api.post("/warehouses", {"ref": "WH-AT26", "label": "AT-26 temp", "statut": 1})
    assert created.status_code == 200, created.text
    assert api.delete(f"/warehouses/{created.json()}").status_code == 200
