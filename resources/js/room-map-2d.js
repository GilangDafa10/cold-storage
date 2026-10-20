import { PLAN, mapped, roomNumber, roomLabel } from './room-map-layout';

const node = (tag, text, className) => {
    const item = document.createElement(tag);
    if (text !== undefined) item.textContent = text;
    if (className) item.className = className;
    return item;
};
const labels = {empty:'Kosong',occupied:'Terisi',full:'Penuh',blocked:'Diblokir'};

export class RoomMap2D {
    constructor(container, {onLocation, onRoom, colors}) {
        this.container=container;this.onLocation=onLocation;this.onRoom=onRoom;this.colors=colors;
        this.scale=1;this.abort=new AbortController();
        const options={signal:this.abort.signal};
        container.addEventListener('pointerdown',event=>{
            this.suppressClick=false;
            const scroller=event.target.closest('[data-matrix-scroll]');
            if(event.pointerType!=='mouse'||event.button!==0||!scroller)return;
            this.drag={x:event.clientX,y:event.clientY,left:scroller.scrollLeft,top:scroller.scrollTop,scroller,moved:false};
        },options);
        container.addEventListener('pointermove',event=>{
            if(!this.drag||event.buttons!==1)return;
            const dx=event.clientX-this.drag.x,dy=event.clientY-this.drag.y;
            if(Math.hypot(dx,dy)>6)this.drag.moved=true;
            if(!this.drag.moved)return;
            event.preventDefault();this.drag.scroller.setPointerCapture(event.pointerId);
            this.drag.scroller.scrollLeft=this.drag.left-dx;this.drag.scroller.scrollTop=this.drag.top-dy;
            this.drag.scroller.classList.add('is-dragging');
        },options);
        const end=()=>{if(this.drag){this.suppressClick=this.drag.moved;this.drag.scroller.classList.remove('is-dragging');this.drag=null;}};
        container.addEventListener('pointerup',end,options);
        container.addEventListener('pointercancel',end,options);
        container.addEventListener('click',event=>{
            if(this.suppressClick){event.preventDefault();event.stopImmediatePropagation();this.suppressClick=false;}
        },{...options,capture:true});
    }

    update(locations, room, selectedId) {
        const previous=this.container.querySelector('[data-matrix-scroll]');
        const scrollTop=this.container.scrollTop;
        const scroll=previous?{left:previous.scrollLeft,top:previous.scrollTop}:null;
        const sameRoom=this.room===room;
        this.locations=locations;this.room=room;this.selectedId=selectedId;
        this.container.replaceChildren();
        this.container.style.setProperty('--matrix-cell',`${Math.round(148*this.scale)}px`);
        this.container.style.setProperty('--room-card-min',`${Math.round(235*this.scale)}px`);
        if(!room)this.renderRooms();else this.renderMatrix();
        const scroller=this.container.querySelector('[data-matrix-scroll]');
        if(sameRoom&&scroll&&scroller){scroller.scrollLeft=scroll.left;scroller.scrollTop=scroll.top;}
        if(sameRoom)this.container.scrollTop=scrollTop;
    }

    renderRooms() {
        const keys=[...new Set(this.locations.map(location=>location.room))];
        for(const room of PLAN)if(!keys.some(key=>roomNumber(key)===room.number))keys.push(`${room.number}K`);
        keys.sort((a,b)=>(roomNumber(a)||99)-(roomNumber(b)||99)||a.localeCompare(b,'id',{numeric:true}));
        const cards=node('div',undefined,'wms-room-cards');cards.setAttribute('aria-label','Pilih kamar');
        for(const room of keys){
            const items=this.locations.filter(location=>location.room===room),occupied=items.filter(location=>location.count>0).length;
            const totalCages=items.reduce((sum,item)=>sum+item.count,0),percentage=items.length?Math.round(occupied/items.length*100):0;
            const number=roomNumber(room),colors=this.colors[number]||['#dce5ef','#526d65'];
            const card=node('button',undefined,'wms-room-card');card.type='button';card.dataset.roomCard=room;
            card.setAttribute('aria-label',`Lihat ${roomLabel(room)}`);card.style.setProperty('--card-tint',colors[0]);card.style.setProperty('--card-accent',colors[1]);
            const heading=node('div',undefined,'wms-room-card-heading');
            heading.append(node('span',number?String(number).padStart(2,'0'):'—','wms-room-card-number'),node('strong',roomLabel(room)),node('span','→','wms-room-card-arrow'));
            const stats=node('div',undefined,'wms-room-card-stats');
            for(const [value,label] of [[items.length,'lokasi'],[totalCages,'cage']]){const stat=node('span');stat.append(node('strong',value),node('span',label));stats.append(stat);}
            const preview=node('div',undefined,'wms-room-card-preview');preview.setAttribute('aria-hidden','true');
            for(const location of items.slice(0,10)){const cell=node('span');cell.dataset.tone=location.tone;preview.append(cell);}
            if(items.length>10)preview.append(node('small',`+${items.length-10}`));
            if(!items.length)preview.append(node('small','Belum ada lokasi'));
            const progress=node('div',undefined,'wms-room-card-progress');
            progress.append(node('span','Lokasi terisi'),node('strong',`${percentage}%`));
            const track=node('div',undefined,'wms-room-capacity');const fill=node('span');fill.style.width=`${percentage}%`;track.append(fill);
            card.append(heading,stats,preview,progress,track);card.addEventListener('click',()=>this.onRoom(room));cards.append(card);
        }
        this.container.append(cards);
    }

