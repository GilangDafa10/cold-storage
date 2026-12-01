import test from 'node:test';
import assert from 'node:assert/strict';
import { locationCodeParts, roomColors } from '../../resources/js/location-code.js';

test('location format preserves scanner code and shares map room accents', () => {
    for (const [room, colors] of Object.entries(roomColors)) {
        const code = `${room}-03-05`, parts = locationCodeParts(code);
        assert.equal(parts.map(part => part.text).join(''), code);
        assert.equal(parts[0].color, colors[1]);
        assert.equal(parts[2].color, '#dc2626');
        assert.equal(parts[4].color, '#111111');
    }
});

test('unknown rooms and legacy codes retain readable text', () => {
    assert.equal(locationCodeParts('12-01-11')[0].color, '#006fe6');
    for (const code of ['DMO1-01-01', '<img src=x onerror=alert(1)>', '2026-10-22-extra']) {
        assert.deepEqual(locationCodeParts(code), [{text: code, color: '#203735'}]);
    }
    assert.equal(locationCodeParts(null)[0].text, '-');
    assert.equal(locationCodeParts('  ')[0].text, '-');
});
