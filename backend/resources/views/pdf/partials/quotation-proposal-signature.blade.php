<div class="proposal-signature">
    @if(!empty($proposalSignature['imagePath']))
        <div class="proposal-signature-company">{{ $proposalSignature['companyName'] }}</div>
        <img src="{{ $proposalSignature['imagePath'] }}" class="proposal-signature-image" alt="Authorized signature">
        <div class="proposal-signature-designation">{{ $proposalSignature['designation'] }}</div>
        <div class="proposal-signature-department">{{ $proposalSignature['department'] }}</div>
    @else
        <div class="proposal-signature-line">&nbsp;</div>
        <div class="proposal-signature-designation">{{ $proposalSignature['designation'] }}</div>
        <div class="proposal-signature-department">{{ $proposalSignature['department'] }}</div>
    @endif
</div>
