<?php

require __DIR__ . '/../vendor/autoload.php';

use App\Support\ProcurementPoTerms;

$input = <<<'TEXT'
1. Delivery ASAP




2. Products must be genuine


3. Replacement within 48 hours
TEXT;

$output = ProcurementPoTerms::normalizeForPdf($input);
$lines = explode("\n", $output);

$pass = ! in_array('', $lines, true)
    && count($lines) === 3
    && str_starts_with($lines[0], '1. Delivery ASAP');

echo $output . PHP_EOL . PHP_EOL;
echo $pass ? "PASS: terms normalized to compact numbered lines\n" : "FAIL: blank lines or line count mismatch\n";
