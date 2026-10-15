import { readdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { resolve } from 'node:path';
import { spawnSync } from 'node:child_process';

// Discover owned suites explicitly, excluding vendor/node_modules and temporary tools.
const root = fileURLToPath(new URL('../', import.meta.url));
const suites = ['tests/js', 'tests/frontend'].flatMap((directory) =>
    readdirSync(resolve(root, directory))
        .filter((name) => /\.test\.(?:cjs|mjs|js)$/.test(name))
        .sort()
        .map((name) => resolve(root, directory, name)),
);

if (!suites.length) throw new Error('No frontend test suites were discovered.');

const result = spawnSync(process.execPath, ['--test', ...suites], {
    cwd: root,
    stdio: 'inherit',
});

if (result.error) throw result.error;
process.exitCode = result.status ?? 1;
