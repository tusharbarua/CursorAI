<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\InverterProductSpecs;

$entries = InverterProductSpecs::pdfEntries([
    'inverter_type' => 'Hybrid',
    'brand' => 'Sungrow',
    'model' => 'SH50RT',
    'capacity_kw' => 50,
    'mppt_count' => 4,
    'strings_per_inverter' => 8,
    'max_dc_input_current_per_mppt_a' => 30,
    'max_output_current_a' => 75,
    'max_input_voltage_v' => 1100,
    'rated_input_voltage_v' => 600,
    'mppt_voltage_range' => '180–1000',
    'output_voltage_v' => 400,
    'ip_rating' => 'IP66',
    'communication' => 'RS485, WiFi, Ethernet',
    'battery_input_voltage_v' => 48,
    'backup_power_capacity_kw' => 25,
]);

if (count($entries) < 16) {
    fwrite(STDERR, 'Expected at least 16 PDF entries, got ' . count($entries) . PHP_EOL);
    exit(1);
}

$ongrid = InverterProductSpecs::normalizeInput([
    'inverter_type' => 'Ongrid',
    'brand' => 'X',
    'model' => 'Y',
    'capacity_kw' => 10,
    'battery_input_voltage_v' => 48,
    'backup_power_capacity_kw' => 25,
]);

if (isset($ongrid['battery_input_voltage_v']) || isset($ongrid['backup_power_capacity_kw'])) {
    fwrite(STDERR, "Ongrid should not store battery fields\n");
    exit(1);
}

$legacy = InverterProductSpecs::mergeLegacySpecs(['mppt_trackers' => 3, 'max_dc_input' => 1100]);
if (($legacy['mppt_count'] ?? null) !== 3) {
    fwrite(STDERR, "Legacy mppt mapping failed\n");
    exit(1);
}

echo 'OK inverter specs pdf entries=' . count($entries) . PHP_EOL;
