@if(!empty($bankDetails))
    <table class="bank-grid">
        @foreach(\App\Support\CompanyBankDetails::ALLOWED_KEYS as $key)
            @if(!empty($bankDetails[$key]))
                <tr>
                    <td class="label">{{ \App\Support\CompanyBankDetails::label($key) }}</td>
                    <td class="value">{{ $bankDetails[$key] }}</td>
                </tr>
            @endif
        @endforeach
    </table>
@endif
