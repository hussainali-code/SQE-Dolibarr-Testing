#!/usr/bin/env python3
"""
Test-data generator for the Dolibarr stock API.

Reads an OpenAPI 3 spec (openapi-spec.json) and, for EVERY input of every
operation (path/query parameters and JSON body properties), produces:

  * Equivalence Partitioning (EP) classes  - one representative value per
    valid partition and one per invalid partition;
  * 3-point Boundary Value Analysis (BVA)  - just below, exactly at and just
    above every limit (minimum, maximum, excluded value, maxLength).

Each generated case changes ONE input only; every other input keeps the valid
"example" value from the spec. So an invalid case contains exactly one invalid
value (rule from the project brief).

The API tests (tests/team/api) read the JSON this script writes, so a change in
the spec changes the tests after regeneration.

Usage
    python generator.py                         # spec -> generated-test-cases.json
    python generator.py --spec other.json --out other-cases.json
    python generator.py --diff old-cases.json new-cases.json   # show effect of a spec change

Only the Python standard library is used.
"""
import argparse
import json
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
DEFAULT_SPEC = HERE / "openapi-spec.json"
DEFAULT_OUT = HERE / "generated-test-cases.json"

HTTP_METHODS = ("get", "post", "put", "patch", "delete")


# --------------------------------------------------------------------------- spec reading
def load_spec(path):
    with open(path, encoding="utf-8") as f:
        return json.load(f)


def resolve_ref(spec, schema):
    """Follow a local '$ref' such as '#/components/schemas/StockMovementCreate'."""
    while "$ref" in schema:
        node = spec
        for part in schema["$ref"].lstrip("#/").split("/"):
            node = node[part]
        schema = node
    return schema


def collect_inputs(spec):
    """
    Return a list of inputs. Each input is a dict:
      {operation, method, path, location (path/query/body), name, schema, required}
    """
    inputs = []
    for path, path_item in spec.get("paths", {}).items():
        for method in HTTP_METHODS:
            op = path_item.get(method)
            if not op:
                continue
            op_id = op.get("operationId", f"{method}_{path}")
            for param in op.get("parameters", []):
                inputs.append({
                    "operation": op_id, "method": method.upper(), "path": path,
                    "location": param["in"], "name": param["name"],
                    "schema": resolve_ref(spec, param.get("schema", {})),
                    "required": bool(param.get("required", False)),
                })
            body = op.get("requestBody", {}).get("content", {}).get("application/json")
            if body:
                body_schema = resolve_ref(spec, body["schema"])
                required = set(body_schema.get("required", []))
                for name, prop in body_schema.get("properties", {}).items():
                    inputs.append({
                        "operation": op_id, "method": method.upper(), "path": path,
                        "location": "body", "name": name,
                        "schema": resolve_ref(spec, prop),
                        "required": name in required,
                    })
    return inputs


# --------------------------------------------------------------------------- validity oracle
def violated_constraint(schema, value, present=True):
    """
    Return None if `value` satisfies `schema`, otherwise the name of the first
    constraint it breaks ("required", "type", "minimum", "maximum", "excluded",
    "multipleOf", "enum", "maxLength", "minLength").
    """
    if not present:
        return None
    if isinstance(value, str) and value.startswith("{{"):
        return None          # placeholder such as {{PRODUCT_ID}}: the test fills in a real seeded id
    t = schema.get("type")
    if t in ("integer", "number"):
        if isinstance(value, bool) or not isinstance(value, (int, float)):
            return "type"
        if t == "integer" and value != int(value):
            return "type"
        if "enum" in schema and value not in schema["enum"]:
            return "enum"
        if "minimum" in schema and value < schema["minimum"]:
            return "minimum"
        if "maximum" in schema and value > schema["maximum"]:
            return "maximum"
        if value in schema.get("x-excluded-values", []):
            return "excluded"
        step = schema.get("multipleOf")
        if step and (value / step) != int(value / step):
            return "multipleOf"
        return None
    if t == "string":
        if not isinstance(value, str):
            return "type"
        if "enum" in schema and value not in schema["enum"]:
            return "enum"
        if "maxLength" in schema and len(value) > schema["maxLength"]:
            return "maxLength"
        if "minLength" in schema and len(value) < schema["minLength"]:
            return "minLength"
        return None
    return None


# --------------------------------------------------------------------------- EP
def numeric_step(schema):
    """Smallest meaningful distance between two values (1 for integers / whole units)."""
    if schema.get("type") == "integer":
        return 1
    return schema.get("multipleOf", 1)


