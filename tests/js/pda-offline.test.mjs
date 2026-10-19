import test from 'node:test';
import assert from 'node:assert/strict';
import {ServerClock, makeEvent} from '../../resources/js/pda-offline.js';

test('PDA clock advances with elapsed time even when the device wall clock is wrong',()=>{
 let elapsed=100;const clock=new ServerClock('2026-10-19T08:00:00Z',()=>elapsed);
 const original=Date.now;Date.now=()=>0;
 try{elapsed+=3600000;assert.equal(clock.now().toISOString(),'2026-10-19T09:00:00.000Z');}finally{Date.now=original;}
});
test('stale server clock and offline reload without a synchronized clock cannot create a pick event',()=>{
 let t=0;const clock=new ServerClock('2026-10-19T08:00:00Z',()=>t);t=13*3600000;
 assert.throws(()=>clock.now(),/menyelaraskan jam/);
 assert.throws(()=>makeEvent({own:true,claim_token:'token'},1,null,'pda',null),/menyelaraskan jam/);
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
