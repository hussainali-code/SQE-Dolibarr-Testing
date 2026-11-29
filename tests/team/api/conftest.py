"""
Shared helpers and fixtures for the API / integration tests.

Every test that changes stock gets its OWN new product (fresh_product), so tests
do not depend on each other or on run order, and the seeded SQE-CBL-05 balance used
by the E2E tests is not touched. Stock is always read back from the API after
an action (shared record = stock of product X in warehouse W).
"""
import json
import os
import subprocess

import pytest

from apihelpers import Api, BASE_URL, ROOT, load_env  # noqa: E402,F401

GENERATED = ROOT / "tests" / "team" / "data-generator" / "generated-test-cases.json"
DB_CONTAINER = os.environ.get("DOLI_DB_CONTAINER", "sqe_dolibarr_db")


@pytest.fixture(scope="session")
def api():
    key = os.environ.get("DOLAPIKEY")
    if not key:
        pytest.exit("DOLAPIKEY missing: run scripts/setup.sh and scripts/seed.sh first", returncode=2)
    return Api(key)


@pytest.fixture(scope="session")
def api_operator():
    key = os.environ.get("DOLAPIKEY_OPERATOR")
    if not key:
        pytest.skip("DOLAPIKEY_OPERATOR missing: run scripts/setup.sh")
    return Api(key)


@pytest.fixture(scope="session")
def warehouse_id():
    return int(os.environ["WAREHOUSE_ID"])


@pytest.fixture(scope="session")
def seeded_product_id():
    return int(os.environ["PRODUCT_ID"])


@pytest.fixture
def fresh_product(api):
    """A brand-new product with no stock anywhere (state EMPTY)."""
    return api.new_product()


@pytest.fixture(scope="session")
def generated():
    with open(GENERATED, encoding="utf-8") as f:
        return json.load(f)


def set_negative_stock_allowed(allowed):
    """Change the Dolibarr setting STOCK_ALLOW_NEGATIVE_TRANSFER in the test database."""
    value = "1" if allowed else "0"
    sql = ("UPDATE llx_const SET value='%s' WHERE name='STOCK_ALLOW_NEGATIVE_TRANSFER'" % value)
    subprocess.run(["docker", "exec", DB_CONTAINER, "mysql", "-udolibarr", "-pdolibarr123",
                    "dolibarr", "-e", sql], check=True, capture_output=True)


@pytest.fixture
def negative_stock_allowed():
    """Temporarily allow negative stock (decision table rows R4/R5), always restored."""
    set_negative_stock_allowed(True)
    yield
    set_negative_stock_allowed(False)
