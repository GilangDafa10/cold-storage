    <div class="kop">
        @if (config('print.company.logo_path'))
            <div class="kop-logo">
                @php
                    $logo = config('print.company.logo_path');
                    if (request()->boolean('preview') && is_file($logo) && is_readable($logo)) {
                        $logo = 'data:'.mime_content_type($logo).';base64,'.base64_encode(file_get_contents($logo));
                    }
                @endphp
                <img src="{{ $logo }}" alt="Logo">
            </div>
        @endif
        <div class="kop-text">
            <div class="company-name">{{ config('print.company.name') }}</div>
            <div class="company-address">{{ config('print.company.address') }}</div>
            @if (config('print.company.phone'))
                <div class="company-address">Telp: {{ config('print.company.phone') }}</div>
            @endif
        </div>
    </div>

    <div class="doc-title">{{ $judul }}</div>

