import { locationCodeNode } from './location-code.js';
import { createPdaErrorFeedback, operationalErrorMessage } from './pda-feedback.js';
import { matchesTaskBarcode, explainScanMismatch } from './pda-scan-identity.js';
import { taskHeader, taskDetails, updateTaskAction } from './pda-task-card.js';
import { confirmPdaAction } from './pda-confirm.js';
// This workspace is independent of Livewire so its UI remains usable without WiFi.
export class ServerClock {
    constructor(serverTime, monotonic = () => performance.now(), maxElapsedMs = 16 * 3600 * 1000) {
        this.monotonic = monotonic;
        this.anchor = monotonic();
        this.server = Date.parse(serverTime);
        this.maxElapsedMs = maxElapsedMs;
        if (!Number.isFinite(this.server)) throw new Error('Waktu server tidak valid.');
    }
    now() {
        const elapsed = this.monotonic() - this.anchor;
        if (elapsed < 0 || elapsed > this.maxElapsedMs) throw new Error('Hubungkan kembali ke ante room untuk menyelaraskan jam.');
        return new Date(this.server + elapsed);
    }
}

export function makeEvent(task, quantity, gross, device, clock, uuid = () => crypto.randomUUID(), barcode = task.scan_code || task.barcode || task.code) {
    if (!task.own || !task.claim_token) throw new Error('Siapkan tugas pada PDA ini saat masih terhubung.');
    if (!clock) throw new Error('Hubungkan sebentar untuk menyelaraskan jam sebelum mencatat pengambilan.');
    if (task.zoned) {
        if (!matchesTaskBarcode(task,barcode) || quantity !== Number(task.planned) || gross !== null) throw new Error('Pindai identitas tugas yang benar. Timbang sebagian melalui Admin.');
        return {event_id:uuid(),pick_id:task.id,device_id:device,claim_token:task.claim_token,operation:task.finalization,barcode,
            quantity,unit:task.unit||'dus',gross_remaining:null,occurred_at:clock.now().toISOString()};
    }
    const dock = task.finalization === 'dock_exit';
    if (dock && !matchesTaskBarcode(task,barcode)) throw new Error('Barcode tidak cocok dengan tugas loading dock.');
    if (dock && quantity > task.planned) throw new Error('Jumlah aktual melebihi alokasi tugas.');
    const weight = task.unit === 'kg';
    if (weight) {
        if (!Number.isFinite(quantity) || quantity < 0.01 || quantity > task.remaining || quantity > task.planned || Math.abs(quantity * 100 - Math.round(quantity * 100)) > 0.000001) throw new Error('Jumlah kg aktual tidak valid atau melebihi alokasi.');
    } else {
        if (!Number.isInteger(quantity) || quantity < 1 || quantity > task.remaining) throw new Error('Jumlah dus tidak valid.');
        if (quantity < task.remaining && (!Number.isFinite(gross) || gross <= task.tare || gross - task.tare >= task.net)) throw new Error('Isi hasil timbang ulang sisa cage yang valid.');
    }
    return {event_id:uuid(), pick_id:task.id, device_id:device, claim_token:task.claim_token,
        ...(dock ? {operation:'dock_exit',barcode} : {}), ...(weight ? {unit:'kg'} : {}), quantity, gross_remaining:!weight && quantity < task.remaining ? gross : null, occurred_at:clock.now().toISOString()};
}

export function makeIssueEvent(task, reason, device, clock, uuid = () => crypto.randomUUID()) {
    if (!task.own || !task.claim_token || !clock) throw new Error('Siapkan tugas dan selaraskan jam sebelum melapor.');
    reason=reason.trim();
    if(reason.length<5||reason.length>1000) throw new Error('Alasan kendala wajib 5–1000 karakter.');
    return {kind:'issue',event_id:uuid(),pick_id:task.id,device_id:device,claim_token:task.claim_token,reason,occurred_at:clock.now().toISOString()};
}

// A cage can legitimately serve several orders; only the same pick ID is a duplicate.
export function visiblePickTasks(tasks = [], events = []) {
    const pending = new Set(events.map(item => String(item.pick_id)));
    const seen = new Set();
    return tasks.filter(task => {
        const id = String(task.id);
        if (seen.has(id) || pending.has(id)) return false;
        seen.add(id);
        return true;
    });
}

export function assertQueueOwner(events, userId, previousUserId) {
    if(events.some(item=>(item.user_id??previousUserId)!==userId)) throw new Error('Antrean milik akun sebelumnya masih ada. Login kembali dengan akun tersebut.');
}

export function assertPdaReplacementReady({online, active, events}) {
    if(!online)throw new Error('Hubungkan PDA sebelum mengganti perangkat.');
    if(active)throw new Error('Selesaikan atau batalkan tugas aktif sebelum mengganti PDA.');
    if(events.length)throw new Error('Sinkronkan seluruh antrean sebelum mengganti PDA.');
}

