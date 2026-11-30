const number = new Intl.NumberFormat('id-ID', {maximumFractionDigits: 5});

function quickOutboundDesk() {
    return {
        view: 'scale', plate: '', destination: '', customerReference: '', pluginHours: 0, overtimeHours: 0, previewReady: true,
        get shipment() {
            return {
                no_kendaraan: this.plate, tujuan: this.destination, customer_reference: this.customerReference,
                plugin_jam: this.pluginHours || 0, overtime_jam: this.overtimeHours || 0,
            };
        },
        restoreShipment(shipment) {
            if (!shipment) return;
            this.plate = shipment.no_kendaraan;
            this.destination = shipment.tujuan;
            this.customerReference = shipment.customer_reference ?? '';
            this.pluginHours = shipment.plugin_jam;
            this.overtimeHours = shipment.overtime_jam;
        },
    };
}

export function quickOutboundPick() {
    return {
        skuUnit: '',
        balance: 0,
        mode: '',
        rawAmount: '',
        rawGross: '',
        rawCartons: '0',
        availableCartons: null,
        reason: '',
        tare: 0,
        grossBefore: 0,
        netBefore: 0,
        tolerance: 0,

        init() {
            const data = this.$el.dataset;
            this.skuUnit = data.pickUnit;
            this.balance = Number(data.pickBalance);
            this.tare = Number(data.tare);
            this.grossBefore = Number(data.gross);
            this.netBefore = Number(data.net);
            this.tolerance = Number(data.tolerance);
            this.availableCartons = data.cartons ? Number(data.cartons) : null;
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
        get amount() {
            return Number(this.rawAmount.trim().replace(',', '.'));
        },
        get gross() {
            return Number(this.rawGross.trim().replace(',', '.'));
        },
        get cartons() {
            if (this.unit === 'dus') return this.amount;
            return this.availableCartons === null ? null : Number(this.rawCartons);
        },
        get cartonsError() {
            if (this.availableCartons === null || this.unit === 'dus') return '';
            return /^\d+$/.test(this.rawCartons) && this.cartons <= this.availableCartons
                ? '' : 'Masukkan jumlah dus bulat dari 0 sampai ' + number.format(this.availableCartons) + '.';
        },
        get netRemaining() {
            return Math.round((this.gross - this.tare) * 100) / 100;
        },
        get takenKg() {
            return Math.round((this.netBefore - this.netRemaining) * 100) / 100;
        },
        get grossError() {
            const value = this.rawGross.trim();
            if (!value) return '';
            if (!/^\d+(?:[.,]\d{1,2})?$/.test(value)) return 'Masukkan berat kotor dalam kg dengan maksimal dua angka desimal.';
            if (this.gross <= this.tare || this.gross >= this.grossBefore) {
                return 'Berat kotor sisa harus lebih dari ' + number.format(this.tare) + ' kg dan kurang dari ' + number.format(this.grossBefore) + ' kg.';
            }
            if (this.unit === 'kg' && this.rawAmount.trim() && !this.error && Math.abs(this.takenKg - this.amount) > 0.005) {
                return 'Selisih timbang ' + number.format(this.takenKg) + ' kg. Sesuaikan berat diambil atau periksa berat kotor sisa.';
            }
            return '';
        },
        get needsReason() {
            if (this.unit !== 'dus' || !this.measured) return false;
            const expected = this.netBefore * (1 - this.amount / this.balance);
            return Math.abs(this.netRemaining - expected) > expected * this.tolerance / 100 + 0.005;
        },
        get measured() {
            return this.mode === 'partial' && Boolean(this.rawAmount.trim() && this.rawGross.trim()) && !this.error && !this.grossError;
        },
        get canWeigh() {
            return this.measured && !this.cartonsError && (!this.needsReason || this.reason.trim().length >= 5);
        },
        summary(cartons, kg) {
            return (cartons === null ? '' : number.format(cartons) + ' dus · ') + number.format(kg) + ' kg';
        },
        selectMode(mode) {
            if (!this.available || !this.previewReady) return;
            this.mode = mode;
            if (mode === 'partial') this.$nextTick(() => this.$refs.amount?.focus());
        },
        reset() {
            this.mode = '';
            this.rawAmount = '';
            this.rawGross = '';
            this.rawCartons = '0';
            this.reason = '';
        },
    };
}

function register() {
    window.Alpine.data('quickOutboundDesk', quickOutboundDesk);
    window.Alpine.data('quickOutboundPick', quickOutboundPick);
}
if (window.Alpine) register();
else document.addEventListener('alpine:init', register, {once: true});
