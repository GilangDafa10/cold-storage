import test from 'node:test';
import assert from 'node:assert/strict';
import {ServerClock, makeEvent} from '../../resources/js/pda-offline.js';
import {assertPdaReplacementReady} from '../../resources/js/pda-offline.js';
import {isLogoutQueueEmpty} from '../../resources/js/pda-offline.js';

test('logout releases a PDA only after the local queue is confirmed empty and never alters saved events',async()=>{
 assert.equal(await isLogoutQueueEmpty(async()=>[]),true);
 const events=[{event_id:'saved-result',user_id:1,event:{kind:'putaway'},error:'Waiting for receipt'}];
 const before=JSON.stringify(events);
 assert.equal(await isLogoutQueueEmpty(async()=>events),false);
 assert.equal(JSON.stringify(events),before);
 assert.equal(await isLogoutQueueEmpty(async()=>{throw new Error('Storage unavailable');}),false);
 assert.equal(await isLogoutQueueEmpty(async()=>undefined),false);
});

test('device replacement requires connection, no open task and a fully synchronized local queue',()=>{
 const clear={online:true,active:false,events:[]};
 assert.doesNotThrow(()=>assertPdaReplacementReady(clear));
 assert.throws(()=>assertPdaReplacementReady({...clear,online:false}),/Hubungkan PDA/);
 assert.throws(()=>assertPdaReplacementReady({...clear,active:true}),/tugas aktif/);
 for(const kind of ['putaway','issue','pick']) {
  const queued=[{event_id:'saved-result',event:{kind},error:'Receipt not received'}];
  const before=JSON.stringify(queued);
  assert.throws(()=>assertPdaReplacementReady({...clear,events:queued}),/Sinkronkan seluruh antrean/);
  assert.equal(JSON.stringify(queued),before);
 }
});

test('weight-only queue retains fractional kg and never invents cartons or requires reweigh',()=>{
 const task={id:41,own:true,claim_token:'claim',unit:'kg',planned:120.25,remaining:300,tare:20,net:300};
 const clock=new ServerClock('2026-10-27T08:00:00Z',()=>0);
 const event=makeEvent(task,80.15,null,'device',clock,()=> 'fixed-kg-event');
 assert.equal(event.quantity,80.15);assert.equal(event.unit,'kg');assert.equal(event.gross_remaining,null);
 assert.deepEqual(JSON.parse(JSON.stringify(event)),event);
 for(const bad of [0,-1,Infinity,NaN,120.26,80.151]) assert.throws(()=>makeEvent(task,bad,null,'device',clock),/kg aktual/);
});

test('cartons allocated to a kg request keep estimated kg out of the actual loading event',()=>{
 const task={id:42,own:true,claim_token:'claim',finalization:'dock_exit',barcode:'B-0004',code:'B-0004',unit:'dus',planned:2,estimated_kg:14,remaining:5,tare:20,net:35};
 const clock=new ServerClock('2026-10-27T08:00:00Z',()=>0);
 assert.throws(()=>makeEvent(task,2,null,'pda',clock),/timbang ulang/);
 const event=makeEvent(task,2,47,'pda',clock,()=> 'fixed-carton-event');
 assert.equal(event.quantity,2);assert.equal(event.gross_remaining,47);
 assert.equal(event.operation,'dock_exit');assert.equal(event.estimated_kg,undefined);
 assert.equal(event.unit,undefined); // Carton event; server derives actual kg from weighed remaining balance.
});

