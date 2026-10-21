import test from 'node:test';
import assert from 'node:assert/strict';
import {ServerClock, makeEvent} from '../../resources/js/pda-offline.js';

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
test('handover blocks offline, pending queue and open form; new operator cannot send old events',async()=>{
 const {assertCanSwitch,assertQueueOwner}=await import('../../resources/js/pda-offline.js');
 assert.throws(()=>assertCanSwitch([],false,false),/online/);
 assert.throws(()=>assertCanSwitch([{user_id:1}],true,false),/Sinkronkan/);
 assert.throws(()=>assertCanSwitch([],true,true),/form/);
 assert.doesNotThrow(()=>assertCanSwitch([],true,false));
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
