<output
    data-testid="inbound-weight-{{ $kind }}"
    data-default-tare="{{ $this->labelPreview['tare'] }}"
    x-data="{
        value() {
            const code = $wire.data.cage_asset_kode;
            const rawTare = $wire.data.tare_kg ?? ($el.dataset.defaultTare === '' ? null : $el.dataset.defaultTare);
            if ((!code && !$wire.data.untagged_pallet) || rawTare === null || rawTare === '') return '—';
            const tare = Number(rawTare);
            const gross = Number($wire.data.gross_kg);
            const weight = @js($kind) === 'tare' ? tare : gross - tare;
            if (!Number.isFinite(weight) || tare < 0 || (@js($kind) === 'net' && gross <= tare)) return '—';
            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(weight) + ' kg';
        }
    }"
    x-text="value()"
    aria-live="polite"
>—</output>
