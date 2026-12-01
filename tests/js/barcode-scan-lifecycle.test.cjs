const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const blade = fs.readFileSync(path.join(__dirname, '../../resources/views/components/barcode-scan-input.blade.php'), 'utf8');
const expression = blade.match(/x-data="([\s\S]*?)"\s+@scan-fed-back/)[1]
    .replaceAll('&lt;', '<').replaceAll('&gt;', '>').replaceAll('&amp;', '&');

function deferred() {
    let resolve;
    const promise = new Promise(r => { resolve = r; });
    return { promise, resolve };
}

function fixture(onScan, dataset = {}) {
    const timers = new Map();
    const frames = new Map();
    const listeners = new Set();
    const scans = [];
    let serial = 0;
    let focused = 0;
    let audioClosed = 0;
    const media = { getUserMedia: async () => stream(), enumerateDevices: async () => [] };
    const document = {
        activeElement: { tagName: 'BODY' },
        addEventListener: (name, handler) => listeners.add(handler),
        removeEventListener: (name, handler) => listeners.delete(handler),
    };
    const context = {
        Set, Map, Date, document, navigator: { onLine: true, mediaDevices: media },
        window: { AudioContext: class { state = 'running'; close() { audioClosed++; return Promise.resolve(); } } },
        $wire: { scan: (...args) => { scans.push(args[0]); onScan?.(...args); return Promise.resolve(); } },
        setTimeout: callback => { const id = ++serial; timers.set(id, callback); return id; },
        clearTimeout: id => timers.delete(id),
        requestAnimationFrame: callback => { const id = ++serial; frames.set(id, callback); return id; },
        cancelAnimationFrame: id => frames.delete(id),
        URL: { revokeObjectURL() {} },
    };
    const component = vm.runInNewContext(`(${expression})`, context);
    component.$el = { dataset };
    component.$nextTick = callback => Promise.resolve().then(callback);
    component.$refs = {
        scanInput: { value: '', focus: () => focused++ },
        videoEl: { srcObject: null, play: async () => {}, readyState: 4, HAVE_ENOUGH_DATA: 4, videoWidth: 10, videoHeight: 10 },
        canvasEl: { getContext: () => ({ drawImage() {} }) },
    };
    component.init();
    return { component, media, timers, frames, listeners, scans, focused: () => focused, audioClosed: () => audioClosed };
}

function stream() {
    let stopped = 0;
    return { getTracks: () => [{ stop: () => stopped++ }], stopped: () => stopped };
}

test('one scan sends one Livewire call with the step captured by the putaway form', () => {
    const calls = [];
    const { component } = fixture((...args) => calls.push(args));
    component.sendScan('CAGE-1');
    component.scanStep = 'location';
    component.sendScan('1-B05');
    assert.deepEqual(calls, [['CAGE-1'], ['1-B05', 'location']]);
    component.destroy();
});

test('destroy removes owned listeners, timers, frame, media and audio without focusing stale input', async () => {
    const f = fixture();
    const camera = stream();
    f.component.videoStream = camera;
    f.component.cameraOpen = true;
    f.component.ensureAudioContext();
    f.component.sendScan('CG-1');
    f.component.nextCameraFrame();
    const callbacks = [...f.timers.values(), ...f.frames.values()];
    f.component.destroy();
    callbacks.forEach(callback => callback());
    await Promise.resolve();
    assert.equal(f.listeners.size, 0);
    assert.equal(f.timers.size, 0);
    assert.equal(f.frames.size, 0);
    assert.equal(camera.stopped(), 1);
    assert.equal(f.audioClosed(), 1);
    assert.equal(f.focused(), 0);
    assert.deepEqual(f.scans, ['CG-1']);
});

test('temporary permission stream is stopped and late permission cannot reopen camera', async () => {
    const f = fixture();
    const pending = deferred();
    const camera = stream();
    let calls = 0;
    f.media.getUserMedia = () => { calls++; return pending.promise; };
    const opening = f.component.openCamera();
    f.component.destroy();
    pending.resolve(camera);
    await opening;
    assert.equal(camera.stopped(), 1);
    assert.equal(calls, 1);
    assert.equal(f.component.videoStream, null);
});

test('stream arriving after close is stopped', async () => {
    const f = fixture();
    const pending = deferred();
    const camera = stream();
    f.component.cameraOpen = true;
    f.media.getUserMedia = () => pending.promise;
    const starting = f.component.startStream();
    f.component.closeCamera();
    pending.resolve(camera);
    await starting;
    assert.equal(camera.stopped(), 1);
    assert.equal(f.component.$refs.videoEl.srcObject, null);
});