test('PDA clock advances with elapsed time even when the device wall clock is wrong',()=>{
 let elapsed=100;const clock=new ServerClock('2026-10-19T08:00:00Z',()=>elapsed);
 const original=Date.now;Date.now=()=>0;
 try{elapsed+=3600000;assert.equal(clock.now().toISOString(),'2026-10-19T09:00:00.000Z');}finally{Date.now=original;}
});
test('stale server clock and offline reload without a synchronized clock cannot create a pick event',()=>{
 let t=0;const clock=new ServerClock('2026-10-19T08:00:00Z',()=>t);t=17*3600000;
 assert.throws(()=>clock.now(),/menyelaraskan jam/);
 assert.throws(()=>makeEvent({own:true,claim_token:'token'},1,null,'pda',null),/menyelaraskan jam/);
});
test('PDA clock remains usable through a twelve-hour shift plus buffer',()=>{
 let t=0;const clock=new ServerClock('2026-10-19T00:00:00Z',()=>t);t=15*3600000;
 assert.equal(clock.now().toISOString(),'2026-10-19T15:00:00.000Z');
 const shorter=new ServerClock('2026-10-19T00:00:00Z',()=>t,60*60000);t+=61*60000;
 assert.throws(()=>shorter.now(),/menyelaraskan jam/);
});
test('partial picking requires a valid reweigh before persisting an event',()=>{
 const task={id:4,own:true,claim_token:'token',remaining:10,tare:20,net:100};
 const clock=new ServerClock('2026-10-19T08:00:00Z',()=>0);
 assert.throws(()=>makeEvent(task,5,null,'pda',clock),/timbang ulang/);
 assert.throws(()=>makeEvent(task,5,120,'pda',clock),/timbang ulang/);
 const event=makeEvent(task,5,70,'pda',clock,()=> 'fixed-event');
 assert.equal(event.gross_remaining,70);assert.equal(event.event_id,'fixed-event');
 assert.equal(event.occurred_at,'2026-10-19T08:00:00.000Z');
 assert.throws(()=>makeEvent({...task,own:false},10,null,'pda',clock),/Siapkan tugas/);
});

test('reports keep stable event IDs and require an owned task and reason',async()=>{
 const {makeIssueEvent}=await import('../../resources/js/pda-offline.js');
 const task={id:5,own:true,claim_token:'claim'},clock=new ServerClock('2026-10-19T08:00:00Z',()=>0);
 const report=makeIssueEvent(task,'Cage terhalang','device',clock,()=> 'report-id');
 assert.equal(report.event_id,'report-id');assert.equal(report.kind,'issue');assert.equal(report.reason,'Cage terhalang');
 assert.throws(()=>makeIssueEvent(task,'   ','device',clock),/Alasan/);
 assert.throws(()=>makeIssueEvent({...task,own:false},'Cage terhalang','device',clock),/Siapkan/);
});
test('logout retains queue ownership: only the original operator may send pending events',async()=>{
 const {assertQueueOwner}=await import('../../resources/js/pda-offline.js');
 assert.throws(()=>assertQueueOwner([{user_id:1}],2,undefined),/akun sebelumnya/);
 assert.throws(()=>assertQueueOwner([{}],2,1),/akun sebelumnya/);
 assert.throws(()=>assertQueueOwner([{}],2,undefined),/akun sebelumnya/);
 assert.doesNotThrow(()=>assertQueueOwner([{user_id:1}],1,undefined));
});


test('persistent storage is requested without discarding the queue if permission is denied', async()=>{
 const {requestPersistentStorage}=await import('../../resources/js/pda-offline.js');
 let requests=0;
 assert.equal(await requestPersistentStorage({persisted:async()=>true,persist:async()=>{requests++;}}),true);
 assert.equal(requests,0);
 assert.equal(await requestPersistentStorage({persisted:async()=>false,persist:async()=>{requests++;return true;}}),true);
 assert.equal(requests,1);
 assert.equal(await requestPersistentStorage({persist:async()=>false}),false);
 assert.equal(await requestPersistentStorage({persist:async()=>{throw new Error('Denied');}}),false);
 assert.equal(await requestPersistentStorage(undefined),false);
});

test('offline pane links reuse the cached generic shell while private menus and API stay uncached', async()=>{
 const {readFileSync}=await import('node:fs');
 const {runInNewContext}=await import('node:vm');
 const shell='https://warehouse.example/cold-storage/pda/workspace',handlers=new Map(),cached={ok:true,redirected:false,headers:new Headers({'X-PDA-Shell':'forklift'})};
 const worker=readFileSync(new URL('../../resources/js/pda-worker.js',import.meta.url),'utf8')
  .replace('__PDA_ASSETS__',JSON.stringify([shell])).replace('__PDA_VERSION__','test');
 runInNewContext(worker,{URL,self:{addEventListener:(name,handler)=>handlers.set(name,handler)},
  fetch:async()=>{throw new Error('Offline');},caches:{match:async url=>{assert.equal(url,shell);return cached;}}});
 for(const pane of ['home','map','queue']){
  let response;
  handlers.get('fetch')({request:{method:'GET',url:shell+'#'+pane},respondWith:result=>{response=result;}});
  assert.ok(response,'offline pane should use the generic cached shell');
  assert.equal(await response,cached);
 }
 for(const url of [shell.replace('/workspace','/api'),shell.replace('/workspace','/menus/putaway'),shell.replace('/workspace','/menus/move')]){
  let intercepted=false;
  handlers.get('fetch')({request:{method:'GET',url},respondWith:()=>{intercepted=true;}});
  assert.equal(intercepted,false,'private responses must stay outside the shell cache');
 }
});


