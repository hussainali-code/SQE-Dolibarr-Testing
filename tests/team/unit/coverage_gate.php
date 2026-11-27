<?php
/**
 * Coverage gate for the business-logic functions in scope (CI blocks the PR if this exits 1).
 *
 * Why a per-method gate?  The files that hold the business rules (e.g. product.class.php, 6 000+ lines)
 * also contain hundreds of unrelated functions (PDF generation, prices, translations...). The
 * requirement is 100 % statement + branch coverage of the SERVER-SIDE BUSINESS LOGIC of the two
 * workflows, so we measure exactly the methods that implement WF1/WF2 and BR-1..BR-4.
 *
 * Usage:  php tests/team/unit/coverage_gate.php build/logs/coverage.cov [--report]
 * Owner: 24i-3029 (Member 1)
 */

require __DIR__ . '/../../../vendor/autoload.php';

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Node\File;

// ---------------------------------------------------------------- scope + thresholds
// [class, method] => [min line %, min branch %]
$scope = [
    'MouvementStock::_create'    => [100.0, 100.0],
    'MouvementStock::livraison'  => [100.0, 100.0],
    'MouvementStock::reception'  => [100.0, 100.0],
    'Product::correct_stock'     => [100.0, 100.0],
    'StockMovements::post'       => [100.0, 100.0],
];

$covFile = $argv[1] ?? 'build/logs/coverage.cov';
if (!is_file($covFile)) {
    fwrite(STDERR, "Coverage file $covFile not found. Run: XDEBUG_MODE=coverage vendor/bin/phpunit\n");
    exit(2);
}

/** @var CodeCoverage $coverage */
$coverage = include $covFile;
$report = $coverage->getReport();

/** Collect every File node under a Directory node (recursive). */
function sqeFiles($dir): array
{
    $files = $dir->files();
    foreach ($dir->directories() as $sub) {
        $files = array_merge($files, sqeFiles($sub));
    }
    return $files;
}

$found = [];
foreach (sqeFiles($report) as $node) {
    /** @var File $node */
    foreach ($node->classesAndTraits() as $className => $class) {
        foreach ($class['methods'] as $methodName => $m) {
            $key = $className . '::' . $methodName;
            if (isset($scope[$key])) {
                $found[$key] = $m;
            }
        }
    }
}

$fail = false;
printf("%-30s %7s %7s %9s %9s  %s\n", 'Method', 'Lines', 'Line%', 'Branches', 'Branch%', 'Result');
foreach ($scope as $key => [$minLine, $minBranch]) {
    if (!isset($found[$key])) {
        printf("%-30s %s\n", $key, 'NOT FOUND in coverage data  FAIL');
        $fail = true;
        continue;
    }
    $m = $found[$key];
    $linePct = $m['executableLines'] > 0 ? 100 * $m['executedLines'] / $m['executableLines'] : 100;
    $brPct = $m['executableBranches'] > 0 ? 100 * $m['executedBranches'] / $m['executableBranches'] : 100;
    $ok = $linePct >= $minLine && $brPct >= $minBranch;
    $fail = $fail || !$ok;
    printf(
        "%-30s %3d/%-3d %6.1f%% %4d/%-4d %7.1f%%  %s\n",
        $key,
        $m['executedLines'],
        $m['executableLines'],
        $linePct,
        $m['executedBranches'],
        $m['executableBranches'],
        $brPct,
        $ok ? 'PASS' : "FAIL (min {$minLine}% / {$minBranch}%)"
    );
}

echo $fail ? "\nCOVERAGE GATE: FAILED\n" : "\nCOVERAGE GATE: PASSED\n";
exit($fail ? 1 : 0);
