#!/bin/bash
# ============================================================
#  k6-run.sh — run stock-load.js with Grafana k6 OSS (Docker image grafana/k6:2.4.0, pinned)
#  so every machine uses the same k6 build. k6 joins the Dolibarr Docker network.
#
#  Usage (repo root):
#     VUS=1 LABEL=1vu-run1 bash tests/team/performance/k6-run.sh
#     VUS=1 LABEL=1vu-run2 bash tests/team/performance/k6-run.sh
#     VUS=5 LABEL=5vu-run1 bash tests/team/performance/k6-run.sh
#     VUS=5 LABEL=5vu-run2 bash tests/team/performance/k6-run.sh
#  Optional: HOLD_S=60 (seconds measured at full load)
#  Output: build/logs/k6-<LABEL>.txt (raw console) + k6-<LABEL>-summary.json
# ============================================================
set -e
ROOT="$(cd "$(dirname "$0")/../../.." && pwd)"
eval "$(tr -d '\r' < "$ROOT/.env")"   # not "source <(...)": macOS bash 3.2 reads nothing from it
VUS="${VUS:-1}"; LABEL="${LABEL:-${VUS}vu}"; HOLD_S="${HOLD_S:-60}"
NET=$(docker inspect sqe_dolibarr_web -f '{{range $k,$v := .NetworkSettings.Networks}}{{$k}}{{end}}')
mkdir -p "$ROOT/build/logs"
OUT="$ROOT/build/logs"
command -v cygpath >/dev/null && OUT="$(cygpath -w "$OUT")"     # Docker Desktop on Windows needs C:\...

echo "k6 run: VUS=$VUS HOLD_S=$HOLD_S LABEL=$LABEL  (machine: $(uname -sm), $(docker info --format '{{.NCPU}} CPU, {{.MemTotal}} B RAM'))"
docker run --rm -i --network "$NET" -v "$OUT:/out" \
  -e BASE_URL=http://sqe_dolibarr_web -e DOLAPIKEY="$DOLAPIKEY" -e WAREHOUSE_ID="$WAREHOUSE_ID" \
  -e VUS="$VUS" -e HOLD_S="$HOLD_S" -e LABEL="$LABEL" \
  grafana/k6:2.4.0 run - < "$ROOT/tests/team/performance/stock-load.js" 2>&1 | tee "$ROOT/build/logs/k6-$LABEL.txt"
