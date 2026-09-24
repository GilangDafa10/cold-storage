    <div class="kop">
        @if (config('print.company.logo_path'))
            <div class="kop-logo">
                <img src="{{ config('print.company.logo_path') }}" alt="Logo">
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