def ep_values(inp):
    """Equivalence classes for one input -> list of (partition_name, value, present)."""
    s, out = inp["schema"], []
    t = s.get("type")

    if "enum" in s:
        for v in s["enum"]:                              # every allowed value is its own valid class
            out.append((f"valid-enum-{v}", v, True))
        if t in ("integer", "number"):
            out.append(("invalid-not-in-enum", max(s["enum"]) + 1, True))
            out.append(("invalid-wrong-type", "abc", True))
        else:
            out.append(("invalid-not-in-enum", "INVALID", True))

    elif t in ("integer", "number"):
        lo, hi = s.get("minimum"), s.get("maximum")
        excluded = s.get("x-excluded-values", [])
        if lo is not None and lo < 0 and 0 in excluded:
            # the range is split by the excluded 0 into a negative and a positive class
            out.append(("valid-negative", -5, True))
            out.append(("valid-positive", 5, True))
        elif s.get("x-must-exist"):
            out.append(("valid-existing-id", s["example"], True))   # placeholder of a real record
        else:
            mid = lo + 1 if lo is not None else 1
            out.append(("valid-in-range", mid, True))
        if lo is not None:
            out.append(("invalid-below-minimum", lo - 10, True))
        if hi is not None:
            out.append(("invalid-above-maximum", hi + 10, True))
        for v in excluded:
            out.append((f"invalid-excluded-{v}", v, True))
        if t == "integer" or s.get("multipleOf") == 1:
            out.append(("invalid-fractional", 1.5, True))
        out.append(("invalid-wrong-type", "abc", True))
        if s.get("x-must-exist"):
            out.append(("invalid-does-not-exist", 999999, True))

    elif t == "string":
        out.append(("valid-normal-text", "SQE label", True))
        if "maxLength" in s:
            out.append(("invalid-too-long", "X" * (s["maxLength"] + 50), True))

    if inp["required"] and inp["location"] != "path":
        out.append(("invalid-missing", None, False))
    return out


# --------------------------------------------------------------------------- BVA
def three_points(boundary, step):
    return [(f"-{step}", boundary - step), ("", boundary), (f"+{step}", boundary + step)]


def bva_values(inp):
    """3-point BVA for every limit of one input -> list of (label, value)."""
    s, out = inp["schema"], []
    t = s.get("type")
    if t in ("integer", "number"):
        step = numeric_step(s)
        if "enum" in s:                                  # an enum of ints has a min and max too
            lo, hi = min(s["enum"]), max(s["enum"])
        else:
            lo, hi = s.get("minimum"), s.get("maximum")
        if lo is not None:
            out += [(f"min{lbl}", v) for lbl, v in three_points(lo, step)]
        if hi is not None:
            out += [(f"max{lbl}", v) for lbl, v in three_points(hi, step)]
        for ex in s.get("x-excluded-values", []):
            out += [(f"excluded{ex}{lbl}", v) for lbl, v in three_points(ex, step)]
    elif t == "string":
        if "maxLength" in s:
            out += [(f"maxLength{lbl}", "L" * n) for lbl, n in three_points(s["maxLength"], 1)]
        if "minLength" in s:
            out += [(f"minLength{lbl}", "L" * max(n, 0)) for lbl, n in three_points(s["minLength"], 1)]
    # keep each value once per input (e.g. min+1 of one limit can equal max-1 of another)
    seen, unique = set(), []
    for lbl, v in out:
        key = json.dumps(v)
        if key not in seen:
            seen.add(key)
            unique.append((lbl, v))
    return unique


# --------------------------------------------------------------------------- expected status
def expected_status(spec, inp, constraint, value=None):
    """
    Map a broken constraint to the response code that the spec documents.
    Non-existing references -> 404, every other input error -> 400, valid -> 200.
    A reference id that is valid in format but is not the seeded record may or may
    not exist, so both 200 and 404 are acceptable: it must pass input validation.
    """
    responses = spec["paths"][inp["path"]][inp["method"].lower()]["responses"]
    if constraint is None:
        if inp["schema"].get("x-must-exist") and value != inp["schema"].get("example"):
            return [200, 404]
        return 200
    if constraint == "does-not-exist" and "404" in responses:
        return 404
    return 400 if "400" in responses else 422


def case_id(inp, technique, label):
    return f"{inp['operation']}.{inp['name']}.{technique}.{label}"


