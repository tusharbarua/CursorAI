{{--
    Conditional BIN / Contact / email line for accounting PDF headers.
    @var string|null $bin
    @var string|null $contact
    @var string|null $email
--}}
@php
    $parts = [];
    if (! empty($bin)) {
        $parts[] = 'BIN: '.$bin;
    }
    if (! empty($contact)) {
        $parts[] = 'Contact: '.$contact;
    }
    if (! empty($email)) {
        $parts[] = $email;
    }
@endphp
@if (count($parts) > 0)
    <div class="detail-line">{{ implode(', ', $parts) }}</div>
@endif
