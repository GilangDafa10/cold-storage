const path = require('node:path');

const root = path.resolve(__dirname, '../..');
const port = Number(process.env.APP_PORT || 8020);
if (!Number.isInteger(port) || port < 1024 || port > 65535) {
    throw new Error('APP_PORT harus berupa port 1024–65535.');
}

// Existing intern.getcore.id runtime, without changing nginx or other PM2 apps.
module.exports = {
    apps: [{
        name: 'cold-storage',
        cwd: path.join(root, 'public'),
        script: '/usr/bin/php',
        args: [
            '-d', 'opcache.enable=1',
            '-d', 'opcache.enable_cli=1',
            '-d', 'opcache.validate_timestamps=1',
            '-d', 'opcache.revalidate_freq=0',
            '-S', `127.0.0.1:${port}`,
            '-t', path.join(root, 'public'),
            path.join(root, 'deploy/php/intern-router.php'),
        ],
        interpreter: 'none',
        env: { PHP_CLI_SERVER_WORKERS: '4' },
        autorestart: true,
        min_uptime: '10s',
        max_restarts: 10,
        kill_timeout: 10000,
    }],
};
