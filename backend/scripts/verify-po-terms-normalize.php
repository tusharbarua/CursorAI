<?php

require __DIR__ . '/../vendor/autoload.php';

use App\Support\ProcurementPoTerms;

$input = <<<'TEXT'
1. Delivery ASAP




2. Products must be genuine


3. Replacement within 48 hours
TEXT;

$output = ProcurementPoTerms::normalizeForPdf($input);
$expectedBlankRuns = preg_match('/\n{3,}/', $output) === 0;

echo $output . PHP_EOL . PHP_EOL;
echo $expectedBlankRuns ? "PASS: no triple blank lines\n" : "FAIL: excessive blank lines remain\n";
