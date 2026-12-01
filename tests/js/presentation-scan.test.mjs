import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';

const captureSource=readFileSync(new URL('../../resources/js/presentation-scan.js',import.meta.url),'utf8').replace('export function','function');
function fixture({globalScanner=false, ...captureOptions}={}){
 let time=0, serial=0;const timers=new Map(),listeners=new Map(),scans=[],updates=[];
 class InputEvent{constructor(type){this.type=type;}stopImmediatePropagation(){this.stopped=true;}preventDefault(){this.prevented=true;}}
 const host={addEventListener(type,fn,options){const rows=listeners.get(type)||[];rows.push({fn,signal:options.signal});listeners.set(type,rows);}};
 const fire=(type,target,extra={})=>{
  const e=Object.assign(new InputEvent(type),{target},extra);
  for(const row of listeners.get(type)||[]){if(!row.signal.aborted)row.fn(e);if(e.stopped)break;}
  if(type==='input'&&!e.stopped)updates.push({target,value:target.value});return e;
 };
 const field=()=>({value:'',disabled:false,isConnected:true,getClientRects:()=>[{}],dispatchEvent(event){fire(event.type,this);}});
 const cage=field(),gross=field();gross.type='number';gross.hasAttribute=name=>name==='data-inbound-weight';
 const elements=new Map();
 host.querySelector=()=>null;
 const context={Event:InputEvent,AbortController,HTMLElement:class {},customElements:elements,
  document:host,window:{Livewire:{dispatch(name,detail){assert.equal(name,'scan-weighing-barcode');scans.push(detail.value);}}},
  performance:{now:()=>time},setTimeout(fn,ms){timers.set(++serial,{fn,at:time+ms});return serial;},clearTimeout(id){timers.delete(id);}};
 elements.define=(name,component)=>elements.set(name,component);
 vm.runInNewContext(captureSource,context);
 const capture=globalScanner?new (elements.get('admin-weigh-scanner'))():context.createPresentationCapture(host,()=>cage,code=>scans.push(code),captureOptions);
 if(globalScanner)capture.connectedCallback();
 const advance=ms=>{time+=ms;for(const [id,timer]of [...timers])if(timer.at<=time){timers.delete(id);timer.fn();}};
 const key=(target,key,ms=10)=>{
  advance(ms);const e=fire('keydown',target,{key});
  if(!e.prevented&&key.length===1&&'value' in target){target.value+=key;if(target.type==='number'&&!/^[0-9.\-]*$/.test(target.value))target.value='';fire('input',target);}
  return e;
 };
 const scan=(target,code,gap=10)=>{for(const char of code)key(target,char,gap);return key(target,'Enter',gap);};
 return{host,cage,gross,scans,updates,capture,advance,key,scan,fire,timers};
}

test('global scale scan listens for a hardware burst and Enter on the page background and rearms after each scan',()=>{
 const f=fixture({globalScanner:true}), body={};
 const enter=f.scan(body,'P00255');
 assert.equal(enter.prevented,true);
 f.scan(body,'P00255'); f.scan(body,'A1'); f.scan(body,'R00000123',100);
 assert.deepEqual(f.scans,['P00255','P00255','A1']);
 f.capture.disconnectedCallback();f.scan(body,'C00999');
 assert.equal(f.scans.length,3);
});

test('global scan leaves active inputs, dedicated scanners and open modal forms alone',()=>{
 const f=fixture({globalScanner:true});
 for (const target of [
  {closest:selector=>selector.includes('textarea')?{}:null},
  {closest:selector=>selector.includes('password')?{}:null},
  {isContentEditable:true},
  {closest:selector=>selector==='inbound-work'?{querySelector:()=>({disabled:false,getClientRects:()=>[{}]})}:null},
 ]) assert.equal(f.scan(target,'P00255').prevented,undefined);
 f.host.querySelector=()=>({});
 assert.equal(f.scan({},'P00255').prevented,undefined);
 assert.deepEqual(f.scans,[]);
});