async function workerCacheFixture(response, previous) {
 const {readFileSync}=await import('node:fs');
 const {runInNewContext}=await import('node:vm');
 const shell='https://warehouse.example/cold-storage/pda/workspace', asset='https://warehouse.example/build/pda.js';
 const handlers=new Map(), writes=[], added=[], pending=[];
 const source=readFileSync(new URL('../../resources/js/pda-worker.js',import.meta.url),'utf8')
  .replace('__PDA_ASSETS__',JSON.stringify([shell,asset])).replace('__PDA_VERSION__','cache-audit');
 runInNewContext(source,{URL,self:{addEventListener:(name,fn)=>handlers.set(name,fn),skipWaiting:()=>{}},
  fetch:async()=>{if(response instanceof Error)throw response;return response;},
  caches:{open:async()=>({addAll:async urls=>added.push(...urls),put:async(url,value)=>writes.push({url,value})}),match:async()=>previous}});
 return {shell,asset,writes,added,async send(name){
  let result;
  const event={request:{method:'GET',url:shell},respondWith:value=>{result=value;},waitUntil:value=>pending.push(value)};
  handlers.get(name)(event);if(result)await result;await Promise.all(pending);return result;
 }};
}
const markedShell=()=>({ok:true,redirected:false,headers:new Headers({'X-PDA-Shell':'forklift'}),clone(){return this;}});

test('PDA cache rejects login/admin redirects and unmarked HTML at installation and during navigation',async()=>{
 for(const url of ['https://warehouse.example/cold-storage/pda/login','https://warehouse.example/cold-storage/admin/room-map',null]){
  const unsafe={ok:true,redirected:!!url,url,headers:new Headers(),clone(){return this;}};
  for(const event of ['install','fetch']){
   const fixture=await workerCacheFixture(unsafe);await fixture.send(event);
   assert.equal(fixture.writes.length,0,'only the marked Forklift shell may be cached');
   if(event==='install')assert.deepEqual(fixture.added,[fixture.asset]);
  }
 }
});
test('PDA cache preserves a trusted offline shell across updates after logout',async()=>{
 const previous=markedShell(),redirect={ok:true,redirected:true,headers:new Headers()};
 const fixture=await workerCacheFixture(redirect,previous);await fixture.send('install');
 assert.equal(fixture.writes.length,1);assert.equal(fixture.writes[0].value,previous);
 const offline=await workerCacheFixture(new Error('Offline'),previous);
 assert.equal(await offline.send('fetch'),previous);
});
test('PDA cache saves a valid marked shell but refuses an unsafe cached page when offline',async()=>{
 for(const event of ['install','fetch']){
  const shell=markedShell(),fixture=await workerCacheFixture(shell);await fixture.send(event);
  assert.equal(fixture.writes.length,1);assert.equal(fixture.writes[0].value,shell);
 }
 for(const unsafe of [{ok:true,redirected:true,headers:new Headers()},{ok:true,redirected:false,headers:new Headers()}]){
  const fixture=await workerCacheFixture(new Error('Offline'),unsafe);
  await assert.rejects(fixture.send('fetch'),/Offline/);
 }
});


test('loading dock events preserve scanned identity, finalization mode and quantity limits across offline storage',()=>{
 const task={id:72,own:true,claim_token:'claim',finalization:'dock_exit',code:'A-0072',barcode:'BC-72',unit:'dus',planned:4,remaining:10,tare:20,net:100};
 const clock=new ServerClock('2026-10-27T08:00:00Z',()=>0);
 const event=makeEvent(task,4,80,'pda',clock,()=> 'fixed-dock','BC-72');
 const stored=JSON.parse(JSON.stringify(event));assert.equal(stored.operation,'dock_exit');assert.equal(stored.barcode,'BC-72');assert.equal(stored.event_id,'fixed-dock');assert.equal(stored.gross_remaining,80);
 assert.throws(()=>makeEvent(task,5,70,'pda',clock),/alokasi/);
 assert.throws(()=>makeEvent(task,4,80,'pda',clock,()=> 'wrong','WRONG'),/Barcode/);
 assert.equal(makeEvent({...task,finalization:'pick_only'},4,80,'pda',clock).operation,undefined);
});

