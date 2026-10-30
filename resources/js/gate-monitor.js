// Only the Gate page uses this state. Failed requests retain the last confirmed time.
function gateMonitor() {
    return {
        profileOpen: false, columnsOpen: false, online: navigator.onLine, failed: false, pending: false, updated: '',
        columns: { vehicle: true, order: true, date: true, customer: true, destination: true, loading: true, status: true, time: true, cage: true, sku: true, description: true, planned: true, actual: true, operator: true, cage_status: true },
        init() {
            this.updated = this.$el.dataset.refreshedAt;
            this.$wire.$hook('commit', ({ succeed, fail }) => {
                this.pending = true;
                succeed(() => this.$nextTick(() => {
                    this.pending = false;
                    this.failed = false;
                    this.updated = this.$el.dataset.refreshedAt;
                }));
                fail(() => { this.pending = false; this.failed = true; });
            });
        },
    };
}
document.addEventListener('alpine:init', () => window.Alpine.data('gateMonitor', gateMonitor));
if (window.Alpine) window.Alpine.data('gateMonitor', gateMonitor);
