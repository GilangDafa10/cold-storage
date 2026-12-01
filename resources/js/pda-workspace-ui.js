import { setOptionalText } from './optional-text.js';
import '../css/pda-workspace.css';
import '../css/pda-notifications.css';
import { initRoomMap } from './pda-room-map.js';
import { createPdaErrorFeedback, operationalErrorMessage, watchOnlineFormErrors } from './pda-feedback.js';
import { BrowserMultiFormatReader, DecodeHintType } from '@zxing/library';
import { confirmPutawayCancellation, showPutawayGuide } from './pda-confirm.js';
import { taskHeader, taskDetails, taskStatus, taskActionReason, updateTaskAction } from './pda-task-card.js';
import { createPdaNotifications, pdaConnectionStatus, notificationPresentation } from './pda-notifications.js';
import { locationCodeNode } from './location-code.js';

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
    let roomHandoff = null;
    const handoffResult = el('div', undefined, 'pd-room-handoff-result');
    const handoffMessage = el('div', undefined, 'pd-info');
    handoffMessage.setAttribute('role', 'status');
    const handoffHeading = el('strong');
    const handoffDescription = el('p');
    const handoffNext = el('button', undefined, 'pd-primary');
    handoffNext.type = 'button';
    handoffMessage.append(handoffHeading, handoffDescription);
    handoffResult.append(handoffMessage, handoffNext);
    handoffResult.hidden = true;
    $('capture').append(handoffResult);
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
        $('pd-notification-count').textContent = '';
        $('pd-notification-count').hidden = !messages.length;
        const unread = messages.filter(item => item.type === 'info').length, actions = messages.length - unread;
        root.querySelector('.pd-notifications-button').setAttribute('aria-label', `Notifikasi, ${unread} informasi belum dibaca, ${actions} perlu tindakan`);
        $('pd-notification-items').replaceChildren();
        for (const message of messages) {
            const item = el('article', undefined, 'pd-notification-item');
            item.dataset.type = message.type;
            const presentation = notificationPresentation(message);
            item.dataset.key = message.key;
            const heading = el('div', undefined, 'pd-notification-heading');
            const symbol = el('div', undefined, 'pd-notification-symbol');
            symbol.dataset.icon = presentation.icon; symbol.setAttribute('aria-hidden', 'true');
            if (presentation.icon === 'box') symbol.append(icon('box'));
            else {
                const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('fill', 'none'); svg.setAttribute('stroke', 'currentColor'); svg.setAttribute('stroke-width', '1.6');
                const circle = document.createElementNS(svg.namespaceURI, 'circle'); circle.setAttribute('cx', '12'); circle.setAttribute('cy', '12'); circle.setAttribute('r', '9');
                const path = document.createElementNS(svg.namespaceURI, 'path'); path.setAttribute('d', presentation.icon === 'clock' ? 'M12 6v6l4 2' : 'M12 7v6m0 3v1');
                svg.append(circle, path); symbol.append(svg);
            }
            const copy = el('div', undefined, 'pd-notification-copy');
            copy.append(el('strong', presentation.title), el('p', presentation.summary)); heading.append(symbol, copy);
            const button = el('button', presentation.action, 'pd-notification-link'); button.type = 'button';
            button.append(icon('arrow'));
            button.onclick = () => {
                if (!showPane(message.pane)) return;
                if (message.type === 'info') { notifications.read(message.readKeys); updateNotifications(); }
            };
            item.append(heading, button);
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
        positionNotifications();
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
        $('queue-summary').hidden = !queue.length;
        $('queue-help').hidden = !queue.length;
        $('sync').closest('.pd-action-bar').hidden = !queue.length;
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
    let torchTrack = null, torchOn = false, torchBusy = false;
    function updateTorch() {
        const button = $('pda-camera-flash');
        button.disabled = !torchTrack || torchBusy;
        button.setAttribute('aria-pressed', String(torchOn));
        button.setAttribute('aria-label', !torchTrack ? 'Flash tidak tersedia' : torchOn ? 'Matikan flash' : 'Nyalakan flash');
        $('pda-camera-flash-state').textContent = !torchTrack ? 'Tak tersedia' : torchOn ? 'Nyala' : 'Mati';
    }
    function detectTorch() {
        if ($('pda-camera-dialog').hidden) return;
        const track = $('pda-video').srcObject?.getVideoTracks?.()[0];
        try { torchTrack = track?.getCapabilities?.().torch && track.applyConstraints ? track : null; }
        catch { torchTrack = null; }
        updateTorch();
    }
    function stopCamera() {
        cameraGeneration++;
        reader?.reset(); reader = null;
        const video = $('pda-video');
        video.srcObject?.getTracks?.().forEach(track => track.stop());
        video.srcObject = null;
        torchTrack = null; torchOn = false; torchBusy = false; updateTorch();
        $('pda-camera-dialog').hidden = true;
    }
    function closeHeaderPopup(restoreFocus = false) {
        const previous = popup; popup = null;
        for (const panel of root.querySelectorAll('[data-header-panel]')) panel.hidden = true;
        for (const button of root.querySelectorAll('[data-header-popup]')) button.setAttribute('aria-expanded', 'false');
        if (restoreFocus && previous) root.querySelector(`[data-header-popup="${previous}"]`).focus();
    }
    function positionNotifications() {
        const panel = $('pd-notifications-popup');
        if (panel.hidden) return;
        const button = root.querySelector('[data-header-popup="notifications"]').getBoundingClientRect();
        const viewport = window.visualViewport;
        const viewportBottom = (viewport?.offsetTop || 0) + (viewport?.height || window.innerHeight);
        const nav = root.querySelector('.pd-nav')?.getBoundingClientRect();
        const bottom = nav && nav.top > button.bottom + 100 ? Math.min(viewportBottom, nav.top) : viewportBottom;
        const top = button.bottom + 14;
        panel.style.top = `${top}px`;
        panel.style.maxHeight = `${Math.max(100, bottom - top - 12)}px`;
        const rect = panel.getBoundingClientRect();
        panel.style.setProperty('--pd-notification-arrow', `${Math.max(20, Math.min(rect.width - 20, button.left + button.width / 2 - rect.left - 1))}px`);
    }
    window.addEventListener('resize', positionNotifications);
    window.addEventListener('scroll', positionNotifications, {passive:true});
    window.visualViewport?.addEventListener('resize', positionNotifications);
    window.visualViewport?.addEventListener('scroll', positionNotifications);
    function positionProfile() {
        const panel = $('pd-profile-popup');
        if (panel.hidden) return;
        const trigger = root.querySelector('[data-header-popup="profile"]').getBoundingClientRect();
        const viewport = window.visualViewport;
        const left = viewport?.offsetLeft || 0, top = viewport?.offsetTop || 0;
        const width = viewport?.width || window.innerWidth, height = viewport?.height || window.innerHeight;
        const panelWidth = Math.min(280, width - 28);
        const panelLeft = Math.max(left + 14, Math.min(root.getBoundingClientRect().right - 14 - panelWidth, left + width - 14 - panelWidth));
        const panelTop = trigger.bottom + 14;
        panel.style.width = `${panelWidth}px`;
        panel.style.left = `${panelLeft}px`;
        panel.style.top = `${panelTop}px`;
        panel.style.setProperty('--pd-profile-available-height', `${Math.max(80, top + height - panelTop - 12)}px`);
        panel.style.setProperty('--pd-profile-arrow', `${Math.max(16, Math.min(panelWidth - 16, trigger.left + trigger.width / 2 - panelLeft - 1))}px`);
    }
    window.addEventListener('resize', positionProfile);
    window.addEventListener('scroll', positionProfile, {passive:true});
    window.visualViewport?.addEventListener('resize', positionProfile);
    window.visualViewport?.addEventListener('scroll', positionProfile);
    function openHeaderPopup(name) {
        if(name==='profile'){$('pd-profile-notice').hidden=true;updateOperator();}
        if (popup === name) { closeHeaderPopup(true); return; }
        closeHeaderPopup(); popup = name;
        root.querySelector(`[data-header-panel="${name}"]`).hidden = false;
        root.querySelector(`[data-header-popup="${name}"]`).setAttribute('aria-expanded', 'true');
        positionProfile();
        positionNotifications();
        root.querySelector(`[data-header-panel="${name}"] [data-header-close]`).focus({preventScroll:true});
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
        root.querySelectorAll('[data-task-filter]').forEach(button => {
            button.setAttribute('aria-pressed', String(button.dataset.taskFilter === filter));
            const count = button.querySelector('[data-filter-count]');
            if (count) count.textContent = displayedTasks.filter(task => button.dataset.taskFilter === 'all' || button.dataset.taskFilter === 'own' && task.own || button.dataset.taskFilter === 'available' && !task.claimed).length;
        });
    }
    function icon(name) { return $('pd-'+name+'-icon').content.cloneNode(true); }
    function roomCaptureDetails(task) {
        const route = el('div', undefined, 'pd-room-handoff-route');
        const source = el('div');
        const location = el(task.location ? 'button' : 'strong', undefined, 'pd-room-handoff-location');
        location.append(locationCodeNode(task.location || 'Belum tersedia'));
        if (task.level != null) location.append(el('small', 'Level '+task.level));
        if (task.location) {
            location.type = 'button';
            location.dataset.taskMapLocation = task.location;
            location.setAttribute('aria-label', 'Lihat lokasi '+task.location+' di peta');
        }
        source.append(el('small', 'Lokasi asal'), location);
        const arrow = el('span', '→');
        arrow.setAttribute('aria-hidden', 'true');
        const destination = el('div');
        destination.append(el('small', 'Tujuan'), el('strong', 'Transit'));
        route.append(source, arrow, destination);

        const summary = el('dl', undefined, 'pd-shipping-context');
        const unit = task.unit || 'dus';
        for (const [label, value] of [
            ['No. Order', task.order_no], ['Rencana ambil', task.planned+' '+unit],
            ['SKU', task.sku], ['Isi cage', task.remaining == null ? null : task.remaining+' '+unit],
        ]) {
            const row = el('div');
            row.append(el('dt', label), el('dd', value ?? 'Belum tersedia'));
            summary.append(row);
        }
        return [route, summary];
    }
    function showRoomHandoff(confirmed) {
        const badge = $('capture-title').querySelector('.pd-label');
        badge.textContent = confirmed ? 'Di transit' : 'Menunggu sinkronisasi';
        badge.dataset.status = confirmed ? 'own' : 'pending';
        handoffHeading.textContent = confirmed ? 'Scan berhasil' : 'Scan tersimpan di PDA';
        handoffDescription.textContent = confirmed ? roomHandoff.description : 'Menunggu konfirmasi server.';
        handoffNext.textContent = confirmed ? 'Kembali ke daftar tugas' : 'Lihat antrean';
        handoffNext.dataset.pane = confirmed ? 'tasks' : 'queue';
        handoffResult.hidden = false;
        handoffNext.focus({preventScroll:true});
    }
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
        if (link) {
            const fromActivePutaway = root.dataset.activePane === 'putaway'
                && link.closest('#putaway-form[data-pda-form-open="true"]');
            const otherFormOpen = editing || (onlineFormOpen() && !fromActivePutaway);
            let message;
            if (otherFormOpen) {
                message = 'Selesaikan atau batalkan form yang sedang terbuka.';
            } else if (!navigator.onLine) {
                message = 'Perubahan tujuan dan pindah lokasi memerlukan koneksi server.';
            } else if (fromActivePutaway && activity.busy) {
                message = 'Tunggu proses yang sedang berjalan selesai.';
            }
            if (message) {
                event.preventDefault();
                notify(message);
            }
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
    $('pda-camera').addEventListener('keydown', event => {
        if (captureTask?.finalization !== 'room_prepare' || event.ctrlKey || event.metaKey || event.altKey
            || event.key.length !== 1 || event.key === ' ') return;
        // Let a keyboard scanner start from the focused scan tile and continue in the existing input.
        event.preventDefault();
        if ($('pda-manual-controls').hidden) $('pda-manual-toggle').click();
        const barcode = $('barcode');
        barcode.value = event.key;
        barcode.focus();
    });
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
    const scanningOrder = () => scanInput.id === 'barcode' && captureTask?.weighed;
    const openScanner = async (input = $('barcode'), complete = () => handlers.scan?.()) => {
        scanInput = input; scanComplete = complete;
        stopCamera();
        const generation = cameraGeneration;
        $('pda-camera-dialog').hidden = false;
        $('pda-camera-title').textContent = input.id === 'putaway-location' ? 'Pindai lokasi tujuan' : scanningOrder() ? 'Pindai QR surat jalan' : 'Pindai cage';
        $('pda-camera-heading').textContent = $('pda-camera-title').textContent;
        $('pda-camera-status').hidden = true;
        $('pda-camera-close').focus();
        reader = new BrowserMultiFormatReader();
        try {
            await reader.decodeFromVideoDevice(undefined, $('pda-video'), result => {
                if (!result || generation !== cameraGeneration) return;
                scanInput.value = result.getText(); stopCamera(); scanComplete();
            });
            if (generation !== cameraGeneration) $('pda-video').srcObject?.getTracks?.().forEach(track => track.stop());
            else detectTorch();
        } catch {
            if (generation === cameraGeneration) {
                reader?.reset(); reader = null;
                torchTrack = null; torchOn = false; updateTorch();
                $('pda-camera-status').textContent = 'Kamera tidak tersedia. Izinkan akses kamera, pilih dari galeri atau ketik kode.';
                $('pda-camera-status').hidden = false;
            }
        }
    };
    $('pda-video').addEventListener('loadedmetadata', detectTorch);
    $('pda-camera-flash').onclick = async () => {
        if (!torchTrack || torchBusy) return;
        const track = torchTrack, generation = cameraGeneration, next = !torchOn;
        torchBusy = true; updateTorch();
        try {
            await track.applyConstraints({advanced:[{torch:next}]});
            if (generation === cameraGeneration && track === torchTrack) torchOn = next;
        } catch {
            if (generation === cameraGeneration) {
                $('pda-camera-status').textContent = 'Flash tidak tersedia pada perangkat ini.';
                $('pda-camera-status').hidden = false;
            }
        } finally {
            if (generation === cameraGeneration) { torchBusy = false; updateTorch(); }
        }
    };
    $('pda-camera').onclick = () => openScanner();
    $('pda-camera-close').onclick = stopCamera;
    $('pda-camera-dialog').addEventListener('keydown', event => {
        if (event.key === 'Escape') stopCamera();
        if (event.key === 'Tab') {
            const controls = [...$('pda-camera-dialog').querySelectorAll('button:not([disabled])')];
            const first = controls[0], last = controls.at(-1);
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
    const openGallery = () => { stopCamera(); $('pda-gallery').click(); };
    $('pda-gallery-open').onclick = () => { scanInput = $('barcode'); scanComplete = () => handlers.scan?.(); openGallery(); };
    root.querySelector('[data-pick-gallery]').onclick = openGallery;
    $('pda-gallery').onchange = async event => {
        const file = event.target.files?.[0];
        if (!file) return;
        const url = URL.createObjectURL(file);
        // Search the whole A4 photo. The live camera uses the reader's normal frame retries.
        const hints = scanningOrder() ? new Map([[DecodeHintType.TRY_HARDER, true]]) : undefined;
        const decoder = new BrowserMultiFormatReader(hints);
        try { const result = await decoder.decodeFromImageUrl(url); scanInput.value = result.getText(); scanComplete(); }
        catch { notify(scanningOrder() ? 'QR surat jalan tidak terbaca. Coba foto lebih dekat atau ketik nomor order.' : 'QR / barcode tidak terbaca. Gunakan gambar lebih jelas atau ketik kode cage.'); }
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
        feedback(message, error, options = {}) {
            if(message) errorFeedback.show(message, {repeat:!!error, error:!!error, retry:options.retry});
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
            const room = task.finalization === 'room_prepare';
            const dock=task.finalization==='dock_exit';
            const legacy=!dock&&!task.zoned, compact=room||dock||legacy;
            $('capture').dataset.loadingCompact=String(compact);
            $('capture').dataset.roomPreparation=String(room);
            $('capture-form').hidden = false;
            $('capture-report').hidden = false;
            handoffResult.hidden = true;
            roomHandoff = null;
            $('capture-scan-label').textContent=task.weighed?'Barcode / QR order':'Barcode / QR cage';
            $('barcode').placeholder=task.weighed?'Scan nomor order':'Pindai atau ketik kode';
            $('pda-manual-controls').hidden=compact;
            $('pda-manual-toggle').setAttribute('aria-expanded',String(!compact));
            $('pda-gallery-open').hidden=compact;
            $('pda-camera').querySelector('strong').textContent = task.weighed ? 'Pindai QR surat jalan' : room ? 'Scan cage' : 'Pindai barcode / QR cage';
            $('pda-camera').querySelector('small').textContent = room ? 'Barcode atau label penerimaan' : 'Ketuk untuk langsung mulai scan';
            const manualLabel=[...$('pda-manual-toggle').childNodes].find(node=>node.nodeType===3&&node.textContent.trim());
            if(manualLabel)manualLabel.textContent=compact?'Ketik kode':'Ketik kode manual';
            $('capture-report').lastChild.textContent=compact?'Lapor kendala':'Lapor kendala · Barang belum diambil';
            $('capture-heading').textContent=dock?'Muat & Keluar':'Pengambilan (transaksi lama)';
            $('capture-dock-hint').hidden=!dock;
            $('capture-dock-hint').textContent=Number(task.planned)===Number(task.remaining)?'Scan saat cage dimuat ke truk. Scan penuh langsung mencatat keluar; pilih Ambil sebagian jika jumlahnya berbeda.':'Scan saat dimuat ke truk, lalu isi jumlah aktual dan hasil timbang sisa bila berdus.';
            $('capture-partial-toggle').hidden=!!task.zoned||!dock||Number(task.planned)!==Number(task.remaining);
            $('capture-partial-toggle').setAttribute('aria-pressed','false');$('capture-partial-toggle').textContent='Ambil sebagian';
            $('dock-inline-confirm').hidden=!dock;$('save-dock').hidden=!dock;$('capture-review').hidden=dock;
            if(task.zoned){
                $('capture-dock-hint').hidden=false;
                $('capture-dock-hint').textContent=room?'Pindai cage saat siap dibawa ke transit.':task.weighed?'Scan nomor order saat barang tanpa cage dimuat ke truk.':'Scan cage utuh saat dimuat ke truk. Stok keluar setelah sinkronisasi berhasil.';
                $('capture-heading').textContent=room?'Ambil dari Kamar':'Pemuatan dock';
            }
            if(legacy){
                $('capture-heading').replaceChildren(document.createTextNode('Pengambilan'),el('small','Transaksi lama','pd-capture-legacy-label'));
                $('capture-dock-hint').hidden=false;
                $('capture-dock-hint').textContent=task.unit==='kg'?'Scan cage, lalu isi berat aktual yang diambil.':Number(task.planned)<Number(task.remaining)?'Scan cage, lalu isi jumlah aktual dan timbang sisa.':'Scan cage, lalu isi jumlah aktual yang diambil.';
            }
            $('capture-quantity-label').textContent = task.unit === 'kg' ? 'Berat aktual keluar (kg)' : 'Jumlah dus aktual';
            if (room) {
                $('capture-title').replaceChildren(taskHeader(task), ...roomCaptureDetails(task));
                showPane('capture', true); showStep(0);
                return;
            }
            const details=taskDetails(task);
            if(compact){
                // Shipping below supplies the order once; retain the separate remaining quantity.
                details.querySelector('p.pd-task-meta')?.remove();
                const map=details.querySelector('.pd-task-map-link');
                if(map){map.textContent='Peta';const symbol=root.querySelector('.pd-nav [data-pane="map"] svg');if(symbol)map.prepend(symbol.cloneNode(true));}
            }
            $('capture-title').replaceChildren(taskHeader(task),details);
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
        roomHandoffQueued(eventId) {
            roomHandoff = {eventId, description: Number(captureTask.planned) < Number(captureTask.remaining)
                ? 'Cage di transit. Menunggu timbang Admin.' : 'Cage di transit. Siap dimuat di Dock.'};
            captureTask = null;
            editing = false;
            $('capture-form').hidden = true;
            $('capture-report').hidden = true;
            showRoomHandoff(false);
        },
        roomHandoffConfirmed(eventId) {
            if (roomHandoff?.eventId !== eventId || root.dataset.activePane !== 'capture') return false;
            showRoomHandoff(true);
            roomHandoff = null;
            return true;
        },
        enterReport() { captureTask = null; editing = true; updateIssueFields(); showPane('issue', true); },
        partialRequested() { return partialCapture; },
        scanned() { errorFeedback.show('Scan berhasil.', {error:false});$('capture-partial-toggle').hidden=true;$('capture-dock-hint').hidden=true;showStep(1); },
        review() {
            const rows = [['Cage', captureTask.code], ['No. Order', captureTask.order_no || 'Belum tersedia'], ['Tujuan pengiriman', captureTask.destination || 'Belum tersedia'], ['Lokasi asal', captureTask.location], [captureTask.unit==='kg'?'Kg aktual':'Dus aktual', $('quantity').value+' '+(captureTask.unit||'dus')]];
            if (captureTask.unit !== 'kg' && Number($('quantity').value) < captureTask.remaining) rows.push(['Gross sisa', $('gross').value+' kg']);
            $('capture-review-values').replaceChildren(...rows.map(([label,value]) => { const row=el('div'); row.append(el('dt',label), setOptionalText(el('dd'),value)); return row; }));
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
                const empty=el('div',undefined,'pd-queue-empty');empty.append(icon('box'),el('h2','Tidak ada hasil tertunda'));
                const back=el('button','Lihat tugas','pd-primary');back.type='button';back.onclick=()=>showPane('tasks');empty.append(back);$('events').append(empty);
            }
            $('nav-queue-count').hidden = !events.length; $('nav-queue-count').textContent = events.length;
            const name = snapshot?.user_name || 'Operator'; $('operator').textContent = name;
            root.querySelector('.pd-profile').setAttribute('aria-label', 'Profil '+name);
            $('pd-profile-name').textContent = name;
            $('pd-header-operator').textContent=name;$('pd-header-operator').title=name;
            const username = snapshot?.user_username ? '@'+snapshot.user_username : null;
            setOptionalText($('operator-username'), username);
            setOptionalText($('pd-profile-username'), username);
            const initials = $('pd-profile-initials'), role = $('pd-profile-role');
            if (initials) initials.textContent = name.trim().split(/\s+/).slice(0,2).map(part => Array.from(part)[0] || '').join('').toLocaleUpperCase('id-ID');
            if (role) role.textContent = snapshot?.forklift_zone === 'room' ? 'Forklift Kamar' : snapshot?.forklift_zone === 'dock' ? 'Forklift Dock' : 'Forklift';
            setOptionalText($('pd-profile-device'), $('device').textContent);

            $('next-tasks').replaceChildren();
            for (const task of tasks.filter(task => task.id !== featured?.id).slice(0, 5)) {
                const row=el('button',undefined,'pd-next-row'); row.type='button';
                const info=el('span',undefined,'pd-task-info');
                const meta=el('small');meta.append(el('span',`${task.location || '—'} · ${task.planned} ${task.unit||'dus'}`),el('span',task.order_no || 'Order belum tersedia'));
                info.append(el('strong',task.code),meta);
                const status=taskStatus(task),tail=el('span',undefined,'pd-task-tail'),badge=el('em',status.label);badge.dataset.status=status.state;tail.append(badge);
                row.append(info,tail);row.dataset.startable=String(!task.block_reason&&(task.own||!task.claimed));row.dataset.own=String(task.own);row.onclick=()=>{if(!task.block_reason&&(task.own||!task.claimed))openTask(task.id);else showPane('tasks');};$('next-tasks').append(row);
            }
            if (!$('next-tasks').children.length) $('next-tasks').append(el('p', 'Tidak ada tugas berikutnya.', 'pd-muted'));
            applyFilter();updateActivity();
        },
    };
}