    renderMatrix() {
        const items=this.locations.filter(location=>location.room===this.room),valid=items.filter(mapped);
        const heading=node('div',undefined,'wms-location-matrix-heading');
        const title=node('div');title.append(node('h3',roomLabel(this.room)),node('p',`${items.length} lokasi · ${items.filter(item=>item.count>0).length} terisi · ${items.reduce((sum,item)=>sum+item.count,0)} cage`));
        const back=node('button','← Semua kamar','wms-matrix-back');back.type='button';back.addEventListener('click',()=>this.onRoom(''));heading.append(title,back);this.container.append(heading);
        if(!valid.length){this.container.append(node('div',items.length?'Koordinat baris–kolom lokasi belum dilengkapi.':'Belum ada lokasi di kamar ini.','wms-location-matrix-empty'));return;}
        const columns=[...new Set(valid.map(item=>item.column))].sort((a,b)=>a-b),rows=[...new Set(valid.map(item=>item.row))].sort((a,b)=>a-b);
        const scroll=node('div',undefined,'wms-location-matrix-scroll');scroll.dataset.matrixScroll='';scroll.setAttribute('aria-label',`Lokasi ${roomLabel(this.room)} menurut baris dan kolom`);scroll.tabIndex=0;
        const matrix=node('div',undefined,'wms-location-matrix');matrix.style.gridTemplateColumns=`58px repeat(${columns.length},var(--matrix-cell))`;
        matrix.append(node('span','Baris','wms-matrix-axis'));
        for(const column of columns)matrix.append(node('span',`Kolom ${String(column).padStart(2,'0')}`,'wms-matrix-column'));
        const byCoordinate=new Map(valid.map(item=>[`${item.row}:${item.column}`,item]));
        for(const row of rows){
            matrix.append(node('span',String(row).padStart(2,'0'),'wms-matrix-row'));
            for(const column of columns){
                const location=byCoordinate.get(`${row}:${column}`);
                if(!location){const gap=node('span','—','wms-matrix-gap');gap.setAttribute('aria-label',`Tidak ada lokasi pada baris ${row}, kolom ${column}`);matrix.append(gap);continue;}
                const tile=node('button',undefined,'wms-location-tile');tile.type='button';tile.dataset.gridLocation=location.id;tile.dataset.tone=location.tone;
                tile.setAttribute('aria-label',`Pilih lokasi ${location.code}`);tile.setAttribute('aria-pressed',String(location.id===this.selectedId));
                const top=node('div',undefined,'wms-location-tile-top');top.append(node('span',undefined,'wms-location-status-dot'),node('span',labels[location.tone]));
                tile.append(top,node('strong',location.code),node('span',`${location.count} / ${location.capacity??'∞'} cage`,'wms-location-tile-count'));
                const track=node('span',undefined,'wms-room-capacity');
                if(location.capacity>0){const fill=node('span');fill.style.width=`${Math.min(100,location.count/location.capacity*100)}%`;track.append(fill);}else track.classList.add('is-unlimited');
                const levels=location.levels?.filter(level=>level>0).length||0;
                const bottom=node('span',undefined,'wms-location-tile-levels');
                const stack=node('span',undefined,'wms-location-stack-icon');stack.setAttribute('aria-hidden','true');for(let i=0;i<Math.min(levels,3);i++)stack.append(node('i'));
                bottom.append(stack,node('span',levels?`${levels} level`:'Belum terisi'));
                tile.append(track,bottom);tile.addEventListener('click',()=>this.onLocation(location));matrix.append(tile);
            }
        }
        scroll.append(matrix);this.container.append(scroll);
    }

    zoom(factor) {this.scale=Math.max(.8,Math.min(1.6,this.scale*factor));this.update(this.locations,this.room,this.selectedId);}
    reset() {this.scale=1;this.update(this.locations,this.room,this.selectedId);const scroll=this.container.querySelector('[data-matrix-scroll]');if(scroll)scroll.scrollTo(0,0);this.container.scrollTop=0;}
    reveal(id) {
        this.selectedId=id;
        const target=[...this.container.querySelectorAll('[data-grid-location]')].find(item=>Number(item.dataset.gridLocation)===id);
        const scroll=this.container.querySelector('[data-matrix-scroll]');
        if(target&&scroll){
            const rect=target.getBoundingClientRect(),frame=scroll.getBoundingClientRect();
            if(rect.left<frame.left+58)scroll.scrollLeft-=frame.left+58-rect.left;
            else if(rect.right>frame.right)scroll.scrollLeft+=rect.right-frame.right+10;
        }
    }
    dispose() {this.abort.abort();this.drag=null;}
}
