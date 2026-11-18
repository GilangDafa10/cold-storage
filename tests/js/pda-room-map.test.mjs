import { test } from 'node:test';
import assert from 'node:assert/strict';
import { roomRows, rowLocations, locationState, locationLayout, columnLabel, locationLabel, initRoomMap } from '../../resources/js/pda-room-map.js';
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

test('block and rack labels use saved geometry; old snapshots never infer coordinates from a code',()=>{
 const block=loc('1','A',20,'1-A20',{block:'A',lane:10,depth:2});
 assert.equal(locationLayout(block),'block');
 assert.equal(columnLabel(block),'Lajur 10 · Kedalaman 2');
 assert.equal(locationLabel(block),'Kamar 1 · Blok A · Lajur 10 · Kedalaman 2');
 assert.equal(locationLayout(loc('1','A',20,'1-A20')),'legacy');
 const rack=loc('3',null,2,'3-A02-1',{rack_code:'A',rack_column:2,rack_level:1});
 assert.equal(locationLayout(rack),'rack');assert.match(locationLabel(rack),/Rak A.*Kolom 2.*Level 1/);
});

function mapFixture() {
 class Element {
  constructor(tag='div'){this.tagName=tag;this.children=[];this.dataset={};this.attributes={};this.value='';this.hidden=false;this._text='';this.content={cloneNode:()=>new Element('svg')};}
  set textContent(value){this._text=String(value??'');this.children=[];}
  get textContent(){return this._text+this.children.map(child=>child.textContent).join('');}
  append(...children){this.children.push(...children);}
  replaceChildren(...children){this.children=children;this._text='';}
  setAttribute(name,value){this.attributes[name]=value;}
  addEventListener(){}
  querySelectorAll(selector){return this.children.flatMap(child=>[...(selector==='[data-map-code]'&&child.dataset.mapCode?[child]:[]),...child.querySelectorAll(selector)]);}
  focus(){this.focused=true;}
 }
 const previousDocument=globalThis.document;
 globalThis.document={createElement:tag=>new Element(tag),body:{classList:{toggle(){}}}};
 const nodes=new Map();
 const root={querySelector(selector){if(!nodes.has(selector))nodes.set(selector,new Element());return nodes.get(selector);},querySelectorAll(){return [];}};
 root.querySelector('#room').value='1';
 root.querySelector('#pd-map-search-results').hidden=true;
 const map=initRoomMap(root);
 return {map,$:id=>root.querySelector('#'+id),dispose(){if(previousDocument===undefined)delete globalThis.document;else globalThis.document=previousDocument;}};
}

test('map separates new blocks, legacy and rack, filters lanes and focuses a task on the right page',()=>{
 const f=mapFixture();
 try{
  const block=Array.from({length:12},(_,index)=>loc('1','A',index+1,'1-A'+String(index+1).padStart(2,'0'),{block:'A',lane:Math.floor(index/2)+1,depth:index%2+1,legacy_code:index===11?'1-A12-OLD':null}));
  const legacy=loc('1','02',1,'1-02-01');
  const rack=loc('3',null,1,'3-A01-1',{rack_code:'A',rack_column:1,rack_level:1});
  f.map.render([...block,legacy,rack]);
  assert.equal(f.$('pd-map-layout').value,'block');assert.equal(f.$('pd-map-group-label').textContent,'Blok');
  assert.equal(f.$('map').children.length,8);assert.doesNotMatch(f.$('map').textContent,/1-02-01/);
  f.$('pd-map-lane').value='2';f.$('pd-map-lane').onchange();
  assert.equal(f.$('map').children.length,2);assert.match(f.$('map').textContent,/1-A03.*1-A04/);
  assert.equal(f.map.focusLocation('1-A12-OLD'),true);
  assert.equal(f.$('pd-map-lane').value,'');assert.match(f.$('pd-map-page-label').textContent,/9–12/);
  const tile=f.$('map').children.find(child=>child.dataset.mapCode==='1-A12');
  assert.equal(tile.attributes['aria-pressed'],'true');
  assert.equal(f.map.focusLocation(legacy.code),true);assert.equal(f.$('pd-map-layout').value,'legacy');
  assert.equal(f.$('pd-map-group-label').textContent,'Baris');assert.match(f.$('map').textContent,/Kolom 1/);
  assert.equal(f.map.focusLocation(rack.code),true);assert.equal(f.$('room').value,'3');assert.equal(f.$('pd-map-layout').value,'rack');
  assert.equal(f.map.focusLocation('MISSING'),false);assert.equal(f.$('room').value,'3');
 }finally{f.dispose();}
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

test('cage search finds a location across rooms and includes unmapped legacy locations', async()=>{
 const {findCages}=await import('../../resources/js/pda-room-map.js');
 const locations=[loc('1','01',1,'1-01-01',{cages:[{code:'A-0001'}]}),loc('2','03',9,'2-03-09',{cages:[{code:'B-0004'}]}),loc('3',null,null,'LEGACY',{cages:[{code:'A-0003'}]})];
 assert.equal(findCages(locations,' b-0004 ')[0].location.code,'2-03-09');
 assert.equal(findCages(locations,'a-0003')[0].location.code,'LEGACY');
 assert.deepEqual(findCages(locations,'missing'),[]);assert.deepEqual(findCages(locations,' '),[]);
});

test('map filters distinguish usable empty locations from blocked and occupied locations', async()=>{
 const {filterLocations}=await import('../../resources/js/pda-room-map.js');
 const locations=[loc('1','01',1,'empty'),loc('1','01',2,'blocked',{blocked:true}),loc('1','01',3,'filled',{cages:[{}]}),loc('1','01',4,'full',{cages:[{}],capacity:1})];
 assert.deepEqual(filterLocations(locations,'empty').map(l=>l.code),['empty']);
 assert.deepEqual(filterLocations(locations,'filled').map(l=>l.code),['filled','full']);
 assert.equal(filterLocations(locations,'all').length,4);
});