test('presentation scan submits once and repeats never append to the selected cage',()=>{
 const f=fixture();f.scan(f.cage,'C00001');assert.deepEqual(f.scans,['C00001']);
 f.cage.value='C00001';f.scan(f.cage,'C00001');f.scan(f.cage,'C00001');
 assert.deepEqual(f.scans,['C00001']);assert.equal(f.cage.value,'C00001');assert.equal(f.updates.length,0);
});
test('scanner burst in a weight field preserves its value and never delivers scanner digits to the binding',()=>{
 const f=fixture();f.gross.value='120';const e=f.scan(f.gross,'C00002');
 assert.equal(e.prevented,true);assert.equal(f.gross.value,'120');assert.deepEqual(f.scans,['C00002']);
 assert.ok(f.updates.every(row=>row.value==='120'));
});
test('a timing gap before a fast barcode suffix preserves the full scan and replaces a displayed cage', () => {
 const f = fixture();
 for (const [displayed, suffix] of [['', '0901'], ['P00901', '0902']]) {
  f.cage.value = displayed;
  f.key(f.cage, 'P');
  f.key(f.cage, '0');
  f.advance(80);
  f.scan(f.cage, suffix);
 }
 assert.deepEqual(f.scans, ['P00901', 'P00902']);
});
test('leaving the empty barcode field sends only the next plate, including after Save', () => {
 const f = fixture();
 f.fire('blur', f.cage);
 f.scan(f.gross, 'C00001');

 f.capture.reset();
 f.gross.value = '120';
 f.fire('blur', f.cage);
 const enter = f.scan(f.gross, 'C00002');

 assert.deepEqual(f.scans, ['C00001', 'C00002']);
 assert.equal(f.gross.value, '120');
 assert.equal(enter.prevented, true);
});
test('a slower prefixed scanner in the weight field is captured without changing weight or submitting the form',()=>{
 const f=fixture();f.gross.value='120';const e=f.scan(f.gross,'C00002',100);
 assert.equal(e.prevented,true);assert.equal(f.gross.value,'120');assert.deepEqual(f.scans,['C00002']);
 assert.equal(f.updates.length,0);
});
test('uppercase scanner shift keys do not truncate custom plate identities',()=>{
 const f=fixture();f.gross.value='120';
 for(const char of 'PLATE-2'){if(/[A-Z]/.test(char))f.key(f.gross,'Shift',1);f.key(f.gross,char,10);}
 f.key(f.gross,'Enter');assert.deepEqual(f.scans,['PLATE-2']);assert.equal(f.gross.value,'120');
});
test('normal weight typing is delivered after the short input buffer and Enter keeps its normal behavior',()=>{
 const f=fixture();for(const char of '120')f.key(f.gross,char,100);f.advance(100);
 const e=f.key(f.gross,'Enter',100);
 assert.equal(e.prevented,undefined);assert.equal(f.gross.value,'120');assert.deepEqual(f.scans,[]);
 assert.equal(f.updates.at(-1).value,'120');
});
test('fast integer and decimal weights are delivered before Enter while numeric cage codes still scan', () => {
 for (const weight of ['1250', '123.75', '20.25']) {
  const f = fixture();
  assert.equal(f.scan(f.cage, '012345').prevented, true);
  const enter = f.scan(f.gross, weight);
  assert.deepEqual(f.scans, ['012345']);
  assert.equal(enter.prevented, undefined);
  assert.equal(f.gross.value, weight);
  assert.equal(f.updates.at(-1).value, weight);
 }
});
test('replaying a buffered number preserves the browser editing state while a decimal separator is pending', () => {
 const f = fixture();
 let writes = 0;
 // Chrome can display "123." while the numeric input still exposes "123" as its value.
 Object.defineProperty(f.gross, 'value', {get: () => '123', set: () => { writes++; }});
 f.fire('keydown', f.gross, {key: '.'});
 f.fire('input', f.gross);
 f.advance(60);
 assert.equal(writes, 0);
 assert.equal(f.updates.at(-1).value, '123');
});
test('a barcode with a hyphen between digits still scans in the weighing field', () => {
 const f = fixture();
 f.gross.value = '120';
 assert.equal(f.scan(f.gross, '007-91').prevented, true);
 assert.deepEqual(f.scans, ['007-91']);
 assert.equal(f.gross.value, '120');
});
test('a render during the short manual input buffer does not discard the last typed value',()=>{
 const f=fixture();f.key(f.gross,'2');f.gross.value='';f.advance(100);
 assert.equal(f.gross.value,'2');assert.equal(f.updates.at(-1).value,'2');
});
test('manual cage typing and paste submit the complete value rather than the last buffered character',()=>{
 const f=fixture();f.scan(f.cage,'C00001',100);assert.deepEqual(f.scans,['C00001']);
 f.cage.value='PLATE-2';f.fire('input',f.cage);f.fire('blur',f.cage);
 assert.deepEqual(f.scans,['C00001','PLATE-2']);assert.equal(f.updates.length,0);
});
test('quick outbound keeps an unfinished barcode on blur and submits the complete code on Enter', () => {
 const f = fixture({submitOnBlur: false, minLength: 1});
 f.key(f.cage, 'P'); f.key(f.cage, '0');
 f.fire('blur', f.cage);
 assert.deepEqual(f.scans, []);
 f.scan(f.cage, '0912');
 assert.deepEqual(f.scans, ['P00912']);
});
test('quick outbound routes a short hardware scan while preserving the truck plate being edited', () => {
 const f = fixture({submitOnBlur: false, minLength: 1});
 const plate = {value: 'B 1234', dispatchEvent(event) { f.fire(event.type, this); }};
 assert.equal(f.scan(plate, 'A1').prevented, true);
 assert.equal(plate.value, 'B 1234');
 assert.deepEqual(f.scans, ['A1']);
});
test('Enter keeps a typed partial amount while cage scans can still start from that field', () => {
 const f = fixture({submitOnBlur: false, minLength: 1});
 const amount = {
  value: '', type: 'text', hasAttribute: name => name === 'data-scan-quantity',
  dispatchEvent(event) { f.fire(event.type, this); },
 };
 assert.equal(f.scan(amount, '12,5').prevented, undefined);
 assert.equal(amount.value, '12,5');
 assert.deepEqual(f.scans, []);
 f.scan(amount, 'P00257');
 assert.equal(amount.value, '12,5');
 assert.deepEqual(f.scans, ['P00257']);
 f.scan(amount, 'P99999', 100);
 assert.equal(amount.value, '12,5');
 assert.deepEqual(f.scans, ['P00257', 'P99999']);
});
test('reset after validation failure allows the same invalid barcode to be tried again',()=>{
 const f=fixture();f.scan(f.cage,'UNKNOWN');f.cage.value='';f.capture.reset();f.fire('blur',f.cage);f.scan(f.cage,'UNKNOWN');
 assert.deepEqual(f.scans,['UNKNOWN','UNKNOWN']);
});
test('disconnect cancels pending binding changes and stops handling scans from the old form',()=>{
 const f=fixture();f.key(f.gross,'2');f.capture.destroy();f.advance(100);f.scan(f.cage,'C00001');
 assert.deepEqual(f.scans,[]);assert.equal(f.timers.size,0);
 assert.ok(!f.updates.some(row=>row.target===f.gross));
});
test('clearing the cage explicitly emits an empty scan so the server can release its guard',()=>{
 const f=fixture();f.scan(f.cage,'C00001');f.cage.value='';f.fire('blur',f.cage);
 assert.deepEqual(f.scans,['C00001','']);
});
test('deleting a cage restored from a draft still sends an explicit clear once', () => {
 const f = fixture();
 f.cage.value = 'C00001';
 f.cage.value = '';
 f.fire('input', f.cage);
 f.fire('blur', f.cage);
 f.fire('blur', f.cage);
 assert.deepEqual(f.scans, ['']);
});