test('latest camera selection wins when requests complete out of order', async () => {
    const f = fixture();
    const first = deferred();
    const second = deferred();
    const oldStream = stream();
    const current = stream();
    let calls = 0;
    f.media.getUserMedia = () => (++calls === 1 ? first.promise : second.promise);
    f.component.cameraOpen = true;
    f.component.tickCamera = () => {};
    const a = f.component.startStream();
    const b = f.component.startStream();
    second.resolve(current);
    await b;
    first.resolve(oldStream);
    await a;
    assert.equal(oldStream.stopped(), 1);
    assert.equal(current.stopped(), 0);
    assert.equal(f.component.videoStream, current);
});

test('late decoder result after teardown never sends a scan or queues frames', async () => {
    const f = fixture();
    const pending = deferred();
    f.component.cameraOpen = true;
    f.component.videoStream = stream();
    f.component.decodeCanvas = () => pending.promise;
    f.component.tickCamera();
    f.component.destroy();
    pending.resolve('CG-LATE');
    await Promise.resolve();
    assert.deepEqual(f.scans, []);
    assert.equal(f.frames.size, 0);
});

test('camera-only scans emit one event, release the stream and ignore frames resolved after closing', async () => {
    const f = fixture(undefined, { cameraOnly: 'true' });
    const dialog = { open: false, showModal() { this.open = true; }, close() { this.open = false; } };
    const camera = stream();
    const events = [];
    f.component.$refs.cameraDialog = dialog;
    f.component.$dispatch = (name, { value }) => events.push({ name, value, dialogOpen: dialog.open });
    f.media.getUserMedia = async () => camera;
    assert.equal(f.listeners.size, 0, 'the existing hardware scanner retains keyboard capture');

    const decoded = deferred();
    f.component.decodeCanvas = () => decoded.promise;
    await f.component.openCamera(async () => {});
    assert.equal(dialog.open, true);
    decoded.resolve('  P00298  ');
    await Promise.resolve();
    f.component.tickCamera();
    assert.deepEqual(events, [{ name: 'camera-scan', value: 'P00298', dialogOpen: false }]);
    assert.equal(camera.stopped(), 1);
    assert.equal(f.component.$refs.videoEl.srcObject, null);
    assert.deepEqual(f.scans, []);

    const secondCamera = stream(), late = deferred();
    f.media.getUserMedia = async () => secondCamera;
    f.component.decodeCanvas = () => late.promise;
    await f.component.openCamera(async () => {});
    f.component.closeCamera();
    late.resolve('P00261');
    await Promise.resolve();
    assert.equal(secondCamera.stopped(), 1);
    assert.equal(f.frames.size, 0);
    assert.equal(events.length, 1);
    assert.deepEqual(f.scans, []);
});

test('normal submit preserves duplicate guard and offline recovery', () => {
    const f = fixture();
    f.component.submit({ value: 'CG-1' });
    f.component.submit({ value: 'CG-1' });
    assert.deepEqual(f.scans, ['CG-1']);
    f.component.failScan('CG-1');
    assert.equal(f.component.noResponse, true);
    f.component.resend();
    assert.deepEqual(f.scans, ['CG-1', 'CG-1']);
    f.component.confirmed();
    assert.equal(f.component.pendingScan, null);
    assert.equal(f.component.noResponse, false);
});

test('leaving and returning has exactly one early HID listener', () => {
    const old = fixture();
    old.component.destroy();
    assert.equal(old.listeners.size, 0);
    const fresh = fixture();
    fresh.component.startEarlyKeyCapture();
    assert.equal(fresh.listeners.size, 1);
    for (const key of ['C', 'G', '1', 'Enter']) {
        [...fresh.listeners][0]({ key, preventDefault() {} });
    }
    assert.deepEqual(fresh.scans, ['CG1']);
    assert.equal(fresh.listeners.size, 0);
});

test('torch toggles hardware constraint and resets on close', async () => {
    const f = fixture();
    const applied = [];
    f.component.videoStream = { getVideoTracks: () => [{ applyConstraints: async value => applied.push(value) }], getTracks: () => [] };
    f.component.torchAvailable = true;
    await f.component.toggleTorch();
    assert.equal(f.component.torchOn, true);
    assert.equal(applied[0].advanced[0].torch, true);
    await f.component.toggleTorch();
    assert.equal(applied[1].advanced[0].torch, false);
    f.component.closeCamera();
    assert.equal(f.component.torchOn, false);
    assert.equal(f.component.torchAvailable, false);
});

test('unsupported torch does not call hardware constraints', async () => {
    const f = fixture();
    let calls = 0;
    f.component.videoStream = { getVideoTracks: () => [{ applyConstraints: async () => calls++ }] };
    await f.component.toggleTorch();
    assert.equal(calls, 0);
});
