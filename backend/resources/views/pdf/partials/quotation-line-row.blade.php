@php
    use App\Support\BatteryProductSpecs;
    use App\Support\CableProductSpecs;
    use App\Support\InverterProductSpecs;
    use App\Support\PerMeterProductPricing;
    use App\Support\PerWattProductPricing;
    use App\Support\QuotationSpecFormatter;
    use App\Support\SolarPanelProductSpecs;

    $lineAmount = (float) ($line->line_total ?? 0);
    if ($lineAmount <= 0) {
        $lineAmount = max(0, ((float) $line->quantity * (float) $line->unit_price) - (float) ($line->discount_amount ?? 0));
    }
    $lineVat = (float) ($line->vat_amount ?? 0);
    $lineProduct = $line->relationLoaded('product') ? $line->product : null;
    $lineSpecs = is_array($line->specifications) ? $line->specifications : null;
    $isSimplePerWatt = PerWattProductPricing::usesSimplePerWattFromLine($lineSpecs);
    $isPerMeter = PerMeterProductPricing::usesPerMeterFromLine($lineSpecs);
    $isCable = CableProductSpecs::isCablePdfLine($lineSpecs, $lineProduct);
    $isBattery = BatteryProductSpecs::isBatteryPdfLine($lineSpecs, $lineProduct);
    $isInverter = InverterProductSpecs::isInverterLine($lineSpecs);
    $isPanel = ! $isPerMeter
        && ! $isBattery
        && ! $isCable
        && SolarPanelProductSpecs::isPanelPdfLine($lineSpecs, $lineProduct);
    $displayDescription = ($isPanel || $isBattery || $isCable)
        ? trim((string) (($line->description ?? '') !== '' ? $line->description : ($lineProduct?->name ?? '')))
        : QuotationSpecFormatter::sanitizeLineDescription(
            (string) ($line->description ?? ''),
            $lineSpecs
        );
    $panelLineSpecs = $isPanel
        ? SolarPanelProductSpecs::resolveSpecsForPdf($lineSpecs, $lineProduct)
        : null;
    $batteryLineSpecs = $isBattery
        ? BatteryProductSpecs::resolveSpecsForPdf($lineSpecs, $lineProduct)
        : null;
    $cableLineSpecs = $isCable
        ? CableProductSpecs::resolveSpecsForPdf($lineSpecs, $lineProduct)
        : null;
    $cablePdfEntries = ($isCable && ! $isBattery) ? CableProductSpecs::pdfEntries($cableLineSpecs) : [];
    $batteryPdfEntries = $isBattery ? BatteryProductSpecs::pdfEntries($batteryLineSpecs) : [];
    $inverterPdfEntries = ($isInverter && ! $isPanel && ! $isBattery && ! $isCable)
        ? InverterProductSpecs::pdfEntries($lineSpecs)
        : [];
    $panelPdfEntries = $isPanel ? SolarPanelProductSpecs::pdfEntries($panelLineSpecs) : [];
    $specEntries = ($isPerMeter || $isBattery || $isInverter || $isPanel || $isCable)
        ? []
        : QuotationSpecFormatter::customerEntries($lineSpecs);
    $unitLabel = BatteryProductSpecs::resolveQuotationUnit($lineSpecs, $line->unit ?? 'Pcs');
@endphp
<tr>
    <td>{{ $lineNum }}</td>
    <td>
        <strong>{{ $displayDescription }}</strong>
        @if($cablePdfEntries !== [])
            <div class="line-spec line-spec--compact">
                @foreach($cablePdfEntries as $entry)
                    <span @class(['line-spec-item', 'line-spec-item--long' => $entry['key'] === 'description'])>
                        <span class="line-spec-label">{{ $entry['label'] }}:</span>
                        {{ $entry['value'] }}
                    </span>@if(! $loop->last)<span class="line-spec-sep"> | </span>@endif
                @endforeach
            </div>
        @endif
        @if($batteryPdfEntries !== [])
            <div class="line-spec line-spec--compact">
                @foreach($batteryPdfEntries as $entry)
                    <span @class(['line-spec-item', 'line-spec-item--long' => $entry['key'] === 'description'])>
                        <span class="line-spec-label">{{ $entry['label'] }}:</span>
                        {{ $entry['value'] }}
                    </span>@if(! $loop->last)<span class="line-spec-sep"> | </span>@endif
                @endforeach
            </div>
        @endif
        @if($inverterPdfEntries !== [])
            <div class="line-spec line-spec--compact">
                @foreach($inverterPdfEntries as $entry)
                    <span @class(['line-spec-item', 'line-spec-item--long' => $entry['key'] === 'description'])>
                        <span class="line-spec-label">{{ $entry['label'] }}:</span>
                        {{ $entry['value'] }}
                    </span>@if(! $loop->last)<span class="line-spec-sep"> | </span>@endif
                @endforeach
            </div>
        @endif
        @if($panelPdfEntries !== [])
            <div class="line-spec line-spec--compact">
                @foreach($panelPdfEntries as $entry)
                    <span @class(['line-spec-item', 'line-spec-item--long' => $entry['key'] === 'description'])>
                        <span class="line-spec-label">{{ $entry['label'] }}:</span>
                        {{ $entry['value'] }}
                    </span>@if(! $loop->last)<span class="line-spec-sep"> | </span>@endif
                @endforeach
            </div>
        @endif
        @if($isSimplePerWatt)
            <div class="line-per-watt-summary">
                {{ number_format((float) $line->quantity, 0) }} Wp × BDT{{ number_format((float) $line->unit_price, 2) }}/Wp
                = BDT {{ number_format($lineAmount, 2) }}
            </div>
        @endif
        @if($isPerMeter)
            <div class="line-per-meter-summary">
                Qty: {{ number_format((float) $line->quantity, 0) }}m | Rate: {{ number_format((float) $line->unit_price, 2) }} BDT/m
            </div>
        @endif
        @if($specEntries !== [])
            <div class="line-spec">
                @foreach($specEntries as $entry)
                    <span @class(['line-spec-item', 'line-spec-item--long' => in_array($entry['key'], ['description', 'major_components', 'mounting_method'], true)])>
                        <span class="line-spec-label">{{ $entry['label'] }}:</span>
                        {{ $entry['value'] }}
                    </span>@if(! $loop->last)<span class="line-spec-sep"> · </span>@endif
                @endforeach
            </div>
        @endif
    </td>
    <td class="text-center">{{ $isSimplePerWatt ? number_format((float) $line->quantity, 0) : number_format($line->quantity, $isPerMeter ? 0 : 2) }}</td>
    <td class="text-center">{{ $isSimplePerWatt ? 'Wp' : $unitLabel }}</td>
    <td class="text-right">
        @if($isSimplePerWatt)
            {{ number_format((float) $line->unit_price, 2) . '/Wp' }}
        @elseif($isPerMeter)
            {{ number_format((float) $line->unit_price, 2) . ' BDT/m' }}
        @else
            {{ number_format($line->unit_price, 2) }}
        @endif
    </td>
    <td class="text-right">{{ $vatEnabled ? number_format($lineVat, 2) : '—' }}</td>
    <td class="text-right">{{ number_format($lineAmount, 2) }}</td>
</tr>
