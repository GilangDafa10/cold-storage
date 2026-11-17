import { locationCodeNode } from './location-code.js';
import { matchesTaskBarcode, explainScanMismatch } from './pda-scan-identity.js';

export function makePutawayEvent(task, barcode, locationCode, device, clock, events = [], uuid = () => crypto.randomUUID()) {
    if (!task.own || !task.claim_token || !task.location_id) throw new Error('Siapkan tugas peletakan pada PDA ini saat online.');
    if (!clock) throw new Error('Hubungkan sebentar untuk menyelaraskan jam sebelum mencatat peletakan.');
    // SELESAI confirms the prepared task. Scanning is an optional identity check.
    barcode = barcode?.trim() || task.barcode || task.code;
    locationCode = locationCode?.trim() || task.location;
    if (!matchesTaskBarcode(task, barcode)) throw new Error('Barcode cage tidak cocok dengan tugas.');
    if (locationCode !== task.location) throw new Error('Kode lokasi tidak cocok dengan tujuan tugas.');
    if (events.some(item => item.event.kind === 'putaway' && item.cage_id === task.id)) throw new Error('Peletakan sudah tersimpan. Jangan letakkan ulang.');
    const queued = new Set(events.filter(item => item.event.kind === 'putaway' && !item.error).map(item => item.cage_id));
    if ((task.dependencies || []).some(id => !queued.has(id))) throw new Error('Selesaikan peletakan petak belakang terlebih dahulu, lalu perbarui tugas.');
    return {kind:'putaway',event_id:uuid(),cage_id:task.id,device_id:device,claim_token:task.claim_token,
        location_id:task.location_id,barcode,location_code:locationCode,occurred_at:clock.now().toISOString()};
}

export function nextPutawayTask(tasks, events) {
    const queued = new Set(events.filter(item=>item.event.kind==='putaway').map(item=>item.cage_id));
    const completed = new Set(events.filter(item=>item.event.kind==='putaway'&&!item.error).map(item=>item.cage_id));
    const eligible = tasks.filter(task=>!queued.has(task.id)&&(!task.claimed||task.own)
        &&(task.dependencies||[]).every(id=>completed.has(id)));
    return eligible.find(task=>task.own)||eligible[0];
}

