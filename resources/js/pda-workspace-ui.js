import '../css/pda-workspace.css';
import { initRoomMap } from './pda-room-map.js';
import { BrowserMultiFormatReader } from '@zxing/library';

const el = (tag, text, className) => {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (className) node.className = className;
    return node;
};
export function init(root) {
    const $ = id => root.querySelector('#'+id);
    let handlers = {}, editing = false, filter = 'all', reader = null, cameraGeneration = 0, captureTask = null;
    const roomMap = initRoomMap(root);
    let popup = null, notificationKey = '', seenNotificationKey = '', notificationOwner = null;
    function notify(message) { handlers.notice?.(message, true); }
    function stopCamera() {
        cameraGeneration++;
        reader?.reset(); reader = null;
        const video = $('pda-video');
        video.srcObject?.getTracks?.().forEach(track => track.stop());
        video.srcObject = null;
        $('pda-camera-dialog').hidden = true;
    }
    function closeHeaderPopup(restoreFocus = false) {
        const previous = popup; popup = null;
        for (const panel of root.querySelectorAll('[data-header-panel]')) panel.hidden = true;
        for (const button of root.querySelectorAll('[data-header-popup]')) button.setAttribute('aria-expanded', 'false');
        if (restoreFocus && previous) root.querySelector(`[data-header-popup="${previous}"]`).focus();
    }
    function openHeaderPopup(name) {
        if (popup === name) { closeHeaderPopup(true); return; }
        closeHeaderPopup(); popup = name;
        root.querySelector(`[data-header-panel="${name}"]`).hidden = false;
        root.querySelector(`[data-header-popup="${name}"]`).setAttribute('aria-expanded', 'true');
        root.querySelector(`[data-header-panel="${name}"] [data-header-close]`).focus();
        if (name === 'notifications') {
            seenNotificationKey = notificationKey;
            $('pd-notification-dot').hidden = true;
            try { localStorage.setItem('kent-pda-notification-read-'+notificationOwner, seenNotificationKey); } catch {}
        }
    }
    function showPane(name, force = false) {
        if (editing && !force) { notify('Selesaikan atau batalkan form yang sedang terbuka.'); return false; }
        closeHeaderPopup();
        stopCamera();
        for (const pane of root.querySelectorAll('[data-pda-pane]')) pane.hidden = pane.dataset.pdaPane !== name;
        for (const button of root.querySelectorAll('.pd-nav [data-menu]')) button.setAttribute('aria-current', button.dataset.menu === name ? 'page' : 'false');
        for (const button of root.querySelectorAll('.pd-nav [data-pane]')) {
            button.setAttribute('aria-current', button.dataset.pane === name || (button.dataset.pane === 'home' && ['tasks','capture','issue'].includes(name)) ? 'page' : 'false');
        }
        window.scrollTo({top: 0, behavior: 'instant'});
        return true;
    }
    function showStep(step) {
        for (const part of root.querySelectorAll('[data-capture-step]')) part.hidden = Number(part.dataset.captureStep) !== step;
        for (const marker of root.querySelectorAll('[data-step-marker]')) marker.classList.toggle('current', Number(marker.dataset.stepMarker) <= step);
        const input = step === 0 ? $('barcode') : step === 1 ? $('quantity') : $('save-pick');
        input.focus({preventScroll:true});
    }
    function updateGross() { $('gross-section').hidden = !captureTask || Number($('quantity').value) >= captureTask.remaining; }
    function applyFilter() {
        for (const card of $('tasks').children) {
            card.hidden = card.dataset.taskId ? !(filter === 'all' || filter === 'own' && card.dataset.own === 'true' || filter === 'available' && card.dataset.claimed === 'false') : false;
        }
        root.querySelectorAll('[data-task-filter]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.taskFilter === filter)));
    }
    function icon(name) { return $('pd-'+name+'-icon').content.cloneNode(true); }
    root.addEventListener('click', event => {
        const headerButton = event.target.closest('[data-header-popup]');
        if (headerButton) { openHeaderPopup(headerButton.dataset.headerPopup); return; }
        if (event.target.closest('[data-header-close]')) { closeHeaderPopup(true); return; }
        const pane = event.target.closest('[data-pane]');
        if (pane && ['putaway','move'].includes(root.dataset.initialPane)) {
            event.preventDefault(); window.location.assign(root.dataset.base+'/workspace#'+pane.dataset.pane); return;
        }
        if (pane) showPane(pane.dataset.pane);
        const link = event.target.closest('[data-online-link]');
        if (link && (editing || !navigator.onLine)) {
            event.preventDefault(); notify(editing ? 'Selesaikan atau batalkan form sebelum berpindah.' : 'Peletakan dan pindah lokasi memerlukan koneksi server.');
        }
        const taskFilter = event.target.closest('[data-task-filter]');
        if (taskFilter) { filter = taskFilter.dataset.taskFilter; applyFilter(); }
        const back = event.target.closest('[data-capture-back]');
        if (back) showStep(Number(back.dataset.captureBack));
    });
    document.addEventListener('click', event => {
        if (popup && !event.target.closest('[data-header-panel]') && !event.target.closest('[data-header-popup]')) closeHeaderPopup();
    });
    root.addEventListener('keydown', event => {
        if (!popup) return;
        if (event.key === 'Escape') { event.preventDefault(); closeHeaderPopup(true); }
        if (event.key === 'Tab') {
            const controls = [...root.querySelector(`[data-header-panel="${popup}"]`).querySelectorAll('button:not([disabled]), a[href]')];
            const first = controls[0], last = controls.at(-1);
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
    $('capture-next').onclick = () => handlers.scan?.();
    $('capture-review').onclick = () => handlers.review?.();
    $('capture-report').onclick = () => handlers.report?.();
    $('quantity').addEventListener('input', updateGross);
    $('capture-form').addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.target.tagName !== 'INPUT') return;
        event.preventDefault();
        if (!root.querySelector('[data-capture-step="0"]').hidden) handlers.scan?.();
        else if (!root.querySelector('[data-capture-step="1"]').hidden) handlers.review?.();
    });
    $('pda-camera').onclick = async () => {
        stopCamera();
        const generation = cameraGeneration;
        $('pda-camera-dialog').hidden = false;
        $('pda-camera-status').textContent = 'Arahkan kamera ke QR / barcode.';
        reader = new BrowserMultiFormatReader();
        try {
            await reader.decodeFromVideoDevice(undefined, $('pda-video'), result => {
                if (!result || generation !== cameraGeneration) return;
                $('barcode').value = result.getText(); stopCamera(); handlers.scan?.();
            });
            if (generation !== cameraGeneration) $('pda-video').srcObject?.getTracks?.().forEach(track => track.stop());
        } catch { if (generation === cameraGeneration) { stopCamera(); notify('Kamera tidak tersedia. Izinkan akses kamera, gunakan scanner perangkat atau ketik kode cage.'); } }
    };
    $('pda-camera-close').onclick = stopCamera;
    $('pda-camera-dialog').addEventListener('keydown', event => {
        if (event.key === 'Escape') stopCamera();
        if (event.key === 'Tab') { event.preventDefault(); $('pda-camera-close').focus(); }
    });
    $('pda-gallery-open').onclick = () => $('pda-gallery').click();
    $('pda-gallery').onchange = async event => {
        const file = event.target.files?.[0];
        if (!file) return;
        const url = URL.createObjectURL(file), decoder = new BrowserMultiFormatReader();
        try { const result = await decoder.decodeFromImageUrl(url); $('barcode').value = result.getText(); handlers.scan?.(); }
        catch { notify('QR / barcode tidak terbaca. Gunakan gambar lebih jelas atau ketik kode cage.'); }
        finally { decoder.reset(); URL.revokeObjectURL(url); event.target.value = ''; }
    };
    window.addEventListener('pagehide', stopCamera);
    document.addEventListener('visibilitychange', () => { if (document.hidden) stopCamera(); });
    const initial = ['map','queue','operator','tasks'].includes(location.hash.slice(1)) ? location.hash.slice(1) : root.dataset.initialPane || 'home';
    showPane(initial, true);
    return {
        setHandlers(value) { handlers = value; },
        renderMap(locations) { roomMap.render(locations); },
        state(connected) { root.querySelector('.pd-status').classList.toggle('offline', !connected); },
        enterCapture(task) {
            captureTask = task; editing = true; $('capture-remaining').textContent = `Rencana ${task.planned} dus · Sisa cage ${task.remaining} dus`;
            showPane('capture', true); showStep(0); updateGross();
        },
        enterReport() { editing = true; showPane('issue', true); },
        scanned() { showStep(1); },
        review() {
            const rows = [['Cage', captureTask.code], ['Lokasi asal', captureTask.location || '—'], ['Dus aktual', $('quantity').value+' dus']];
            if (Number($('quantity').value) < captureTask.remaining) rows.push(['Gross sisa', $('gross').value+' kg']);
            $('capture-review-values').replaceChildren(...rows.map(([label,value]) => { const row=el('div'); row.append(el('dt',label), el('dd',value)); return row; }));
            showStep(2);
        },
        finish(pane = 'home') { editing = false; captureTask = null; showPane(pane, true); },
        applyFilter,
        render(snapshot, events, tasks, openTask, canStart = false) {
            const own = tasks.find(task => task.own && !task.block_reason), available = tasks.find(task => !task.claimed && !task.block_reason), featured = own || available;
            $('task-count').textContent = tasks.length+' tugas';
            $('hero-code').textContent = featured?.code || 'Tidak ada tugas siap';
            $('hero-room').textContent = featured?.location ? 'Lokasi '+featured.location : 'Snapshot perangkat';
            $('hero-description').textContent = featured ? `${featured.location || 'Tanpa lokasi'} · ${featured.planned} dus rencana` : tasks.length ? 'Lihat daftar tugas dan kendala.' : 'Perbarui tugas saat terhubung.';
            $('hero-status').textContent = own ? 'TUGAS SIAP DILANJUTKAN' : available ? 'TUGAS TERSEDIA' : 'PENGAMBILAN BARANG';
            $('hero-start').disabled = !featured || !canStart;
            $('hero-start').onclick = () => { if (featured) openTask(featured.id); };
            $('home-queue').hidden = !events.length;
            $('home-queue-count').textContent = events.length+' hasil menunggu dikirim';
            $('nav-queue-count').hidden = !events.length; $('nav-queue-count').textContent = events.length;
            const name = snapshot?.user_name || 'Operator'; $('operator').textContent = name;
            root.querySelector('.pd-profile').setAttribute('aria-label', 'Profil '+name);
            $('pd-profile-name').textContent = name;
            $('pd-profile-username').textContent = snapshot?.user_username || '—';
            $('pd-profile-device').textContent = $('device').textContent;
            const messages = [];
            const actionable = tasks.filter(task => !task.block_reason && (task.own || !task.claimed));
            if (actionable.length) messages.push({key:'tasks:'+actionable.map(task=>task.id).join(','), title:actionable.length+' tugas pengambilan tersedia', detail:'Lihat cage, lokasi dan jumlah pada daftar tugas.', pane:'tasks'});
            const blocked = tasks.filter(task=>task.block_reason);
            if (blocked.length) messages.push({key:'blocked:'+blocked.map(task=>task.id+':'+task.block_reason).join(','),title:blocked.length+' tugas perlu perhatian',detail:'Periksa kendala dan kondisi cage sebelum mengambil.',pane:'tasks'});
            if (events.length) messages.push({key:'events:'+events.map(event=>event.event_id+':'+(event.error||'')).join(','),title:events.length+' hasil belum dikonfirmasi server',detail:events.some(event=>event.error)?'Ada kiriman yang perlu diperiksa. Antrean tetap tersimpan.':'Hasil tersimpan di perangkat sampai diterima server.',pane:'queue'});
            if (notificationOwner !== snapshot?.user_id) {
                notificationOwner = snapshot?.user_id;
                try { seenNotificationKey = localStorage.getItem('kent-pda-notification-read-'+notificationOwner) || ''; } catch { seenNotificationKey = ''; }
            }
            notificationKey = messages.map(message=>message.key).join('|');
            $('pd-notification-dot').hidden = !messages.length || notificationKey === seenNotificationKey;
            root.querySelector('.pd-notifications-button').setAttribute('aria-label', 'Notifikasi, '+messages.length+' pembaruan');
            $('pd-notification-items').replaceChildren();
            for (const message of messages) {
                const button=el('button',undefined,'pd-notification-item');button.type='button';
                button.append(el('strong',message.title),el('span',message.detail));button.onclick=()=>showPane(message.pane);
                $('pd-notification-items').append(button);
            }
            if (!messages.length) $('pd-notification-items').append(el('p','Tidak ada notifikasi baru.','pd-muted'));

            $('next-tasks').replaceChildren();
            for (const task of tasks.filter(task => task.id !== featured?.id).slice(0, 3)) {
                const row=el('button',undefined,'pd-next-row'); row.type='button';
                const symbol=el('span',undefined,'pd-task-symbol');symbol.append(icon(task.claimed&&!task.own?'lock':'box'));
                const info=el('span',undefined,'pd-task-info');info.append(el('strong',task.code),el('small',`${task.location || '—'} · ${task.planned} dus`));
                const tail=el('span',undefined,'pd-task-tail');tail.append(el('em',task.block_reason?'Kendala':task.own?'Tugas saya':task.claimed?'PDA lain':'Tersedia'),icon('arrow'));
                row.append(symbol,info,tail);row.onclick=()=>{if(!task.block_reason&&(task.own||!task.claimed))openTask(task.id);else showPane('tasks');};$('next-tasks').append(row);
            }
            if (!$('next-tasks').children.length) $('next-tasks').append(el('p', 'Tidak ada tugas berikutnya.', 'pd-muted'));
            applyFilter();
        },
    };
}
