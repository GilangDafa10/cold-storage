@props(['labels', 'step' => 1, 'complete' => false, 'caption' => null, 'label' => 'Progres pekerjaan'])
@php
    $total = max(1, count($labels));
    $current = max(1, min($total, (int) $step));
    $percent = $complete ? 100 : (int) round(($current - 1) / $total * 100);
    $description = $complete ? ($caption ?? 'Selesai · Data tersimpan') : 'Langkah '.$current.' dari '.$total.' · '.$labels[$current - 1];
@endphp
<div {{ $attributes->class(['pd-progress']) }} data-progress-labels="{{ json_encode($labels) }}" role="group" aria-label="{{ $label }}">
    <ol class="pd-stepper-list">
        @foreach($labels as $index => $text)
            @php($state = $complete || $index < $current - 1 ? 'done' : ($index === $current - 1 ? 'active' : 'waiting'))
            <li data-progress-step="{{ $index }}" data-state="{{ $state }}" @if($state === 'active') aria-current="step" @endif>
                <span class="pd-stepper-marker" aria-hidden="true"><x-heroicon-o-check class="pd-stepper-check" /><span class="pd-stepper-number">{{ $index + 1 }}</span></span>
                <span class="pd-stepper-label">{{ $text }}</span>
            </li>
        @endforeach
    </ol>
    <p data-progress-caption @class(['pd-stepper-caption' => $complete, 'pd-sr-only' => !$complete])>{{ $description }}</p>
    <span class="pd-sr-only" role="progressbar" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" aria-valuetext="{{ $description }}"></span>
</div>