test('canonical forklift portal caches its workspace but never its login or switch-account form', async()=>{
 const {readFileSync}=await import('node:fs');
 const {runInNewContext}=await import('node:vm');
 const shell='https://warehouse.example/cold-storage/forklift', handlers=new Map(), writes=[];
 let current={ok:true,headers:new Headers({'X-PDA-Shell':'forklift'}),clone(){return this;}};
 const worker=readFileSync(new URL('../../resources/js/pda-worker.js',import.meta.url),'utf8')
  .replace('__PDA_ASSETS__',JSON.stringify([shell])).replace('__PDA_VERSION__','test');
 runInNewContext(worker,{URL,self:{addEventListener:(name,handler)=>handlers.set(name,handler)},
  fetch:async()=>current,caches:{open:async()=>({put:async(url,response)=>writes.push({url,response})})}});
 let response, writesDone;
 const request=()=>handlers.get('fetch')({request:{method:'GET',url:shell},respondWith:p=>{response=p;},waitUntil:p=>{writesDone=p;}});
 request();await response;await writesDone;
 assert.equal(writes.length,1);
 current={ok:true,headers:new Headers(),clone(){return this;}};
 request();assert.equal(await response,current);
 assert.equal(writes.length,1,'login/switch HTML must not replace the offline workspace');
 for(const path of ['/cold-storage/gate','/cold-storage/supervisor','/cold-storage/admin','/cold-storage/forklift/login']){
  let intercepted=false;
  handlers.get('fetch')({request:{method:'GET',url:'https://warehouse.example'+path},respondWith:()=>{intercepted=true;}});
  assert.equal(intercepted,false);
 }
});

test('task refresh updates periodically and on return, while hidden or guarded screens stay untouched', async()=>{
 const {startTaskRefresh}=await import('../../resources/js/pda-offline.js');
 const win=new EventTarget(),doc=new EventTarget(),timers=new Map();
 let timerId=0,allowed=true,calls=0;
 doc.visibilityState='visible';
 win.setInterval=(callback,delay)=>{assert.equal(delay,10000);timers.set(++timerId,callback);return timerId;};
 win.clearInterval=id=>timers.delete(id);
 const stop=startTaskRefresh({windowTarget:win,documentTarget:doc,canRefresh:()=>allowed,refresh:async()=>{calls++;}});
 const flush=()=>new Promise(resolve=>setImmediate(resolve));
 timers.values().next().value();await flush();assert.equal(calls,1);
 doc.visibilityState='hidden';timers.values().next().value();await flush();assert.equal(calls,1);
 doc.visibilityState='visible';allowed=false;doc.dispatchEvent(new Event('visibilitychange'));await flush();assert.equal(calls,1);
 allowed=true;win.dispatchEvent(new Event('focus'));await flush();assert.equal(calls,2);
 win.dispatchEvent(new Event('pagehide'));assert.equal(timers.size,0);
 win.dispatchEvent(new Event('pageshow'));await flush();assert.equal(timers.size,1);assert.equal(calls,3);
 stop();assert.equal(timers.size,0);win.dispatchEvent(new Event('focus'));await flush();assert.equal(calls,3);
});

test('task refresh never overlaps requests and retries after a failed refresh', async()=>{
 const {startTaskRefresh}=await import('../../resources/js/pda-offline.js');
 const win=new EventTarget(),doc=new EventTarget();doc.visibilityState='visible';
 let tick,calls=0,finish;
 win.setInterval=callback=>{tick=callback;return 1;};win.clearInterval=()=>{};
 const stop=startTaskRefresh({windowTarget:win,documentTarget:doc,canRefresh:()=>true,refresh:()=>{calls++;return new Promise((resolve,reject)=>{finish={resolve,reject};});}});
 const flush=()=>new Promise(resolve=>setImmediate(resolve));
 tick();tick();win.dispatchEvent(new Event('focus'));assert.equal(calls,1);
 finish.reject(new Error('Connection lost'));await flush();
 tick();assert.equal(calls,2);finish.resolve();await flush();stop();
});

