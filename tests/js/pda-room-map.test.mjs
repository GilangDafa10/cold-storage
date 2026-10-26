import { test } from 'node:test';
import assert from 'node:assert/strict';
import { roomRows, rowLocations, locationState } from '../../resources/js/pda-room-map.js';
const loc = (room,row,column,code,extra={}) => ({room,row,column,code,cages:[],capacity:10,blocked:false,...extra});
const rows = [loc('1','10',2,'1-10-02'),loc('2','01',1,'2-01-01'),loc('1','02',10,'1-02-10'),loc('1','02',2,'1-02-02'),loc('1',null,null,'OLD')];
test('room row selector excludes other rooms and sorts numeric row labels',()=>assert.deepEqual(roomRows(rows,'1'),['','02','10']));
test('selected row is isolated and column order is natural',()=>assert.deepEqual(rowLocations(rows,'1','02').map(l=>l.code),['1-02-02','1-02-10']));
test('legacy rows remain accessible without a fabricated column',()=>assert.equal(rowLocations(rows,'1','')[0].code,'OLD'));
test('blocked status takes precedence and unbounded capacity is not full',()=>{
 assert.equal(locationState(loc('1','01',1,'A',{blocked:true})),'blocked');
 assert.equal(locationState(loc('1','01',1,'A')),'empty');
 assert.equal(locationState(loc('1','01',1,'A',{cages:[{}],capacity:null})),'filled');
 assert.equal(locationState(loc('1','01',1,'A',{cages:[{}],capacity:1})),'full');
});

import { readFileSync } from 'node:fs';
import vm from 'node:vm';
test('offline map tab uses the cached shell without its fragment; private endpoints stay uncached', async()=>{
 const events = new Map(); const matched = [];
 const cached = {ok:true,redirected:false,headers:new Headers({'X-PDA-Shell':'forklift'})};
 const source = readFileSync(new URL('../../resources/js/pda-worker.js',import.meta.url),'utf8').replace('__PDA_ASSETS__',JSON.stringify(['https://example.test/cold-storage/pda/workspace'])).replace('__PDA_VERSION__','test');
 vm.runInNewContext(source,{URL,self:{addEventListener:(name,fn)=>events.set(name,fn)},fetch:async()=>{throw Error('offline');},caches:{match:async url=>{matched.push(url);return cached;}}});
 let response;
 events.get('fetch')({request:{method:'GET',url:'https://example.test/cold-storage/pda/workspace#map'},respondWith:value=>response=value});
 assert.equal(await response,cached);
 assert.deepEqual(matched,['https://example.test/cold-storage/pda/workspace']);
 events.get('fetch')({request:{method:'GET',url:'https://example.test/cold-storage/pda/api#map'},respondWith:()=>assert.fail('Private API must not be cached')});
});
