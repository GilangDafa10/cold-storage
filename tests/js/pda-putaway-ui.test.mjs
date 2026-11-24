import test from 'node:test';
import assert from 'node:assert/strict';
import {webcrypto} from 'node:crypto';
import {ServerClock} from '../../resources/js/pda-offline.js';
import {initPutaway,makePutawayEvent,nextPutawayTask} from '../../resources/js/pda-putaway.js';
import {confirmPutawayCancellation,confirmPdaAction} from '../../resources/js/pda-confirm.js';
import {createPdaNotifications} from '../../resources/js/pda-notifications.js';
import {taskStatus,taskActionReason,taskHeader,taskDetails,updateTaskAction} from '../../resources/js/pda-task-card.js';

// Small DOM fixture exercising the real capture handlers without browser/network dependencies.
class Node {
 constructor(tag){this.tagName=tag.toUpperCase();this.children=[];this.dataset={};this.style={};this.attributes={};this.hidden=false;this.value='';this._text='';}
 set textContent(value){this._text=String(value??'');this.children=[];}
 get textContent(){return this._text+this.children.map(node=>node.textContent).join('');}
 append(...nodes){this.children.push(...nodes);}
 replaceChildren(...nodes){this._text='';this.children=[...nodes];}
 setAttribute(name,value){this.attributes[name]=value;if(name==='id')this.id=value;}
 removeAttribute(name){delete this.attributes[name];if(name.startsWith('data-'))delete this.dataset[this.key(name.slice(5))];}
 key(name){return name.replace(/-([a-z])/g,(_,c)=>c.toUpperCase());}
 matches(selector){if(selector.startsWith('#'))return this.id===selector.slice(1);const data=/^\[data-([\w-]+)\]$/.exec(selector);return data?Object.hasOwn(this.dataset,this.key(data[1])):this.tagName===selector.toUpperCase();}
 querySelectorAll(selector){return this.children.flatMap(node=>[...(node.matches?.(selector)?[node]:[]),...(node.querySelectorAll?.(selector)||[])]);}
 querySelector(selector){return this.querySelectorAll(selector)[0]||null;}
 focus(){this.focused=true;}
 select(){this.selected=true;}
}
const task=(id=1,extra={})=>({id,code:'A-000'+id,barcode:'BC-'+id,sku:'SKU',customer:'Customer',quantity:10,unit:'dus',own:true,claimed:true,claim_token:'claim-'+id,location_id:id,location:'1-A0'+id,dependencies:[],...extra});
const settle=()=>new Promise(resolve=>setImmediate(resolve));
test('task cards keep operator ownership and explain disabled actions through offline transitions',()=>{
 const state={ready:true,clock:true,busy:false,connected:true};
 const available=task(1,{own:false,claimed:false});
 const held=task(2,{own:false,claimed_by_name:'Darmo'});
 assert.deepEqual(taskStatus(available),{label:'Tersedia',state:'available'});
 assert.equal(taskStatus(task()).label,'Tugas saya');
 assert.equal(taskStatus(held).label,'Dipegang Darmo');
 assert.equal(taskStatus({...held,block_reason:'Cage terhalang'}).label,'Terkendala');
 assert.equal(taskActionReason(available,state),'');
 assert.match(taskActionReason(held,state),/Darmo/);
 assert.match(taskActionReason(available,{...state,connected:false}),/Hubungkan/);
 assert.equal(taskActionReason(task(),{...state,connected:false}),'');
 assert.match(taskActionReason(task(),{...state,clock:null}),/menyelaraskan jam/);
 const start=new Node('button'),hint=new Node('p');hint.id='reason';
 updateTaskAction(start,hint,available,{...state,connected:false});
 assert.equal(start.disabled,true);assert.equal(hint.hidden,false);assert.equal(start.attributes['aria-describedby'],'reason');
 updateTaskAction(start,hint,available,state);
 assert.equal(start.disabled,false);assert.equal(hint.hidden,true);assert.equal(start.attributes['aria-describedby'],undefined);
});

