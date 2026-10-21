{{-- Only the runtime URL lives here, preserving reverse-proxy/subpath asset origins. --}}
<style>
    :root { --wms-brand-logo: url("{{ asset('images/logo-pt-kent.png') }}"); }
</style>
@vite('resources/css/wms/admin.css')

@vite('resources/js/dashboard-charts.js')
