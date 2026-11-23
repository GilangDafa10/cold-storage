import test from 'node:test';
import assert from 'node:assert/strict';
import { createPdaErrorFeedback, operationalErrorMessage, vibrateError, watchOnlineFormErrors } from '../../resources/js/pda-feedback.js';
import { createPdaNotifications, overduePutawayTasks, pdaConnectionStatus, notificationPresentation } from '../../resources/js/pda-notifications.js';

function fixture() {
    const box={hidden:true}, text={textContent:''}, listeners=new Map();
    const close={addEventListener(n,fn){listeners.set(n,fn);},removeEventListener(n){listeners.delete(n);}};
    const nodes={'#pda-error-toast':box,'#pda-error-text':text,'#pda-error-dismiss':close};
    const vibrations=[];
    const root={querySelector:selector=>nodes[selector]};
    return {box,text,listeners,root,vibrations,feedback:createPdaErrorFeedback(root,{vibrate(pattern){vibrations.push(pattern);return true;}})};
}
test('native network, timeout, JSON and storage errors have actionable Indonesian messages',()=>{
    for(const [name,expected] of [['TypeError',/koneksi/],['NetworkError',/koneksi/],['AbortError',/belum merespons/],['SyntaxError',/Respons server/],['QuotaExceededError',/Penyimpanan PDA/],['SecurityError',/Penyimpanan PDA/]]) {
        const result=operationalErrorMessage({name,message:'Internal browser implementation'});
        assert.match(result,expected);assert.doesNotMatch(result,/Internal browser/);
    }
    assert.equal(operationalErrorMessage(new Error('Barcode cage tidak cocok.')),'Barcode cage tidak cocok.');
    assert.doesNotMatch(operationalErrorMessage(new Error('Failed to fetch')),/Failed/);
    assert.match(operationalErrorMessage(null),/Proses belum berhasil/);
});
test('haptic feedback is optional and failures never stop an operation',()=>{
    assert.equal(vibrateError({}),false);
    assert.equal(vibrateError({vibrate(){throw Error('Unsupported');}}),false);
    assert.equal(vibrateError({vibrate(){return false;}}),false);
});
test('error toast is dismissible and does not vibrate again for unchanged DOM',()=>{
    const f=fixture();f.feedback.show('Barcode cage salah.');
    assert.equal(f.box.hidden,false);assert.equal(f.text.textContent,'Barcode cage salah.');
    assert.deepEqual(f.vibrations,[[100,60,100]]);
    f.feedback.show('Barcode cage salah.');assert.equal(f.vibrations.length,1);
    f.listeners.get('click')();assert.equal(f.box.hidden,true);
    f.feedback.show('Barcode cage salah.');assert.equal(f.vibrations.length,2);
    f.feedback.clear();assert.equal(f.box.hidden,true);assert.equal(f.text.textContent,'');
    f.feedback.destroy();assert.equal(f.listeners.size,0);
});

test('success expires but errors remain available for acknowledgement',()=>{
    const f=fixture(), scheduled=new Map(); let id=0;
    const timers={setTimeout(fn,ms){scheduled.set(++id,{fn,ms});return id;},clearTimeout(key){scheduled.delete(key);}};
    const feedback=createPdaErrorFeedback(f.root,{vibrate:()=>assert.fail('Success must not vibrate')},timers);
    feedback.show('Tersimpan di perangkat.',{error:false});
    assert.equal(f.box.hidden,false);assert.equal(scheduled.get(id).ms,4000);
    feedback.show('Sinkronisasi berhasil.',{error:false});assert.equal(scheduled.size,1);
    scheduled.get(id).fn();assert.equal(f.box.hidden,true);
    const errors=createPdaErrorFeedback(f.root,{},timers);
    scheduled.clear();errors.show('Barcode salah.');assert.equal(scheduled.size,0);
    assert.equal(f.box.hidden,false);errors.clear();assert.equal(f.box.hidden,true);
    feedback.destroy();errors.destroy();f.feedback.destroy();
});

function notificationFixture() {
    const memory=new Map(),storage={getItem:key=>memory.get(key),setItem:(key,value)=>memory.set(key,value)};
    const make=()=>createPdaNotifications(()=>storage), notifications=make();notifications.owner(7);
    const now=Date.parse('2026-11-18T03:00:00Z');
    const placement=(id,extra={})=>({id,code:'B-'+id,claimed:false,returning:false,transit_started_at:'2026-11-18T02:00:00Z',...extra});
    const snapshot={user_id:7,forklift_zone:'room',transit_warning_minutes:30,tasks:[{id:1,code:'A-1',finalization:'room_prepare',claimed:false}],putaway_tasks:[placement(2),placement(3,{returning:true})]};
    return {make,notifications,snapshot,now,placement};
}

