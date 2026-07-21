{{--
    Compact centre-aligned identity block for accounting ledger/statement PDFs.
    @var string $documentTitle
    @var string|null $logoPath
    @var string $companyName
    @var string $companyAddress
    @var string|null $companyBin
    @var string|null $companyPhone
    @var string|null $companyEmail
    @var string $partyName
    @var string|null $partyAddress
    @var string|null $partyBin
    @var string|null $partyPhone
    @var string|null $partyEmail
    @var string $periodFrom
    @var string $periodTo
--}}
<div class="acct-header">
    <div class="doc-title">{{ $documentTitle }}</div>

    @if (! empty($logoPath))
        <div class="logo-wrap">
            <img src="{{ $logoPath }}" alt="Logo" class="company-logo">
        </div>
    @endif

    <div class="entity-name">{{ $companyName }}</div>
    @if (! empty($companyAddress))
        <div class="detail-line">{{ $companyAddress }}</div>
    @endif
    @include('pdf.partials.accounting-pdf-bin-contact', [
        'bin' => $companyBin ?? null,
        'contact' => $companyPhone ?? null,
        'email' => $companyEmail ?? null,
    ])

    <div class="party-block">
        <div class="party-name">{{ $partyName }}</div>
        @if (! empty($partyAddress))
            <div class="detail-line">{{ $partyAddress }}</div>
        @endif
        @include('pdf.partials.accounting-pdf-bin-contact', [
            'bin' => $partyBin ?? null,
            'contact' => $partyPhone ?? null,
            'email' => $partyEmail ?? null,
        ])
    </div>

    <div class="period-line">
        From {{ \Carbon\Carbon::parse($periodFrom)->format('j-M-Y') }}
        to {{ \Carbon\Carbon::parse($periodTo)->format('j-M-Y') }}
    </div>
</div>
