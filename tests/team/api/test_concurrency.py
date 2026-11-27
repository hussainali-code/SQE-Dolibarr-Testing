"""
AT-10 — concurrent receipts on the same product (FR-2, FR-9, risk R02).

N clients send receipts of 1 unit at the same moment. Afterwards the balance must equal the
number of accepted requests AND the sum of the movement history (no lost or extra writes).

Known defect D-09: MouvementStock::_create() reads `reel` with a plain SELECT and writes
`reel = <old> + qty`, so concurrent writers overwrite each other (lost update). The race does
not happen on every run, so the xfail is not strict.
"""
from concurrent.futures import ThreadPoolExecutor

import pytest

CLIENTS = 10
ROUNDS = 3


@pytest.mark.xfail(reason="D-09: lost update under concurrent writes (race in _create())", strict=False)
def test_AT10_concurrent_receipts_keep_balance_consistent(api, fresh_product, warehouse_id):
    def one(i):
        return api.move(fresh_product, warehouse_id, 1, f"AT-10 client {i}").status_code

    accepted = 0
    for _ in range(ROUNDS):
        with ThreadPoolExecutor(max_workers=CLIENTS) as pool:
            accepted += sum(code == 200 for code in pool.map(one, range(CLIENTS)))

    history = api.movements(fresh_product)
    history_sum = sum(float(r["qty"]) for r in history)
    stock = api.stock(fresh_product, warehouse_id)
    print(f"\naccepted={accepted} history_rows={len(history)} history_sum={history_sum} stock={stock}")

    assert len(history) == accepted, "one history row per accepted request"
    assert stock == history_sum == accepted, f"balance {stock} != history {history_sum} (lost writes)"
