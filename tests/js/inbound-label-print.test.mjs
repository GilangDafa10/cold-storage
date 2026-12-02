import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { setOptionalText } from '../../resources/js/optional-text.js';

const shared = readFileSync(new URL('../../resources/js/label-print.js', import.meta.url), 'utf8').replace('export function', 'function');
function fixture({valid=true, qrCopies=[], fonts=Promise.resolve(), throws=false, entry='inbound-work'}={}) {
    const source = shared + '\n' + readFileSync(new URL('../../resources/js/'+entry+'.js', import.meta.url), 'utf8').replace(/^import .*;\n/gm, '');
    const status={textContent:''}, frames=[], timers=new Map(), events=new Map(), hostEvents=new Map();let cls, next=0, prints=0;
    const context={setOptionalText,HTMLElement:class{addEventListener(name,callback){hostEvents.set(name,callback);}},AbortController,URL,
        location:{href:'https://wms.test/admin/inbound-work',origin:'https://wms.test'},
        window:{addEventListener(name,callback){events.set(name,callback);}},requestAnimationFrame(fn){fn();},
        customElements:{get(){},define(name,c){cls=c;}},
        setTimeout(fn){timers.set(++next,fn);return next;},clearTimeout(id){timers.delete(id);},
        document:{createElement(){const f={setAttribute(){},remove(){this.removed=true;},contentDocument:{getElementById(){return valid?{}:null;},querySelectorAll(){return qrCopies;},fonts:{ready:fonts}},contentWindow:{focus(){},addEventListener(n,cb){f[n]=cb;},print(){if(throws)throw Error('unavailable');prints++;}}};frames.push(f);return f;}},
    };
    vm.runInNewContext(source,context);
    const host=new cls();host.dataset={componentId:'page-1'};host.querySelector=s=>s==='[data-print-status]'?status:s==='[data-label-frame]'?{appendChild(){}}:{focus(){}};
    host.connectedCallback();
    return {host,status,frames,timers,events,hostEvents,prints:()=>prints,timeout(){const [id,fn]=[...timers][0];timers.delete(id);fn();}};
}
test('automatic save event prints once; pending repeats coalesce and explicit reprint works',async()=>{
    const f=fixture();const emit=()=>f.events.get('inbound-label-requested')({detail:{url:'/label/1'}});
    emit();emit();f.host.printLabel('/label/1');assert.equal(f.frames.length,1);
    await f.frames[0].onload();assert.equal(f.prints(),1);f.frames[0].afterprint();
    assert.match(f.status.textContent,/Periksa label/);emit();await f.frames[1].onload();assert.equal(f.prints(),2);
});
test('different cages print serially and retain their own label URL',async()=>{
    const f=fixture();f.host.printLabel('/label/1');f.host.printLabel('/label/2');
    assert.equal(f.frames.length,1);await f.frames[0].onload();f.frames[0].afterprint();
    assert.equal(f.frames[1].src,'https://wms.test/label/2');await f.frames[1].onload();assert.equal(f.prints(),2);
});

test('the saved cage choice is prepared before print closes and is not repeated by print callbacks', async () => {
    const f = fixture();
    const queried = f.host.querySelector;
    const field = {dataset: {nextCage: 'lot'}};
    const lastLabel = {dataset: {reprintUrl: 'https://wms.test/label/1'}};
    let prompts = 0;
    const dialog = {
        open: false,
        querySelectorAll() { return [field]; },
        showModal() { this.open = true; prompts++; },
    };
    f.host.querySelector = selector => {
        if (selector === '[data-next-cage-dialog]') return dialog;
        if (selector === '.wms-inbound-last [data-reprint-url]') return lastLabel;
        return queried(selector);
    };
    const emit = url => f.events.get('inbound-label-requested')({detail: {url, nextCage: {lot: 'LOT-10'}}});
    emit('/label/1');
    await f.frames[0].onload();
    assert.equal(prompts, 1);
    f.frames[0].afterprint();
    assert.equal(prompts, 1);
    assert.equal(field.textContent, 'LOT-10');
    dialog.open = false;
    emit('/label/1');
    await f.frames[1].onload();
    f.frames[1].afterprint();
    f.host.printLabel('/label/1');
    await f.frames[2].onload();
    f.frames[2].afterprint();
    emit('/label/2');
    await f.frames[3].onload();
    f.frames[3].afterprint();
    assert.equal(prompts, 1);
});