test('picking and placement share information order and handle old cached data without inventing a level',()=>{
 const previousDocument=globalThis.document;
 globalThis.document={createElement:tag=>new Node(tag)};
 try{
  const pickup={...task(),planned:3,remaining:10,level:2};
  assert.equal(taskHeader(pickup).children[0].textContent,pickup.code);
  const details=taskDetails(pickup);
  assert.match(details.children[0].textContent,/Lokasi asal.*1-A01.*Level 2/);
  assert.equal(details.children[1].textContent,'Customer');
  assert.equal(details.children[2].textContent,'SKU SKU');
  assert.equal(details.children[3].textContent,'Rencana 3 dus');
  const placement=taskDetails(task(),{putaway:true});
  assert.match(placement.children[0].textContent,/Lokasi tujuan.*1-A01/);
  assert.doesNotMatch(placement.textContent,/Level/);
  const compactPlacement=taskDetails({...task(),source_location:'1-B02'},{putaway:true,compact:true});
  assert.match(compactPlacement.textContent,/1-B02→1-A01CustomerSKU · 10 dus/);
  assert.doesNotMatch(compactPlacement.textContent,/Lokasi tujuan|Peletakan baru/);
  const missingPlacement=taskDetails({...task(),location:null},{putaway:true,compact:true});
  assert.match(missingPlacement.textContent,/Asal belum tersedia→Belum ditentukan/);
  const returning=taskDetails({...task(),returning:true},{putaway:true,compact:true});
  assert.match(returning.textContent,/Pengembalian sisa/);
  const cached=taskDetails({...pickup,customer:undefined,sku:undefined,location:null,level:null});
  assert.match(cached.textContent,/Customer belum tersedia/);assert.doesNotMatch(cached.textContent,/undefined|Level null/);
 }finally{if(previousDocument===undefined)delete globalThis.document;else globalThis.document=previousDocument;}
});
test('application confirmation treats Escape, Kembali and backdrop as cancellation and restores focus',async()=>{
 const previousDocument=globalThis.document;
 try{
  for(const operation of ['putaway','device'])for(const choice of ['escape','back','confirm','backdrop','close']){
   let dialog,restored=false;
   globalThis.document={activeElement:{isConnected:true,focus(){restored=true;}},
    body:{append(node){dialog=node;}},createElement(tag){
     const node=new Node(tag),listeners={};
     node.addEventListener=(name,fn)=>{listeners[name]=fn;};
     node.showModal=()=>{node.open=true;};
     node.close=value=>{node.returnValue=value;listeners.close();};
     node.remove=()=>{node.removed=true;};
     node.escape=()=>listeners.cancel({preventDefault(){}});
     node.getBoundingClientRect=()=>({left:20,right:200,top:50,bottom:180});
     node.pointer=(type,x,y,target=node)=>listeners[type]({target,clientX:x,clientY:y,button:0});
     return node;
    }};
   const result=operation==='putaway'?confirmPutawayCancellation():confirmPdaAction({title:'Ganti PDA?',description:'Seluruh tugas dan antrean harus selesai.',confirmLabel:'Lepaskan PDA'});
   assert.equal(dialog.open,true);const [close,back,confirm]=dialog.querySelectorAll('button');
   assert.equal(dialog.querySelector('h2').textContent,operation==='putaway'?'Batalkan peletakan?':'Ganti PDA?');
   assert.equal(confirm.className.includes('pd-confirm-danger'),operation==='putaway');
   assert.equal(back.focused,true);
   // Padding and drags from the panel to its backdrop must not dismiss it.
   dialog.pointer('pointerdown',25,55);dialog.pointer('click',25,55);
   assert.notEqual(dialog.removed,true);
   dialog.pointer('pointerdown',25,55);dialog.pointer('click',5,5);
   assert.notEqual(dialog.removed,true);
   if(choice==='close')close.onclick();
   else if(choice==='escape')dialog.escape();
   else if(choice==='backdrop'){dialog.pointer('pointerdown',5,5);dialog.pointer('click',5,5);}
   else(choice==='back'?back:confirm).onclick();
   assert.equal(await result,choice==='confirm');assert.equal(dialog.removed,true);assert.equal(restored,true);
  }
 }finally{if(previousDocument===undefined)delete globalThis.document;else globalThis.document=previousDocument;}
});
function fixture(tasks=[task()],confirmCancellation=async()=>true){
 const previous={document:globalThis.document,navigator:globalThis.navigator,window:globalThis.window};
 globalThis.document={createElement:tag=>new Node(tag)};
 Object.defineProperty(globalThis,'navigator',{value:{onLine:false},configurable:true});
 globalThis.window={confirm:()=>true};globalThis.crypto??=webcrypto;
 const root=new Node('main');root.dataset.activePane='putaway';
 for(const id of ['putaway-tasks','putaway-form']){const node=new Node('div');node.id=id;root.append(node);}
 const events=[],notices=[],calls=[],errors=[],scans=[];
 const state={device:'pda',clock:new ServerClock('2026-11-11T01:00:00Z',()=>0),ready:true,connected:false,busy:false,snapshot:{user_id:1,putaway_tasks:tasks}};
 let module,failStorage=false;
 const notice=(message,error=false)=>notices.push({message,error});
 const run=async fn=>{if(state.busy)return;state.busy=true;try{await fn();}catch(e){errors.push(e);notice(e.message,true);}finally{state.busy=false;module.render(state.snapshot,events);}};
 module=initPutaway(root,{run,getState:()=>state,notice,allEvents:async()=>events,
  enqueue:async row=>{if(failStorage)throw new Error('Penyimpanan penuh');events.push(JSON.parse(JSON.stringify(row)));},
  api:async(action,data)=>{calls.push({action,data});return {...tasks.find(row=>row.id===data.cage_id),own:true,claimed:true,claim_token:'new-claim',server_time:'2026-11-11T01:00:00Z'};},
  saveTask:async row=>{state.snapshot.putaway_tasks=state.snapshot.putaway_tasks.map(item=>item.id===row.id?row:item);},
  setClock:()=>{},refresh:async()=>{},sync:async()=>{},ui:{finish:()=>{root.dataset.activePane='putaway';},openScanner:(input,done)=>{scans.push({input,done});},confirmPutawayCancellation:confirmCancellation,lockChanged:(kind,row)=>notices.push('lock:'+kind+':'+row.code)},
 });
 const selectTask=index=>root.querySelector('#putaway-tasks').children[index].querySelector('button').onclick();
 return {root,state,events,notices,calls,errors,scans,module,fail:()=>{failStorage=true;},recover:()=>{failStorage=false;},
  async start(){module.render(state.snapshot,events);await settle();},
  selectTask,
  async resume(){module.render(state.snapshot,events);await selectTask(0);},
  submit:()=>root.querySelector('form').onsubmit({preventDefault(){}}),
  dispose(){for(const [key,value] of Object.entries(previous)){if(value===undefined)delete globalThis[key];else Object.defineProperty(globalThis,key,{value,configurable:true});}}
 };
}