test('room scan queues preparation without a fake reweigh or stock exit',()=>{
 const task={id:51,own:true,claim_token:'token',zoned:true,finalization:'room_prepare',scan_code:'A-0051',unit:'dus',planned:8,remaining:40};
 const clock=new ServerClock('2026-11-09T08:00:00Z',()=>0);
 const event=makeEvent(task,8,null,'pda',clock,()=> 'room-event');
 assert.equal(event.operation,'room_prepare');assert.equal(event.barcode,'A-0051');assert.equal(event.gross_remaining,null);
 assert.throws(()=>makeEvent({...task,own:false},8,null,'pda',clock),/Siapkan tugas/);
});

test('weighed partial at dock accepts only the order identity and fixed actual quantity',()=>{
 const task={id:52,own:true,claim_token:'token',zoned:true,finalization:'dock_exit',scan_code:'OUT-261109-0001',code:'A-0052',unit:'dus',planned:8,remaining:8};
 const clock=new ServerClock('2026-11-09T08:00:00Z',()=>0);
 assert.equal(makeEvent(task,8,null,'pda',clock,()=> 'dock-event').barcode,task.scan_code);
 assert.throws(()=>makeEvent(task,8,null,'pda',clock,()=> 'wrong','A-0052'),/identitas tugas/);
 assert.throws(()=>makeEvent(task,7,null,'pda',clock),/identitas tugas/);
 assert.throws(()=>makeEvent(task,8,340,'pda',clock),/Timbang sebagian/);
});

test('putaway and return events require prepared ownership, correct cage and target, and server clock', async()=>{
 const {makePutawayEvent}=await import('../../resources/js/pda-putaway.js');
 const task={id:91,code:'CG-91',barcode:'BC-91',own:true,claim_token:'putaway-claim',location_id:17,location:'1-A02',returning:true};
 const clock=new ServerClock('2026-11-10T08:00:00Z',()=>0);
 const event=makePutawayEvent(task,'BC-91','1-A02','device',clock,[],()=> 'fixed-putaway-id');
 assert.equal(event.kind,'putaway');assert.equal(event.cage_id,91);assert.equal(event.pick_id,undefined);
 assert.equal(event.location_id,17);assert.equal(event.location_code,'1-A02');assert.equal(event.claim_token,'putaway-claim');
 assert.deepEqual(JSON.parse(JSON.stringify(event)),event);
 assert.throws(()=>makePutawayEvent({...task,own:false},'BC-91','1-A02','device',clock),/Siapkan tugas/);
 assert.throws(()=>makePutawayEvent(task,'BC-91','1-A02','device',null),/menyelaraskan jam/);
 assert.throws(()=>makePutawayEvent(task,'WRONG','1-A02','device',clock),/Barcode cage/);
 assert.throws(()=>makePutawayEvent(task,'BC-91','WRONG','device',clock),/Kode lokasi/);
 assert.throws(()=>makePutawayEvent(task,'BC-91','1-A02','device',clock,[{cage_id:91,event}]),/sudah tersimpan/);
});

test('offline front placement is allowed only after rear placement is safely queued on this PDA',async()=>{
 const {makePutawayEvent}=await import('../../resources/js/pda-putaway.js');
 const task={id:91,code:'CG-91',own:true,claim_token:'claim',location_id:17,location:'1-A01',dependencies:[92]};
 const clock=new ServerClock('2026-11-10T08:00:00Z',()=>0);
 const make=events=>makePutawayEvent(task,'CG-91','1-A01','device',clock,events,()=> 'front');
 assert.throws(()=>make([]),/petak belakang/);
 assert.throws(()=>make([{pick_id:92,event:{kind:'issue'}}]),/petak belakang/);
 assert.throws(()=>make([{cage_id:92,event:{kind:'putaway'},error:'Location blocked'}]),/petak belakang/);
 assert.equal(make([{cage_id:92,event:{kind:'putaway'}}]).event_id,'front');
});

