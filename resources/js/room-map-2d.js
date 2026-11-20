import { locationCodeNode } from './location-code.js';
import { displayRooms, mapped, roomNumber, roomLabel, placeLocations, sameRoom, roomMapLayout, layoutLocations, roomBlueprint, cellKey } from './room-map-layout';

const el=(tag,attributes={},text)=>{
    const item=document.createElementNS('http://www.w3.org/2000/svg',tag);
    for(const [key,value] of Object.entries(attributes))item.setAttribute(key,value);
    if(text!==undefined)item.textContent=text;
    return item;
};

export class RoomMap2D {
    constructor(container,{onLocation,onRoom,colors}) {
        this.container=container;this.onLocation=onLocation;this.onRoom=onRoom;this.colors=colors;
        this.abort=new AbortController();this.pointers=new Map();
        this.svg=el('svg',{class:'wms-floorplan',width:'100%',height:'100%',role:'group','aria-label':'Denah kamar tampak atas'});
        container.replaceChildren(this.svg);
        this.resizeObserver=new ResizeObserver(()=>{if(this.view&&container.clientWidth)this.paintView();});this.resizeObserver.observe(container);
        const on=(name,fn,options={})=>this.svg.addEventListener(name,fn,{...options,signal:this.abort.signal});
        on('keydown',event=>{if(['Enter',' '].includes(event.key)){const target=event.target.closest('[data-grid-location],[data-floor-room]');if(target){event.preventDefault();this.activate(target);}}});
        on('wheel',event=>{event.preventDefault();this.zoom(event.deltaY<0?1.15:1/1.15,this.world(event.clientX,event.clientY));},{passive:false});
        on('pointerdown',event=>{
            if(event.pointerType==='mouse'&&event.button!==0)return;
            this.pointers.set(event.pointerId,{x:event.clientX,y:event.clientY});
            this.gesture=this.pointers.size===1?{x:event.clientX,y:event.clientY,view:{...this.view},target:event.target.closest('[data-grid-location],[data-floor-room]'),moved:false}:null;
            this.svg.setPointerCapture(event.pointerId);
        });
        on('pointermove',event=>{
            if(!this.pointers.has(event.pointerId))return;
            const before=[...this.pointers.values()];this.pointers.set(event.pointerId,{x:event.clientX,y:event.clientY});const after=[...this.pointers.values()];
            if(after.length===2&&before.length===2){
                const previous=Math.hypot(before[0].x-before[1].x,before[0].y-before[1].y),distance=Math.hypot(after[0].x-after[1].x,after[0].y-after[1].y);
                if(previous>0&&distance>0)this.zoom(distance/previous,this.world((after[0].x+after[1].x)/2,(after[0].y+after[1].y)/2));return;
            }
            if(!this.gesture)return;
            const dx=event.clientX-this.gesture.x,dy=event.clientY-this.gesture.y;
            if(Math.hypot(dx,dy)>6)this.gesture.moved=true;
            if(!this.gesture.moved)return;
            const matrix=this.svg.getScreenCTM();this.view={...this.gesture.view,x:this.gesture.view.x-dx/matrix.a,y:this.gesture.view.y-dy/matrix.d};this.paintView();this.svg.classList.add('is-dragging');
        });
        on('pointerup',event=>{
            const gesture=this.gesture;this.pointers.delete(event.pointerId);this.gesture=null;this.svg.classList.remove('is-dragging');
            if(gesture&&!gesture.moved&&Math.hypot(event.clientX-gesture.x,event.clientY-gesture.y)<=6)this.activate(gesture.target);
        });
        on('pointercancel',event=>{this.pointers.delete(event.pointerId);this.gesture=null;this.svg.classList.remove('is-dragging');});
    }

    world(x,y){return new DOMPoint(x,y).matrixTransform(this.svg.getScreenCTM().inverse());}
    activate(target){
        if(!target)return;
        if(target.dataset.gridLocation){const location=this.locations.find(item=>item.id===Number(target.dataset.gridLocation));if(location)this.onLocation(location);}
        else if(target.dataset.floorRoom)this.onRoom(target.dataset.floorRoom);
    }