export async function isLogoutQueueEmpty(readEvents) {
    try {
        const events=await readEvents();
        return Array.isArray(events)&&events.length===0;
    } catch { return false; }
}

export async function openStore() {
    return new Promise((resolve,reject) => {
        const request = indexedDB.open('kent-pda-v1',1);
        request.onupgradeneeded = () => {
            request.result.createObjectStore('meta');
            const events = request.result.createObjectStore('events',{keyPath:'event_id'});
            events.createIndex('pick_id','pick_id',{unique:true});
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(new Error('Penyimpanan PDA tidak tersedia. Pengambilan belum disimpan.'));
    });
}
export function storeOperation(db, name, mode, operation) {
    return new Promise((resolve,reject) => {
        let tx, value;
        try {
            tx=mode==='readwrite' ? db.transaction(name,mode,{durability:'strict'}) : db.transaction(name,mode);
        } catch(error) {
            if(error.name!=='TypeError')throw error;
            tx=db.transaction(name,mode);
        }
        operation(tx.objectStore(name),result=>{value=result;});
        tx.oncomplete=()=>resolve(value);
        tx.onerror=()=>reject(new Error('Gagal menyimpan di PDA atau tugas sudah ada dalam antrean. Jangan ambil ulang.'));
        tx.onabort=tx.onerror;
    });
}
const get = (db,store,key) => storeOperation(db,store,'readonly',(s,done)=>{s.get(key).onsuccess=e=>done(e.target.result);});
const put = (db,store,value,key) => storeOperation(db,store,'readwrite',s=>{key===undefined?s.put(value):s.put(value,key);});
const allEvents = db => storeOperation(db,'events','readonly',(s,done)=>{s.getAll().onsuccess=e=>done(e.target.result);});
const removeEvent = (db,id) => storeOperation(db,'events','readwrite',s=>s.delete(id));

export function enqueuePutaway(db, item) {
    return storeOperation(db,'events','readwrite',store=>{
        store.getAll().onsuccess=event=>{
            if(event.target.result.some(row=>row.event.kind==='putaway'&&row.cage_id===item.cage_id)) { store.transaction.abort(); return; }
            store.add(item);
        };
    });
}

export async function requestPersistentStorage(storage) {
    try {
        if (await storage?.persisted?.()) return true;
        return Boolean(await storage?.persist?.());
    } catch {
        // IndexedDB still survives normal restarts; retain the queue even when
        // the browser does not grant protection against automatic eviction.
        return false;
    }
}

export function trackPdaActivity(target = document, elapsed = () => performance.now()) {
    let changed = 1, acknowledged = 0, lastInteraction = elapsed();
    const interact = event => {
        if (!event.isTrusted) return;
        changed += 1;
        lastInteraction = elapsed();
    };
    for (const name of ['pointerdown', 'keydown', 'input', 'wheel']) target.addEventListener(name, interact, {passive:true});
    return {
        current: () => changed > acknowledged && elapsed() - lastInteraction < 60000 ? changed : 0,
        acknowledge: revision => { acknowledged = Math.max(acknowledged, revision); },
    };
}

export function startTaskRefresh({canRefresh, refresh, windowTarget = window, documentTarget = document, interval = 10000}) {
    let running = false, timer = null, stopped = false;
    const tick = async () => {
        if (stopped || running || documentTarget.visibilityState === 'hidden' || !canRefresh()) return;
        running = true;
        try { await refresh(); } finally { running = false; }
    };
    const trigger = () => { void tick().catch(() => {}); };
    const pause = () => { if (timer !== null) windowTarget.clearInterval(timer); timer = null; };
    const resume = () => {
        if (timer === null && !stopped) timer = windowTarget.setInterval(trigger, interval);
        trigger();
    };
    timer = windowTarget.setInterval(trigger, interval);
    windowTarget.addEventListener('focus', trigger);
    windowTarget.addEventListener('pageshow', resume);
    windowTarget.addEventListener('pagehide', pause);
    documentTarget.addEventListener('visibilitychange', trigger);
    return () => {
        stopped = true;
        pause();
        windowTarget.removeEventListener('focus', trigger);
        windowTarget.removeEventListener('pageshow', resume);
        windowTarget.removeEventListener('pagehide', pause);
        documentTarget.removeEventListener('visibilitychange', trigger);
    };
}

async function start(root) {
    const $=id=>document.getElementById(id), base=root.dataset.base.replace(/\/$/,'')+'/';
    if (!globalThis.isSecureContext || typeof crypto.randomUUID !== 'function' || !('serviceWorker' in navigator)) {
        throw new Error('Buka Mode PDA melalui HTTPS agar tugas dan antrean dapat disimpan saat offline.');
    }
    const ui=root.dataset.forklift==='true' ? (await import('./pda-workspace-ui')).init(root) : null;
    const db=await openStore();
    await requestPersistentStorage(navigator.storage);
    const device=await storeOperation(db,'meta','readwrite',(s,done)=>{
        s.get('device').onsuccess=e=>{const id=e.target.result||crypto.randomUUID();s.put(id,'device');done(id);};
    });
    let snapshot=await get(db,'meta','snapshot'), clock=null, csrf=null, busy=false, selected=null, reportSelected=null, ready=false, connected=false, syncing=false, sendingId=null, sessionExpired=false, deviceConflict=false;
    const activity = trackPdaActivity();
    // A real interaction can occur while a map or an unfinished form pauses list polling.
    let activitySending = false;
    setInterval(async () => {
        if (activitySending || busy || syncing || !connected || sessionExpired || deviceConflict
            || !navigator.onLine || document.visibilityState === 'hidden' || !activity.current()) return;
        activitySending = true;
        try { await api('activity'); } catch {} finally { activitySending = false; }
    }, 15000);
    $('device').textContent='PDA '+device.slice(0,8);
    function notice(message,error=false,options={}) {if(error)message=operationalErrorMessage(message);$('notice').textContent=ui?.feedback(message,error,options)?'':message;$('notice').className=ui ? 'pd-notice'+(error?' error':'') : error?'error':'';}
    function state() {
        let now;
        try { now = clock?.now().getTime(); } catch {}
        $('connection').textContent=connected?'Terhubung':'Offline / belum tersambung';
        ui?.state({connected, online:navigator.onLine, busy, syncing, sendingId, sessionExpired, deviceConflict, now, ready:ready&&!!clock});
    }
    async function api(action,data={}) {
        const method=action==='snapshot'?'GET':'POST', activityRevision=activity.current();
        const controller=new AbortController(), timeout=setTimeout(()=>controller.abort(),15000);
        try {
            const response=await fetch(base+'api'+(method==='GET'?'?device_id='+device:'/'+action),{
                method,credentials:'same-origin',cache:'no-store',signal:controller.signal,
                headers:{Accept:'application/json','X-PDA-Activity':activityRevision?'1':'0',...(method==='POST'?{'Content-Type':'application/json','X-CSRF-TOKEN':csrf}: {})},
                ...(method==='POST'?{body:JSON.stringify({device_id:device,...data})}:{}),
            });
            if (response.status===401||response.status===419) {sessionExpired=true;connected=false;state();$('login').hidden=false;throw new Error('Sesi login berakhir. Login kembali dengan akun yang sama; antrean tetap tersimpan.');}
            if(response.status===429) throw new Error('Terlalu banyak permintaan. Tunggu sebentar lalu coba kembali; antrean tetap tersimpan.');
            if(response.status>=500) throw new Error('Server sedang mengalami gangguan. Coba sinkronkan kembali; antrean tetap tersimpan.');
            const payload=await response.json();
            if(payload.data?.device_conflict) {
                $('login').hidden=false;deviceConflict=true;csrf=payload.data.csrf_token||csrf;clock=null;connected=false;state();
            }
            if(!response.ok||payload.status!=='success') throw new Error(payload.message||'Server belum menerima kiriman. Antrean tetap tersimpan.');
            activity.acknowledge(activityRevision);sessionExpired=false;deviceConflict=false;connected=true;state();return payload.data;
        } catch(error) {
            if(error.name==='TypeError'||error.name==='AbortError'){connected=false;state();}
            throw error;
        } finally {clearTimeout(timeout);}
    }
    function node(tag,text,cls) {const el=document.createElement(tag);el.textContent=text;if(cls)el.className=cls;return el;}
    function action(text,handler,disabled=false) {const b=node('button',text);b.disabled=disabled;b.onclick=()=>run(handler);return b;}
    async function run(fn) {
        if(busy)return;busy=true;state();
        try{await fn();}catch(error){notice(operationalErrorMessage(error),true,error?.pdaSyncFailure?{retry:()=>run(sync)}:{});}finally{busy=false;await render();state();}
    }
    async function refresh() {
        const before=performance.now(), fresh=await api('snapshot');
        const events=await allEvents(db);
        assertQueueOwner(events,fresh.user_id,snapshot?.user_id);
        csrf=fresh.csrf_token;delete fresh.csrf_token;
        clock=new ServerClock(new Date(Date.parse(fresh.server_time)+(performance.now()-before)/2).toISOString(), () => performance.now(), (fresh.offline_window_minutes || 960) * 60000);
        snapshot=fresh;await put(db,'meta',snapshot,'snapshot');$('login').hidden=true;
    }
    async function sync() {
        const hadEvents=(await allEvents(db)).length;
        let roomHandoffShown = false;
        syncing=true;state();
        try {
            await refresh();
            for(const item of (await allEvents(db)).sort((a,b)=>a.event.occurred_at.localeCompare(b.event.occurred_at))) {
                sendingId=item.event_id;state();
                try {
                    const receipt=await api(item.event.kind==='putaway'?'putaway-sync':item.event.kind==='issue'?'report':'sync',item.event);
                    if(receipt.event_id!==item.event_id||(item.event.kind==='putaway' ? receipt.cage_id!==item.cage_id||receipt.location_id!==item.event.location_id||receipt.location_code!==item.event.location_code||!receipt.placed_at : receipt.pick_id!==item.pick_id))throw new Error('Konfirmasi server tidak cocok; antrean tetap disimpan.');
                    if(item.event.operation==='room_prepare' && (!receipt.room_prepared_at || receipt.finalization!=='room_prepare')) throw new Error('Konfirmasi persiapan kamar belum lengkap; antrean tetap disimpan.');
                    if(item.event.operation==='dock_exit' && (!receipt.gateout_at || receipt.finalization!=='dock_exit')) throw new Error('Konfirmasi keluar belum lengkap; antrean tetap disimpan.');
                    await removeEvent(db,item.event_id);
                    if (item.event.operation === 'room_prepare' && ui?.roomHandoffConfirmed(item.event_id)) roomHandoffShown = true;
                    sendingId=null;await render();
                } catch(error) {
                    item.error=operationalErrorMessage(error);await put(db,'events',item);
                    // Preserve physical operation order: do not send later picks after a conflict.
                    throw error;
                }
            }
            await refresh();
            notice(ui && (!hadEvents || (hadEvents === 1 && roomHandoffShown)) ? '' : 'Sinkronisasi selesai. Semua kiriman telah dikonfirmasi server.');
        } catch(error) {
            // Only failed synchronization offers retry; validation errors never replay an action.
            if (error && typeof error === 'object') error.pdaSyncFailure = true;
            throw error;
        } finally {syncing=false;sendingId=null;state();}
    }
    async function openTask(id) {
        if(selected||reportSelected)throw new Error('Selesaikan atau batalkan form yang sedang terbuka.');
        if(!ready)throw new Error('Penyimpanan offline belum siap. Hubungkan untuk menyiapkannya.');
        let task=snapshot?.tasks.find(task=>task.id===id);
        if(!task)throw new Error('Tugas tidak tersedia. Perbarui daftar tugas.');
        if((await allEvents(db)).some(event=>event.pick_id===id))throw new Error('Tugas sudah ada dalam antrean. Jangan ambil ulang.');
        if(task.block_reason)throw new Error(task.block_reason);
        if(!task.own && !task.zoned) {
            if(task.claimed)throw new Error('Tugas sedang dipegang '+(task.claimed_by_name||'operator tidak tersedia')+'.');
            if(!connected||!navigator.onLine)throw new Error('Hubungkan PDA untuk menyiapkan tugas baru.');
            await refresh();task=await api('claim',{pick_id:id});
            snapshot.tasks=snapshot.tasks.map(item=>item.id===task.id?task:item);await put(db,'meta',snapshot,'snapshot');
        }
        selected=task;$('capture-title').replaceChildren(document.createTextNode(task.code+' · '),locationCodeNode(task.location));
        $('barcode').value='';$('quantity').value=task.planned;$('quantity').max=task.unit==='kg'||task.finalization==='dock_exit'?Math.min(task.planned,task.remaining):task.remaining;$('quantity').min=task.unit==='kg'?'0.01':'1';$('quantity').step=task.unit==='kg'?'0.01':'1';$('gross').value='';
        ui.enterCapture(task);
    }
    async function openReport(task) {
        if(!ready)throw new Error('Penyimpanan offline belum siap.');
        if(selected||reportSelected)throw new Error('Selesaikan atau batalkan form yang sedang terbuka.');
        if(!task.own){await refresh();task=await api('report-claim',{pick_id:task.id});snapshot.tasks=snapshot.tasks.map(item=>item.id===task.id?task:item);await put(db,'meta',snapshot,'snapshot');}
        reportSelected=task;
        const issueLabel=$('issue-not-picked').parentElement.lastChild;
        if(issueLabel?.nodeType===3)issueLabel.textContent=task.zoned&&task.finalization==='dock_exit'?'Barang belum dimuat ke truk.':'Barang pada tugas ini belum diambil.';
        $('issue-title').textContent=task.code+' · '+task.sku;$('issue-form').reset();ui.enterReport();
    }
    const putaway=ui ? (await import('./pda-putaway.js')).initPutaway(root,{
        run,api,notice,ui,refresh,sync,
        getState:()=>({snapshot,device,clock,ready,connected,busy}),
        setClock:time=>{clock=new ServerClock(time,()=>performance.now(),(snapshot?.offline_window_minutes||960)*60000);},
        saveTask:async task=>{snapshot.putaway_tasks=(snapshot.putaway_tasks||[]).map(row=>row.id===task.id?task:row);await put(db,'meta',snapshot,'snapshot');},
        enqueue:item=>enqueuePutaway(db,item),allEvents:()=>allEvents(db),
    }) : null;
    ui?.setHandlers({
        notice,
        confirmTaskChange: async () => {
            let confirmed = false;
            await run(async () => {
                if (!navigator.onLine) throw new Error('Hubungkan PDA untuk memperbarui dan mengonfirmasi perubahan tugas.');
                await refresh();
                const latest = selected && snapshot.tasks?.find(task => task.id === selected.id);
                if (selected && (!latest?.own || latest.claim_token !== selected.claim_token)) {
                    selected = null; $('capture').hidden = true; ui.finish('tasks');
                }
                putaway?.closeInvalidTask();
                confirmed = true;
                notice('Data tugas diperbarui. Periksa daftar tugas sebelum melanjutkan.');
            });
            return confirmed;
        },
        paneChanged:(name,previous)=>{
            if(name!==previous && canRefreshTasks()) void run(refresh);
        },
        logout: () => run(logout),
        scan:()=>run(async()=>{
            const code=$('barcode').value.trim();
            if(!selected || !matchesTaskBarcode(selected,code)) {
                notice(await explainScanMismatch(code,api,connected&&navigator.onLine,'Barcode tidak cocok dengan tugas yang dipilih.'),true);$('barcode').focus();$('barcode').select();return;
            }
            notice('');
            if(selected.zoned) {
                if(!selected.own) {
                    if(!connected||!navigator.onLine)throw new Error('Hubungkan PDA untuk mengunci tugas saat scan.');
                    selected=await api('claim',{pick_id:selected.id});
                    snapshot.tasks=snapshot.tasks.map(task=>task.id===selected.id?selected:task);await put(db,'meta',snapshot,'snapshot');
                }
                await saveSelected();return;
            }
            if(selected.finalization==='dock_exit' && Number(selected.planned)===Number(selected.remaining) && !ui.partialRequested()) { await saveSelected();return; }
            ui.scanned();
        }),
        review:()=>{
            try {makeEvent(selected,Number($('quantity').value),$('gross').value===''?null:Number($('gross').value),device,clock,()=>crypto.randomUUID(),$('barcode').value.trim());notice('');ui.review();}
            catch(error){notice(operationalErrorMessage(error),true);}
        },
        report:()=>run(async()=>{const task=selected;if(!task)return;selected=null;await openReport(task);}),
    });
    async function render() {
        const events=await allEvents(db), tasks=visiblePickTasks(snapshot?.tasks,events);
        $('queue-count').textContent=events.length;
        for(const id of ['pd-map-refresh','pd-tasks-refresh']) if($(id)) $(id).disabled=busy||!navigator.onLine;
        $('operator').textContent=snapshot?'Operator: '+(snapshot.user_name||snapshot.user_id):'Belum login';
        $('switch-operator').hidden=!snapshot?.can_switch;
        $('tasks').replaceChildren();$('events').replaceChildren();
        const savedAt = snapshot ? new Date(snapshot.server_time) : null;
        const savedFull = savedAt?.toLocaleString('id-ID', {timeZone:snapshot.timezone});
        const today = savedAt && savedAt.toLocaleDateString('id-ID', {timeZone:snapshot.timezone}) === new Date().toLocaleDateString('id-ID', {timeZone:snapshot.timezone});
        $('saved-at').textContent = savedAt ? (ui ? 'Diperbarui '+(today ? savedAt.toLocaleTimeString('id-ID', {hour:'2-digit',minute:'2-digit',timeZone:snapshot.timezone}) : savedFull) : 'Terakhir diperbarui: '+savedFull) : 'Belum ada data tersimpan.';
        $('saved-at').title = savedFull || 'Hubungkan untuk memperbarui.';
        for(let task of tasks) {
            const position=node('p',task.sku+' · ');position.append(locationCodeNode(task.location||'Tanpa lokasi'),document.createTextNode(' · Level '+(task.level??'—')));
            if(ui) {
                const card=node('article','','pd-task pd-pick-card');card.dataset.taskId=task.id;card.dataset.own=String(task.own);card.dataset.claimed=String(task.claimed);
                card.append(taskHeader(task),taskDetails(task,{compact:true}));
                if(task.estimated_kg!==null&&task.estimated_kg!==undefined)card.append(node('p','Estimasi '+task.estimated_kg+' kg · timbang ulang sisa jika ambil sebagian.','pd-muted'));
                if (task.relocations?.length) {
                    const instructions = node('div', '', 'pd-info');
                    const steps = node('ol', '', 'pd-pick-steps');
                    for (const {code, to} of task.relocations) {
                        steps.append(node('li', 'Pindahkan '+code+(to ? ' ke petak '+to : ' ke petak kosong')+'.'));
                    }
                    steps.append(node('li', 'Ambil '+task.code+'.'));
                    instructions.append(node('strong', 'Urutan pengambilan'), steps);
                    card.append(instructions);
                }
                const start=action(task.own?'Lanjutkan':task.claimed?'Sedang dikerjakan':(task.zoned?'Pindai untuk mulai':'Siapkan & mulai'),()=>openTask(task.id));
                start.dataset.taskStart='';start.dataset.compactPick='true';
                const hint=node('p','','pd-task-reason');hint.id='pick-task-reason-'+task.id;hint.dataset.taskReason='';
                updateTaskAction(start,hint,task,{ready,clock,busy,connected});
                card.append(start,hint);
                if(!task.issue_pending&&(task.own||!task.claimed&&connected)){const report=action('Lapor Kendala',()=>openReport(task),!ready||!clock||busy);report.className='pd-report-button';card.append(report);}
                $('tasks').append(card);continue;
            }
            const card=node('article','','card');card.append(node('h3',task.code),node('p','Order '+(task.order_no||'Belum tersedia')),position,
                node('p','Rencana '+task.planned+' '+(task.unit||'dus')+' · sisa '+task.remaining+' '+(task.unit||'dus')),node('p',task.own?'Disiapkan untuk PDA ini':task.claimed?'Dipegang '+(task.claimed_by_name||'operator tidak tersedia'):'Belum disiapkan','muted'));
            if(task.block_reason)card.append(node('p',task.block_reason,'error'));
            if(task.own) card.append(action('Konfirmasi Pengambilan',async()=>{
                if(selected||reportSelected)throw new Error('Selesaikan atau batalkan form yang sedang terbuka.');
                if(!ready)throw new Error('Penyimpanan offline belum siap. Hubungkan untuk menyiapkannya.');
                selected=task;$('capture').hidden=false;$('capture-title').replaceChildren(document.createTextNode(task.code+' · '),locationCodeNode(task.location));
                $('barcode').value='';$('quantity').value=task.planned;$('quantity').max=task.unit==='kg'||task.finalization==='dock_exit'?Math.min(task.planned,task.remaining):task.remaining;$('quantity').min=task.unit==='kg'?'0.01':'1';$('quantity').step=task.unit==='kg'?'0.01':'1';$('gross').value='';
                $('capture').scrollIntoView({behavior:'smooth'});$('barcode').focus();
            },!!task.block_reason));
            else if(!task.claimed)card.append(action('Siapkan di PDA Ini',async()=>{
                if(!ready)throw new Error('Penyimpanan offline belum siap. Tunggu saat tersambung.');
                await refresh();const saved=await api('claim',{pick_id:task.id});
                snapshot.tasks=snapshot.tasks.map(t=>t.id===saved.id?saved:t);await put(db,'meta',snapshot,'snapshot');
                notice('Tugas '+task.code+' dikunci dan tersimpan di PDA ini.');
            },!connected||!!task.block_reason));
            if(snapshot.supervisor&&task.claimed)card.append(action('Lepaskan Kunci PDA',async()=>{
                const reason=prompt('Pastikan tidak ada pengambilan yang belum disinkronkan pada PDA tersebut. Alasan melepas tugas:');
                if(!reason)return;
                if(!confirm('Melepas kunci membatalkan kiriman yang belum tersinkron. Lanjutkan setelah kondisi fisik diperiksa?'))return;
                await api('release',{pick_id:task.id,reason,claim_token:task.claim_token});await refresh();notice('Kunci tugas dilepas.');
            },!connected));
            if(!task.issue_pending&&(task.own||(!task.claimed&&connected)))card.append(action('Lapor Kendala',async()=>{
                if(!ready)throw new Error('Penyimpanan offline belum siap.');
                if(selected||reportSelected)throw new Error('Selesaikan atau batalkan form yang sedang terbuka.');
                if(!task.own){await refresh();task=await api('report-claim',{pick_id:task.id});snapshot.tasks=snapshot.tasks.map(t=>t.id===task.id?task:t);await put(db,'meta',snapshot,'snapshot');}
                reportSelected=task;$('issue-capture').hidden=false;$('issue-title').textContent=task.code+' · '+task.sku;$('issue-reason').value='';$('issue-not-picked').checked=false;$('issue-capture').scrollIntoView({behavior:'smooth'});
            }));
            $('tasks').append(card);
        }
        if(!$('tasks').children.length)$('tasks').append(node('p','Tidak ada tugas yang menunggu.'));
        if(!ui) for(const item of events) {
            const card=node('article','',ui?'pd-event':'card');card.append(node('h3',item.code),node('p',(item.event.kind==='issue'?'Kendala: '+item.event.reason:item.event.quantity+' '+(item.event.unit||'dus'))+' · '+new Date(item.event.occurred_at).toLocaleString('id-ID',{timeZone:snapshot?.timezone||'Asia/Jakarta'})),
                node('p',item.error||'Menunggu konfirmasi server',item.error?'error':'muted'));$('events').append(card);
        }
        if(!ui&&!events.length)$('events').append(node('p','Tidak ada antrean.'));
        const rooms=[...new Set((snapshot?.locations||[]).map(l=>l.room))], current=$('room').value;
        $('room').replaceChildren(...rooms.map(room=>{const o=node('option',ui?'Kamar '+room:room);o.value=room;return o;}));
        if(rooms.includes(current))$('room').value=current;renderMap();
        ui?.render(snapshot,events,tasks,id=>run(()=>openTask(id)),ready&&!!clock&&!busy);
        putaway?.render(snapshot,events);
        if(ui)state();
    }
    function renderMap() {
        if (ui) { ui.renderMap(snapshot?.locations || []); return; }
        $('map').replaceChildren();
        for(const loc of snapshot?.locations||[]) {
            if(loc.room!==$('room').value)continue;
            const el=document.createElement('details');el.className=loc.blocked?'blocked':loc.capacity&&loc.cages.length>=loc.capacity?'full':ui&&!loc.cages.length?'empty':'';
            const summary=node('summary');summary.append(locationCodeNode(loc.code),document.createTextNode(' · '+loc.cages.length+'/'+(loc.capacity??'∞')+' cage'));el.append(summary);
            if(!loc.column)el.append(node('p','Lokasi lama belum dipetakan','muted'));
            for(const cage of loc.cages)el.append(node('p',cage.code+' · Level '+(cage.level??'—')+' · '+cage.sku));
            $('map').append(el);
        }
    }
    async function saveSelected() {
        if(!selected)throw new Error('Pilih tugas terlebih dahulu.');
        if(!matchesTaskBarcode(selected,$('barcode').value.trim()))throw new Error(await explainScanMismatch($('barcode').value,api,connected&&navigator.onLine,'Barcode tidak cocok dengan tugas yang dipilih.'));
        const event=makeEvent(selected,Number($('quantity').value),selected.zoned?null:($('gross').value===''?null:Number($('gross').value)),device,clock,()=>crypto.randomUUID(),$('barcode').value.trim());
        await storeOperation(db,'events','readwrite',s=>s.add({event_id:event.event_id,pick_id:event.pick_id,event,code:selected.code,user_id:snapshot.user_id}));
        selected = null;
        if (event.operation === 'room_prepare' && ui) {
            ui.roomHandoffQueued(event.event_id);
        } else {
            $('capture').hidden = true;
            ui?.finish('queue');
            notice(event.operation === 'dock_exit'
                ? 'Finalisasi muat tersimpan di PDA. Belum tercatat keluar di server sampai sinkronisasi berhasil.'
                : 'Pengambilan tersimpan di PDA. Menunggu konfirmasi server.');
        }
        await render();
        if(navigator.onLine)await sync();
    }
    $('capture-form').onsubmit=e=>{e.preventDefault();run(saveSelected);};
    $('barcode').onkeydown=e=>{if(!ui&&e.key==='Enter'){e.preventDefault();$('quantity').focus();}};
    $('cancel').onclick=()=>{$('capture').hidden=true;selected=null;ui?.finish();};
    $('issue-form').onsubmit=e=>{e.preventDefault();run(async()=>{
        if(!reportSelected||!$('issue-not-picked').checked)throw new Error('Pastikan barang belum diambil.');
        const selectedReason = root.querySelector('input[name="issue-type"]:checked')?.value;
        if (root.querySelector('input[name="issue-type"]') && !selectedReason) throw new Error('Pilih alasan kendala.');
        const note = $('issue-reason').value.trim();
        const reason = selectedReason && selectedReason !== 'Lainnya' ? selectedReason + (note ? ' — ' + note : '') : note;
        const event=makeIssueEvent(reportSelected,reason,device,clock);
        await storeOperation(db,'events','readwrite',s=>s.add({event_id:event.event_id,pick_id:event.pick_id,event,code:reportSelected.code,user_id:snapshot.user_id}));
        reportSelected=null;$('issue-capture').hidden=true;ui?.finish('queue');notice('Laporan tersimpan di PDA. Menunggu penanganan Admin setelah terkirim.');await render();if(navigator.onLine)await sync();
    });};
    $('issue-cancel').onclick=()=>{reportSelected=null;$('issue-capture').hidden=true;ui?.finish();};
    async function logout() {
        notice('');
        if (!navigator.onLine) throw new Error('Hubungkan PDA untuk keluar dari akun.');
        // A different operator may be signed in while this device still has the
        // previous operator's queue. Logout must not require accepting that queue.
        if (!csrf) {
            try { csrf = (await api('snapshot')).csrf_token; } catch(error) { if(!csrf)throw error; }
        }
        const queueEmpty=await isLogoutQueueEmpty(()=>allEvents(db));
        const result = await api('handover',{queue_empty:queueEmpty});
        // Keep the snapshot owner for legacy events without an explicit user_id.
        // The next login still validates queue ownership before sending anything.
        window.location.assign(result.login_url);
    }
    $('switch-operator').onclick=()=>run(logout);
    if($('change-pda')) $('change-pda').onclick=()=>run(async()=>{
        assertPdaReplacementReady({online:navigator.onLine,
            active:!!(selected||reportSelected||putaway?.active()||root.querySelector('[data-pda-form-open="true"]')),
            events:await allEvents(db)});
        if(!await confirmPdaAction({title:'Ganti PDA?',description:'Lepaskan perangkat ini agar akun dapat dipakai pada PDA pengganti. Seluruh tugas dan antrean sinkronisasi harus selesai.',confirmLabel:'Lepaskan PDA'}))return;
        await refresh();
        const result=await api('device-release',{queue_empty:true});
        window.location.assign(result.login_url);
    });
    $('room').onchange=renderMap;
    $('refresh').onclick=()=>run(async()=>{await refresh();notice('Peta dan pick list tersimpan di PDA.');});
    for(const id of ['pd-map-refresh','pd-tasks-refresh']) if($(id)) $(id).onclick=$('refresh').onclick;
    $('sync').onclick=()=>run(sync);
    window.addEventListener('offline',()=>{connected=false;state();if(!ui)notice('Offline. Gunakan tugas yang sudah disiapkan; kiriman tetap tersimpan.');});
    window.addEventListener('online',()=>run(async()=>{const hadEvents=(await allEvents(db)).length;await sync();if(!hadEvents)notice('Koneksi kembali online.');}));
    setInterval(()=>{try{const now=clock?.now();$('clock').textContent=now?'Jam server: '+now.toLocaleTimeString('id-ID',{timeZone:snapshot?.timezone||'Asia/Jakarta'}):'Hubungkan untuk menyelaraskan jam';ui?.notificationTime(now?.getTime() ?? Date.parse(snapshot?.server_time));}catch(e){clock=null;state();notice(e.message,true);}},1000);
    await render();state();
    if('serviceWorker' in navigator) {
        try {
            const scope=new URL('../',base).href;
            const installed=await navigator.serviceWorker.getRegistration(scope);
            ready=!!installed?.active;
            if(navigator.onLine) {
                await navigator.serviceWorker.register(base+'sw.js',{scope});
                await Promise.race([navigator.serviceWorker.ready,new Promise((_,reject)=>setTimeout(()=>reject(new Error('Persiapan offline belum selesai. Periksa koneksi lalu buka ulang Mode PDA.')),15000))]);
                ready=true;
            }
        } catch(error) {notice('Penyimpanan halaman offline belum siap. '+operationalErrorMessage(error),true);}
    }else notice('Browser ini belum mendukung penyimpanan halaman offline.',true);
    if(navigator.onLine)await run(sync);
    else notice('Data tersimpan dapat dibaca. Setelah membuka ulang halaman, hubungkan sebentar untuk menyelaraskan jam sebelum mencatat pengambilan baru.');
    function canRefreshTasks() {
        return navigator.onLine && ready && !busy && !selected && !reportSelected && !putaway?.active()
            && $('login').hidden && ['home', 'tasks', 'putaway'].includes(root.dataset.activePane)
            && !root.querySelector('[data-pda-form-open="true"]');
    }
    if (ui) startTaskRefresh({
        canRefresh: canRefreshTasks,
        refresh: () => run(refresh),
    });
}
if(typeof document!=='undefined') {
    const root=document.getElementById('pda-app');
    if(root)start(root).catch(error=>{
        if(root.dataset.forklift==='true') createPdaErrorFeedback(root).show(operationalErrorMessage(error));
        else document.getElementById('notice').textContent=operationalErrorMessage(error);
    });
}