const controllerSource=readFileSync(new URL('../../resources/js/inbound-work.js',import.meta.url),'utf8').replace(/^import .*;\n/gm,'');
function controller(){
 const events=new Map(),handlers=new Map(),calls=[];let cls,resolve,reject;
 const field={value:'',disabled:false,focus(){this.focused=true;},getClientRects:()=>[{}]};
 const gross={focus(){this.focused=true;}},notice={textContent:'',hidden:true},scanner={reset(){this.resets=(this.resets||0)+1;}};
 const wire={scanCage(code){calls.push(code);return new Promise((r,j)=>{resolve=r;reject=j;});},$get(){return 'C00001';}};
 const context={HTMLElement:class{addEventListener(name,fn){handlers.set(name,fn);}},AbortController,
  createLabelPrinter:()=>({disconnect(){}}),customElements:{get(){},define(name,value){cls=value;}},
  window:{Livewire:{find:()=>wire},addEventListener(name,fn){events.set(name,fn);}}};
 vm.runInNewContext(controllerSource,context);
 const host=new cls();host.dataset={componentId:'page-1'};host.querySelector=selector=>selector==='[data-scan-status]'?notice:selector==='presentation-scan'?scanner:selector.includes('gross_kg')?gross:field;host.connectedCallback();
 return{host,field,gross,notice,scanner,calls,events,handlers,done(){resolve();},fail(){reject(new Error('offline'));}};
}
test('weighing Enter focuses an empty tare then submits the completed weights only once', () => {
 const f = controller();
 const tare = {value: '', focus() { this.focused = true; }};
 const gross = {value: '123.75'};
 const fields = [gross, tare];
 let saves = 0;
 const button = {click() { saves++; for (const field of fields) field.readOnly = true; }};
 const form = {
  querySelectorAll: () => fields,
  querySelector: selector => selector === '.wms-intake-save-button' ? button : null,
 };
 for (const input of fields) {
  input.form = form;
  input.hasAttribute = name => name === 'data-inbound-weight';
 }
 const enter = (target, repeat = false) => {
  const event = {key: 'Enter', target, repeat, preventDefault() { this.defaultPrevented = true; }};
  f.handlers.get('keydown')(event);
  assert.equal(event.defaultPrevented, true);
 };
 enter(f.field, true);
 enter(gross);
 assert.equal(tare.focused, true);
 assert.equal(saves, 0);
 tare.value = '20.25';
 enter(tare, true);
 assert.equal(saves, 0);
 enter(tare);
 enter(tare);
 assert.equal(saves, 1);
});
test('in-flight repeated scans coalesce and a new cage warns without making another request',async()=>{
 const f=controller();const pending=f.host.submitScan('C00001');await f.host.submitScan('C00001');await f.host.submitScan('C00002');
 assert.deepEqual(f.calls,['C00001']);assert.equal(f.field.value,'C00001');assert.match(f.notice.textContent,/Cage sebelumnya belum disimpan/);
 f.events.get('inbound-scan-result')({detail:{componentId:'page-1',status:'accepted',code:'C00001'}});
 assert.match(f.notice.textContent,/Cage sebelumnya belum disimpan/);
 f.done();await pending;
});
test('failed scan clears the displayed value, focuses cage, and another component cannot change it',()=>{
 const f=controller();f.field.value='C00001';
 f.events.get('inbound-scan-result')({detail:{componentId:'page-2',status:'error',code:null,message:'Wrong page'}});
 assert.equal(f.field.value,'C00001');
 f.events.get('inbound-scan-result')({detail:{componentId:'page-1',status:'error',code:null,message:'Kode tidak ditemukan'}});
 assert.equal(f.field.value,'');assert.equal(f.field.focused,true);assert.match(f.notice.textContent,/tidak ditemukan/);
});
test('network failure restores the confirmed server value and retains a visible retry message',async()=>{
 const f=controller();const pending=f.host.submitScan('C00002');f.fail();await pending;
 assert.equal(f.field.value,'C00001');assert.match(f.notice.textContent,/scan ulang/);assert.equal(f.host.pendingScan,null);
});
test('clicking Save while cage validation is pending submits once after acceptance',async()=>{
 const f=controller();let submits=0;const pending=f.host.submitScan('C00001');
 f.handlers.get('submit')({target:{requestSubmit(){submits++;}},preventDefault(){},stopImmediatePropagation(){}});
 assert.equal(submits,0);
 f.events.get('inbound-scan-result')({detail:{componentId:'page-1',status:'accepted',code:'C00001'}});
 f.done();await pending;assert.equal(submits,1);
});
test('a validation error cancels queued Save instead of submitting an empty cage',async()=>{
 const f=controller();let submits=0;const pending=f.host.submitScan('UNKNOWN');
 f.handlers.get('submit')({target:{requestSubmit(){submits++;}},preventDefault(){},stopImmediatePropagation(){}});
 f.events.get('inbound-scan-reset')({detail:{componentId:'page-1'}});
 f.events.get('inbound-scan-result')({detail:{componentId:'page-1',status:'error',code:null,message:'Kode tidak ditemukan'}});
 f.done();await pending;assert.equal(submits,0);
});

