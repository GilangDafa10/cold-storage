// Read identity only. Never create a replacement ID or write to the offline queue.
export function readPdaLoginDevice(storage = globalThis.indexedDB) {
    if (!storage) return Promise.resolve(null);
    return new Promise((resolve) => {
        let db, settled = false;
        const finish = (value = null) => {
            if (settled) return;
            settled = true;
            clearTimeout(timer);
            db?.close();
            resolve(typeof value === 'string' ? value : null);
        };
        const timer = setTimeout(() => finish(), 2000);
        try {
            const request = storage.open('kent-pda-v1');
            request.onupgradeneeded = () => { request.transaction.abort(); finish(); };
            request.onerror = request.onblocked = () => finish();
            request.onsuccess = () => {
                db = request.result;
                if (settled) { db.close(); return; }
                if (!db.objectStoreNames.contains('meta')) { finish(); return; }
                try {
                    const transaction = db.transaction('meta', 'readonly');
                    const read = transaction.objectStore('meta').get('device');
                    read.onsuccess = () => finish(read.result);
                    read.onerror = transaction.onabort = () => finish();
                } catch { finish(); }
            };
        } catch { finish(); }
    });
}
if (typeof window !== 'undefined') window.readPdaLoginDevice = readPdaLoginDevice;
// Credential validation and rate limiting stay on the server.
globalThis.document?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-login-reveal]');
    if (!button) return;

    const input = document.getElementById(button.getAttribute('aria-controls'));
    if (!input) return;

    const reveal = input.type === 'password';
    input.type = reveal ? 'text' : 'password';
    button.setAttribute('aria-pressed', String(reveal));
    button.setAttribute('aria-label', `${reveal ? 'Sembunyikan' : 'Tampilkan'} ${input.name === 'pin' ? 'PIN' : 'password'}`);
});
