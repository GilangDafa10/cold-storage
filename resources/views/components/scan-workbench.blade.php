@props(['label', 'queueCount' => 0])

<section {{ $attributes->class(['wms-scan-workbench']) }} aria-label="{{ $label }}" x-data="{ queueOpen: false }">
    <div class="wms-scan-detail">
        {{ $slot }}
    </div>
    <aside class="wms-scan-queue" aria-label="Antrean operasional">
        <button type="button" class="wms-scan-queue-toggle" @click="queueOpen = !queueOpen" :aria-expanded="queueOpen.toString()" aria-expanded="false">
            <span>Antrean cage ({{ $queueCount }})</span>
            <x-heroicon-o-chevron-down x-bind:class="{ 'wms-scan-queue-expanded': queueOpen }" />
        </button>
        <div class="wms-scan-queue-content" :class="{ 'is-open': queueOpen }">
            {{ $queue }}
        </div>
    </aside>
</section>