const quickSource = readFileSync(new URL('../../resources/js/quick-outbound-scan.js', import.meta.url), 'utf8')
    .replace(/^import .*;\n/gm, '');
const nextTurn = () => new Promise(resolve => setImmediate(resolve));

function quickOutboundFixture() {
    const requests = [], hooks = new Set(), ready = [];
    let Element, submit;
    const input = {value: '', focus() {}}, status = {textContent: ''};
    const livewire = {
        hook(name, fn) {
            assert.equal(name, 'commit');
            hooks.add(fn);
            return () => hooks.delete(fn);
        },
        find: () => ({
            scan(code) {
                return new Promise(resolve => {
                    const request = {code, resolve};
                    for (const fn of hooks) {
                        fn({component: {id: 'quick'}, commit: {calls: [{method: 'scan'}]}, fail: callback => { request.fail = callback; }});
                    }
                    requests.push(request);
                });
            },
        }),
    };
    vm.runInNewContext(quickSource, {
        AbortController, CustomEvent, HTMLElement: EventTarget, document: new EventTarget(), window: {Livewire: livewire},
        createPresentationCapture(host, field, onScan) {
            submit = onScan;
            return {reset() {}, destroy() {}};
        },
        customElements: {get() {}, define(name, cls) { Element = cls; }}, requestAnimationFrame: fn => fn(),
    });
    const host = new Element();
    host.dataset = {componentId: 'quick'};
    host.querySelector = selector => selector === '[data-quick-cage-input]' ? input : status;
    host.addEventListener('quick-preview-state', event => ready.push(event.detail.ready));
    host.connectedCallback();
    return {submit, requests, ready, status, host, hooks};
}