test('information includes picking, loading, placement and return; reading survives reload without mutating tasks',()=>{
    const f=notificationFixture();f.snapshot.tasks.push({id:4,code:'A-4',finalization:'dock_exit',claimed:false});
    const original=JSON.stringify(f.snapshot), messages=f.notifications.messages(f.snapshot,[],f.now);
    assert.deepEqual(messages.filter(item=>item.type==='info').map(item=>item.key),['pick','load','putaway','return']);
    const info=messages.find(item=>item.key==='pick');f.notifications.read(info.readKeys);
    const reloaded=f.make();reloaded.owner(7);
    assert.equal(reloaded.messages(f.snapshot,[],f.now).some(item=>item.key==='pick'),false);
    f.snapshot.tasks.reverse();assert.equal(reloaded.messages(f.snapshot,[],f.now).some(item=>item.key==='pick'),false);
    f.snapshot.tasks.reverse();assert.equal(JSON.stringify(f.snapshot),original);
    f.snapshot.tasks.push({id:5,code:'A-5',claimed:false});
    assert.equal(reloaded.messages(f.snapshot,[],f.now).find(item=>item.key==='pick').readKeys.length,1);
    reloaded.owner(8);assert.deepEqual(reloaded.messages(f.snapshot,[],f.now),[]);
    assert.equal(reloaded.messages({...f.snapshot,user_id:8},[],f.now).some(item=>item.key==='pick'),true);
});

test('transit and failed queue warnings survive reading and reload until the physical result is acknowledged',()=>{
    const f=notificationFixture(), event={event_id:'evt',cage_id:2,event:{kind:'putaway'},error:'Lokasi penuh'};
    const messages=f.notifications.messages(f.snapshot,[event],f.now);
    const transit=messages.find(item=>item.key==='transit');assert.match(transit.detail,/B-3/);assert.doesNotMatch(transit.detail,/B-2/);
    assert.match(messages.find(item=>item.key==='queue').detail,/gagal/);
    f.notifications.read(messages.flatMap(item=>item.readKeys||[]));
    const reloaded=f.make();reloaded.owner(7);
    assert.equal(reloaded.messages(f.snapshot,[event],f.now).some(item=>item.key==='queue'),true);
    assert.equal(reloaded.messages(f.snapshot,[event],f.now).some(item=>item.key==='transit'),true);
    const complete={...f.snapshot,putaway_tasks:[]};
    assert.equal(reloaded.messages(complete,[],f.now).some(item=>['transit','queue'].includes(item.key)),false);
    assert.equal(event.error,'Lokasi penuh');assert.equal(event.event_id,'evt');
});

test('new stages and returning cycles notify independently, locked work is excluded and dependencies clear offline',()=>{
    const f=notificationFixture();
    let messages=f.notifications.messages(f.snapshot,[],f.now);f.notifications.read(messages.flatMap(item=>item.readKeys||[]));
    f.snapshot.tasks[0].finalization='dock_exit';
    assert.equal(f.notifications.messages(f.snapshot,[],f.now).some(item=>item.key==='load'),true);
    f.snapshot.putaway_tasks[1].transit_started_at='2026-11-18T03:00:00Z';
    assert.equal(f.notifications.messages(f.snapshot,[],f.now).some(item=>item.key==='return'),true);
    f.snapshot.tasks[0].claimed=true;f.snapshot.tasks[0].own=false;
    assert.equal(f.notifications.messages(f.snapshot,[],f.now).some(item=>item.key==='load'),false);
    f.snapshot.putaway_tasks=[f.placement(2,{dependencies:[3]}),f.placement(3)];
    assert.equal(f.notifications.messages(f.snapshot,[],f.now).some(item=>item.key==='putaway-blocked'),true);
    assert.equal(f.notifications.messages(f.snapshot,[{cage_id:3,event:{kind:'putaway'}}],f.now).some(item=>item.key==='putaway-blocked'),false);
});

