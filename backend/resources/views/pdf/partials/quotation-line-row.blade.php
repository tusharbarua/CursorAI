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
    $lineSpecs = is_array($line->specifications) ? $line->specifications : null;
    $displayDescription = QuotationSpecFormatter::sanitizeLineDescription(
        (string) ($line->description ?? ''),
        $lineSpecs
    );
    $isSimplePerWatt = PerWattProductPricing::usesSimplePerWattFromLine($lineSpecs);
    $isPerMeter = PerMeterProductPricing::usesPerMeterFromLine($lineSpecs);
    $isBattery = BatteryProductSpecs::isBatteryLine($lineSpecs);
    $isInverter = InverterProductSpecs::isInverterLine($lineSpecs);
    $isPanel = SolarPanelProductSpecs::isPanelLine($lineSpecs) && ! $isPerMeter && ! $isBattery && ! $isInverter;
    $cableCompact = $isPerMeter ? CableProductSpecs::compactPdfLine($lineSpecs) : null;
    $cableDescription = $isPerMeter ? CableProductSpecs::pdfDescriptionLine($lineSpecs) : null;
    $batteryCompact = $isBattery ? BatteryProductSpecs::compactPdfLine($lineSpecs) : null;
    $batteryDescription = $isBattery ? BatteryProductSpecs::pdfDescriptionLine($lineSpecs) : null;
    $inverterPdfEntries = $isInverter ? InverterProductSpecs::pdfEntries($lineSpecs) : [];
    $inverterDescription = $isInverter ? InverterProductSpecs::pdfDescriptionLine($lineSpecs) : null;
    $panelPdfEntries = $isPanel ? SolarPanelProductSpecs::pdfEntries($lineSpecs) : [];
    $panelDescription = $isPanel ? SolarPanelProductSpecs::pdfDescriptionLine($lineSpecs) : null;
    $specEntries = ($isPerMeter || $isBattery || $isInverter || $isPanel)
        ? []
        : QuotationSpecFormatter::customerEntries($lineSpecs);
    $unitLabel = BatteryProductSpecs::resolveQuotationUnit($lineSpecs, $line->unit ?? 'Pcs');
@endphp
<tr>
    <td>{{ $lineNum }}</td>
    <td>
        <strong>{{ $displayDescription }}</strong>
        @if($cableCompact)
            <div class="line-spec">{{ $cableCompact }}</div>
        @endif
        @if($cableDescription)
            <div class="line-spec">{{ $cableDescription }}</div>
        @endif
        @if($batteryCompact)
            <div class="line-spec">{{ $batteryCompact }}</div>
        @endif
        @if($batteryDescription)
            <div class="line-spec">{{ $batteryDescription }}</div>
        @endif
        @if($inverterPdfEntries !== [])
            <div class="line-spec line-spec--stacked">
                @foreach($inverterPdfEntries as $entry)
                    <div class="line-spec-row">
                        <span class="line-spec-label">{{ $entry['label'] }}:</span>
                        {{ $entry['value'] }}
                    </div>
                @endforeach
            </div>
        @endif
        @if($inverterDescription)
            <div class="line-spec">{{ $inverterDescription }}</div>
        @endif
        @if($panelPdfEntries !== [])
            <div class="line-spec line-spec--stacked">
                @foreach($panelPdfEntries as $entry)
                    <div class="line-spec-row">
                        <span class="line-spec-label">{{ $entry['label'] }}:</span>
                        {{ $entry['value'] }}
                    </div>
                @endforeach
            </div>
        @endif
        @if($panelDescription)
            <div class="line-spec">{{ $panelDescription }}</div>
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
