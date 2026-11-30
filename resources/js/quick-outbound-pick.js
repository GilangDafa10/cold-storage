const number = new Intl.NumberFormat('id-ID', {maximumFractionDigits: 5});

export function quickOutboundPick() {
    return {
        skuUnit: '',
        balance: 0,
        mode: '',
        rawAmount: '',

        init() {
            this.skuUnit = this.$el.dataset.pickUnit;
            this.balance = Number(this.$el.dataset.pickBalance);
        },
        get unit() {
            return this.skuUnit === 'dus' ? 'dus' : 'kg';
        },
        get available() {
            return ['dus', 'kg', 'ton'].includes(this.skuUnit) && this.balance > 0;
        },
        get formattedBalance() {
            return number.format(this.balance) + ' ' + this.unit;
        },
        get amountLabel() {
            return this.unit === 'dus' ? 'Jumlah dus diambil' : 'Berat diambil';
        },
        get hint() {
            return this.unit === 'dus'
                ? 'Isi 1–' + number.format(this.balance - 1) + ' dus.'
                : 'Isi lebih dari 0 dan kurang dari ' + this.formattedBalance + '.';
        },
        get error() {
            const value = this.rawAmount.trim();
            if (this.mode !== 'partial' || value === '') return '';
            if (this.unit === 'dus' && !/^-?\d+$/.test(value)) return 'Masukkan jumlah dus dalam bilangan bulat.';
            if (!/^-?\d+(?:[.,]\d{1,2})?$/.test(value)) return 'Masukkan berat dalam kg dengan maksimal dua angka desimal.';
            const quantity = Number(value.replace(',', '.'));
            if (quantity === this.balance) return 'Untuk mengambil seluruh saldo, pilih Cage utuh.';
            if (quantity <= 0) return 'Jumlah pengambilan harus lebih dari nol.';
            return quantity > this.balance ? 'Jumlah melebihi saldo cage (' + this.formattedBalance + ').' : '';
        },
        get quantityInSkuUnit() {
            if (!this.available || !this.mode) return null;
            if (this.mode === 'partial' && (!this.rawAmount.trim() || this.error)) return null;
            const quantity = this.mode === 'whole' ? this.balance : Number(this.rawAmount.trim().replace(',', '.'));
            return this.skuUnit === 'ton' ? quantity / 1000 : quantity;
        },
        get conversion() {
            const quantity = this.quantityInSkuUnit;
            return this.skuUnit === 'ton' && quantity !== null ? 'Setara ' + number.format(quantity) + ' ton saat dicatat.' : '';
        },
        selectMode(mode) {
            if (!this.available || !this.previewReady) return;
            this.mode = mode;
            if (mode === 'partial') this.$nextTick(() => this.$refs.amount?.focus());
        },
        reset() {
            this.mode = '';
            this.rawAmount = '';
        },
    };
}

function register() {
    window.Alpine.data('quickOutboundPick', quickOutboundPick);
}
if (window.Alpine) register();
else document.addEventListener('alpine:init', register, {once: true});