test('cancelling the application dialog preserves the prepared task; accepting releases only its claim',async()=>{
 let accepted=false,confirmations=0;
 const f=fixture([task()],async()=>{confirmations++;return accepted;});
 try{
  navigator.onLine=true;await f.resume();
  const cancel=()=>f.root.querySelectorAll('button').find(node=>node.textContent==='Batalkan persiapan').onclick();
  await cancel();assert.equal(confirmations,1);assert.equal(f.calls.length,0);assert.equal(f.module.active(),true);
  accepted=true;await cancel();
  assert.deepEqual(f.calls,[{action:'putaway-cancel',data:{cage_id:1,claim_token:'claim-1',physical_not_placed:true}}]);
  assert.equal(f.module.active(),false);assert.equal(f.events.length,0);
 }finally{f.dispose();}
});

test('a changed active lock requires attention; refreshing its view never releases claims or removes queued work',async()=>{
 const f=fixture();try{
  await f.resume();
  f.state.snapshot.putaway_tasks=[task(1,{own:false,claim_token:null,claimed_by_name:'Dedi'})];
  f.module.render(f.state.snapshot,f.events);
  assert.equal(f.notices.includes('lock:putaway:A-0001'),true);
  assert.equal(f.root.querySelector('[data-putaway-save]').disabled,true);
  assert.equal(f.events.length,0);assert.equal(f.calls.length,0);
  f.module.closeInvalidTask();
  assert.equal(f.module.active(),false);assert.equal(f.calls.length,0);assert.equal(f.events.length,0);
 }finally{f.dispose();}
});

