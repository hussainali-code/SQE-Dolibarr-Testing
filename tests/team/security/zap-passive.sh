#!/bin/bash
# ============================================================
#  zap-passive.sh — OWASP ZAP PASSIVE scan while the Playwright tests
#  run both workflows (UC1 receive, UC2 dispatch) and the access matrix.
#
#  * ZAP runs headless in Docker as an intercepting proxy on :8090.
#  * No spider and no active scan are started: ZAP only inspects the traffic
#    our own tests generate (passive mode, as required by the brief).
#  * ZAP sits on the Docker network, so the browser uses the container name
#    http://sqe_dolibarr_web as base URL (the proxy resolves it).
#
#  Usage (from repo root, Dolibarr running + setup.sh + seed.sh done):
#      bash tests/team/security/zap-passive.sh
#  Output: build/logs/zap-report.html, build/logs/zap-alerts.json,
#          tests/team/security/zap-report.html (copy kept in git)
# ============================================================
set -e
ROOT="$(cd "$(dirname "$0")/../../.." && pwd)"
ZAP=http://localhost:8090
NET=$(docker inspect sqe_dolibarr_web -f '{{range $k,$v := .NetworkSettings.Networks}}{{$k}}{{end}}')
PY=$(command -v python3 || command -v python)
mkdir -p "$ROOT/build/logs"

echo "[1/5] Starting ZAP (daemon, passive only) on network $NET ..."
docker rm -f sqe_zap >/dev/null 2>&1 || true
docker run -d --name sqe_zap --network "$NET" -p 8090:8090 ghcr.io/zaproxy/zaproxy:stable \
  zap.sh -daemon -host 0.0.0.0 -port 8090 \
  -config api.disablekey=true -config api.addrs.addr.name=.* -config api.addrs.addr.regex=true \
  >/dev/null

echo "[2/5] Waiting for ZAP API ..."
for i in $(seq 1 60); do
  curl -sf "$ZAP/JSON/core/view/version/" >/dev/null && break
  sleep 3
done
echo "      ZAP $(curl -s "$ZAP/JSON/core/view/version/")"

echo "[3/5] Running Playwright through ZAP (UC1-UC4, access matrix) ..."
cd "$ROOT/tests/team/e2e"
DOLI_BASE_URL=http://sqe_dolibarr_web ZAP_PROXY=$ZAP \
  npx playwright test uc1-receive.spec.js uc2-dispatch.spec.js uc3-transfer.spec.js uc4-history.spec.js access-matrix.spec.js --reporter=line || true
cd "$ROOT"

echo "[4/5] Waiting for the passive scanner to finish ..."
for i in $(seq 1 60); do
  LEFT=$(curl -s "$ZAP/JSON/pscan/view/recordsToScan/" | "$PY" -c "import sys,json;print(json.load(sys.stdin)['recordsToScan'])")
  [ "$LEFT" = "0" ] && break
  sleep 2
done

echo "[5/5] Saving reports ..."
curl -s "$ZAP/OTHER/core/other/htmlreport/" -o "$ROOT/build/logs/zap-report.html"
curl -s "$ZAP/JSON/core/view/alerts/?baseurl=http://sqe_dolibarr_web" -o "$ROOT/build/logs/zap-alerts.json"
cp "$ROOT/build/logs/zap-report.html" "$ROOT/tests/team/security/zap-report.html"
"$PY" - "$ROOT/build/logs/zap-alerts.json" <<'EOF'
import json, sys, collections
alerts = json.load(open(sys.argv[1], encoding="utf-8"))["alerts"]
groups = collections.OrderedDict()
for a in sorted(alerts, key=lambda a: ["High", "Medium", "Low", "Informational"].index(a["risk"])):
    groups.setdefault((a["risk"], a["alert"], a.get("cweid")), []).append(a)
print(f"\n{len(alerts)} alert instances, {len(groups)} distinct alerts:")
for (risk, name, cwe), items in groups.items():
    print(f"  [{risk}] {name} (CWE-{cwe}) x{len(items)}  e.g. {items[0]['url'][:70]}  {items[0].get('evidence','')[:60]}")
EOF
docker rm -f sqe_zap >/dev/null
echo "Done: build/logs/zap-report.html"
