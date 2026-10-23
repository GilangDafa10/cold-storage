<div class="kent-invoice-charge-navigation">
    <button type="button" x-on:click="invoiceStep = 'summary'; $el.closest('.fi-modal-content').scrollTop = 0"><x-heroicon-o-arrow-left />Kembali ke ringkasan</button>
    <h3>Baris tagihan <span>{{ $getRecord()->lines()->count() }} baris</span></h3>
</div>