test('a result queued while the dialog is open prevents cancellation',async()=>{
 let f;
 f=fixture([task()],async()=>{f.events.push({cage_id:1,event:{kind:'putaway'}});return true;});
 try{
  navigator.onLine=true;await f.resume();
  await f.root.querySelectorAll('button').find(node=>node.textContent==='Batalkan persiapan').onclick();
  assert.equal(f.calls.length,0);assert.equal(f.events.length,1);assert.match(f.errors.at(-1).message,/Hasil sudah diantrekan/);
 }finally{f.dispose();}
});

test('SELESAI stores offline placement in one tap and returns to the queue for the next prepared task',async()=>{
 const f=fixture([task(1),task(2,{returning:true})]);
 try{
  await f.resume();assert.equal(f.module.active(),true);
  assert.equal(f.root.querySelector('[data-putaway-save]').textContent,'SELESAI');
  assert.equal(f.root.querySelectorAll('input').length,1);assert.notEqual(f.root.querySelector('input').required,true);
  await f.submit();await settle();
  assert.equal(f.events.length,1);assert.equal(f.events[0].event.barcode,'BC-1');assert.equal(f.events[0].event.location_code,'1-A01');
  assert.equal(f.module.active(),false);
  assert.match(f.root.querySelector('#putaway-tasks').textContent,/A-0002/);
  await f.selectTask(0);
  await f.submit();await settle();assert.equal(f.events.length,2);assert.equal(f.events[1].cage_id,2);
  assert.equal(f.calls.length,0);assert.equal(f.errors.length,0);
 }finally{f.dispose();}
});

test('optional wrong scan is selected for replacement and cannot create a placement event',async()=>{
 const f=fixture();try{
  await f.resume();const input=f.root.querySelector('input');input.value='WRONG';await f.submit();
  assert.equal(f.root.querySelector('#putaway-scan-fields').hidden,false);assert.equal(f.root.querySelector('#putaway-manual-controls').hidden,false);assert.equal(input.selected,true);assert.equal(f.events.length,0);assert.equal(f.module.active(),true);
  input.value='A-0001';await f.submit();assert.equal(f.events.length,1);
 }finally{f.dispose();}
});

test('failed durable save keeps the active task available for retry',async()=>{
 const f=fixture();try{
  await f.resume();f.fail();await f.submit();
  assert.equal(f.events.length,0);assert.equal(f.module.active(),true);assert.match(f.notices.at(-1).message,/Penyimpanan penuh/);
  f.recover();await f.submit();assert.equal(f.events.length,1);assert.equal(f.module.active(),false);
 }finally{f.dispose();}
});

test('refresh after supervisor release blocks the old active form and never silently claims it again',async()=>{
 const f=fixture();try{
  await f.resume();f.state.snapshot.putaway_tasks=[task(1,{own:false,claimed:false,claim_token:null})];
  f.module.render(f.state.snapshot,f.events);
  assert.equal(f.root.querySelector('[data-putaway-save]').disabled,true);
  await f.submit();assert.equal(f.events.length,0);assert.match(f.errors.at(-1).message,/Kunci tugas berubah/);assert.equal(f.calls.length,0);
 }finally{f.dispose();}
});

