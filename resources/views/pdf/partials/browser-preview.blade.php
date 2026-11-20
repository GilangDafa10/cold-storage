@if(($embeddedPreview ?? false) || request()->boolean('preview'))
    @php
        $isLabel = $labelPreview ?? false;
        $paperWidth = $isLabel ? config('print.label.width_mm') : match(strtolower(config('print.paper'))) { 'letter', 'legal' => 215.9, default => 210 };
        $paperHeight = $isLabel ? config('print.label.height_mm') : match(strtolower(config('print.paper'))) { 'letter' => 279.4, 'legal' => 355.6, default => 297 };
        $paperWidth = $previewPaper['width_mm'] ?? $paperWidth;
        $paperHeight = $previewPaper['height_mm'] ?? $paperHeight;
        $labelMargin = $previewPaper['margin_mm'] ?? config('print.label.margin_mm');
    @endphp
    <meta name="preview-width" content="{{ round($paperWidth * 96 / 25.4) }}">
    <style>
        @page { size: {{ $paperWidth }}mm {{ $paperHeight }}mm; }
        @media screen {
            html { background:#e8edee; }
            body { box-sizing:border-box; width:{{ $paperWidth }}mm; min-height:{{ $paperHeight }}mm; margin:0 {{ ($embeddedPreview ?? false) ? 'auto' : '0' }}; background:#fff; padding:{{ $isLabel ? $labelMargin : config('print.margin.top') }}mm {{ $isLabel ? $labelMargin : config('print.margin.right') }}mm {{ $isLabel ? $labelMargin : config('print.margin.bottom') }}mm {{ $isLabel ? $labelMargin : config('print.margin.left') }}mm; }
            body > .screen-controls { display:none; }
            body > .label { width:100%; margin:0; }
            body > .thermal-labels { width:100%; }
            body > .thermal-labels .thermal-label { width:100%; margin:0; padding:0; box-shadow:none; }
            body > .thermal-labels .thermal-label + .thermal-label { margin-top:12mm; }
            div[style*="page-break-before: always"] { margin-top:32px; padding-top:24px; border-top:1px dashed #bbb; }
        }
        @media print {
            html { zoom:1 !important; }
            body { width:auto; }
        }
    </style>
@endif
