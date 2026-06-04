<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\SolarPanelProductSpecs;

$legacy = SolarPanelProductSpecs::mergeLegacySpecs([
    'cell_type' => 'Mono PERC',
    'efficiency' => '21.3%',
    'dimensions' => '2278 x 1134 x 35 mm',
    'weight_kg' => 27.5,
    'voc' => '49.85V',
    'isc' => '13.92A',
]);

if (($legacy['dimension'] ?? null) !== '2278 x 1134 x 35 mm') {
    fwrite(STDERR, "Legacy dimension mapping failed\n");
    exit(1);
}

$entries = SolarPanelProductSpecs::pdfEntries(array_merge($legacy, [
    '_panel_wattage' => 710,
    'brand' => 'LONGi',
    'model' => 'LR7-72HTH-710M',
    'origin' => 'China',
    '_solar_category' => 'panel',
]));

$labels = array_column($entries, 'label');
if (! in_array('Wattage', $labels, true) || ! in_array('Voc', $labels, true)) {
    fwrite(STDERR, 'PDF entries missing expected labels: ' . implode(', ', $labels) . PHP_EOL);
    exit(1);
}

$ongrid = SolarPanelProductSpecs::normalizeInput([
    'brand' => 'LONGi',
    'model' => 'LR7-72HTH-710M',
    'voc_v' => 49.8,
]);

if (! isset($ongrid['brand']) || ! isset($ongrid['voc_v'])) {
    fwrite(STDERR, "Normalize input failed\n");
    exit(1);
}

echo 'OK panel specs entries=' . count($entries) . PHP_EOL;
