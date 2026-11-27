#!/usr/bin/env python3
"""
Dependency audit of the third-party libraries bundled in Dolibarr 20.0.0.

Dolibarr does not ship a composer.lock / package-lock: its libraries are copied into
htdocs/includes and listed, with versions, in the file COPYRIGHT. So this script:

  1. reads COPYRIGHT at our baseline commit (or a local copy with --copyright),
  2. maps each component to its package name in Packagist (PHP) or npm (JavaScript),
  3. asks the open-source vulnerability database OSV (https://osv.dev, which merges
     GitHub Security Advisories, FriendsOfPHP and NVD data) which advisories affect
     that exact version,
  4. writes build/logs/dependency-audit.json and prints a table.

Only the Python standard library is used. Network access to raw.githubusercontent.com
and api.osv.dev is needed.

Usage:  python tests/team/security/dependency_audit.py
"""
import argparse
import json
import re
import sys
import urllib.request
from pathlib import Path

BASELINE = "697bf01970740a3339cd99cf055b4428fc5e051c"
COPYRIGHT_URL = f"https://raw.githubusercontent.com/Dolibarr/dolibarr/{BASELINE}/COPYRIGHT"
OUT = Path(__file__).resolve().parents[3] / "build" / "logs" / "dependency-audit.json"

# COPYRIGHT name -> (OSV ecosystem, package name). Components without a published
# package (e.g. small jQuery plugins, fonts) are listed as "not checked" in the report.
PACKAGES = {
    "TCPDF": ("Packagist", "tecnickcom/tcpdf"),
    "PHPSpreadSheet": ("Packagist", "phpoffice/phpspreadsheet"),
    "Swift Mailer": ("Packagist", "swiftmailer/swiftmailer"),
    "Sabre": ("Packagist", "sabre/dav"),
    "Stripe": ("Packagist", "stripe/stripe-php"),
    "Restler": ("Packagist", "luracast/restler"),
    "NuSoap": ("Packagist", "econea/nusoap"),
    "ParseDown": ("Packagist", "erusev/parsedown"),
    "PHPDebugBar": ("Packagist", "maximebf/debugbar"),
    "Mobiledetect": ("Packagist", "mobiledetect/mobiledetectlib"),
    "PHP-Imap": ("Packagist", "webklex/php-imap"),
    "PHPoAuthLib": ("Packagist", "lusitanian/oauth"),
    "MathPHP": ("Packagist", "markrogoyski/math-php"),
    "PEAR Mail_MIME": ("Packagist", "pear/mail_mime"),
    "PCLZip": ("Packagist", "pclzip/pclzip"),
    "Escpos-php": ("Packagist", "mike42/escpos-php"),
    "PHP-Iban": ("Packagist", "globalcitizen/php-iban"),
    "jQuery": ("npm", "jquery"),
    "jQuery UI": ("npm", "jquery-ui"),
    "jQuery select2": ("npm", "select2"),
    "CKEditor": ("npm", "ckeditor4"),
    "ChartJS": ("npm", "chart.js"),
    "Ace": ("npm", "ace-builds"),
    "SwaggerUI": ("npm", "swagger-ui"),
    "jQuery blockUI": ("npm", "jquery-blockui"),
    "jsGanttImproved": ("npm", "jsgantt-improved"),
}

LINE = re.compile(r"^(?P<name>[A-Za-z][\w .\-/]*?)\s{2,}(?P<version>\d[\w.\-]*)\s{2,}")


def read_copyright(path):
    if path:
        return Path(path).read_text(encoding="utf-8", errors="replace")
    with urllib.request.urlopen(COPYRIGHT_URL, timeout=30) as r:
        return r.read().decode("utf-8", errors="replace")


def components(text):
    """Yield (name, version) for every 'Component  Version  Licence ...' line."""
    for raw in text.splitlines():
        m = LINE.match(raw)
        if m:
            yield m.group("name").strip(), m.group("version").strip()


def osv(path, payload):
    req = urllib.request.Request(f"https://api.osv.dev/v1/{path}", data=json.dumps(payload).encode(),
                                 headers={"Content-Type": "application/json"})
    with urllib.request.urlopen(req, timeout=60) as r:
        return json.load(r)


def vuln_details(vid):
    with urllib.request.urlopen(f"https://api.osv.dev/v1/vulns/{vid}", timeout=30) as r:
        v = json.load(r)
    fixed = sorted({e["fixed"] for a in v.get("affected", []) for rng in a.get("ranges", [])
                    for e in rng.get("events", []) if "fixed" in e})
    sev = v.get("database_specific", {}).get("severity") or \
        next((s.get("score") for s in v.get("severity", [])), "n/a")
    aliases = [a for a in v.get("aliases", []) if a.startswith("CVE-")]
    return {"id": vid, "cve": aliases, "severity": sev, "summary": v.get("summary", "")[:160],
            "fixed_in": fixed}


def main(argv=None):
    ap = argparse.ArgumentParser()
    ap.add_argument("--copyright", help="local COPYRIGHT file instead of downloading it")
    args = ap.parse_args(argv)

    comps = list(components(read_copyright(args.copyright)))
    checked = [(n, v, *PACKAGES[n]) for n, v in comps if n in PACKAGES]
    not_checked = [f"{n} {v}" for n, v in comps if n not in PACKAGES]

    queries = [{"package": {"ecosystem": eco, "name": pkg}, "version": ver} for _, ver, eco, pkg in checked]
    results = osv("querybatch", {"queries": queries})["results"]

    report = []
    for (name, ver, eco, pkg), res in zip(checked, results):
        vulns = [vuln_details(v["id"]) for v in res.get("vulns", [])]
        report.append({"component": name, "version": ver, "ecosystem": eco, "package": pkg,
                       "vulnerabilities": vulns})

    OUT.parent.mkdir(parents=True, exist_ok=True)
    OUT.write_text(json.dumps({"baseline": BASELINE, "source": "COPYRIGHT", "database": "OSV (api.osv.dev)",
                               "checked": report, "not_checked": not_checked}, indent=2), encoding="utf-8")

    print(f"Checked {len(report)} packages against OSV (baseline {BASELINE[:8]}):\n")
    print(f"{'Component':<18}{'Version':<12}{'Package':<32}{'Advisories'}")
    for r in report:
        ids = ", ".join((v["cve"][0] if v["cve"] else v["id"]) + f" [{v['severity']}]"
                        for v in r["vulnerabilities"]) or "none"
        print(f"{r['component']:<18}{r['version']:<12}{r['package']:<32}{ids}")
    print(f"\nNot checked (no published package): {', '.join(not_checked)}")
    print(f"Report: {OUT}")


if __name__ == "__main__":
    sys.exit(main())
