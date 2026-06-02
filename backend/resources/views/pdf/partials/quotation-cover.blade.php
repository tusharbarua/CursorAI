<div class="cover-page">
    <table class="cover-top-bar" width="100%">
        <tr>
            <td class="cover-top-left" width="33%">
                <div class="cover-meta-label">Prepared By:</div>
                <div class="cover-meta-value">{{ $cover['preparedByName'] }}</div>
                <div class="cover-meta-email">{{ $cover['preparedByEmail'] }}</div>
            </td>
            <td class="cover-top-center" width="34%">
                <div class="cover-meta-label">For:</div>
                <div class="cover-client-name">{{ $cover['clientName'] }}</div>
            </td>
            <td class="cover-top-right" width="33%">
                <div class="cover-meta-label">Date:</div>
                <div class="cover-meta-value">{{ $cover['quotationDate'] }}</div>
                <div class="cover-meta-label cover-meta-label--spaced">Quotation Ref:</div>
                <div class="cover-meta-value">{{ $cover['quotationReference'] }}</div>
            </td>
        </tr>
    </table>

    @if(!empty($cover['coverImagePath']))
        <div class="cover-image-wrap">
            <img src="{{ $cover['coverImagePath'] }}" class="cover-image" alt="Solar Energy Proposal">
        </div>
    @endif

    <h1 class="cover-title">Solar Energy System Proposal</h1>

    <div class="cover-welcome">{!! $cover['welcomeMessageHtml'] !!}</div>

    <table class="cover-footer" width="100%">
        <tr>
            <td class="cover-signature" width="55%" valign="bottom">
                <div class="cover-closing-salutation">Yours faithfully</div>
                <div class="cover-signature-heading brand-highlight">FOR ALEKTRA RENEWABLE</div>
                @if(!empty($cover['signatureImagePath']))
                    <img src="{{ $cover['signatureImagePath'] }}" class="cover-signature-image" alt="Signature">
                @else
                    <div class="cover-signature-line">&nbsp;</div>
                @endif
                <div class="cover-signature-name">{{ $cover['signatureName'] }}</div>
                <div class="cover-signature-title">{{ $cover['signatureTitle'] }}</div>
                <div class="cover-signature-email">{{ $cover['preparedByEmail'] }}</div>
            </td>
            <td class="cover-qr" width="45%" valign="bottom">
                <div class="cover-qr-label">Online Verification</div>
                @if(!empty($qrUrl))
                    <img src="{{ $qrUrl }}" class="cover-qr-image" alt="Verification QR Code">
                @endif
                <div class="cover-qr-ref">{{ $cover['quotationReference'] }}</div>
            </td>
        </tr>
    </table>
</div>
