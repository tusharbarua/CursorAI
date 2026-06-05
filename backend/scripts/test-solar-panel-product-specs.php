<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\SolarPanelProductSpecs;

if (! SolarPanelProductSpecs::isPanelPdfLine([
    '_panel_wattage' => 710,
    '_solar_category' => 'panel',
], null)) {
    fwrite(STDERR, "Panel PDF detection failed for marked panel specs\n");
    exit(1);
}

if (SolarPanelProductSpecs::isPanelPdfLine(['brand' => 'Growatt', 'model' => 'X'], null)) {
    fwrite(STDERR, "Brand-only specs must not be treated as panel\n");
    exit(1);
}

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
foreach (['Brand', 'Model', 'Watt', 'Voc', 'Isc'] as $expected) {
    if (! in_array($expected, $labels, true)) {
        fwrite(STDERR, 'PDF entries missing label ' . $expected . ': ' . implode(', ', $labels) . PHP_EOL);
        exit(1);
    }
}
if (in_array('Vmp', $labels, true) || in_array('Wattage', $labels, true)) {
    fwrite(STDERR, 'PDF should not include Vmp or Wattage labels' . PHP_EOL);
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
