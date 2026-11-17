import '../css/pda-workspace.css';
import { initRoomMap } from './pda-room-map.js';
import { createPdaErrorFeedback, operationalErrorMessage, watchOnlineFormErrors } from './pda-feedback.js';
import { BrowserMultiFormatReader } from '@zxing/library';
import { confirmPutawayCancellation } from './pda-confirm.js';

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
        else if(event.detail?.status === 'success') errorFeedback.clear();
    };
    window.addEventListener('scan-fed-back', scanFeedback);

    let handlers = {}, editing = false, filter = 'all', reader = null, cameraGeneration = 0, captureTask = null, partialCapture = false;
    const roomMap = initRoomMap(root);
    let activity = {connected:false, online:navigator.onLine, busy:false, syncing:false, sendingId:null, ready:false};
    let queue = [], featuredTask = null, canStartTask = false, operatorTasks = [];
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
        const status = !activity.online ? 'offline' : activity.syncing ? 'sending' : failed ? 'attention' : online ? 'online' : 'checking';
        const statusBar = root.querySelector('.pd-status');
        statusBar.dataset.status = status;
        statusBar.hidden = status === 'online';
        $('connection').textContent = status === 'offline' ? 'Offline · data tersimpan' : status === 'sending' ? (activity.sendingId ? 'Mengirim antrean…' : 'Memperbarui data…') : status === 'attention' ? 'Kiriman perlu perhatian' : status === 'online' ? 'Terhubung ke server' : 'Belum tersambung ke server';
        $('queue-count').textContent = queue.length;
        for(const id of ['save-dock','save-pick','capture-next','capture-partial-toggle']) if($(id)) $(id).disabled=activity.busy;
        for (const button of root.querySelectorAll('[data-putaway-save]')) button.disabled=activity.busy||!activity.ready||button.dataset.blocked==='true';
        $('sync').disabled = activity.busy || !activity.online || !queue.length;
        $('sync').setAttribute('aria-busy', String(activity.syncing));
        $('sync-label').textContent = activity.syncing ? 'Sedang sinkronisasi…' : !queue.length ? 'Tidak ada kiriman tertunda' : !activity.online ? 'Menunggu koneksi' : failed ? 'Coba kirim ulang' : 'Kirim '+queue.length+' antrean';
        $('queue-summary').textContent = queue.length ? queue.length+' kiriman belum dikonfirmasi server'+(failed ? ' · '+failed+' perlu perhatian' : '') : 'Semua kiriman sudah dikonfirmasi server.';
        $('queue-help').textContent = !queue.length ? 'Hasil pengambilan berikutnya akan muncul di sini.' : !activity.online ? 'Kembali ke area dengan WiFi. Antrean akan dikirim otomatis saat tersambung.' : failed ? 'Periksa pesan pada kartu. Antrean tetap tersimpan; kiriman berikutnya menunggu kendala selesai.' : 'Antrean tersimpan di PDA sampai server mengonfirmasi. Jangan hapus data browser.';
        $('hero-start').disabled = !featuredTask || !canStartTask || !activity.ready || activity.busy || !(featuredTask.own || online);
        $('hero-start').querySelector('span').textContent = !featuredTask ? 'Belum ada tugas siap' : !activity.ready ? 'Menunggu persiapan PDA' : !featuredTask.own && !online ? 'Hubungkan untuk menyiapkan' : 'Mulai scan cage';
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
            card.querySelector('.pd-event-status').textContent = sending ? 'Sedang dikirim' : item.error ? 'Perlu perhatian' : 'Menunggu dikirim';
        }
    }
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
        if(name==='profile'){$('pd-profile-notice').hidden=true;updateOperator();}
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
        stopCamera();
        for (const pane of root.querySelectorAll('[data-pda-pane]')) pane.hidden = pane.dataset.pdaPane !== name;
        for (const button of root.querySelectorAll('.pd-nav [data-menu]')) button.setAttribute('aria-current', button.dataset.menu === name ? 'page' : 'false');
        for (const button of root.querySelectorAll('.pd-nav [data-pane]')) {
            button.setAttribute('aria-current', button.dataset.pane === name || (button.dataset.pane === 'putaway' && name === 'putaway-online') || (button.dataset.pane === 'home' && ['tasks','capture','issue'].includes(name)) ? 'page' : 'false');
        }
        updateOperator();
        window.scrollTo({top: 0, behavior: 'instant'});
        handlers.paneChanged?.(name, previousPane);
        return true;
    }
    function showStep(step) {
        $('pda-capture-feedback').hidden=true;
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
    root.addEventListener('click', event => {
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
        $('pda-camera-title').textContent = input.id === 'putaway-location' ? 'Pindai lokasi tujuan' : 'Pindai cage';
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
    return {
        confirmPutawayCancellation,
        setHandlers(value) { handlers = value; },
        feedback(message, error) {
            if(error && message) errorFeedback.show(message, {repeat:true});
            else errorFeedback.clear();
            if (popup === 'profile') {
                $('pd-profile-notice').hidden = !message;
                $('pd-profile-notice').textContent = message;
                return true;
            }
            const inline=error&&!$('capture').hidden;
            $('pda-capture-feedback').hidden=!inline;
            $('pda-capture-feedback').textContent=inline?message:'';
            return inline || (error && !!message);
        },
        openScanner,
        renderMap(locations) { roomMap.render(locations); },
        state(value) { activity = value; updateActivity(); },
        enterCapture(task) {
            captureTask = task; editing = true; partialCapture = false;
            const dock=task.finalization==='dock_exit';
            $('capture-heading').textContent=dock?'Muat & Keluar':'Pengambilan (transaksi lama)';
            $('capture-dock-hint').hidden=!dock;
            $('capture-dock-hint').textContent=Number(task.planned)===Number(task.remaining)?'Scan saat cage dimuat ke truk. Scan penuh langsung mencatat keluar; pilih Ambil sebagian jika jumlahnya berbeda.':'Scan saat dimuat ke truk, lalu isi jumlah aktual dan hasil timbang sisa bila berdus.';
            $('capture-partial-toggle').hidden=!!task.zoned||!dock||Number(task.planned)!==Number(task.remaining);
            $('capture-partial-toggle').setAttribute('aria-pressed','false');$('capture-partial-toggle').textContent='Ambil sebagian';
            $('dock-inline-confirm').hidden=!dock;$('capture-review').hidden=dock;
            if(task.zoned){
                $('capture-dock-hint').hidden=false;
                $('capture-dock-hint').textContent=task.finalization==='room_prepare'?'Scan cage setelah diambil dari petak dan siap dibawa ke bawah. Stok belum dicatat keluar.':task.weighed?'Scan nomor order saat barang tanpa cage dimuat ke truk.':'Scan cage utuh saat dimuat ke truk. Stok keluar setelah sinkronisasi berhasil.';
                $('capture-heading').textContent=task.finalization==='room_prepare'?'Ambil dari kamar':'Pemuatan dock';
            }
            $('capture-quantity-label').textContent = task.unit === 'kg' ? 'Berat aktual keluar (kg)' : 'Jumlah dus aktual';
            $('capture-title').replaceChildren(el('strong',task.code),el('p',task.sku+' · '+task.planned+' '+(task.unit||'dus')+' rencana'+(task.estimated_kg!=null?' · estimasi '+task.estimated_kg+' kg':'')),el('small','Lokasi asal'),el('b',(task.location||'Tanpa lokasi')+' · Level '+(task.level??'—')));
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
        enterReport() { editing = true; updateIssueFields(); showPane('issue', true); },
        partialRequested() { return partialCapture; },
        scanned() { $('capture-partial-toggle').hidden=true;$('capture-dock-hint').hidden=true;showStep(1); },
        review() {
            const rows = [['Cage', captureTask.code], ['No. Order', captureTask.order_no || 'Belum tersedia'], ['Tujuan pengiriman', captureTask.destination || 'Belum tersedia'], ['Lokasi asal', captureTask.location || '—'], [captureTask.unit==='kg'?'Kg aktual':'Dus aktual', $('quantity').value+' '+(captureTask.unit||'dus')]];
            if (captureTask.unit !== 'kg' && Number($('quantity').value) < captureTask.remaining) rows.push(['Gross sisa', $('gross').value+' kg']);
            $('capture-review-values').replaceChildren(...rows.map(([label,value]) => { const row=el('div'); row.append(el('dt',label), el('dd',value)); return row; }));
            showStep(2);
        },
        finish(pane = 'home') { editing = false; captureTask = null; showPane(pane, true); },
        applyFilter,
        render(snapshot, events, tasks, openTask, canStart = false) {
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
            queue = events; featuredTask = featured; canStartTask = canStart; operatorTasks = tasks.filter(task=>task.own);
            $('hero-code').textContent = featured?.code || (tasks.length ? 'Belum ada tugas siap' : 'Tidak ada pengambilan');
            $('hero-room').textContent = featured?.location ? 'Lokasi '+featured.location : 'Peta tersimpan di PDA';
            const locked = tasks.filter(task=>task.claimed&&!task.own&&!task.block_reason);
            const holders = [...new Set(locked.map(task=>task.claimed_by_name||'operator tidak tersedia'))].join(', ');
            $('hero-description').textContent = featured ? `${featured.location || 'Tanpa lokasi'} · ${featured.planned} ${featured.unit||'dus'} rencana` : tasks.length ? (locked.length ? locked.length+' dipegang '+holders+' · ' : '')+tasks.filter(task=>task.block_reason).length+' terkendala. Lihat daftar tugas.' : 'Tugas baru muncul setelah Admin menyimpan outbound.';
            $('hero-status').textContent = own ? 'TUGAS SIAP DILANJUTKAN' : available ? 'TUGAS TERSEDIA' : 'PENGAMBILAN BARANG';
            $('hero-start').disabled = !featured || !canStart;
            $('hero-start').onclick = () => { if (featured) openTask(featured.id); };
            $('home-queue').hidden = !events.length;
            $('events').replaceChildren();
            for (const item of [...events].sort((a,b)=>a.event.occurred_at.localeCompare(b.event.occurred_at))) {
                const card=el('article',undefined,'pd-event');card.dataset.eventId=item.event_id;
                const heading=el('div',undefined,'pd-event-heading');heading.append(el('h3',item.code),el('span','Menunggu dikirim','pd-event-status'));
                card.append(heading,el('p',item.event.kind==='issue'?'Laporan kendala · '+item.event.reason:item.event.kind==='putaway'?'Peletakan · '+item.event.location_code:(item.event.operation==='room_prepare'?'Persiapan kamar · ':item.event.operation==='dock_exit'?'Muat & keluar · ':'Pengambilan lama · ')+item.event.quantity+' '+(item.event.unit||'dus')));
                card.append(el('p',new Date(item.event.occurred_at).toLocaleString('id-ID',{timeZone:snapshot?.timezone||'Asia/Jakarta'}),'pd-event-time'));
                if(item.error)card.append(el('p',operationalErrorMessage(item.error),'error'));
                $('events').append(card);
            }
            if(!events.length) {
                const empty=el('div',undefined,'pd-queue-empty');empty.append(icon('box'),el('h2','Antrean kosong'),el('p','Tidak ada kiriman yang menunggu. Anda dapat melanjutkan tugas berikutnya.'));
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
                const info=el('span',undefined,'pd-task-info');info.append(el('strong',task.code),el('small',`${task.location || '—'} · ${task.planned} ${task.unit||'dus'}`));
                const tail=el('span',undefined,'pd-task-tail');tail.append(el('em',task.block_reason?'Kendala':task.own?'Tugas saya':task.claimed?(task.claimed_by_name||'Operator tidak tersedia'):'Tersedia'),icon('arrow'));
                row.append(symbol,info,tail);row.dataset.startable=String(!task.block_reason&&(task.own||!task.claimed));row.dataset.own=String(task.own);row.onclick=()=>{if(!task.block_reason&&(task.own||!task.claimed))openTask(task.id);else showPane('tasks');};$('next-tasks').append(row);
            }
            if (!$('next-tasks').children.length) $('next-tasks').append(el('p', 'Tidak ada tugas berikutnya.', 'pd-muted'));
            applyFilter();updateActivity();
        },
    };
}