test('quick outbound keeps earlier cage details hidden until the latest queued scan finishes', async () => {
    const f = quickOutboundFixture();
    f.submit('A1');
    await nextTurn();
    f.submit('B2');
    assert.deepEqual(f.ready, [false, false]);
    assert.deepEqual(f.requests.map(request => request.code), ['A1']);
    f.requests[0].resolve();
    await nextTurn();
    assert.deepEqual(f.ready, [false, false]);
    assert.deepEqual(f.requests.map(request => request.code), ['A1', 'B2']);
    f.requests[1].resolve();
    await nextTurn();
    assert.deepEqual(f.ready, [false, false, true]);
    assert.equal(f.hooks.size, 0);
});

test('quick outbound serializes camera and keyboard lookups and drops camera events after navigation', async () => {
    const f = quickOutboundFixture();
    const scanCamera = value => f.host.dispatchEvent(new CustomEvent('camera-scan', {detail: {value}}));

    scanCamera('P00298');
    await nextTurn();
    f.submit('P00261');
    assert.deepEqual(f.requests.map(request => request.code), ['P00298']);
    assert.deepEqual(f.ready, [false, false]);
    f.requests[0].resolve();
    await nextTurn();
    assert.deepEqual(f.requests.map(request => request.code), ['P00298', 'P00261']);
    assert.deepEqual(f.ready, [false, false]);
    f.requests[1].resolve();
    await nextTurn();
    assert.deepEqual(f.ready, [false, false, true]);

    f.host.disconnectedCallback();
    scanCamera('stale');
    await nextTurn();
    assert.equal(f.requests.length, 2);
});

test('quick outbound recovers from transport failure and drops its scoped hook on navigation', async () => {
    const f = quickOutboundFixture();
    f.submit('A1');
    await nextTurn();
    f.requests[0].fail(); // The action promise remains pending in Livewire 3.
    await nextTurn();
    assert.match(f.status.textContent, /Periksa koneksi lalu scan ulang/);
    assert.deepEqual(f.ready, [false]);
    assert.equal(f.hooks.size, 0);
    f.submit('A1');
    await nextTurn();
    f.requests[1].resolve();
    await nextTurn();
    assert.deepEqual(f.ready, [false, false, true]);
    f.submit('B2');
    await nextTurn();
    f.host.disconnectedCallback();
    await nextTurn();
    assert.equal(f.hooks.size, 0);
    f.requests[2].resolve();
    await nextTurn();
    assert.deepEqual(f.ready, [false, false, true, false]);
});
