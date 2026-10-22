module.exports = {
    apps: [{
        name: 'cold-storage',
        cwd: '/home/coldstorage',
        script: '/usr/bin/php',
        args: ['artisan', 'serve', '--host=127.0.0.1', '--port=18100', '--no-reload'],
        interpreter: 'none',
        env: {PHP_CLI_SERVER_WORKERS: '4'},
        autorestart: true,
        min_uptime: '10s',
        max_restarts: 10,
    }],
};
