// k6 load test — operation under test: POST /api/index.php/stockmovements (WF1 receipt, qty 1)
//
// Why this operation: it is the state-changing step of both workflows (a dispatch is the same
// call with a negative qty), it writes 3 tables in one DB transaction (llx_stock_mouvement,
// llx_product_stock, llx_product) and concurrent users lock the same stock row.
//
// Limits (decided BEFORE testing — test plan EC-3, risk R08):
//   * p95 <= 500 ms   : the user waits for this call after pressing Save; ~0.5 s for the server
//                       leaves room for page rendering inside the 1 s "flow not interrupted" limit.
//                       Same limit for 1 and 5 users, so any slowdown from row locking shows up.
//   * < 1 % unexpected failures : a lost stock write is a data error, so failures must be rare.
//     "Unexpected" = anything but HTTP 200 with a numeric movement id (all requests are valid).
//
// Workload: VUS users (1 or 5), each: POST, then 1 s think time (a clerk saving one line).
//   ramp-up 10 s -> hold HOLD (default 60 s) -> ramp-down 5 s.
//   Only requests sent during the HOLD phase are tagged phase=steady and checked by thresholds.
//
// Run (via scripts below):  VUS=1 LABEL=1vu-run1 bash tests/team/performance/k6-run.sh
import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate, Counter } from 'k6/metrics';
import exec from 'k6/execution';

const BASE = __ENV.BASE_URL || 'http://localhost:8080';
const KEY = __ENV.DOLAPIKEY;
const WAREHOUSE = Number(__ENV.WAREHOUSE_ID || 1);
const VUS = Number(__ENV.VUS || 1);
const RAMP_S = 10;
const HOLD_S = Number(__ENV.HOLD_S || 60);
const LABEL = __ENV.LABEL || `${VUS}vu`;

const unexpectedFailures = new Rate('unexpected_failures');
const lostWrites = new Counter('lost_writes');   // history rows whose qty is missing from the balance (D-09)
const HEADERS = { DOLAPIKEY: KEY, 'Content-Type': 'application/json', Accept: 'application/json' };

export const options = {
  scenarios: {
    load: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: `${RAMP_S}s`, target: VUS },
        { duration: `${HOLD_S}s`, target: VUS },
        { duration: '5s', target: 0 },
      ],
      gracefulRampDown: '5s',
    },
  },
  thresholds: {
    'http_req_duration{name:PostStockMovement,phase:steady}': ['p(95)<=500'],
    'unexpected_failures{phase:steady}': ['rate<0.01'],
    // data integrity after load: stock balance must equal the sum of recorded movements
    lost_writes: ['count==0'],
  },
  summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'max', 'count'],
};

// Same starting data for every run: a brand-new product with zero stock.
export function setup() {
  const ref = `K6-${LABEL}-${Date.now()}`;
  const res = http.post(`${BASE}/api/index.php/products`,
    JSON.stringify({ ref, label: `k6 ${LABEL}`, type: 0, status: 1, status_buy: 1 }),
    { headers: HEADERS, tags: { name: 'setup' } });
  if (res.status !== 200) throw new Error(`setup failed: ${res.status} ${res.body}`);
  return { productId: Number(res.json()) };
}

export default function (data) {
  const elapsed = exec.instance.currentTestRunDuration / 1000;
  const phase = elapsed >= RAMP_S && elapsed < RAMP_S + HOLD_S ? 'steady' : 'ramp';

  const res = http.post(`${BASE}/api/index.php/stockmovements`,
    JSON.stringify({ product_id: data.productId, warehouse_id: WAREHOUSE, qty: 1,
      movementlabel: `k6 ${LABEL} vu${__VU} it${__ITER}` }),
    { headers: HEADERS, tags: { name: 'PostStockMovement', phase } });

  const ok = check(res, {
    'status is 200': (r) => r.status === 200,
    'returns movement id': (r) => /^\d+$/.test(String(r.body).trim()),
  });
  unexpectedFailures.add(!ok, { phase });
  sleep(1);
}

// Read-back after the run (integrity check): the balance must equal the sum of all movements
// recorded for the product. A difference means concurrent writes were lost (defect D-09).
export function teardown(data) {
  const p = http.get(`${BASE}/api/index.php/products/${data.productId}`, { headers: HEADERS, tags: { name: 'teardown' } });
  const h = http.get(`${BASE}/api/index.php/stockmovements?sqlfilters=(t.fk_product:=:${data.productId})&limit=100000`,
    { headers: HEADERS, tags: { name: 'teardown' } });
  const stock = Number(p.json('stock_reel') || 0);
  const rows = h.status === 200 ? h.json() : [];
  const history = rows.reduce((s, r) => s + Number(r.qty), 0);
  lostWrites.add(history - stock);
  console.log(`read-back: product ${data.productId} history rows=${rows.length} sum(qty)=${history} stock_reel=${stock} lost=${history - stock}`);
}

export function handleSummary(data) {
  const m = data.metrics;
  const steady = m['http_req_duration{name:PostStockMovement,phase:steady}'];
  const fails = m['unexpected_failures{phase:steady}'];
  const reqs = m.http_reqs;
  const okCount = m.checks ? m.checks.values.passes / 2 : 0;
  const line = {
    label: LABEL, vus: VUS, hold_s: HOLD_S,
    p95_ms: steady ? Number(steady.values['p(95)'].toFixed(1)) : null,
    median_ms: steady ? Number(steady.values.med.toFixed(1)) : null,
    steady_requests: steady ? steady.values.count : 0,
    req_per_s_steady: steady ? Number((steady.values.count / HOLD_S).toFixed(2)) : 0,
    req_per_s_total: Number(reqs.values.rate.toFixed(2)),
    unexpected_failure_pct: fails ? Number((fails.values.rate * 100).toFixed(2)) : 0,
    successful_writes: okCount,
    lost_writes: m.lost_writes ? m.lost_writes.values.count : 0,
    p95_limit_ms: 500, failure_limit_pct: 1,
    thresholds_passed: Object.values(data.metrics).every((x) => !x.thresholds ||
      Object.values(x.thresholds).every((t) => t.ok)),
  };
  const text = `\n=== k6 ${LABEL} ===\n` + Object.entries(line).map(([k, v]) => `  ${k}: ${v}`).join('\n') + '\n';
  return {
    stdout: text,
    [`/out/k6-${LABEL}-summary.json`]: JSON.stringify({ result: line, raw: data }, null, 2),
  };
}
