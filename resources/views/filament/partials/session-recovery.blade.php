<style>
    :is(#wms-session-expired,#wms-request-unavailable) {
        position: fixed;
        inset-inline: 1rem;
        bottom: 1rem;
        z-index: 100;
        max-width: 48rem;
        margin-inline: auto;
        padding: 1rem;
        border: 1px solid #F59E0B;
        border-radius: 0.75rem;
        background: #FFFBEB;
        color: #78350F;
        box-shadow: 0 4px 16px rgb(15 23 42 / 16%);
        font-size: 1rem;
        line-height: 1.5;
    }
    #wms-session-expired {
        position: static;
        max-width: none;
        margin: 0 0 1rem;
        padding: 0.75rem 1rem;
        font-size: 0.875rem;
        box-shadow: none;
    }
    #wms-session-expired[data-state="recovered"] { border-color: #6EE7B7; background: #ECFDF5; color: #064E3B; }
    #wms-session-expired [hidden] { display: none; }
    :is(#wms-session-expired,#wms-request-unavailable)[hidden] { display: none; }
    :is(#wms-session-expired,#wms-request-unavailable) .wms-session-content { display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; }
    :is(#wms-session-expired,#wms-request-unavailable) p { flex: 1 1 20rem; }
    :is(#wms-session-expired,#wms-request-unavailable) :is(a,button) {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 44px;
        padding: 0.5rem 1rem;
        border-radius: 0.5rem;
        background: var(--wms-brand, #064635);
        color: #FFFFFF;
        font-weight: 600;
        text-decoration: none;
    }
    :is(#wms-session-expired,#wms-request-unavailable) a:hover { background: var(--wms-brand-ink, #04392b); }
    :is(#wms-session-expired,#wms-request-unavailable):focus-visible,
    :is(#wms-session-expired,#wms-request-unavailable) a:focus-visible { outline: 2px solid var(--wms-brand, #064635); outline-offset: 3px; }
</style>
<aside data-session-user="{{ auth()->id() }}" data-session-check-url="{{ route('session-status', absolute: false) }}" id="wms-session-expired" role="alert" aria-live="assertive" aria-atomic="true" tabindex="-1" hidden>
    <div class="wms-session-content">
        <p data-session-message>Sesi Anda telah berakhir. Masuk kembali di tab baru, lalu kembali ke halaman ini. Isian formulir tetap ada. Permintaan ini tidak akan dikirim ulang otomatis.</p>
        {{-- Tab baru mempertahankan isian halaman asal. --}}
        <a href="{{ auth()->user()?->role?->portalUrl() ?? route('cold-storage.login', absolute: false) }}" data-session-login target="_blank" rel="noopener">Masuk kembali</a>
        <button type="button" data-session-retry hidden>Periksa sesi</button>
        <button type="button" data-session-reload hidden>Muat ulang</button>
        <button type="button" data-session-dismiss hidden>Tutup</button>
    </div>
</aside>
<aside id="wms-request-unavailable" role="alert" aria-live="assertive" hidden>
    <div class="wms-session-content">
        <p>Server sedang tidak dapat dihubungi. Isian formulir tetap ada di halaman ini. Jika tadi menyimpan atau mengonfirmasi, periksa status data sebelum mencoba lagi. Permintaan tidak dikirim ulang otomatis.</p>
        <button type="button" x-data x-on:click="$el.closest('aside').hidden = true">Tutup</button>
    </div>
</aside>
@vite('resources/js/session-recovery.js')
