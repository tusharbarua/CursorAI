<div class="proposal-signature">
    @if(!empty($proposalSignature['imagePath']))
        <div class="proposal-signature-company">{{ $proposalSignature['companyName'] }}</div>
        <img src="{{ $proposalSignature['imagePath'] }}" class="proposal-signature-image" alt="Authorized signature">
    @else
        <div class="proposal-signature-line">&nbsp;</div>
    @endif

    @if(!empty($proposalSignature['name']))
        <div class="proposal-signature-designation">{{ $proposalSignature['name'] }}</div>
    @endif

    <div class="proposal-signature-designation">{{ $proposalSignature['designation'] }}</div>

    @if(!empty($proposalSignature['phone']))
        <div class="proposal-signature-designation">{{ $proposalSignature['phone'] }}</div>
    @endif

    @if(!empty($proposalSignature['email']))
        <div class="proposal-signature-designation">{{ $proposalSignature['email'] }}</div>
    @endif

    @if(!empty($proposalSignature['website']))
        <div class="proposal-signature-designation">{{ $proposalSignature['website'] }}</div>
    @endif

    <div class="proposal-signature-department">{{ $proposalSignature['department'] }}</div>
</div>