def build_cases(spec):
    cases = []
    for inp in collect_inputs(spec):
        common = {
            "operation": inp["operation"], "method": inp["method"], "path": inp["path"],
            "location": inp["location"], "field": inp["name"],
        }
        for partition, value, present in ep_values(inp):
            if partition == "invalid-does-not-exist":
                constraint = "does-not-exist"
            elif partition == "invalid-missing":
                constraint = "required"
            else:
                constraint = violated_constraint(inp["schema"], value, present)
            cases.append({
                "id": case_id(inp, "EP", partition), **common,
                "technique": "EP", "partition": partition,
                "value": value, "omit_field": not present,
                "valid": constraint is None, "violates": constraint,
                "expected_status": expected_status(spec, inp, constraint, value),
            })
        for label, value in bva_values(inp):
            constraint = violated_constraint(inp["schema"], value)
            cases.append({
                "id": case_id(inp, "BVA", label), **common,
                "technique": "BVA", "partition": label,
                "value": value, "omit_field": False,
                "valid": constraint is None, "violates": constraint,
                "expected_status": expected_status(spec, inp, constraint, value),
            })
    return cases


def base_requests(spec):
    """A fully valid request per operation, built from the 'example' values in the spec."""
    base = {}
    for inp in collect_inputs(spec):
        op = base.setdefault(inp["operation"], {"method": inp["method"], "path": inp["path"],
                                                "path_params": {}, "query": {}, "body": {}})
        if "example" not in inp["schema"]:
            continue
        bucket = {"path": "path_params", "query": "query", "body": "body"}[inp["location"]]
        op[bucket][inp["name"]] = inp["schema"]["example"]
    return base


def business_rule_cases(spec):
    """BR boundaries that depend on live data (e.g. the warehouse balance) -> offsets for BVA."""
    out = []
    for path, item in spec["paths"].items():
        for method, op in item.items():
            for rule_id, rule in op.get("x-business-rules", {}).items():
                for label, offset in (("balance_minus_1", -1), ("balance", 0), ("balance_plus_1", 1)):
                    out.append({
                        "id": f"{op['operationId']}.{rule_id}.BVA.{label}",
                        "rule": rule_id, "field": rule["field"],
                        "dispatch_offset_from_balance": offset,
                        "valid": offset <= 0,
                        "expected_status": 200 if offset <= 0 else rule["rejection-status"],
                    })
    return out


# --------------------------------------------------------------------------- output / diff
def generate(spec_path, out_path):
    spec = load_spec(spec_path)
    cases = build_cases(spec)
    result = {
        "generated_from": Path(spec_path).name,
        "spec_version": spec["info"]["version"],
        "base_requests": base_requests(spec),
        "cases": cases,
        "business_rule_cases": business_rule_cases(spec),
    }
    with open(out_path, "w", encoding="utf-8") as f:
        json.dump(result, f, indent=2)
    valid = sum(c["valid"] for c in cases)
    print(f"{len(cases)} input cases ({valid} valid, {len(cases) - valid} invalid) "
          f"+ {len(result['business_rule_cases'])} business-rule cases -> {out_path}")
    for field in sorted({(c['operation'], c['field']) for c in cases}):
        vals = [c["value"] if not isinstance(c["value"], str) or len(c["value"]) < 12
                else f"<str len {len(c['value'])}>" for c in cases
                if (c["operation"], c["field"]) == field and c["technique"] == "BVA"]
        if vals:
            print(f"  BVA {field[0]}.{field[1]}: {vals}")
    return result


def diff(old_path, new_path):
    """Print which generated cases appeared, disappeared or changed value/expectation."""
    old = {c["id"]: c for c in load_spec(old_path)["cases"]}
    new = {c["id"]: c for c in load_spec(new_path)["cases"]}

    def show(c):
        v = c["value"]
        v = f"<str len {len(v)}>" if isinstance(v, str) and len(v) > 12 else v
        return f"value={v!r} valid={c['valid']} expect={c['expected_status']}"

    for cid in sorted(new.keys() - old.keys()):
        print(f"+ {cid}: {show(new[cid])}")
    for cid in sorted(old.keys() - new.keys()):
        print(f"- {cid}: {show(old[cid])}")
    for cid in sorted(old.keys() & new.keys()):
        if show(old[cid]) != show(new[cid]):
            print(f"~ {cid}: {show(old[cid])}  ->  {show(new[cid])}")


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--spec", default=DEFAULT_SPEC)
    ap.add_argument("--out", default=DEFAULT_OUT)
    ap.add_argument("--diff", nargs=2, metavar=("OLD", "NEW"))
    args = ap.parse_args(argv)
    if args.diff:
        diff(*args.diff)
    else:
        generate(args.spec, args.out)


if __name__ == "__main__":
    sys.exit(main())