    update(locations,room,selectedId,format='legacy',area='main'){
        this.locations=locations;this.selectedId=selectedId;
        const available=displayRooms(locations,area),physical=available.find(item=>item.number===roomNumber(room));
        const rooms=room?[{...(physical||{x:0,z:0,width:36,depth:28}),key:room}]:available.map(item=>({...item,key:locations.find(location=>roomNumber(location.room)===item.number)?.room||`${item.number}K`}));
        const left=Math.min(...rooms.map(item=>item.x-item.width/2))-3,right=Math.max(...rooms.map(item=>item.x+item.width/2))+3;
        const rear=Math.min(...rooms.map(item=>item.z-item.depth/2))-3,front=Math.max(...rooms.map(item=>item.z+item.depth/2))+3;
        const bounds=room?{x:rooms[0].x-rooms[0].width/2-3,y:rooms[0].z-rooms[0].depth/2-3,width:rooms[0].width+6,height:rooms[0].depth+6}:area==='schematic'&&rooms.length?{x:left,y:rear,width:right-left,height:front-rear}:{x:-69,y:-24,width:138,height:49};
        if(this.room!==room||this.area!==area||!this.view){this.room=room;this.area=area;this.initial=bounds;this.view={...bounds};}
        const fragment=document.createDocumentFragment();this.points=[];
        if(!room&&area==='main'){
            for(const x of [-24,8]){fragment.append(el('rect',{x,y:-3,width:16,height:12,class:'wms-floorplan-common'}));fragment.append(el('text',{x:x+8,y:3.7,'text-anchor':'middle',class:'wms-floorplan-area'},'Ante Room'));}
            fragment.append(el('rect',{x:-24,y:9,width:48,height:12,class:'wms-floorplan-common'}));fragment.append(el('text',{x:0,y:16,'text-anchor':'middle',class:'wms-floorplan-area'},'Loading Dock'));
        }
        for(const item of rooms){
            const roomLocations=locations.filter(location=>sameRoom(location.room,item.key));
            const roomFormat=roomMapLayout(roomLocations,format);
            const items=layoutLocations(roomLocations,roomFormat),valid=items.filter(mapped);
            const group=el('g',{'data-plan-room':item.key});
            group.style.setProperty('--plan-room-floor',this.colors[item.number||roomNumber(item.key)]?.[0]||'#dce5ef');
            group.append(el('rect',{x:item.x-item.width/2,y:item.z-item.depth/2,width:item.width,height:item.depth,rx:.35,class:'wms-floorplan-room-surface'}));
            const title=el('g',{'data-floor-room':item.key,role:'button',tabindex:0,'aria-label':`Lihat ${roomLabel(item.key)}`,class:'wms-floorplan-room-title'});
            title.append(el('text',{x:item.x-item.width/2+1.3,y:item.z-item.depth/2+2.8,'data-room-name':''},roomLabel(item.key)));group.append(title);
            const blueprint=roomFormat==='block'?roomBlueprint(item):null;
            if(blueprint)this.drawBlueprint(group,blueprint,valid,!!room);
            const layout=roomFormat==='block'?item:{...item,depth:item.depth-3,z:item.z+1.5},rows=Math.max(1,...valid.map(location=>Number(location.row)||1)),columns=Math.max(1,...valid.map(location=>location.column));
            const tileWidth=Math.min((item.width-3)/columns*.88,7.6),tileHeight=Math.min((layout.depth-4)/rows*.7,5.4);
            for(const point of placeLocations(valid,layout,roomFormat)){
                if(roomFormat==='rack')point.z=point.mapZ;
                const width=point.width??(blueprint||item.schematic?point.size*1.15:tileWidth),height=point.height??(blueprint||item.schematic?point.size*1.15:tileHeight);
                const location=point.location;this.points.push({...point,width,height});
                const tile=el('g',{role:'button',tabindex:0,'data-grid-location':location.id,'data-tone':location.tone,'data-side-blocked':location.side_accessible===false,'data-location-room':item.key,'aria-label':`Pilih lokasi ${location.code}${location.access_message?' · '+location.access_message:''}`,class:'wms-floorplan-location'});
                tile.append(el('title',{},`${location.code} · ${location.count} / ${location.capacity??'∞'} cage${location.access_message?' · '+location.access_message:''}`));
                tile.append(el('rect',{x:point.x-width/2,y:point.z-height/2,width,height,rx:.5,class:'wms-floorplan-tile'}));
                tile.append(el('circle',{cx:point.x-width/2+.4,cy:point.z-height*.36,r:Math.min(.16,height*.065),class:'wms-floorplan-status'}));
                const font=Math.min(1.18,width/(location.code.length*.62+1.4),height*.25);
                const codeLabel=el('text',{x:point.x,y:point.z-height*.05,'text-anchor':'middle','font-size':font,class:'wms-floorplan-code'});
                codeLabel.append(locationCodeNode(location.code,true));tile.append(codeLabel);
                tile.append(el('text',{x:point.x,y:point.z+height*.23,'text-anchor':'middle','font-size':Math.min(1.05,font*.9),class:'wms-floorplan-count'},`${location.count}/${location.capacity??'∞'}`));
                if(location.capacity>0){
                    const track={x:point.x-width*.35,y:point.z+height*.37,width:width*.7,height:Math.min(.13,height*.04),rx:.06};
                    tile.append(el('rect',{...track,class:'wms-floorplan-capacity-track'}));tile.append(el('rect',{...track,width:track.width*Math.min(1,location.count/location.capacity),class:'wms-floorplan-capacity-fill'}));
                }
                group.append(tile);
            }
            if(!valid.length&&!blueprint)group.append(el('text',{x:item.x,y:item.z+1.5,'text-anchor':'middle',class:'wms-floorplan-empty'},roomFormat==='block'&&roomNumber(item.key)===3?'Rencana rak · menunggu denah vendor':items.length?'Koordinat belum diisi':'Belum ada lokasi'));
            fragment.append(group);
        }
        this.svg.replaceChildren(fragment);this.select(selectedId);this.paintView();
    }