test('putaway storage rejects duplicates atomically without changing legacy outbound index or queue',async()=>{
 const {enqueuePutaway}=await import('../../resources/js/pda-offline.js');
 const rows=[{event_id:'pick-event',pick_id:8,event:{quantity:3}}];
 const db={transaction(name,mode,options){
  assert.equal(name,'events');assert.equal(mode,'readwrite');assert.equal(options.durability,'strict');
  const tx={objectStore(){return store;},abort(){queueMicrotask(()=>tx.onabort());}};
  const store={transaction:tx,getAll(){const request={};queueMicrotask(()=>request.onsuccess({target:{result:[...rows]}}));return request;},
   add(item){assert.equal(Object.hasOwn(item,'pick_id'),false);rows.push(item);queueMicrotask(()=>tx.oncomplete());}};
  return tx;
 }};
 const item={event_id:'placed',cage_id:8,event:{kind:'putaway'}};
 await enqueuePutaway(db,item);
 assert.equal(rows.length,2);assert.equal(rows[0].event_id,'pick-event');
 await assert.rejects(enqueuePutaway(db,{...item,event_id:'duplicate'}),/sudah ada dalam antrean/);
 assert.equal(rows.length,2);
 await enqueuePutaway(db,{event_id:'another-cage',cage_id:9,event:{kind:'putaway'}});
 assert.equal(rows.length,3);
});


test('login reads existing PDA identity using readonly storage without opening the event queue', async () => {
 const {readPdaLoginDevice} = await import('../../resources/js/role-login.js');
 const id = '9519631e-66a6-4670-ab12-526b6ae6826e';
 let closed=0;
 const storage={open(name){
  assert.equal(name,'kent-pda-v1');const req={};
  queueMicrotask(()=>{req.result={objectStoreNames:{contains:n=>n==='meta'},close(){closed++;},transaction(name,mode){
   assert.equal(name,'meta');assert.equal(mode,'readonly');
   return {objectStore:n=>({get(key){assert.equal(key,'device');const read={result:id};queueMicrotask(()=>read.onsuccess());return read;}})};
  }};req.onsuccess();});return req;
 }};
 assert.equal(await readPdaLoginDevice(storage),id);assert.equal(closed,1);
 assert.equal(await readPdaLoginDevice(null),null);
 assert.equal(await readPdaLoginDevice({open(){throw Error('denied');}}),null);
});

test('login does not initialize a fresh offline database and recovers from blocked storage',async()=>{
 const {readPdaLoginDevice}=await import('../../resources/js/role-login.js');
 let aborted=false;
 assert.equal(await readPdaLoginDevice({open(){const req={transaction:{abort(){aborted=true;}}};queueMicrotask(()=>req.onupgradeneeded());return req;}}),null);
 assert.equal(aborted,true);
 assert.equal(await readPdaLoginDevice({open(){const req={};queueMicrotask(()=>req.onblocked());return req;}}),null);
});

 test('task list removes repeated pick IDs but preserves different orders for the same cage and all queued events', async()=>{
 const {visiblePickTasks}=await import('../../resources/js/pda-offline.js');
 const first={id:112,code:'D-0153',order_no:'CS-OUT-0266'},second={id:114,code:'D-0153',order_no:'CS-OUT-0268'};
 const events=[{pick_id:113,event_id:'pending',event:{quantity:5}}],before=structuredClone(events);
 assert.deepEqual(visiblePickTasks([first,{...first},second,{id:113,code:'D-0045'}],events),[first,second]);
 assert.deepEqual(visiblePickTasks([first,second],[{pick_id:112,event_id:'another'}]),[second]);
 assert.deepEqual(events,before);
 assert.deepEqual(visiblePickTasks([],events),[]);
 });

test('only real recent operator interaction renews activity; polling and synthetic events do not', async()=>{
 const {trackPdaActivity}=await import('../../resources/js/pda-offline.js');
 const handlers=new Map();let elapsed=0;
 const tracker=trackPdaActivity({addEventListener:(name,fn)=>handlers.set(name,fn)},()=>elapsed);
 assert.equal(tracker.current(),1);tracker.acknowledge(1);
 for(let i=0;i<180;i++){elapsed+=10000;assert.equal(tracker.current(),0);}
 handlers.get('pointerdown')({isTrusted:false});assert.equal(tracker.current(),0);
 handlers.get('pointerdown')({isTrusted:true});const revision=tracker.current();assert(revision>1);
 // A failed request does not consume the activity; a later successful response acknowledges only its revision.
 assert.equal(tracker.current(),revision);handlers.get('keydown')({isTrusted:true});tracker.acknowledge(revision);
 assert(tracker.current()>revision);elapsed+=60000;assert.equal(tracker.current(),0);
 handlers.get('input')({isTrusted:true});assert(tracker.current()>0);
});
