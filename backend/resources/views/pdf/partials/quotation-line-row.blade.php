@php
    use App\Support\QuotationSpecFormatter;

    $lineAmount = (float) ($line->line_total ?? 0);
    if ($lineAmount <= 0) {
        $lineAmount = max(0, ((float) $line->quantity * (float) $line->unit_price) - (float) ($line->discount_amount ?? 0));
    }
    $lineVat = (float) ($line->vat_amount ?? 0);
    $displayDescription = QuotationSpecFormatter::sanitizeLineDescription(
        (string) ($line->description ?? ''),
        is_array($line->specifications) ? $line->specifications : null
    );
    $specEntries = QuotationSpecFormatter::customerEntries(
        is_array($line->specifications) ? $line->specifications : null
    );
@endphp
<tr>
    <td>{{ $lineNum }}</td>
    <td>
        <strong>{{ $displayDescription }}</strong>
        @if($specEntries !== [])
            <div class="line-spec">
                @foreach($specEntries as $entry)
                    <span @class(['line-spec-item', 'line-spec-item--long' => $entry['key'] === 'description'])>
                        <span class="line-spec-label">{{ $entry['label'] }}:</span>
                        {{ $entry['value'] }}
                    </span>@if(! $loop->last)<span class="line-spec-sep"> · </span>@endif
                @endforeach
            </div>
        @endif
    </td>
    <td class="text-center">{{ number_format($line->quantity, 2) }}</td>
    <td class="text-center">{{ $line->unit ?? 'Pcs' }}</td>
    <td class="text-right">{{ number_format($line->unit_price, 2) }}</td>
    <td class="text-right">{{ $vatEnabled ? number_format($lineVat, 2) : '—' }}</td>
    <td class="text-right">{{ number_format($lineAmount, 2) }}</td>
</tr>