export function initPutaway(root, {run, api, getState, saveTask, enqueue, allEvents, sync, refresh, notice, ui, setClock}) {
    const list = root.querySelector('#putaway-tasks'), formHost = root.querySelector('#putaway-form');
    let selected = null, autoPaused = false, scheduled = false;
    let warningEvents = [];
    const attempted = new Set();
    const el = (tag,text,cls) => {const n=document.createElement(tag);n.textContent=text??'';if(cls)n.className=cls;return n;};
    const button = (text,handler,cls='pd-primary') => {const b=el('button',text,cls);b.type='button';b.onclick=()=>run(handler);return b;};
    function updateTransitWarning() {
        const warning = root.querySelector('#putaway-transit-warning');
        if (!warning) return;
        const {snapshot,clock} = getState(), minutes = Number(snapshot?.transit_warning_minutes);
        let now;
        try { now = clock?.now().getTime(); } catch { /* Wait for server clock synchronization. */ }
        const queued = new Set(warningEvents.filter(item=>item.event.kind==='putaway').map(item=>item.cage_id));
        const overdue = snapshot?.forklift_zone !== 'dock' && Number.isFinite(now) && minutes > 0
            && (snapshot?.putaway_tasks||[]).some(task=>!queued.has(task.id)
                && Date.parse(task.transit_started_at) < now - minutes * 60000);
        warning.textContent = overdue ? `Ada cage menunggu lebih dari ${minutes} menit. Periksa kondisi fisik dan dahulukan antrean terlama.` : '';
        warning.hidden = !overdue;
    }
    function close(pause = true) {
        selected=null;autoPaused=pause;formHost.replaceChildren();formHost.removeAttribute('data-pda-form-open');list.hidden=false;ui.finish('putaway');
    }
    async function open(task) {
        const {ready,clock,connected}=getState();
        if (!ready || !clock) throw new Error('Hubungkan untuk menyiapkan halaman offline dan menyelaraskan jam.');
        if ((await allEvents()).some(item=>item.event.kind==='putaway'&&item.cage_id===task.id)) throw new Error('Tugas sudah ada dalam antrean.');
        if (!task.own) {
            if (!connected || !navigator.onLine) throw new Error('Hubungkan PDA untuk mengunci tugas dan lokasi tujuan.');
            task=await api('putaway-claim',{cage_id:task.id});
            setClock(task.server_time);delete task.server_time;
            await saveTask(task);
        }
        selected=task;list.hidden=true;formHost.dataset.pdaFormOpen='true';
        const summary=el('div',undefined,'pd-menu-summary');
        const target=el('b');target.append(locationCodeNode(task.location));
        summary.append(el('strong',task.code),el('p',task.customer+' · '+task.sku+' · '+task.quantity+' '+task.unit),
            el('small',task.returning?'Tujuan pengembalian sisa':'Lokasi tujuan'),target);
        const form=el('form'), scan=el('details'), scanHeading=el('summary','Scan cage (opsional)');
        const field=el('label','Barcode / QR cage','pd-field');field.htmlFor='putaway-barcode';
        const input=el('input');input.id='putaway-barcode';input.autocomplete='off';input.autocapitalize='off';input.spellcheck=false;input.placeholder='Pindai atau ketik kode cage';
        const validateScan=async()=>{
            if(input.value.trim()&&!matchesTaskBarcode(task,input.value.trim())) {
                notice(await explainScanMismatch(input.value,api,getState().connected&&navigator.onLine,'Barcode cage tidak cocok dengan tugas.'),true);input.focus();input.select();return false;
            }
            notice('');return true;
        };
        scan.ontoggle=()=>{if(scan.open)input.focus();};
        const camera=button('Pindai dengan kamera',()=>ui.openScanner(input,()=>{validateScan();input.focus();}),'pd-secondary');
        field.append(input);scan.append(scanHeading,field,camera);
        input.onkeydown=event=>{if(event.key==='Enter'){event.preventDefault();validateScan();}};
        const save=el('button','SELESAI','pd-primary pd-putaway-finish');save.type='submit';save.dataset.putawaySave='';
        const hint=el('p','Tekan SELESAI setelah cage berada di lokasi tujuan.','pd-info');
        const guard=el('p',undefined,'pd-info');guard.dataset.putawayGuard='';guard.hidden=true;
        form.append(hint,guard,save,scan);
        form.onsubmit=event=>{event.preventDefault();return run(async()=>{
            if(!await validateScan())return;
            const state=getState(), events=await allEvents();
            const latest=state.snapshot.putaway_tasks?.find(row=>row.id===selected.id);
            if(!latest||!latest.own||latest.claim_token!==selected.claim_token) throw new Error('Kunci tugas berubah. Kembali ke daftar dan perbarui tugas sebelum melanjutkan.');
            const payload=makePutawayEvent({...selected,dependencies:latest.dependencies},input.value,'',state.device,state.clock,events);
            try {
                await enqueue({event_id:payload.event_id,cage_id:selected.id,event:payload,code:selected.code,user_id:state.snapshot.user_id});
            } catch(error) {
                // Keep the active task visible when durable storage fails.
                notice(error.message||'Hasil belum tersimpan. Jangan letakkan cage ulang.',true);return;
            }
            close(false);notice('Peletakan tersimpan di PDA. Menunggu konfirmasi server.');
            if(navigator.onLine)await sync();
        });};
        const back=button('Lihat antrean',async()=>close(),'pd-secondary');
        const cancel=button('Batalkan persiapan',async()=>{
            const cancelling=selected;
            const check=async()=>{
                if((await allEvents()).some(item=>item.event.kind==='putaway'&&item.cage_id===cancelling.id))throw new Error('Hasil sudah diantrekan. Sinkronkan; jangan batalkan tugas.');
                if(!navigator.onLine)throw new Error('Hubungkan PDA untuk membatalkan persiapan.');
            };
            await check();
            if(!await ui.confirmPutawayCancellation())return;
            await check();
            await api('putaway-cancel',{cage_id:cancelling.id,claim_token:cancelling.claim_token,physical_not_placed:true});
            close();await refresh();notice('Persiapan dibatalkan.');
        },'pd-secondary');
        formHost.replaceChildren(summary,form,back,cancel);
    }
    return {
        active:()=>!!selected,
        tick:updateTransitWarning,
        paneChanged(name,previous) {
            if(name!=='putaway'||previous===name)return;
            autoPaused=false;attempted.clear();
            if(!getState().busy)void run(async()=>{});
        },
        render(snapshot,events) {
            warningEvents=events;
            updateTransitWarning();
            const state=getState();
            root.querySelectorAll('.pd-nav [data-putaway-room]').forEach(node=>{node.hidden=snapshot?.forklift_zone==='dock';});
            if(selected) {
                const latest=snapshot?.putaway_tasks?.find(task=>task.id===selected.id);
                const queued=new Set(events.filter(item=>item.event.kind==='putaway'&&!item.error).map(item=>item.cage_id));
                const lost=!latest?.own||latest.claim_token!==selected.claim_token;
                const waiting=(latest?.dependencies||[]).some(id=>!queued.has(id));
                const message=lost?'Kunci tugas berubah. Kembali ke daftar dan perbarui tugas.':waiting?'Selesaikan peletakan petak belakang terlebih dahulu.':'';
                const guard=formHost.querySelector('[data-putaway-guard]');guard.textContent=message;guard.hidden=!message;
                const save=formHost.querySelector('[data-putaway-save]');
                save.dataset.blocked=String(lost||waiting);
                save.disabled=state.busy||!state.ready||!state.clock||lost||waiting;
                return;
            }
            const queued=new Set(events.filter(item=>item.event.kind==='putaway').map(item=>item.cage_id));
            const tasks=(snapshot?.putaway_tasks||[]).filter(task=>!queued.has(task.id));
            list.replaceChildren();
            for(const task of tasks) {
                const card=el('article',undefined,'pd-task'), top=el('div',undefined,'pd-task-top');
                top.append(el('h3',task.code),el('span',task.returning?'Pengembalian sisa':'Peletakan baru','pd-label'));
                const target=el('p','Tujuan: ');target.append(locationCodeNode(task.location||'Ditentukan saat persiapan'));
                card.append(top,el('p',task.customer+' · '+task.sku),el('p',task.quantity+' '+task.unit),target);
                if(task.claimed)card.append(el('p',task.own?'Disiapkan pada PDA ini':'Dipegang '+(task.claimed_by_name||'operator tidak tersedia'),'pd-muted'));
                if(task.dependencies?.length)card.append(el('p','Dahulukan peletakan di petak belakang.','pd-info'));
                const start=button(task.own?'Lanjutkan':task.claimed?'Sedang dikerjakan':'Siapkan tugas',()=>open(task));
                start.disabled=state.busy||!state.ready||!state.clock||(task.claimed&&!task.own)||(!task.own&&!state.connected);
                card.append(start);list.append(card);
            }
            if(!tasks.length)list.append(el('p',events.some(item=>item.event.kind==='putaway')?'Hasil peletakan menunggu sinkronisasi. Periksa Antrean.':'Tidak ada cage yang menunggu peletakan.','pd-muted'));
            const next=nextPutawayTask(tasks,events);
            const key=next&&snapshot.user_id+':'+next.id+':'+(next.claim_token||'available');
            if(root.dataset.activePane==='putaway'&&!autoPaused&&!scheduled&&!state.busy&&state.ready&&state.clock&&next
                &&(next.own||state.connected&&navigator.onLine)&&!attempted.has(key)) {
                attempted.add(key);scheduled=true;
                queueMicrotask(()=>{
                    scheduled=false;
                    if(root.dataset.activePane==='putaway'&&!autoPaused&&!selected)void run(()=>open(next));
                });
            }
        },
    };
}