test('opening or refreshing the queue recommends the first available task and claims only the selected task',async()=>{
 const f=fixture([task(1,{own:false,claimed:true}),task(2,{own:false,claimed:false,claim_token:null}),task(3,{own:false,claimed:false,claim_token:null})]);try{
  await f.start();assert.equal(f.calls.length,0);assert.equal(f.module.active(),false);
  f.state.connected=true;navigator.onLine=true;f.root.dataset.activePane='home';await f.start();assert.equal(f.calls.length,0);
  f.root.dataset.activePane='putaway';await f.start();await f.start();
  assert.equal(f.calls.length,0);assert.equal(f.module.active(),false);
  const cards=f.root.querySelector('#putaway-tasks').children;
  assert.match(cards[1].textContent,/Disarankan/);assert.doesNotMatch(cards[2].textContent,/Disarankan/);
  await f.selectTask(2);
  assert.deepEqual(f.calls,[{action:'putaway-claim',data:{cage_id:3}}]);assert.equal(f.module.active(),true);
  await f.submit();await settle();
  assert.equal(f.events.length,1);assert.equal(f.calls.length,1);assert.equal(f.module.active(),false);
  assert.match(f.root.querySelector('#putaway-tasks').textContent,/A-0002.*Disarankan/);
 }finally{f.dispose();}
});

test('recommendation respects rear dependencies, queued errors, and existing claims',()=>{
 const front=task(1,{dependencies:[2],own:false,claimed:false}),rear=task(2,{own:false,claimed:false}),other=task(3,{own:false,claimed:true}),mine=task(4);
 assert.equal(nextPutawayTask([mine,front,rear,other],[]).id,2);
 assert.equal(nextPutawayTask([mine,front,rear,other],[{cage_id:2,event:{kind:'putaway'}}]).id,1);
 assert.equal(nextPutawayTask([mine,front,rear,other],[{cage_id:2,event:{kind:'putaway'},error:'Rejected'}]),undefined);
 const clock=new ServerClock('2026-11-11T01:00:00Z',()=>0);
 assert.equal(makePutawayEvent(mine,'','','pda',clock,[],()=> 'fixed').barcode,'BC-4');
});

test('transit notification crosses the configured limit offline with an active task and clears after queuing',async()=>{
 const f=fixture([task(1,{transit_started_at:'2026-11-11T00:30:00Z'})]);
 const notifications=createPdaNotifications(()=>null);notifications.owner(1);
 const transit=()=>notifications.messages(f.state.snapshot,f.events,f.state.clock.now().getTime()).find(item=>item.key==='transit');
 try{
  let elapsed=0;
  f.state.clock=new ServerClock('2026-11-11T01:00:00Z',()=>elapsed);
  f.state.snapshot.transit_warning_minutes=30;
  await f.resume();
  assert.equal(f.module.active(),true);assert.equal(transit(),undefined);
  elapsed=1000;
  assert.match(transit().detail,/Lebih dari 30 menit/);
  f.state.snapshot.transit_warning_minutes=45;assert.equal(transit(),undefined);
  elapsed=16*60000;assert.ok(transit());
  await f.submit();await settle();assert.equal(transit(),undefined);
  assert.equal(f.events.length,1);assert.equal(f.calls.length,0);
 }finally{f.dispose();}
});

test('transit notification ignores old snapshots, unknown timestamps and dock operators',async()=>{
 const f=fixture([task(1,{transit_started_at:'2026-11-10T00:00:00Z'})]);
 const notifications=createPdaNotifications(()=>null);notifications.owner(1);
 const transit=()=>notifications.messages(f.state.snapshot,f.events,f.state.clock?.now().getTime() ?? NaN).find(item=>item.key==='transit');
 try{
  await f.start();assert.equal(transit(),undefined);
  f.state.snapshot.transit_warning_minutes=30;assert.ok(transit());
  f.state.snapshot.forklift_zone='dock';assert.equal(transit(),undefined);
  f.state.snapshot.forklift_zone='room';delete f.state.snapshot.putaway_tasks[0].transit_started_at;
  assert.equal(transit(),undefined);
  f.state.snapshot.putaway_tasks[0].transit_started_at='2026-11-10T00:00:00Z';
  f.state.clock=null;assert.equal(transit(),undefined);
 }finally{f.dispose();}
});