test('blocked tasks remain until resolved; transit uses synchronized time, configured threshold and operator zone',()=>{
    const f=notificationFixture();f.snapshot.tasks[0].block_reason='Cage tertimbun';
    assert.equal(f.notifications.messages(f.snapshot,[],f.now).some(item=>item.key==='blocked'),true);
    f.notifications.read(['blocked']);assert.equal(f.notifications.messages(f.snapshot,[],f.now).some(item=>item.key==='blocked'),true);
    delete f.snapshot.tasks[0].block_reason;
    assert.equal(f.notifications.messages(f.snapshot,[],f.now).some(item=>item.key==='blocked'),false);
    assert.equal(overduePutawayTasks(f.snapshot,[],Date.parse('2026-11-18T02:30:00Z')).length,0);
    assert.equal(overduePutawayTasks(f.snapshot,[],Date.parse('2026-11-18T02:30:01Z')).length,2);
    assert.deepEqual(overduePutawayTasks(f.snapshot,[],NaN),[]);
    assert.deepEqual(overduePutawayTasks({...f.snapshot,transit_warning_minutes:0},[],f.now),[]);
    assert.deepEqual(overduePutawayTasks({...f.snapshot,forklift_zone:'dock'},[],f.now),[]);
    assert.equal(f.notifications.messages({...f.snapshot,forklift_zone:'dock'},[],f.now).some(item=>['transit','return','putaway'].includes(item.key)),false);
});

test('lock changes persist until explicit acknowledgement and unavailable storage never blocks warehouse work',()=>{
    const f=notificationFixture();f.notifications.lockChanged('putaway',f.snapshot.putaway_tasks[0]);f.notifications.lockChanged('putaway',f.snapshot.putaway_tasks[0]);
    const reloaded=f.make();reloaded.owner(7);
    const lock=reloaded.messages(f.snapshot,[],f.now).filter(item=>item.confirm);assert.equal(lock.length,1);
    reloaded.read([lock[0].key]);assert.equal(reloaded.messages(f.snapshot,[],f.now).some(item=>item.confirm),true);
    reloaded.acknowledge(lock[0].key);assert.equal(reloaded.messages(f.snapshot,[],f.now).some(item=>item.confirm),false);
    const unavailable=createPdaNotifications(()=>{throw new Error('Storage blocked');});unavailable.owner(7);
    assert.doesNotThrow(()=>unavailable.read(['pick:1:']));
    assert.doesNotThrow(()=>unavailable.lockChanged('pick',{id:1,code:'A-1'}));
    assert.equal(unavailable.messages(f.snapshot,[],f.now).some(item=>item.confirm),true);
});

test('connection banners prioritize expired sessions and device conflicts; ordinary toasts cannot dismiss them',()=>{
    const activity={online:true,connected:true};
    assert.equal(pdaConnectionStatus(activity).status,'online');
    assert.equal(pdaConnectionStatus({...activity,online:false}).status,'offline');
    assert.match(pdaConnectionStatus({...activity,deviceConflict:true}).message,/PDA lain/);
    assert.match(pdaConnectionStatus({...activity,sessionExpired:true,deviceConflict:true,online:false}).message,/Sesi login berakhir/);
    assert.equal(pdaConnectionStatus({...activity,connected:false}).status,'checking');
    assert.equal(pdaConnectionStatus(activity,1).status,'attention');
    assert.equal(pdaConnectionStatus({...activity,syncing:true,sendingId:'evt'}).message,'Mengirim antrean…');
});
test('online form validation is surfaced without scrolling and cleared after correction',()=>{
    let callback,disconnected=false,nodes=[];
    class Observer {
        constructor(fn){callback=fn;}
        observe(root,options){assert.equal(options.subtree,true);}
        disconnect(){disconnected=true;}
    }
    const calls=[];
    const root={querySelectorAll(){return nodes;}};
    const stop=watchOnlineFormErrors(root,{show:m=>calls.push(m),clear:()=>calls.push('clear')},Observer);
    nodes=[{hidden:false,textContent:'Alasan wajib diisi.',closest:()=>null}];callback();callback();
    assert.deepEqual(calls,['Alasan wajib diisi.']);
    nodes.push({hidden:false,textContent:'Alasan wajib diisi.',closest:()=>null});callback();
    assert.deepEqual(calls,['Alasan wajib diisi.']);
    nodes=[];callback();assert.deepEqual(calls,['Alasan wajib diisi.','clear']);
    stop();assert.equal(disconnected,true);
});
test('hidden online errors do not produce stale notifications',()=>{
    let callback;class Observer {constructor(fn){callback=fn;}observe(){}disconnect(){}}
    const root={querySelectorAll:()=>[{hidden:false,textContent:'Old error',closest:()=>({hidden:true})}]};
    watchOnlineFormErrors(root,{show(){assert.fail('Hidden errors must not be shown');},clear(){}},Observer);callback();
});

