<?php

// Laravel ছাড়াই চালানো যায়:  php tests/run_golden.php
declare(strict_types=1);

$root = dirname(__DIR__);
foreach (['ResultRules', 'GradeScale', 'ResultCalculator', 'OptionalSubjectChoice'] as $f) {
    require_once "$root/app/Services/Results/$f.php";
}
require_once __DIR__ . '/Support/GoldenRunner.php';

$fails = Tests\Support\GoldenRunner::run(__DIR__ . '/fixtures/results_golden.json');
if ($fails) {
    echo count($fails) . " FAILED\n" . implode("\n", array_slice($fails, 0, 5)) . "\n";
    exit(1);
}
echo "ALL GOLDEN CASES MATCH THE ORIGINAL PYTHON ENGINE\n";
