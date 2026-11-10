import test from 'node:test';
import assert from 'node:assert/strict';
import { createPdaErrorFeedback, operationalErrorMessage, vibrateError, watchOnlineFormErrors } from '../../resources/js/pda-feedback.js';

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
test('error notification is persistent, dismissible and does not vibrate again for unchanged DOM',()=>{
    const f=fixture();f.feedback.show('Barcode cage salah.');
    assert.equal(f.box.hidden,false);assert.equal(f.text.textContent,'Barcode cage salah.');
    assert.deepEqual(f.vibrations,[[100,60,100]]);
    f.feedback.show('Barcode cage salah.');assert.equal(f.vibrations.length,1);
    f.listeners.get('click')();assert.equal(f.box.hidden,true);
    f.feedback.show('Barcode cage salah.');assert.equal(f.vibrations.length,2);
    f.feedback.clear();assert.equal(f.box.hidden,true);assert.equal(f.text.textContent,'');
    f.feedback.destroy();assert.equal(f.listeners.size,0);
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
