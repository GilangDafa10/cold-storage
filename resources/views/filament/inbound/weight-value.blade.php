<output
    data-testid="inbound-weight-{{ $kind }}"
    x-data="{
        value() {
            const code = $wire.data.cage_asset_kode;
            const rawTare = $wire.data.tare_kg;
            if ((!code && !$wire.data.untagged_pallet) || rawTare === null || rawTare === '') return null;
            const tare = Number(rawTare);
            const gross = Number($wire.data.gross_kg);
            const weight = @js($kind) === 'tare' ? tare : gross - tare;
            if (!Number.isFinite(weight) || tare < 0 || (@js($kind) === 'net' && gross <= tare)) return null;
            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(weight) + ' kg';
        }
    }"
    aria-live="polite"
><x-live-table-value expression="value()" /></output>
