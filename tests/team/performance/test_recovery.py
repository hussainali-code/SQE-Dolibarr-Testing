"""
REC-01 / REC-02 — controlled failure-and-recovery tests for the state-changing operation
POST /stockmovements (WF1 receipt).

The dependency that fails is the database container `sqe_dolibarr_db`:
  REC-01  DB unavailable BEFORE the write  -> `docker stop` (connection refused)
  REC-02  DB hangs DURING the write        -> `docker pause` (client times out)
For each: check the persisted state after the failure, restore the DB, retry correctly,
and assert the expected final state with no duplicate movement records.

These tests stop the database, so they are NOT part of the normal `python -m pytest` run.
Run them on purpose:   python -m pytest tests/team/performance -v
"""
import subprocess
import time
import uuid

import pytest
import requests

from apihelpers import Api, BASE_URL, load_env

DB = "sqe_dolibarr_db"


def docker(*args):
    subprocess.run(["docker", *args], check=True, capture_output=True)


def wait_until_api_healthy(api, timeout=90):
    """Restore step: wait until MariaDB answers and the API can read again."""
    deadline = time.time() + timeout
    while time.time() < deadline:
        try:
            if api.get("/stockmovements", params={"limit": 1}).status_code == 200:
                return
        except requests.RequestException:
            pass
        time.sleep(1)
    pytest.fail("API did not recover after the database was restored")


def rows_with_label(api, product, label):
    return [r for r in api.movements(product) if r["label"] == label]


@pytest.fixture(scope="module")
def api():
    env = load_env()
    return Api(env["DOLAPIKEY"])


@pytest.fixture
def stocked_product(api):
    """New product with 30 units in the warehouse (known starting state)."""
    wh = int(load_env()["WAREHOUSE_ID"])
    p = api.new_product()
    assert api.move(p, wh, 30, "REC setup").status_code == 200
    return p, wh


@pytest.fixture(autouse=True)
def always_restore_db():
    """Whatever happens in the test, the DB is running again afterwards."""
    yield
    subprocess.run(["docker", "unpause", DB], capture_output=True)
    subprocess.run(["docker", "start", DB], capture_output=True)


def test_REC01_db_down_before_write_then_retry(api, stocked_product):
    product, wh = stocked_product
    label = f"REC-01 {uuid.uuid4().hex[:6]}"

    # 1. Dependency becomes unavailable before the write
    docker("stop", DB)
    resp = api.move(product, wh, 5, label)
    print(f"\nDuring outage: HTTP {resp.status_code} {resp.text[:80]!r}")
    assert not (resp.status_code == 200 and resp.text.strip().isdigit()), \
        "a write cannot succeed while the database is down"

    # 2. Restore the dependency
    docker("start", DB)
    wait_until_api_healthy(api)

    # 3. Persisted state after the failure: nothing was written
    assert api.stock(product, wh) == 30, "failed request must not change the stock"
    assert rows_with_label(api, product, label) == [], "failed request must not leave a history row"

    # 4. Retry and check the final state: +5 exactly once
    assert api.move(product, wh, 5, label).status_code == 200
    assert api.stock(product, wh) == 35
    assert len(rows_with_label(api, product, label)) == 1, "no duplicate movement after retry"


@pytest.mark.xfail(reason="D-12: during a DB outage the API answers 202 Accepted (HTML page) "
                          "instead of 503", strict=True)
def test_REC01b_db_down_returns_503(api, stocked_product):
    product, wh = stocked_product
    docker("stop", DB)
    status = api.move(product, wh, 5, "REC-01b").status_code
    docker("start", DB)
    wait_until_api_healthy(api)
    assert status == 503


def test_REC02_db_hangs_during_write_safe_retry(api, stocked_product):
    """The client times out, but the write may still commit later. A safe client reads back
    before retrying; then there is exactly one movement and the balance is 35."""
    product, wh = stocked_product
    label = f"REC-02 {uuid.uuid4().hex[:6]}"

    docker("pause", DB)
    try:
        requests.post(f"{BASE_URL}/stockmovements", headers=api.headers, timeout=5,
                      json={"product_id": product, "warehouse_id": wh, "qty": 5, "movementlabel": label})
        pytest.fail("request should not complete while the database is frozen")
    except requests.Timeout:
        print("\nClient timed out while DB was frozen (outcome unknown to the client)")
    docker("unpause", DB)
    wait_until_api_healthy(api)
    time.sleep(2)                       # let the pending PHP request finish

    # Read back: did the write commit after the client gave up?
    committed = rows_with_label(api, product, label)
    print(f"After restore: {len(committed)} row(s) with the label, stock={api.stock(product, wh)}")
    if not committed:                   # only retry when the read-back proves nothing was written
        assert api.move(product, wh, 5, label).status_code == 200

    assert api.stock(product, wh) == 35
    assert len(rows_with_label(api, product, label)) == 1, "exactly one movement, no duplicate"


@pytest.mark.xfail(reason="D-13: no idempotency key — a blind retry after a timeout creates a "
                          "duplicate movement (+5 twice)", strict=True)
def test_REC02b_blind_retry_after_timeout_creates_no_duplicate(api, stocked_product):
    product, wh = stocked_product
    label = f"REC-02b {uuid.uuid4().hex[:6]}"
    docker("pause", DB)
    with pytest.raises(requests.Timeout):
        requests.post(f"{BASE_URL}/stockmovements", headers=api.headers, timeout=5,
                      json={"product_id": product, "warehouse_id": wh, "qty": 5, "movementlabel": label})
    docker("unpause", DB)
    wait_until_api_healthy(api)
    api.move(product, wh, 5, label)     # naive client: retries without reading back
    time.sleep(2)
    assert len(rows_with_label(api, product, label)) == 1
    assert api.stock(product, wh) == 35