    drawBlueprint(group,plan,locations,detail){
        const registered=new Set(locations.map(cellKey));
        for(const aisle of plan.aisles)group.append(el('rect',{x:aisle.x,y:aisle.z,width:aisle.width,height:aisle.height,class:'wms-floorplan-aisle'}));
        for(const cell of plan.cells){
            if(registered.has(cellKey(cell)))continue;
            const size=cell.size*1.15;
            const slot=el('g',{'data-plan-slot':`${cell.block}${cell.position_number}`});
            slot.append(el('title',{},`${cell.block}${cell.position_number} · Belum terdaftar`));
            slot.append(el('rect',{x:cell.x-size/2,y:cell.z-size/2,width:size,height:size,class:'wms-floorplan-unregistered'}));
            if(detail)slot.append(el('text',{x:cell.x,y:cell.z+size*.12,'text-anchor':'middle','font-size':plan.unit*.3,class:'wms-floorplan-slot-number'},String(cell.position_number)));
            group.append(slot);
        }
        if(detail)for(const block of plan.blocks){
            const label=el('text',{x:block.labelX,y:block.labelZ,'text-anchor':'middle','font-size':plan.unit*.62,class:'wms-floorplan-block'},`${block.letter} ${block.direction}`);
            label.append(el('title',{},`Blok ${block.letter} · nomor 1–${block.lanes*2} · sisi jalan`));group.append(label);
        }
        const door=plan.door,width=door.axis==='x'?plan.unit*2.2:plan.unit*.2,height=door.axis==='x'?plan.unit*.2:plan.unit*1.5;
        group.append(el('rect',{x:door.x-width/2,y:door.z-height/2,width,height,class:'wms-floorplan-door'}));
        if(detail)group.append(el('text',{x:door.x+(door.axis==='z'?plan.unit*1.4:0),y:door.z-plan.unit*.6,'text-anchor':'middle','font-size':plan.unit*.55,class:'wms-floorplan-block'},'Pintu'));
    }

    select(id){
        this.selectedId=id;const point=this.points?.find(item=>item.location.id===id);
        for(const tile of this.svg.querySelectorAll('[data-grid-location]'))tile.setAttribute('aria-pressed',String(Number(tile.dataset.gridLocation)===id));
        for(const group of this.svg.querySelectorAll('[data-plan-room]'))group.dataset.selected=String(!!point&&sameRoom(group.dataset.planRoom,point.location.room));
    }
    paintView(){
        if(!this.view)return;
        const pad=2;
        this.view.x=Math.max(this.initial.x-pad,Math.min(this.initial.x+this.initial.width-this.view.width+pad,this.view.x));
        this.view.y=Math.max(this.initial.y-pad,Math.min(this.initial.y+this.initial.height-this.view.height+pad,this.view.y));
        this.svg.setAttribute('viewBox',`${this.view.x} ${this.view.y} ${this.view.width} ${this.view.height}`);
        if(this.container.clientWidth){const scale=Math.abs(this.svg.getScreenCTM()?.a)||1,font=(this.container.clientWidth<600&&!this.room?9:14)/scale;for(const title of this.svg.querySelectorAll('[data-room-name]'))title.setAttribute('font-size',font);}
    }
    zoom(factor,anchor){
        if(!this.view)return;
        const width=Math.min(this.initial.width,Math.max(this.initial.width/6,this.view.width/factor)),ratio=width/this.view.width;
        const center=anchor||{x:this.view.x+this.view.width/2,y:this.view.y+this.view.height/2};
        this.view={x:center.x+(this.view.x-center.x)*ratio,y:center.y+(this.view.y-center.y)*ratio,width,height:this.view.height*ratio};this.paintView();
    }
    reset(){this.view={...this.initial};this.paintView();}
    reveal(id){this.select(id);const point=this.points?.find(item=>item.location.id===id);if(point&&(point.x-point.width/2<this.view.x||point.x+point.width/2>this.view.x+this.view.width||point.z-point.height/2<this.view.y||point.z+point.height/2>this.view.y+this.view.height)){this.view.x=point.x-this.view.width/2;this.view.y=point.z-this.view.height/2;this.paintView();}}
    dispose(){this.abort.abort();this.resizeObserver.disconnect();this.pointers.clear();}
}
