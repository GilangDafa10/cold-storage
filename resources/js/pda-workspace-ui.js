import '../css/pda-workspace.css';
import { initRoomMap } from './pda-room-map.js';
import { createPdaErrorFeedback, operationalErrorMessage, watchOnlineFormErrors } from './pda-feedback.js';
import { BrowserMultiFormatReader } from '@zxing/library';
import { confirmPutawayCancellation, showPutawayGuide } from './pda-confirm.js';
import { taskHeader, taskDetails, taskStatus, taskActionReason, updateTaskAction } from './pda-task-card.js';
import { createPdaNotifications, pdaConnectionStatus } from './pda-notifications.js';

const el = (tag, text, className) => {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (className) node.className = className;
    return node;
};
export function init(root) {
    let confirmingPutaway = false;
    root.addEventListener('pda-confirm-putaway', async event => {
        if (confirmingPutaway) return;
        confirmingPutaway = true;
        try {
            if (await confirmPutawayCancellation()) await event.detail.confirm();
        } finally {
            confirmingPutaway = false;
        }
    });
    const $ = id => root.querySelector('#'+id);
    const errorFeedback = createPdaErrorFeedback(root);
    watchOnlineFormErrors(root, errorFeedback);
    const scanFeedback = event => {
        if(event.detail?.status === 'error' && event.detail?.message) errorFeedback.show(event.detail.message, {repeat:true});
        else if(event.detail?.status === 'success') errorFeedback.show(event.detail.message || 'Scan berhasil.', {error:false});
    };
    window.addEventListener('scan-fed-back', scanFeedback);

    let handlers = {}, editing = false, filter = 'all', reader = null, cameraGeneration = 0, captureTask = null, partialCapture = false;
    const roomMap = initRoomMap(root);
    let mapReturnPane = null, mapReturnFocus = null, mapReturnScroll = 0;
    let activity = {connected:false, online:navigator.onLine, busy:false, syncing:false, sendingId:null, ready:false};
    let queue = [], featuredTask = null, canStartTask = false, operatorTasks = [], displayedTasks = [];
    const notifications = createPdaNotifications();
    let notificationSnapshot = null, notificationTime = NaN, notificationFingerprint = '';
    function updateNotifications() {
        const messages = notifications.messages(notificationSnapshot, queue, notificationTime);
        const fingerprint = JSON.stringify([notificationSnapshot?.user_id, messages, activity.busy, activity.online, activity.sessionExpired, activity.deviceConflict]);
        if (fingerprint === notificationFingerprint) return;
        notificationFingerprint = fingerprint;
        $('pd-notification-count').textContent = String(messages.length);
        $('pd-notification-count').hidden = !messages.length;
        const unread = messages.filter(item => item.type === 'info').length, actions = messages.length - unread;
        root.querySelector('.pd-notifications-button').setAttribute('aria-label', `Notifikasi, ${unread} informasi belum dibaca, ${actions} perlu tindakan`);
        $('pd-notification-items').replaceChildren();
        for (const message of messages) {
            const item = el('article', undefined, 'pd-notification-item');
            item.dataset.type = message.type;
            const button = el('button'); button.type = 'button';
            button.append(el('small', message.type === 'action' ? 'Perlu tindakan' : 'Belum dibaca'), el('strong', message.title), el('span', message.detail),
                el('span', message.pane === 'queue' ? 'Lihat antrean' : 'Lihat tugas', 'pd-notification-link'));
            button.onclick = () => {
                if (!showPane(message.pane)) return;
                if (message.type === 'info') { notifications.read(message.readKeys); updateNotifications(); }
            };
            item.append(button);
            if (message.confirm) {
                const confirm = el('button', 'Perbarui & konfirmasi', 'pd-secondary'); confirm.type = 'button';
                confirm.disabled = activity.busy || !activity.online || activity.sessionExpired || activity.deviceConflict;
                confirm.onclick = async () => {
                    confirm.disabled = true;
                    try {
                        if (await handlers.confirmTaskChange?.()) { notifications.acknowledge(message.key); updateNotifications(); }
                    } finally { confirm.disabled = activity.busy || !activity.online || activity.sessionExpired || activity.deviceConflict; }
                };
                item.append(confirm);
            }
            $('pd-notification-items').append(item);
        }
        if (!messages.length) $('pd-notification-items').append(el('p', 'Tidak ada notifikasi baru atau tindakan tertunda.', 'pd-muted'));
    }
    function onlineFormOpen() { return !!root.querySelector('[data-pda-form-open="true"]'); }
    function updateOperator() {
        $('switch-operator').disabled=activity.busy;
        if ($('pd-profile-logout')) $('pd-profile-logout').disabled=activity.busy;
        $('operator-switch-hint').textContent = activity.busy ? 'Tunggu proses yang sedang berjalan selesai.' : 'Keluar dari akun dan kembali ke login. Tugas serta kiriman tersimpan tetap milik operator asal; perubahan form yang belum disimpan akan ditutup.';
        $('operator-open-queue').hidden=!queue.length;
        $('operator-open-tasks').hidden=!operatorTasks.length;
        $('refresh').disabled=activity.busy||!activity.online;

    }
    function updateActivity() {
        const online = activity.online && activity.connected;
        const failed = queue.filter(item => item.error).length;
        const {status, message} = pdaConnectionStatus(activity, failed);
        const statusBar = root.querySelector('.pd-status');
        statusBar.dataset.status = status;
        statusBar.hidden = status === 'online';
        $('connection').textContent = message;
        $('queue-count').textContent = queue.length;
        for(const id of ['save-dock','save-pick','capture-next','capture-partial-toggle']) if($(id)) $(id).disabled=activity.busy;
        for (const button of root.querySelectorAll('[data-putaway-save]')) button.disabled=activity.busy||!activity.ready||button.dataset.blocked==='true';
        $('sync').disabled = activity.busy || !activity.online || !queue.length;
        $('sync').setAttribute('aria-busy', String(activity.syncing));
        $('sync-label').textContent = activity.syncing ? 'Sedang sinkronisasi…' : !queue.length ? 'Tidak ada hasil tertunda' : !activity.online ? 'Menunggu koneksi' : failed ? 'Coba sinkronkan lagi' : 'Sinkronkan '+queue.length+' hasil';
        $('queue-summary').textContent = queue.length ? queue.length+' hasil tersimpan di perangkat'+(failed ? ' · '+failed+' perlu perhatian' : '') : 'Tidak ada hasil menunggu sinkronisasi.';
        $('queue-help').textContent = !queue.length ? 'Hasil pekerjaan yang belum diterima server akan muncul di sini.' : !activity.online ? 'Hasil tetap tersimpan. Sinkronisasi berjalan otomatis saat koneksi kembali.' : failed ? 'Periksa pesan pada kartu. Hasil tetap tersimpan; kiriman berikutnya menunggu kendala selesai.' : 'Hasil dihapus dari antrean setelah server mengonfirmasi penerimaannya.';
        $('hero-start').disabled = !featuredTask || !canStartTask || !activity.ready || activity.busy || !(featuredTask.own || online);
        $('hero-start').querySelector('span').textContent = !featuredTask ? 'Belum ada tugas siap' : !activity.ready ? 'Menunggu persiapan PDA' : !featuredTask.own && !online ? 'Hubungkan untuk menyiapkan' : 'Mulai scan cage';
        const heroReason = $('hero-action-reason');
        heroReason.textContent = featuredTask ? taskActionReason(featuredTask, {...activity, connected:online}) : '';
        heroReason.hidden = !heroReason.textContent;
        if (heroReason.textContent) $('hero-start').setAttribute('aria-describedby', heroReason.id);
        else $('hero-start').removeAttribute('aria-describedby');
        for (const card of $('tasks').children) {
            const task = displayedTasks.find(task => String(task.id) === card.dataset.taskId);
            if (task) updateTaskAction(card.querySelector('[data-task-start]'), card.querySelector('[data-task-reason]'), task, {...activity, connected:online});
        }
        if(featuredTask?.own)$('hero-status').textContent = activity.ready ? 'TUGAS SIAP DILANJUTKAN' : 'PERLU SINKRONISASI';
        $('home-queue-count').textContent = queue.length+' kiriman '+(activity.syncing ? 'sedang disinkronkan' : failed ? '· perlu perhatian' : 'menunggu konfirmasi');
        updateOperator();
        for (const row of $('next-tasks').querySelectorAll('[data-startable]')) {
            row.disabled = row.dataset.startable === 'true' && (!activity.ready || activity.busy || row.dataset.own !== 'true' && !online);
        }
        for (const card of $('events').querySelectorAll('[data-event-id]')) {
            const item = queue.find(item => item.event_id === card.dataset.eventId);
            const sending = activity.sendingId === item.event_id;
            card.dataset.status = sending ? 'sending' : item.error ? 'error' : 'pending';
            card.querySelector('.pd-event-status').textContent = sending ? 'Sedang dikirim' : item.error ? 'Perlu perhatian' : 'Tersimpan di perangkat';
        }
        updateNotifications();
    }
    let popup = null;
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
        if(name==='profile'){$('pd-profile-notice').hidden=true;updateOperator();}
        if (popup === name) { closeHeaderPopup(true); return; }
        closeHeaderPopup(); popup = name;
        root.querySelector(`[data-header-panel="${name}"]`).hidden = false;
        root.querySelector(`[data-header-popup="${name}"]`).setAttribute('aria-expanded', 'true');
        root.querySelector(`[data-header-panel="${name}"] [data-header-close]`).focus();
    }
    function showPane(name, force = false) {
        if (!force && (editing || onlineFormOpen())) {
            closeHeaderPopup();
            notify('Selesaikan atau batalkan form yang sedang terbuka.');
            return false;
        }
        if (!force && ['putaway-online', 'move'].includes(root.dataset.initialPane)) {
            window.location.assign((root.dataset.workspace || root.dataset.base+'/workspace')+'#'+name);
            return true;
        }
        closeHeaderPopup();
        const previousPane = root.dataset.activePane;
        root.dataset.activePane = name;
        if (name !== 'map') { mapReturnPane=null; $('pd-map-task-return').hidden=true; roomMap.close(false); }
        stopCamera();
        for (const pane of root.querySelectorAll('[data-pda-pane]')) pane.hidden = pane.dataset.pdaPane !== name;
        for (const button of root.querySelectorAll('.pd-nav [data-menu]')) button.setAttribute('aria-current', button.dataset.menu === name ? 'page' : 'false');
        for (const button of root.querySelectorAll('.pd-nav [data-pane]')) {
            button.setAttribute('aria-current', button.dataset.pane === name || (button.dataset.pane === 'putaway' && name === 'putaway-online') || (button.dataset.pane === 'home' && ['tasks','capture','issue'].includes(name)) ? 'page' : 'false');
        }
        updateOperator();
        window.scrollTo({top: 0, behavior: 'instant'});
        handlers.paneChanged?.(name, previousPane);
        if (name === 'putaway' && !force) showPutawayGuide();
        return true;
    }
    function showStep(step) {
        for (const part of root.querySelectorAll('[data-capture-step]')) part.hidden = Number(part.dataset.captureStep) !== step;
        const input = step === 0 ? ($('pda-manual-controls').hidden ? $('pda-camera') : $('barcode')) : step === 1 ? $('quantity') : $('save-pick');
        input.focus({preventScroll:true});
    }
    function updateGross() { $('gross-section').hidden = !captureTask || captureTask.unit === 'kg' || Number($('quantity').value) >= captureTask.remaining; }
    function updateIssueFields() {
        const reason = root.querySelector('input[name="issue-type"]:checked')?.value;
        const custom = reason === 'Lainnya';
        $('issue-note-label').textContent = custom ? 'Jelaskan kendala (wajib)' : 'Catatan tambahan (opsional)';
        $('issue-reason').required = custom;
        $('issue-reason').minLength = custom ? 5 : 0;
        $('issue-reason').maxLength = reason && !custom ? 1000 - reason.length - 3 : 1000;
    }
    root.querySelectorAll('input[name="issue-type"]').forEach(input => input.addEventListener('change', updateIssueFields));
    function applyFilter() {
        for (const card of $('tasks').children) {
            card.hidden = card.dataset.taskId ? !(filter === 'all' || filter === 'own' && card.dataset.own === 'true' || filter === 'available' && card.dataset.claimed === 'false') : false;
        }
        root.querySelectorAll('[data-task-filter]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.taskFilter === filter)));
    }
    function icon(name) { return $('pd-'+name+'-icon').content.cloneNode(true); }
    function showTaskLocation(code, trigger) {
        if (!roomMap.focusLocation(code)) { notify('Lokasi belum ada pada peta tersimpan. Perbarui tugas dan peta saat online.'); return; }
        mapReturnPane=root.dataset.activePane;
        mapReturnFocus=trigger; mapReturnScroll=window.scrollY;
        showPane('map',true);
        $('pd-map-task-return').hidden=false;
        $('pd-map-task-return').focus({preventScroll:true});
    }
    $('pd-map-task-return').onclick=()=>{
        const pane=mapReturnPane, trigger=mapReturnFocus, scroll=mapReturnScroll;
        if (!pane) return;
        showPane(pane,true); window.scrollTo({top:scroll,behavior:'instant'});
        if (trigger?.isConnected) trigger.focus({preventScroll:true});
    };
    root.addEventListener('click', event => {
        const taskMap = event.target.closest('[data-task-map-location]');
        if (taskMap) { event.preventDefault(); showTaskLocation(taskMap.dataset.taskMapLocation,taskMap); return; }
        const headerButton = event.target.closest('[data-header-popup]');
        if (headerButton) { openHeaderPopup(headerButton.dataset.headerPopup); return; }
        if (event.target.closest('[data-header-close]')) { closeHeaderPopup(true); return; }
        const pane = event.target.closest('[data-pane]');
        if (event.target.closest('[data-logout]')) { event.preventDefault(); handlers.logout?.(); return; }
        const profileDestination=event.target.closest('.pd-profile-menu-item');
        if(profileDestination&&(editing||onlineFormOpen())) {
            event.preventDefault();$('pd-profile-notice').hidden=false;
            $('pd-profile-notice').textContent='Selesaikan atau batalkan form yang sedang terbuka.';return;
        }
        if (pane) { event.preventDefault(); showPane(pane.dataset.pane); return; }
        const link = event.target.closest('[data-online-link]');
        if (link && (editing || onlineFormOpen() || !navigator.onLine)) {
            event.preventDefault(); notify(editing || onlineFormOpen() ? 'Selesaikan atau batalkan form yang sedang terbuka.' : 'Perubahan tujuan dan pindah lokasi memerlukan koneksi server.');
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
    $('pda-manual-toggle').onclick = () => {
        const controls=$('pda-manual-controls');controls.hidden=!controls.hidden;
        $('pda-manual-toggle').setAttribute('aria-expanded',String(!controls.hidden));
        if(!controls.hidden)$('barcode').focus();
    };
    $('capture-partial-toggle').onclick = () => {partialCapture=!partialCapture;$('capture-partial-toggle').setAttribute('aria-pressed',String(partialCapture));$('capture-partial-toggle').textContent=partialCapture?'Ambil sebagian aktif · Isi jumlah setelah scan':'Ambil sebagian';};
    $('capture-next').onclick = () => handlers.scan?.();
    $('capture-review').onclick = () => handlers.review?.();
    $('capture-report').onclick = () => handlers.report?.();
    $('quantity').addEventListener('input', updateGross);
    $('capture-form').addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.target.tagName !== 'INPUT') return;
        event.preventDefault();
        if (!root.querySelector('[data-capture-step="0"]').hidden) handlers.scan?.();
        else if (!root.querySelector('[data-capture-step="1"]').hidden) {if(captureTask?.finalization==='dock_exit')$('capture-form').requestSubmit();else handlers.review?.();}
    });
    let scanInput = $('barcode'), scanComplete = () => handlers.scan?.();
    const openScanner = async (input = $('barcode'), complete = () => handlers.scan?.()) => {
        scanInput = input; scanComplete = complete;
        stopCamera();
        const generation = cameraGeneration;
        $('pda-camera-dialog').hidden = false;
        $('pda-camera-title').textContent = input.id === 'putaway-location' ? 'Pindai lokasi tujuan' : input.id === 'barcode' && captureTask?.weighed ? 'Pindai order' : 'Pindai cage';
        $('pda-camera-status').textContent = 'Arahkan kamera ke QR / barcode.';
        reader = new BrowserMultiFormatReader();
        try {
            await reader.decodeFromVideoDevice(undefined, $('pda-video'), result => {
                if (!result || generation !== cameraGeneration) return;
                scanInput.value = result.getText(); stopCamera(); scanComplete();
            });
            if (generation !== cameraGeneration) $('pda-video').srcObject?.getTracks?.().forEach(track => track.stop());
        } catch { if (generation === cameraGeneration) { stopCamera(); notify('Kamera tidak tersedia. Izinkan akses kamera, gunakan scanner perangkat atau ketik kode cage.'); } }
    };
    $('pda-camera').onclick = () => openScanner();
    $('pda-camera-close').onclick = stopCamera;
    $('pda-camera-dialog').addEventListener('keydown', event => {
        if (event.key === 'Escape') stopCamera();
        if (event.key === 'Tab') { event.preventDefault(); $('pda-camera-close').focus(); }
    });
    const openGallery = () => { stopCamera(); $('pda-gallery').click(); };
    $('pda-gallery-open').onclick = () => { scanInput = $('barcode'); scanComplete = () => handlers.scan?.(); openGallery(); };
    root.querySelector('[data-pick-gallery]').onclick = openGallery;
    $('pda-gallery').onchange = async event => {
        const file = event.target.files?.[0];
        if (!file) return;
        const url = URL.createObjectURL(file), decoder = new BrowserMultiFormatReader();
        try { const result = await decoder.decodeFromImageUrl(url); scanInput.value = result.getText(); scanComplete(); }
        catch { notify('QR / barcode tidak terbaca. Gunakan gambar lebih jelas atau ketik kode cage.'); }
        finally { decoder.reset(); URL.revokeObjectURL(url); event.target.value = ''; }
    };
    window.addEventListener('pagehide', stopCamera);
    document.addEventListener('visibilitychange', () => { if (document.hidden) stopCamera(); });
    const initial = ['map','queue','operator','tasks','putaway'].includes(location.hash.slice(1)) ? location.hash.slice(1) : root.dataset.initialPane || 'home';
    showPane(initial, true);
    if (initial === 'putaway') showPutawayGuide();
    return {
        confirmPutawayCancellation,
        setHandlers(value) { handlers = value; },
        feedback(message, error) {
            if(message) errorFeedback.show(message, {repeat:!!error, error:!!error});
            else errorFeedback.clear();
            return true;
        },
        notificationTime(value) { notificationTime = value; updateNotifications(); },
        lockChanged(kind, task) { notifications.lockChanged(kind, task); updateNotifications(); },
        openScanner,
        renderMap(locations) { roomMap.render(locations); },
        state(value) { activity = value; notificationTime = value.now ?? Date.parse(notificationSnapshot?.server_time); updateActivity(); },
        enterCapture(task) {
            captureTask = task; editing = true; partialCapture = false;
            const dock=task.finalization==='dock_exit';
            $('capture-scan-label').textContent=task.weighed?'Barcode / QR order':'Barcode / QR cage';
            $('barcode').placeholder=task.weighed?'Scan nomor order':'Pindai atau ketik kode';
            $('pda-manual-controls').hidden=false;
            $('pda-manual-toggle').setAttribute('aria-expanded','true');
            $('capture-heading').textContent=dock?'Muat & Keluar':'Pengambilan (transaksi lama)';
            $('capture-dock-hint').hidden=!dock;
            $('capture-dock-hint').textContent=Number(task.planned)===Number(task.remaining)?'Scan saat cage dimuat ke truk. Scan penuh langsung mencatat keluar; pilih Ambil sebagian jika jumlahnya berbeda.':'Scan saat dimuat ke truk, lalu isi jumlah aktual dan hasil timbang sisa bila berdus.';
            $('capture-partial-toggle').hidden=!!task.zoned||!dock||Number(task.planned)!==Number(task.remaining);
            $('capture-partial-toggle').setAttribute('aria-pressed','false');$('capture-partial-toggle').textContent='Ambil sebagian';
            $('dock-inline-confirm').hidden=!dock;$('save-dock').hidden=!dock;$('capture-review').hidden=dock;
            if(task.zoned){
                $('capture-dock-hint').hidden=false;
                $('capture-dock-hint').textContent=task.finalization==='room_prepare'?'Scan cage setelah diambil dari petak dan siap dibawa ke bawah. Stok belum dicatat keluar.':task.weighed?'Scan nomor order saat barang tanpa cage dimuat ke truk.':'Scan cage utuh saat dimuat ke truk. Stok keluar setelah sinkronisasi berhasil.';
                $('capture-heading').textContent=task.finalization==='room_prepare'?'Ambil dari kamar':'Pemuatan dock';
            }
            $('capture-quantity-label').textContent = task.unit === 'kg' ? 'Berat aktual keluar (kg)' : 'Jumlah dus aktual';
            $('capture-title').replaceChildren(taskHeader(task),taskDetails(task));
            if(task.estimated_kg!=null)$('capture-title').append(el('p','Estimasi '+task.estimated_kg+' kg','pd-task-meta'));
            const shipping = el('dl', undefined, 'pd-shipping-context');
            for (const [label, value] of [['No. Order', task.order_no], ['Tujuan pengiriman', task.destination]]) {
                const row = el('div');
                row.append(el('dt', label), el('dd', value || 'Belum tersedia'));
                shipping.append(row);
            }
            if(task.weighed)shipping.append(el('p','Identitas untuk scan: '+task.scan_code));
            $('capture-title').append(shipping);
            $('capture-remaining').textContent = `Rencana ${task.planned} ${task.unit||'dus'} · Sisa cage ${task.remaining} ${task.unit||'dus'}`;
            showPane('capture', true); showStep(0); updateGross();
        },
        enterReport() { captureTask = null; editing = true; updateIssueFields(); showPane('issue', true); },
        partialRequested() { return partialCapture; },
        scanned() { errorFeedback.show('Scan berhasil.', {error:false});$('capture-partial-toggle').hidden=true;$('capture-dock-hint').hidden=true;showStep(1); },
        review() {
            const rows = [['Cage', captureTask.code], ['No. Order', captureTask.order_no || 'Belum tersedia'], ['Tujuan pengiriman', captureTask.destination || 'Belum tersedia'], ['Lokasi asal', captureTask.location || '—'], [captureTask.unit==='kg'?'Kg aktual':'Dus aktual', $('quantity').value+' '+(captureTask.unit||'dus')]];
            if (captureTask.unit !== 'kg' && Number($('quantity').value) < captureTask.remaining) rows.push(['Gross sisa', $('gross').value+' kg']);
            $('capture-review-values').replaceChildren(...rows.map(([label,value]) => { const row=el('div'); row.append(el('dt',label), el('dd',value)); return row; }));
            showStep(2);
        },
        finish(pane = 'home') { editing = false; captureTask = null; showPane(pane, true); },
        applyFilter,
        render(snapshot, events, tasks, openTask, canStart = false) {
            notificationSnapshot = snapshot;
            notifications.owner(snapshot?.user_id ?? null);
            notificationTime = activity.now ?? Date.parse(snapshot?.server_time);
            if (editing && captureTask?.own && captureTask.claim_token && !events.some(item => item.pick_id === captureTask.id)) {
                const latest = snapshot?.tasks?.find(task => task.id === captureTask.id);
                if (!latest?.own || latest.claim_token !== captureTask.claim_token) notifications.lockChanged('pick', captureTask);
            }
            const saved = $('pd-map-saved'), savedAt = snapshot?.server_time ? new Date(snapshot.server_time) : null;
            saved.textContent = savedAt
                ? 'Tersimpan · diperbarui '+savedAt.toLocaleTimeString('id-ID', {hour:'2-digit', minute:'2-digit', timeZone:snapshot.timezone})
                : 'Belum tersimpan';
            saved.title = savedAt ? savedAt.toLocaleString('id-ID', {timeZone:snapshot.timezone}) : 'Hubungkan untuk menyimpan peta di perangkat ini.';
            const own = tasks.find(task => task.own && !task.block_reason), available = tasks.find(task => !task.claimed && !task.block_reason), featured = own || available;
            $('task-count').textContent = tasks.length+' tugas';
            const homeHeading=root.querySelector('.pd-title h1');
            if(homeHeading)homeHeading.textContent=snapshot?.forklift_zone==='dock'?'Siap memuat barang?':'Siap ambil tugas?';
            const empty = !!snapshot && !tasks.length;
            $('home-task-hero').hidden = empty;
            $('home-empty').hidden = !empty;
            $('next-tasks-heading').hidden = empty;
            $('next-tasks').hidden = empty;
            queue = events; featuredTask = featured; canStartTask = canStart; operatorTasks = tasks.filter(task=>task.own); displayedTasks = tasks;
            $('hero-code').textContent = featured?.code || (tasks.length ? 'Belum ada tugas siap' : 'Tidak ada pengambilan');
            $('hero-room').textContent = featured?.location ? 'Lokasi '+featured.location : 'Peta tersimpan di PDA';
            const locked = tasks.filter(task=>task.claimed&&!task.own&&!task.block_reason);
            const holders = [...new Set(locked.map(task=>task.claimed_by_name||'operator tidak tersedia'))].join(', ');
            $('hero-description').textContent = featured ? `Order ${featured.order_no || 'Belum tersedia'} · ${featured.customer || 'Customer belum tersedia'} · ${featured.sku || '—'} · ${featured.planned} ${featured.unit||'dus'} rencana` : tasks.length ? (locked.length ? locked.length+' dipegang '+holders+' · ' : '')+tasks.filter(task=>task.block_reason).length+' terkendala. Lihat daftar tugas.' : 'Tugas baru muncul setelah Admin menyimpan outbound.';
            $('hero-status').textContent = own ? 'TUGAS SIAP DILANJUTKAN' : available ? 'TUGAS TERSEDIA' : 'PENGAMBILAN BARANG';
            $('hero-start').disabled = !featured || !canStart;
            $('hero-start').onclick = () => { if (featured) openTask(featured.id); };
            $('home-queue').hidden = !events.length;
            $('events').replaceChildren();
            for (const item of [...events].sort((a,b)=>a.event.occurred_at.localeCompare(b.event.occurred_at))) {
                const card=el('article',undefined,'pd-event');card.dataset.eventId=item.event_id;
                const heading=el('div',undefined,'pd-event-heading');heading.append(el('h3',item.code),el('span','Tersimpan di perangkat','pd-event-status'));
                card.append(heading,el('p',item.event.kind==='issue'?'Laporan kendala · '+item.event.reason:item.event.kind==='putaway'?'Peletakan · '+item.event.location_code:(item.event.operation==='room_prepare'?'Persiapan kamar · ':item.event.operation==='dock_exit'?'Muat & keluar · ':'Pengambilan lama · ')+item.event.quantity+' '+(item.event.unit||'dus')));
                card.append(el('p',new Date(item.event.occurred_at).toLocaleString('id-ID',{timeZone:snapshot?.timezone||'Asia/Jakarta'}),'pd-event-time'));
                if(item.error)card.append(el('p',operationalErrorMessage(item.error),'error'));
                $('events').append(card);
            }
            if(!events.length) {
                const empty=el('div',undefined,'pd-queue-empty');empty.append(icon('box'),el('h2','Tidak ada hasil tertunda'),el('p','Anda dapat melanjutkan tugas berikutnya.'));
                const back=el('button','Lihat tugas','pd-secondary');back.type='button';back.onclick=()=>showPane('tasks');empty.append(back);$('events').append(empty);
            }
            $('nav-queue-count').hidden = !events.length; $('nav-queue-count').textContent = events.length;
            const name = snapshot?.user_name || 'Operator'; $('operator').textContent = name;
            root.querySelector('.pd-profile').setAttribute('aria-label', 'Profil '+name);
            $('pd-profile-name').textContent = name;
            $('pd-header-operator').textContent=name;$('pd-header-operator').title=name;
            $('operator-username').textContent='@'+(snapshot?.user_username||'—');
            $('pd-profile-username').textContent = snapshot?.user_username || '—';
            $('pd-profile-device').textContent = $('device').textContent;

            $('next-tasks').replaceChildren();
            for (const task of tasks.filter(task => task.id !== featured?.id).slice(0, 3)) {
                const row=el('button',undefined,'pd-next-row'); row.type='button';
                const symbol=el('span',undefined,'pd-task-symbol');symbol.append(icon(task.claimed&&!task.own?'lock':'box'));
                const info=el('span',undefined,'pd-task-info');info.append(el('strong',task.code),el('small','Order '+(task.order_no || 'Belum tersedia')),el('small',`${task.location || '—'} · ${task.planned} ${task.unit||'dus'}`));
                const tail=el('span',undefined,'pd-task-tail');tail.append(el('em',taskStatus(task).label),icon('arrow'));
                row.append(symbol,info,tail);row.dataset.startable=String(!task.block_reason&&(task.own||!task.claimed));row.dataset.own=String(task.own);row.onclick=()=>{if(!task.block_reason&&(task.own||!task.claimed))openTask(task.id);else showPane('tasks');};$('next-tasks').append(row);
            }
            if (!$('next-tasks').children.length) $('next-tasks').append(el('p', 'Tidak ada tugas berikutnya.', 'pd-muted'));
            applyFilter();updateActivity();
        },
    };
}