test('initial online form errors are aggregated once and preserve every distinct message',()=>{
    let callback;
    class Observer {constructor(fn){callback=fn;}observe(){}disconnect(){}}
    const error=textContent=>({hidden:false,textContent,closest:()=>null});
    const calls=[];
    const root={querySelectorAll:()=>[error('Tujuan wajib dipilih.'),error('Alasan wajib diisi.'),error('Tujuan wajib dipilih.')]};
    watchOnlineFormErrors(root,{show:message=>calls.push(message),clear(){}},Observer);
    assert.deepEqual(calls,['Tujuan wajib dipilih. Alasan wajib diisi.']);
    callback();assert.equal(calls.length,1);
});


test('compact notification copy omits long cage lists while retaining original task identity and warnings',()=>{
    const f=notificationFixture();
    f.snapshot.putaway_tasks=Array.from({length:200},(_,i)=>f.placement(i+10));
    const source=JSON.stringify(f.snapshot),messages=f.notifications.messages(f.snapshot,[],f.now);
    const transit=messages.find(m=>m.key==='transit'), info=messages.find(m=>m.key==='putaway');
    assert.equal(notificationPresentation(transit).summary,'Di transit lebih dari 30 menit.');
    assert.equal(notificationPresentation(transit).title,'200 cage menunggu lama');
    assert.equal(notificationPresentation(info).action,'Lihat peletakan');
    assert.equal(info.readKeys.length,200);
    assert.equal(notificationPresentation(info).summary,'Tersedia untuk dikerjakan.');
    assert.equal(JSON.stringify(f.snapshot),source);
    f.notifications.read(info.readKeys);
    assert(f.notifications.messages(f.snapshot,[],f.now).some(m=>m.key==='transit'));
    f.notifications.lockChanged('pick',{id:99,code:'D-0099'});
    const lock=f.notifications.messages(f.snapshot,[],f.now).find(m=>m.confirm);
    assert.match(notificationPresentation(lock).summary,/tidak melepas tugas atau menghapus antrean/);
});

test('blocked summary accounts for Admin, access and unknown causes without hiding queue errors',()=>{
    const f=notificationFixture();f.snapshot.tasks=[
        {id:1,code:'A',block_reason:'Kendala menunggu penanganan Admin.'},
        {id:2,code:'B',block_reason:'Cage terhalang tumpukan atau petak depan.'},
        {id:3,code:'C',block_reason:'Stok perlu diperiksa.'},
    ];
    const event={event_id:'keep-me',event:{kind:'pick'},error:'Gagal'};
    const before=JSON.stringify(event),messages=f.notifications.messages(f.snapshot,[event],f.now);
    assert.equal(notificationPresentation(messages.find(m=>m.key==='blocked')).summary,'1 terhalang · 1 menunggu Admin · 1 kendala lain');
    const queue=notificationPresentation(messages.find(m=>m.key==='queue'));
    assert.match(queue.summary,/Sinkronisasi gagal/);assert.match(queue.summary,/tetap tersimpan/);
    assert.equal(queue.action,'Lihat antrean');assert.equal(JSON.stringify(event),before);
});

test('retry only runs on explicit action and is discarded when dismissed or replaced',()=>{
 const nodes={};
 for(const id of ['pda-error-toast','pda-error-text','pda-error-dismiss','pda-feedback-title','pda-feedback-label','pda-feedback-action','pda-feedback-later'])nodes['#'+id]={hidden:true,textContent:'',listeners:{},setAttribute(){},addEventListener(n,fn){this.listeners[n]=fn;},removeEventListener(n){delete this.listeners[n];}};
 const f=createPdaErrorFeedback({querySelector:s=>nodes[s]},{}),action=nodes['#pda-feedback-action'],later=nodes['#pda-feedback-later'];let calls=0;
 f.show('Server belum merespons.',{retry:()=>calls++});assert.equal(action.textContent,'Coba lagi');assert.equal(later.hidden,false);later.listeners.click();assert.equal(calls,0);
 f.show('Server belum merespons.',{retry:()=>calls++});action.listeners.click();action.listeners.click();assert.equal(calls,1);
 f.show('Server belum merespons.',{retry:()=>calls++});f.show('Barcode cage salah.');assert.equal(action.textContent,'Mengerti');assert.equal(later.hidden,true);action.listeners.click();assert.equal(calls,1);
 f.destroy();
});
