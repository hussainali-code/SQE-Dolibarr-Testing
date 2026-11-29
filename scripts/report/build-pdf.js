// Builds the submission PDF (Project_24I-3029_24I-3073_B.pdf) from the project documents.
// The PDF is a compilation of the documents in the repo, in the order the brief (§6) lists
// what it must contain. Markdown -> HTML (marked) -> PDF (Playwright Chromium).
//   * links to repo files become links to the file on GitHub (evidence links)
//   * images are embedded from the local files
// Usage:  cd scripts/report && npm install && npx playwright install chromium && node build-pdf.js
const fs = require('fs');
const path = require('path');
const { marked } = require('marked');
const { chromium } = require('@playwright/test');

const ROOT = path.resolve(__dirname, '../..');
const REPO = 'https://github.com/hussainali-code/SQE-Dolibarr-Testing';
const OUT = path.join(ROOT, 'build', 'Project_24I-3029_24I-3073_B.pdf');

// Order = brief §6: scope, test management, risk register, traceability, results per activity,
// findings with root cause/severity/risk/fix, release decision, ownership, AI-use record.
const PARTS = [
  ['1. Scope and test basis', 'docs/test-plan/test-basis.md'],
  ['2. Test plan and estimation', 'docs/test-plan/test-plan.md'],
  ['3. Risk register and residual risk', 'docs/risk-register/risk-register.md'],
  ['4. Traceability', 'docs/test-plan/traceability.md'],
  ['5. Static analysis (SonarQube)', 'docs/static-analysis/sonarqube-report.md'],
  ['6. Cyclomatic complexity by hand', 'docs/static-analysis/cyclomatic-complexity.md'],
  ['7. White-box unit testing', 'docs/unit-testing/unit-test-report.md'],
  ['8. Mutation analysis', 'docs/mutation/mutation-analysis.md'],
  ['9. CI quality gate', 'docs/ci/ci-pipeline.md'],
  ['10. Automated test-data generation', 'tests/team/data-generator/README.md'],
  ['11. Generator drill (spec change)', 'docs/evidence/m2/generator-drill/README.md'],
  ['12. Use case specifications', 'docs/use-cases/use-cases.md'],
  ['13. Usability and accessibility', 'docs/accessibility/accessibility-report.md'],
  ['14. Defensive security', 'docs/security/security-report.md'],
  ['15. Performance and recovery', 'docs/performance/performance-report.md'],
  ['16. Defects, root cause analysis and Pareto', 'docs/defects/defect-log.md'],
  ['17. Defects found by white-box testing (D-09, D-10) and RCA', 'docs/defects/defects-found-by-unit-tests.md'],
  ['18. Weekly report — week 1', 'docs/weekly-reports/week-1.md'],
  ['19. Weekly report — week 2', 'docs/weekly-reports/week-2.md'],
  ['20. Test completion report and release decision', 'docs/test-plan/test-completion-report.md'],
  ['21. AI-use record', 'docs/ai-use-record.md'],
  ['22. Raw tool reports (evidence index)', 'docs/evidence/reports/README.md'],
];

function rewrite(html, docPath) {
  const dir = path.dirname(path.join(ROOT, docPath));
  // images: embed local files
  html = html.replace(/<img src="([^"]+)"/g, (m, src) => {
    if (/^https?:/.test(src)) return m;
    const file = path.resolve(dir, decodeURI(src));
    if (!fs.existsSync(file)) return m;
    const ext = path.extname(file).slice(1).toLowerCase();
    const mime = ext === 'svg' ? 'image/svg+xml' : ext === 'jpg' || ext === 'jpeg' ? 'image/jpeg' : `image/${ext}`;
    return `<img src="data:${mime};base64,${fs.readFileSync(file).toString('base64')}"`;
  });
  // relative links: point at the file on GitHub
  html = html.replace(/<a href="([^"#:][^"]*)"/g, (m, href) => {
    if (/^[a-z][a-z0-9+.-]*:/i.test(href)) return m;   // external link (https:, mailto:)
    const [p, frag] = href.split('#');
    const abs = path.resolve(dir, decodeURI(p));
    if (!abs.startsWith(ROOT)) return m;
    const rel = path.relative(ROOT, abs).split(path.sep).join('/');
    return `<a href="${REPO}/blob/main/${encodeURI(rel)}${frag ? '#' + frag : ''}"`;
  });
  return html;
}

