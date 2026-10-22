import test from 'node:test';
import assert from 'node:assert/strict';
import {placeLabel, overlaps} from '../../resources/js/room-map-labels.js';

test('dense room labels stay near their own floor position and avoid occupied space', () => {
    const viewport={width:600,height:400}, anchor={x:250,y:150};
    const obstacles=[{left:220,right:280,top:140,bottom:170}];
    const result=placeLabel(anchor,60,20,viewport,obstacles,48);
    assert.ok(result);
    assert.ok(Math.hypot((result.left+result.right)/2-anchor.x,result.top-anchor.y)<=48);
    assert.equal(overlaps(result,obstacles[0]),false);
});

test('labels hide rather than moving far from a crowded location or offscreen anchor', () => {
    const viewport={width:600,height:400};
    assert.equal(placeLabel({x:250,y:150},60,20,viewport,[{left:180,right:320,top:80,bottom:220}],48),null);
    assert.equal(placeLabel({x:-300,y:150},60,20,viewport,[],48),null);
});
