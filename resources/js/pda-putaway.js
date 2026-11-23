import { matchesTaskBarcode, explainScanMismatch } from './pda-scan-identity.js';
import { taskHeader, taskDetails, updateTaskAction } from './pda-task-card.js';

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
    const attempted = new Set();
    const el = (tag,text,cls) => {const n=document.createElement(tag);n.textContent=text??'';if(cls)n.className=cls;return n;};
    const button = (text,handler,cls='pd-primary') => {const b=el('button',text,cls);b.type='button';b.onclick=()=>run(handler);return b;};
    const icon = name => {
        const holder=el('span',undefined,'pd-putaway-icon');holder.setAttribute('aria-hidden','true');
        if (!document.createElementNS) return holder;
        const paths={desktop:'M3 4h18v13H3z M8 21h8M9 17l-1 4m7-4 1 4',chevron:'m6 9 6 6 6-6',scan:'M4 8V4h4m8 0h4v4M4 16v4h4m8 0h4v-4M7 9v6m3-6v6m4-6v6m3-6v6',camera:'M4 7h4l2-3h4l2 3h4v13H4z M15 13a3 3 0 1 1-6 0 3 3 0 0 1 6 0',check:'m5 12 4 4L19 6',queue:'m4 6 1 1 2-2m3 1h10M4 12l1 1 2-2m3 1h10M4 18l1 1 2-2m3 1h10',map:'M12 21s7-6 7-12a7 7 0 1 0-14 0c0 6 7 12 7 12M14 9a2 2 0 1 1-4 0 2 2 0 0 1 4 0',more:'M5 12h.01M12 12h.01M19 12h.01',cancel:'m6 6 12 12M6 18 18 6',info:'M12 11v6m0-10h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0'};
        const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');
        for(const [key,value] of Object.entries({viewBox:'0 0 24 24',fill:'none',stroke:'currentColor','stroke-width':name==='more'?'3':'1.6','stroke-linecap':'round','stroke-linejoin':'round'}))svg.setAttribute(key,value);
        const path=document.createElementNS(svg.namespaceURI,'path');path.setAttribute('d',paths[name]);svg.append(path);holder.append(svg);return holder;
    };
    const decorate=(control,name)=>{const label=el('span',control.textContent);control.textContent='';control.append(icon(name),label);};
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
        const summary=el('div',undefined,'pd-menu-summary pd-active-task');
        summary.append(taskHeader(task),taskDetails(task,{putaway:true}));
        const map=summary.querySelector('[data-task-map-location]');if(map)decorate(map,'map');
        const form=el('form',undefined,'pd-putaway-compact-form');
        const scan=el('div',undefined,'pd-putaway-scan-fields');scan.id='putaway-scan-fields';scan.hidden=true;
        const scanToggle=button('Scan cage',async()=>{},'pd-putaway-button');
        scanToggle.dataset.putawayScanToggle='';scanToggle.setAttribute('aria-controls',scan.id);scanToggle.setAttribute('aria-expanded','false');
        decorate(scanToggle,'scan');scanToggle.append(el('span','opsional','pd-putaway-optional'));
        const field=el('label','Barcode / QR cage','pd-field');field.htmlFor='putaway-barcode';
        const input=el('input');input.id='putaway-barcode';input.autocomplete='off';input.autocapitalize='off';input.spellcheck=false;input.placeholder='Pindai atau ketik kode cage';
        const manual=el('div');manual.id='putaway-manual-controls';manual.hidden=true;
        const manualToggle=button('Ketik kode manual',async()=>{},'pd-manual-toggle');
        manualToggle.dataset.putawayManualToggle='';manualToggle.setAttribute('aria-controls',manual.id);manualToggle.setAttribute('aria-expanded','false');
        decorate(manualToggle,'desktop');manualToggle.append(icon('chevron'));
        const showManual=visible=>{manual.hidden=!visible;manualToggle.setAttribute('aria-expanded',String(visible));if(visible)input.focus();};
        manualToggle.onclick=()=>showManual(manual.hidden);
        const validateScan=async()=>{
            if(input.value.trim()&&!matchesTaskBarcode(task,input.value.trim())) {
                scan.hidden=false;scanToggle.setAttribute('aria-expanded','true');showManual(true);
                notice(await explainScanMismatch(input.value,api,getState().connected&&navigator.onLine,'Barcode cage tidak cocok dengan tugas.'),true);input.focus();input.select();return false;
            }
            notice('');return true;
        };
        const camera=button('',()=>ui.openScanner(input,()=>{showManual(true);validateScan();}),'pd-scan-tile');
        camera.dataset.putawayCamera='';camera.append(icon('camera'),el('strong','Pindai barcode / QR cage'),el('small','Ketuk untuk langsung mulai scan'));
        scanToggle.onclick=()=>{scan.hidden=!scan.hidden;scanToggle.setAttribute('aria-expanded',String(!scan.hidden));if(!scan.hidden)camera.focus();};
        field.append(input);manual.append(field);scan.append(camera,manualToggle,manual);
        input.onkeydown=event=>{if(event.key==='Enter'){event.preventDefault();validateScan();}};
        const save=el('button','SELESAI','pd-primary pd-putaway-finish');save.type='submit';save.dataset.putawaySave='';decorate(save,'check');
        const hint=el('p',undefined,'pd-putaway-hint');hint.append(icon('info'),el('span','Tekan SELESAI setelah cage berada di lokasi tujuan.'));
        const guard=el('p',undefined,'pd-info');guard.dataset.putawayGuard='';guard.hidden=true;
        const quick=el('div',undefined,'pd-putaway-quick-actions');
        const actions=el('div',undefined,'pd-putaway-final-actions');
        const options=el('div',undefined,'pd-putaway-other-actions');options.id='putaway-other-actions';options.hidden=true;
        const more=button('',async()=>{},'pd-putaway-button pd-putaway-more');more.dataset.putawayMore='';more.setAttribute('aria-label','Opsi lainnya');more.setAttribute('aria-controls',options.id);more.setAttribute('aria-expanded','false');more.append(icon('more'));
        more.onclick=()=>{options.hidden=!options.hidden;more.setAttribute('aria-expanded',String(!options.hidden));};
        form.onkeydown=event=>{if(event.key==='Escape'&&!options.hidden){event.preventDefault();options.hidden=true;more.setAttribute('aria-expanded','false');more.focus();}};
        actions.append(save,more);
        form.append(hint,guard,quick,scan,actions,options);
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
        decorate(back,'queue');back.className='pd-putaway-button';decorate(cancel,'cancel');cancel.className='pd-putaway-button pd-putaway-cancel';
        quick.append(scanToggle,back);
        const alternate=root.querySelector('[data-pda-pane="putaway"] > [data-online-link]');
        if(alternate){const link=alternate.cloneNode(true);link.className='pd-putaway-button';decorate(link,'map');options.append(link);}
        options.append(cancel);
        formHost.replaceChildren(summary,form);
    }
    return {
        active:()=>!!selected,
        closeInvalidTask() {
            const latest = selected && getState().snapshot?.putaway_tasks?.find(task => task.id === selected.id);
            if (selected && (!latest?.own || latest.claim_token !== selected.claim_token)) close();
        },
        paneChanged(name,previous) {
            if(name!=='putaway'||previous===name)return;
            autoPaused=false;attempted.clear();
            if(!getState().busy)void run(async()=>{});
        },
        render(snapshot,events) {
            const state=getState();
            root.querySelectorAll('.pd-nav [data-putaway-room]').forEach(node=>{node.hidden=snapshot?.forklift_zone==='dock';});
            if(snapshot?.can_putaway === false) {
                if(selected)close();
                list.replaceChildren(el('p',snapshot.forklift_zone === 'dock'
                    ? 'Peletakan dikerjakan oleh Forklift Kamar. Akun Dock menangani pemuatan barang.'
                    : 'Akun ini belum memiliki zona peletakan. Gunakan akun Forklift Kamar atau minta Supervisor mengatur zona Kamar di menu Users.','pd-info'));
                return;
            }
            if(selected) {
                const latest=snapshot?.putaway_tasks?.find(task=>task.id===selected.id);
                const queued=new Set(events.filter(item=>item.event.kind==='putaway'&&!item.error).map(item=>item.cage_id));
                const lost=!latest?.own||latest.claim_token!==selected.claim_token;
                if (lost && !events.some(item => item.event.kind === 'putaway' && item.cage_id === selected.id)) ui.lockChanged?.('putaway', selected);
                const waiting=(latest?.dependencies||[]).some(id=>!queued.has(id));
                const message=lost?'Kunci tugas berubah. Kembali ke daftar dan perbarui tugas.':waiting?'Selesaikan peletakan petak belakang terlebih dahulu.':state.busy?'Tunggu proses yang sedang berjalan selesai.':!state.ready||!state.clock?'Hubungkan untuk menyiapkan PDA dan menyelaraskan jam.':'';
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
                const card=el('article',undefined,'pd-task');
                card.append(taskHeader(task),taskDetails(task,{putaway:true}));
                if(task.dependencies?.length)card.append(el('p','Dahulukan peletakan di petak belakang.','pd-info'));
                const start=button(task.own?'Lanjutkan':task.claimed?'Sedang dikerjakan':'Siapkan tugas',()=>open(task));
                const hint=el('p',undefined,'pd-task-reason');hint.id='putaway-task-reason-'+task.id;
                updateTaskAction(start,hint,task,state);
                card.append(start,hint);list.append(card);
            }
            if(!tasks.length)list.append(el('p',!snapshot?'Hubungkan PDA untuk memuat antrean peletakan.':events.some(item=>item.event.kind==='putaway')?'Hasil peletakan menunggu sinkronisasi. Periksa Antrean.':'Tidak ada cage yang menunggu peletakan.','pd-muted'));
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
