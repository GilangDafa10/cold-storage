const stockLabel = {
    title: 'Label stok',
    name: 'label',
    recovery: 'Cetak ulang label atau Unduh label',
    sent: 'Label dikirim ke proses cetak browser. Pada komputer cetak otomatis, label diteruskan ke printer yang telah dipilih.',
    ready: doc => !!doc?.getElementById('inbound-intake-label'),
};

// The same print queue handles stock labels and saved outbound delivery notes.
export function createLabelPrinter(host, {eventName, documentType = stockLabel, oncePerDocument = false, onQueued = () => {}, onFinish = () => {}}) {
    let active = true, printing = false, currentLabel = null, timer = null, cancelPrint = null;
    const queue = [], abort = new AbortController();
    const automaticallyRequested = new Set();
    const status = message => {
        const node = host.querySelector('[data-print-status]');
        if (node) { node.textContent = message; node.hidden = false; }
    };
    window.addEventListener(eventName, event => {
        if (event.detail.componentId && event.detail.componentId !== host.dataset?.componentId) return;
        printLabel(event.detail.url, event.detail.nextCage, true);
    }, {signal: abort.signal});
    host.addEventListener('click', event => {
        const button = event.target.closest('[data-reprint-url]');
        if (button) { event.preventDefault(); printLabel(button.dataset.reprintUrl); }
    }, {signal: abort.signal});

    function printLabel(url, nextCage = null, automatic = false) {
        let target;
        try { target = new URL(url, location.href); } catch { return; }
        if (!active || target.origin !== location.origin) return;
        if (automatic && oncePerDocument) {
            if (automaticallyRequested.has(target.href)) return;
            automaticallyRequested.add(target.href);
        }
        if (currentLabel === target.href || queue.some(job => job.url === target.href)) return;
        queue.push({url: target.href, nextCage});
        if (nextCage) onQueued(nextCage, target.href);
        nextLabel();
    }
    function nextLabel() {
        if (printing || !queue.length || !active) return;
        const job = queue.shift();
        printing = true; currentLabel = job.url;
        const frame = document.createElement('iframe');
        status(`Transaksi tersimpan. Menyiapkan cetak ${documentType.name}…`);
        frame.title = documentType.title; frame.setAttribute('aria-hidden', 'true'); frame.tabIndex = -1;
        frame.setAttribute('style', 'position:fixed;left:-10000px;top:0;width:1px;height:1px;opacity:0;pointer-events:none;border:0');
        let finished = false;
        const finish = (sentToPrint = false) => {
            if (finished) return;
            finished = true; clearTimeout(timer); frame.remove(); printing = false; currentLabel = null; cancelPrint = null;
            if (active) { onFinish(sentToPrint ? job.nextCage : null, job.url); nextLabel(); }
        };
        cancelPrint = finish;
        timer = setTimeout(() => {
            status(`Dokumen belum dapat disiapkan. Transaksi tetap tersimpan. Gunakan ${documentType.recovery}.`);
            finish();
        }, 15000);
        frame.onload = async () => {
            if (finished || !active) return;
            try {
                if (!documentType.ready(frame.contentDocument)) throw new Error('Dokumen tidak tersedia');
                await frame.contentDocument.fonts.ready;
                if (finished || !active) return;
                clearTimeout(timer);
                // Cancellation also triggers afterprint; it cannot confirm physical output.
                frame.contentWindow.addEventListener('afterprint', () => {
                    if (finished) return;
                    status(`Proses cetak browser selesai. Periksa ${documentType.name} pada printer. Jika belum keluar, gunakan Cetak ulang ${documentType.name}.`);
                    finish(true);
                }, {once: true});
                status(documentType.sent);
                frame.contentWindow.focus(); frame.contentWindow.print();
                if (!finished) timer = setTimeout(() => {
                    status(`Hasil cetak belum terkonfirmasi. Periksa printer sebelum memilih Cetak ulang ${documentType.name}.`);
                    finish(true);
                }, 60000);
            } catch {
                if (finished) return;
                status(`Cetak belum dapat dijalankan. Transaksi tetap tersimpan. Gunakan ${documentType.recovery}.`);
                finish();
            }
        };
        frame.src = currentLabel; host.querySelector('[data-label-frame]').appendChild(frame);
    }
    return {
        printLabel,
        get printing() { return printing; },
        disconnect() { active = false; abort.abort(); queue.length = 0; cancelPrint?.(); clearTimeout(timer); },
    };
}
