import { test } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync, realpathSync } from 'node:fs';
import { dirname, relative, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const source = (path) => readFileSync(resolve(root, path), 'utf8');
const cssRoot = resolve(root, 'resources/css/wms');
const sharedStylesheets = new Set([realpathSync(resolve(root, 'resources/css/pda-scanner.css'))]);
const entry = 'resources/css/wms/admin.css';

function stylesheetGraph(path = resolve(root, entry), seen = new Set()) {
    const file = realpathSync(path);
    assert.ok(!relative(cssRoot, file).startsWith('..') || sharedStylesheets.has(file), `Unexpected shared stylesheet import: ${file}`);
    assert.ok(!seen.has(file), `Duplicate or circular stylesheet import: ${file}`);
    seen.add(file);
    const css = readFileSync(file, 'utf8');
    const imports = [...css.matchAll(/@import\s+['"]([^'"]+)['"]\s*;/g)];
    return [{ file, css }, ...imports.flatMap((match) => stylesheetGraph(resolve(dirname(file), match[1]), seen))];
}

test('panel has one explicit stylesheet graph, without a second Tailwind runtime', () => {
    const graph = stylesheetGraph();
    assert.equal(graph.length, 34);
    for (const { file, css } of graph) {
        assert.doesNotMatch(css, /@(?:tailwind|source|theme)\b/, file);
        assert.doesNotMatch(css, /@import\s+['"](?:tailwindcss|https?:)/, file);
    }
    const imports = graph.slice(1).map(({ file }) => relative(cssRoot, file).replaceAll('\\', '/'));
    assert.deepEqual(imports, [
        'fonts.css', 'compatibility.css', 'tokens.css', 'shell.css', 'pages/workspace.css', 'pages/login.css', 'pages/dashboard.css', 'pages/inbound.css',
        'patterns/inbound-navigation.css', 'patterns/inbound-tables.css', 'patterns/inbound-forms.css',
        'pages/inbound-cage-drawer.css', 'pages/putaway.css', 'pages/outbound.css', 'pages/invoice.css', 'pages/reports.css', 'pages/settings.css', 'pages/master-data.css', 'pages/cage-activity.css', 'silverline.css',
        'patterns/scan-workbench.css', 'patterns/forms.css', 'patterns/inline-table-filters.css', 'patterns/drawers.css', 'patterns/actions.css', 'pages/putaway-hybrid.css',
        'patterns/pda-progress.css', 'pages/gate-mobile.css', '../pda-scanner.css', 'pages/gate-monitor.css',
        'pages/inbound-style.css', 'pages/warehouse-style.css', 'patterns/empty-values.css',
    ]);
});

test('all shared design tokens are defined; only the logo URL is runtime-provided', () => {
    const css = stylesheetGraph().map(({ css }) => css).join('\n');
    const definitions = new Set([...css.matchAll(/(--wms-[\w-]+)\s*:/g)].map((match) => match[1]));
    definitions.add('--wms-brand-logo');
    for (const match of css.matchAll(/var\((--wms-[\w-]+)/g)) {
        assert.ok(definitions.has(match[1]) || /^\s*,/.test(css.slice(match.index + match[0].length)), `Undefined token without fallback ${match[1]}`);
    }
    const view = source('resources/views/filament/partials/admin-shell-theme.blade.php');
    assert.match(view, /@vite\('resources\/css\/wms\/admin\.css'\)/);
    assert.match(view, /--wms-brand-logo: url\("\{\{ asset\('images\/logo-pt-kent\.png'\)/);
    assert.doesNotMatch(view, /filemtime|css\/wms\/.*\.css\?v=/);
    assert.doesNotMatch(source('app/Providers/Filament/AdminPanelProvider.php'), /<style>/);
    assert.ok(!existsSync(resolve(root, 'public/css/wms/admin-shell.css')));
    assert.ok(!existsSync(resolve(root, 'public/css/wms/inbound.css')));
});

test('production manifest contains the complete, independently built panel stylesheet', () => {
    const manifest = JSON.parse(source('public/build/manifest.json'));
    assert.ok(manifest[entry]?.isEntry, 'Run npm run build before the asset tests.');
    assert.match(manifest[entry].file, /\.css$/);
    const css = source('public/build/' + manifest[entry].file);
    for (const selector of ['.wms-dashboard', '.wms-putaway', '.wms-inbound-screen', '.wms-outbound-stats', '.wms-outbound-mobile', '.wms-invoice-stats', '.wms-invoice-mobile', '.wms-report-context', '.wms-settings-actions', '.wms-master-note', '.wms-cage-summary', '.wms-activity-overview', '.fi-ta-actions-cell']) {
        assert.ok(css.includes(selector), `Missing compiled selector ${selector}`);
    }
    assert.ok(!css.includes('@import'), 'Local imports must be bundled, not fetched separately.');
    assert.doesNotMatch(css, /\.flex\s*\{\s*display:flex/);
});

test('brand and warning tokens preserve accessible action and selected-text contrast', () => {
    const tokens = source('resources/css/wms/tokens.css');
    const luminance = (hex) => {
        const rgb = hex.match(/[\da-f]{2}/gi).map((value) => parseInt(value, 16) / 255)
            .map((value) => value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4);
        return rgb[0] * 0.2126 + rgb[1] * 0.7152 + rgb[2] * 0.0722;
    };
    for (const token of ['warning-action', 'warning-ink', 'brand', 'brand-ink']) {
        const color = tokens.match(new RegExp(`--wms-${token}:\\s*(#[\\da-f]{6})`, 'i'))?.[1];
        assert.ok(color, `Missing semantic token ${token}`);
        assert.ok(1.05 / (luminance(color) + 0.05) >= 4.5, `${token} must contrast with white text`);
    }
    const tokenColor = (name) => tokens.match(new RegExp(`--wms-${name}:\\s*(#[\\da-f]{6})`, 'i'))?.[1];
    assert.ok((luminance(tokenColor('selected')) + 0.05) / (luminance(tokenColor('brand-ink')) + 0.05) >= 4.5,
        'Selected navigation text must contrast with its green background');
});

test('CI builds and verifies frontend assets before the PHP suite', () => {
    const workflow = source('.github/workflows/deploy.yml');
    assert.ok(workflow.includes('npm ci'));
    assert.ok(workflow.indexOf('npm run verify:frontend') < workflow.indexOf('run: php artisan test'));
});

// Exercise the emitted preload helper: this failed with a root /build/ URL
// even when the manifest and Laravel's initial script tags were correct.
test('built lazy CSS resolves beside its importing bundle under a URL subpath', async () => {
    const manifest = JSON.parse(source('public/build/manifest.json'));
    const key = manifest['resources/js/pda-offline.js'].imports.find(key => key.includes('preload-helper'));
    assert.ok(key, 'The PDA entry must include its emitted preload helper.');
    const { _ : preload } = await import(pathToFileURL(resolve(root, 'public/build/', manifest[key].file)));
    const previous = { document: globalThis.document, window: globalThis.window };
    const requested = [];
    globalThis.document = {
        getElementsByTagName: () => [], querySelector: () => null,
        createElement: () => ({ addEventListener(name, callback) { if (name === 'load') queueMicrotask(callback); } }),
        head: { appendChild(node) { requested.push(node.href); } },
    };
    globalThis.window = { dispatchEvent() {} };
    try {
        const css = manifest['resources/js/pda-workspace-ui.js'].css[0].split('/').pop();
        await preload(() => Promise.resolve(), [css], 'https://warehouse.test/cold-storage/build/assets/pda.js');
        assert.deepEqual(requested, ['https://warehouse.test/cold-storage/build/assets/' + css]);
    } finally {
        for (const [key, value] of Object.entries(previous)) {
            if (value === undefined) delete globalThis[key]; else globalThis[key] = value;
        }
    }
});