function cover() {
  return `
  <section class="cover">
    <h1>Software Quality Engineering — Final Project</h1>
    <h2>Automated testing of Dolibarr ERP 20.0.0 · Stock module (Receive / Dispatch)</h2>
    <table>
      <tr><th>Group</th><td>24I-3029 (Member 1) · 24I-3073 (Member 2) · Section B</td></tr>
      <tr><th>Repository</th><td><a href="${REPO}">${REPO}</a></td></tr>
      <tr><th>Upstream</th><td>https://github.com/Dolibarr/dolibarr · GPL-3.0-or-later · baseline <code>697bf01970740a3339cd99cf055b4428fc5e051c</code> (tag 20.0.0)</td></tr>
      <tr><th>Blocked PR / documented fix</th><td><a href="${REPO}/pull/17">PR #17</a> (blocked by the gate) · <a href="${REPO}/pull/18">PR #18</a> (fix of D-01, fails before / passes after)</td></tr>
      <tr><th>Release decision</th><td><b>HOLD</b> — see section 20</td></tr>
    </table>
    <h3>Area ownership</h3>
    <table>
      <tr><th>Area (brief §6)</th><th>Owner</th></tr>
      <tr><td>(1) Static analysis, white-box unit testing, mutation, CI</td><td>24I-3029</td></tr>
      <tr><td>(2) API testing and test-data generation</td><td>24I-3073</td></tr>
      <tr><td>(3a) Use cases UC3/UC4, defensive security</td><td>24I-3029</td></tr>
      <tr><td>(3b) Use cases UC1/UC2, usability &amp; accessibility, performance &amp; recovery</td><td>24I-3073</td></tr>
      <tr><td>Test management (plan, estimates, risks, traceability, defects, reports)</td><td>both</td></tr>
    </table>
    <p class="small">Every section below is the corresponding document of the repository, rendered as of the last commit; links point to the files and evidence on GitHub.</p>
  </section>
  <section><h1>Contents</h1><ol>${PARTS.map(([t]) => `<li>${t.replace(/^\d+\. /, '')}</li>`).join('')}</ol></section>`;
}

(async () => {
  let body = cover();
  for (const [title, file] of PARTS) {
    const full = path.join(ROOT, file);
    if (!fs.existsSync(full)) { console.warn('missing, skipped:', file); continue; }
    const md = fs.readFileSync(full, 'utf8');
    body += `<section><div class="part">${title}<span>${file}</span></div>${rewrite(marked.parse(md), file)}</section>`;
  }
  const html = `<!doctype html><html><head><meta charset="utf-8"><style>
    body{font-family:"Segoe UI",Arial,sans-serif;font-size:10.5px;line-height:1.45;color:#111;margin:0}
    section{page-break-before:always} section:first-child{page-break-before:auto}
    .cover h1{font-size:24px;margin-top:120px} .cover h2{font-size:15px;font-weight:500;color:#000}
    .part{font-size:11px;color:#000;border-bottom:2px solid #000;padding-bottom:3px;margin-bottom:10px;font-weight:600}
    .part span{float:right;font-weight:400;font-family:Consolas,monospace}
    h1,h2,h3,h4,h5,h6{color:#000} h1{font-size:18px} h2{font-size:14px;margin-top:16px} h3{font-size:12px}
    table{border-collapse:collapse;width:100%;margin:6px 0;font-size:9.5px;page-break-inside:auto}
    th,td{border:1px solid #bbb;padding:3px 5px;vertical-align:top;text-align:left} th{background:#eee}
    tr{page-break-inside:avoid}
    code{font-family:Consolas,monospace;font-size:9px;background:#f3f3f3;padding:0 2px;word-break:break-word}
    pre{background:#f6f6f6;padding:6px;white-space:pre-wrap;font-size:9px}
    img{max-width:100%;max-height:520px} blockquote{color:#444;border-left:3px solid #ccc;margin:6px 0;padding-left:8px}
    a{color:#0645ad;text-decoration:none} .small{font-size:9px;color:#555}
  </style></head><body>${body}</body></html>`;

  fs.mkdirSync(path.dirname(OUT), { recursive: true });
  fs.writeFileSync(OUT.replace(/\.pdf$/, '.html'), html);
  const browser = await chromium.launch();
  const page = await browser.newPage();
  await page.setContent(html, { waitUntil: 'load' });
  await page.pdf({
    path: OUT, format: 'A4', printBackground: true,
    margin: { top: '16mm', bottom: '16mm', left: '14mm', right: '14mm' },
    displayHeaderFooter: true,
    headerTemplate: '<div style="font-size:7px;width:100%;text-align:center;color:#777">SE3002 SQE Final Project · Dolibarr Stock · 24I-3029 & 24I-3073 · Section B</div>',
    footerTemplate: '<div style="font-size:7px;width:100%;text-align:center;color:#777"><span class="pageNumber"></span> / <span class="totalPages"></span></div>',
  });
  await browser.close();
  console.log('PDF written:', OUT);
})();