test('unassigned and Dock accounts see the access reason instead of an empty warehouse queue',async()=>{
 for(const zone of [null,'dock']){
  const f=fixture([]);try{
   f.state.snapshot.can_putaway=false;f.state.snapshot.forklift_zone=zone;
   await f.start();
   const message=f.root.querySelector('#putaway-tasks').textContent;
   assert.match(message,zone==='dock'?/Forklift Kamar/:/Supervisor.*zona Kamar/);
   assert.doesNotMatch(message,/Tidak ada cage/);assert.equal(f.calls.length,0);
  }finally{f.dispose();}
 }
});

test('empty room queue and missing snapshot have different messages',async()=>{
 const f=fixture([]);try{
  f.module.render(null,[]);assert.match(f.root.querySelector('#putaway-tasks').textContent,/memuat.*peletakan/);
  f.state.snapshot.can_putaway=true;await f.start();
  assert.match(f.root.querySelector('#putaway-tasks').textContent,/Tidak ada cage yang menunggu/);
 }finally{f.dispose();}
});

 test('picking cards expose each outbound order even when the physical cage is the same',()=>{
 const previous=globalThis.document;globalThis.document={createElement:tag=>new Node(tag)};
 try{
  const one=taskDetails({...task(),code:'D-0153',order_no:'CS-OUT-0266'});
  const two=taskDetails({...task(),code:'D-0153',order_no:'CS-OUT-0268'});
  assert.match(one.textContent,/Order CS-OUT-0266/);assert.match(two.textContent,/Order CS-OUT-0268/);
 }finally{globalThis.document=previous;}
 });

test('compact scan and additional actions open locally without saving or releasing the prepared task',async()=>{
 const f=fixture();try{
  await f.resume();
  const scan=f.root.querySelector('[data-putaway-scan-toggle]'),fields=f.root.querySelector('#putaway-scan-fields');
  assert.equal(fields.hidden,true);scan.onclick();assert.equal(fields.hidden,false);assert.equal(scan.attributes['aria-expanded'],'true');assert.equal(f.root.querySelector('[data-putaway-camera]').focused,true);
  const manual=f.root.querySelector('#putaway-manual-controls'),manualToggle=f.root.querySelector('[data-putaway-manual-toggle]');
  assert.equal(manual.hidden,true);manualToggle.onclick();assert.equal(manual.hidden,false);assert.equal(manualToggle.attributes['aria-expanded'],'true');assert.equal(f.root.querySelector('input').focused,true);
  manualToggle.onclick();assert.equal(manual.hidden,true);assert.equal(manualToggle.attributes['aria-expanded'],'false');
  await f.root.querySelector('[data-putaway-camera]').onclick();assert.equal(f.scans.length,1);
  f.scans[0].input.value='BC-1';f.scans[0].done();await settle();assert.equal(manual.hidden,false);assert.equal(f.root.querySelector('input').value,'BC-1');
  scan.onclick();assert.equal(fields.hidden,true);assert.equal(scan.attributes['aria-expanded'],'false');
  const more=f.root.querySelector('[data-putaway-more]'),options=f.root.querySelector('#putaway-other-actions');
  assert.equal(options.hidden,true);more.onclick();assert.equal(options.hidden,false);assert.equal(more.attributes['aria-expanded'],'true');
  let prevented=false;f.root.querySelector('form').onkeydown({key:'Escape',preventDefault(){prevented=true;}});
  assert.equal(prevented,true);assert.equal(options.hidden,true);assert.equal(more.attributes['aria-expanded'],'false');assert.equal(more.focused,true);
  assert.equal(f.module.active(),true);assert.equal(f.events.length,0);assert.equal(f.calls.length,0);
 }finally{f.dispose();}
});
