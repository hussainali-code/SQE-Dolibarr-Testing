"""
Small client for the Dolibarr REST API, shared by the API tests (tests/team/api)
and the recovery tests (tests/team/performance).
"""
import os
import uuid
from pathlib import Path

import requests

ROOT = Path(__file__).resolve().parents[3]


def load_env():
    """Read .env (KEY=VALUE) into os.environ without overriding real environment variables."""
    env_file = ROOT / ".env"
    if env_file.exists():
        for line in env_file.read_text(encoding="utf-8").splitlines():
            line = line.strip()
            if line and not line.startswith("#") and "=" in line:
                key, value = line.split("=", 1)
                os.environ.setdefault(key.strip(), value.split("#")[0].strip())
    return os.environ


load_env()
BASE_URL = os.environ.get("DOLI_BASE_URL", "http://localhost:8080").rstrip("/") + "/api/index.php"


class Api:
    """Very small wrapper around requests for the Dolibarr REST API."""

    def __init__(self, api_key):
        self.headers = {"Accept": "application/json"}
        if api_key is not None:
            self.headers["DOLAPIKEY"] = api_key

    def request(self, method, path, **kwargs):
        return requests.request(method, BASE_URL + path, headers=self.headers, timeout=30, **kwargs)

    def get(self, path, **kw):
        return self.request("GET", path, **kw)

    def post(self, path, body):
        return self.request("POST", path, json=body)

    def delete(self, path):
        return self.request("DELETE", path)

    # ---- domain helpers -------------------------------------------------------------
    def move(self, product_id, warehouse_id, qty, label="SQE API test", **extra):
        body = {"product_id": product_id, "warehouse_id": warehouse_id, "qty": qty,
                "movementlabel": label, **extra}
        return self.post("/stockmovements", body)

    def stock(self, product_id, warehouse_id):
        """Real stock of a product in one warehouse (0 when Dolibarr has no stock row)."""
        r = self.get(f"/products/{product_id}", params={"includestockdata": 1})
        assert r.status_code == 200, r.text
        per_wh = r.json().get("stock_warehouse") or {}
        row = per_wh.get(str(warehouse_id))
        return float(row["real"]) if row else 0.0

    def total_stock(self, product_id):
        r = self.get(f"/products/{product_id}")
        return float(r.json().get("stock_reel") or 0)

    def movements(self, product_id):
        """All history rows of a product, newest first."""
        r = self.get("/stockmovements", params={
            "sqlfilters": f"(t.fk_product:=:{int(product_id)})",
            "sortfield": "t.rowid", "sortorder": "DESC", "limit": 1000})
        if r.status_code == 404:          # Dolibarr answers 404 for an empty list
            return []
        assert r.status_code == 200, r.text
        return r.json()

    def new_product(self):
        ref = "SQE-" + uuid.uuid4().hex[:8].upper()
        r = self.post("/products", {"ref": ref, "label": f"API test {ref}", "type": 0,
                                    "status": 1, "status_buy": 1})
        assert r.status_code == 200, r.text
        return int(r.json())
