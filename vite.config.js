import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/css/wms/admin.css', 'resources/css/role-login.css', 'resources/js/role-login.js', 'resources/js/app.js', 'resources/js/session-recovery.js', 'resources/js/dashboard-charts.js', 'resources/js/room-map.js', 'resources/js/inbound-work.js', 'resources/js/presentation-scan.js', 'resources/js/quick-outbound-scan.js', 'resources/js/outbound-label-print.js', 'resources/js/pda-offline.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
