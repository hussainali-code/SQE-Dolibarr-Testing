# Hand-calculated Cyclomatic Complexity — `StockMovements::post()`

**Owner:** 24i-3029 · **File:** `htdocs/product/stock/class/api_stockmovements.class.php:176-209` (baseline 697bf019)
**Why this function:** it is the API entry point of both workflows and contains business rules BR-4 (permission)
and FR-04 (qty ≠ 0) plus the type normalisation; it is small enough to draw the full CFG by hand.

> ⚠️ **24i-3029: redraw this CFG yourself on paper (or draw.io) and recount** — the viva asks you to explain it.
> Hand-drawn control-flow graph (24i-3029): ![CFG of post()](cfg-post.jpeg) — SonarQube value for the file: see [sonarqube-report.md](sonarqube-report.md) and `../evidence/m1/11-sonar-file-complexity.png`.

## 1. Source (decision points marked)

```php
public function post($product_id, $warehouse_id, $qty, $type = 2, ...)
{
    if (!DolibarrApiAccess::$user->hasRight('stock', 'creer')) {   // D1
        throw new RestException(403);
    }
    if ($qty == 0) {                                                 // D2
        throw new RestException(503, "...quantity of 0 is not possible");
    }
    if ($type == 1 && $qty >= 0) {                                   // D3 (type==1)  D4 (qty>=0)
        $type = 0;
    }
    if ($type == 2 && $qty >= 0) {                                   // D5 (type==2)  D6 (qty>=0)
        $type = 3;
    }
    require_once ...;
    $eatBy   = empty($dluo)  ? '' : dol_stringtotime($dluo);         // D7
    $sellBy  = empty($dlc)   ? '' : dol_stringtotime($dlc);          // D8
    $dateMvt = empty($datem) ? '' : dol_stringtotime($datem);        // D9
    $this->stockmovement->setOrigin($origin_type, $origin_id);
    if ($this->stockmovement->_create(...) <= 0) {                   // D10
        $errormessage = $this->stockmovement->error;
        if (empty($errormessage)) {                                  // D11
            $errormessage = implode(',', $this->stockmovement->errors);
        }
        throw new RestException(503, 'Error when create stock movement : '.$errormessage);
    }
    return $this->stockmovement->id;
}
```

## 2. Control-flow graph (compound conditions split into one node per simple condition)

| Node | Content | Edges to |
|---|---|---|
| N1 | entry, test D1 `!hasRight` | N2 (T), N3 (F) |
| N2 | throw 403 | N25 |
| N3 | test D2 `qty == 0` | N4 (T), N5 (F) |
| N4 | throw 503 | N25 |
| N5 | test D3 `type == 1` | N6 (T), N8 (F) |
| N6 | test D4 `qty >= 0` | N7 (T), N8 (F) |
| N7 | `$type = 0` | N8 |
| N8 | test D5 `type == 2` | N9 (T), N11 (F) |
| N9 | test D6 `qty >= 0` | N10 (T), N11 (F) |
| N10 | `$type = 3` | N11 |
| N11 | require; test D7 `empty($dluo)` | N12 (T), N13 (F) |
| N12 | `$eatBy = ''` | N14 |
| N13 | `$eatBy = dol_stringtotime($dluo)` | N14 |
| N14 | test D8 `empty($dlc)` | N15 (T), N16 (F) |
| N15 / N16 | `$sellBy = ''` / `= dol_stringtotime($dlc)` | N17 |
| N17 | test D9 `empty($datem)` | N18 (T), N19 (F) |
| N18 / N19 | `$dateMvt = ''` / `= dol_stringtotime(...)` | N20 |
| N20 | setOrigin; test D10 `_create() <= 0` | N21 (T), N24 (F) |
| N21 | `$errormessage = error`; test D11 `empty($errormessage)` | N22 (T), N23 (F) |
| N22 | `$errormessage = implode(...)` | N23 |
| N23 | throw 503 | N25 |
| N24 | return id | N25 |
| N25 | exit | — |

**Nodes N = 25, Edges E = 35** (out-degrees N1..N24: 2+1+2+1+2+2+1+2+2+1+2+1+1+2+1+1+2+1+1+2+2+1+1+1 = 35)

## 3. Calculation

| Method | Formula | Result |
|---|---|---|
| Graph formula | V(G) = E − N + 2 = 35 − 25 + 2 | **12** |
| Predicate nodes | V(G) = P + 1 = 11 + 1 (D1..D11) | **12** |
| Regions (planar drawing) | 11 bounded regions + 1 outer | **12** |

## 4. Comparison with SonarQube

SonarQube's PHP *Cyclomatic Complexity* counts +1 for the function, +1 per `if`, `elseif`, `for`, `foreach`,
`while`, `case`, `catch`, `?:`, `&&`, `||` → 1 + 6 `if` + 2 `&&` + 3 `?:` = **12** expected.

| Measure | Value |
|---|---|
| Hand-calculated V(G) | 12 |
| SonarQube "Cyclomatic Complexity" | **27** for the whole file `api_stockmovements.class.php` (SonarQube Community shows it per file, not per function — screenshot 11) |
| SonarQube "Cognitive Complexity" | **31** for the same file (different metric: penalises nesting, counts a sequence of `&&` once) |

**Difference.** SonarQube does not list a value for `post()` alone, so the comparison is at file level: the file also
holds the constructor, `get()`, `index()`, `put()`, `delete()`, `_cleanObjectDatas()` and `_validate()`, and `post()`
(12) plus those methods make up the 27. `throw` statements add no decision in either count. Details:
[sonarqube-report.md](sonarqube-report.md#comparison-with-the-hand-calculation).

**Basis paths (12 independent paths) → tests:** 403 (UT-110) · qty 0 (UT-112) · type 1 & qty≥0 (UT-115) ·
type 1 & qty<0 (UT-116) · type 2 & qty≥0 (UT-117) · type 2 & qty<0 (UT-118) · dluo set / dlc set (UT-164) ·
datem set (UT-122) · `_create` fails with `->error` (UT-120) · fails with only `errors[]` (UT-121) · success (UT-113).