test('a failed automatic print leaves the saved cage available for manual print recovery', async () => {
    const f = fixture({throws: true});
    const finishes = [];
    f.host.afterLabelPrint = summary => finishes.push(summary);
    f.events.get('inbound-label-requested')({detail: {url: '/label/1', nextCage: {code: 'P00255'}}});
    await f.frames[0].onload();
    assert.equal(finishes.length, 2);
    assert.equal(finishes[0].code, 'P00255');
    assert.equal(finishes[1], null);
    assert.match(f.status.textContent, /Cetak ulang label/);
});
for(const options of [{valid:false},{throws:true}])test('label load/print failure preserves recovery and allows retry '+JSON.stringify(options),async()=>{
    const f=fixture(options);f.host.printLabel('/label/1');await f.frames[0].onload();
    assert.equal(f.prints(),0);assert.match(f.status.textContent,/tetap tersimpan.*Cetak ulang label/);assert.equal(f.host.printing,false);
    f.host.printLabel('/label/1');assert.equal(f.frames.length,2);
});
test('timed-out fonts cannot print late or overwrite status after retry',async()=>{
    let ready;const f=fixture({fonts:new Promise(r=>ready=r)});f.host.printLabel('/label/1');const loading=f.frames[0].onload();f.timeout();
    f.host.printLabel('/label/1');const status=f.status.textContent;ready();await loading;
    assert.equal(f.prints(),0);assert.equal(f.status.textContent,status);assert.equal(f.host.printing,true);
});
test('late iframe load after timeout cannot print',async()=>{
    const f=fixture();f.host.printLabel('/label/1');f.timeout();await f.frames[0].onload();assert.equal(f.prints(),0);
});
test('navigation cancels pending jobs and disconnect/reconnect supports printing again',async()=>{
    let ready;const f=fixture({fonts:new Promise(r=>ready=r)});f.host.printLabel('/label/1');f.host.printLabel('/label/2');const loading=f.frames[0].onload();
    f.host.disconnectedCallback();ready();await loading;assert.equal(f.prints(),0);assert.equal(f.frames[0].removed,true);assert.equal(f.timers.size,0);
    f.host.connectedCallback();f.host.printLabel('/label/3');await f.frames[1].onload();assert.equal(f.prints(),1);
});
test('unknown print outcome prompts checking printer rather than claiming success',async()=>{
    const f=fixture();f.host.printLabel('/label/1');await f.frames[0].onload();f.timeout();
    assert.match(f.status.textContent,/belum terkonfirmasi/);assert.equal(f.prints(),1);assert.equal(f.frames.length,1);
});
test('cross-origin and malformed targets are never printed',()=>{
    const f=fixture();f.host.printLabel('https://outside.test/label');f.host.printLabel('http://[');assert.equal(f.frames.length,0);
});

test('outbound confirmation prints its revision once and ignores events from another component',async()=>{
    const f=fixture({entry:'outbound-label-print'}), emit=(revision,componentId='page-1')=>f.events.get('outbound-label-requested')({detail:{url:'/label/1?revision='+revision,componentId}});
    emit(2,'page-2');assert.equal(f.frames.length,0);
    emit(2);emit(2);emit(3);assert.equal(f.frames.length,1);
    await f.frames[0].onload();assert.equal(f.prints(),1);f.frames[0].afterprint();
    assert.equal(f.frames[1].src,'https://wms.test/label/1?revision=3');
    await f.frames[1].onload();assert.equal(f.prints(),2);
    f.frames[1].afterprint();emit(3);assert.equal(f.frames.length,2);
});
test('outbound print failure keeps manual retry available without reweighing',async()=>{
    const f=fixture({entry:'outbound-label-print',valid:false});
    f.events.get('outbound-label-requested')({detail:{url:'/label/1?revision=2',componentId:'page-1'}});
    await f.frames[0].onload();assert.equal(f.prints(),0);
    assert.match(f.status.textContent,/tetap tersimpan.*Cetak ulang label/);
    f.host.printLabel('/label/1');assert.equal(f.frames.length,2);
});

test('saved delivery note opens one dialog even on a late replay, while explicit reprint opens another', async () => {
    const f = fixture({entry: 'outbound-delivery-print', qrCopies: [{complete: true, naturalWidth: 200}]});
    const url = '/outbound-orders/8/delivery-note?preview=1';
    const notify = () => f.events.get('quick-delivery-note-requested')({detail: {componentId: 'page-1', url}});
    notify();
    await f.frames[0].onload();
    f.frames[0].afterprint();
    notify();
    assert.equal(f.frames.length, 1);
    f.hostEvents.get('click')({target: {closest: () => ({dataset: {reprintUrl: url}})}, preventDefault() {}});
    await f.frames[1].onload();
    f.frames[1].afterprint();
    assert.equal(f.frames[0].src, f.frames[1].src);
    assert.equal(f.prints(), 2);
    assert.match(f.status.textContent, /Periksa surat jalan/);
});

test('incomplete delivery-note QR leaves the saved transaction available for explicit print recovery', async () => {
    const f = fixture({entry: 'outbound-delivery-print', qrCopies: [
        {complete: true, naturalWidth: 200}, {complete: true, naturalWidth: 0},
    ]});
    f.events.get('quick-delivery-note-requested')({detail: {componentId: 'page-1', url: '/outbound-orders/8/delivery-note?preview=1'}});
    await f.frames[0].onload();
    assert.equal(f.prints(), 0);
    assert.match(f.status.textContent, /tetap tersimpan.*Cetak ulang surat jalan/);
});
