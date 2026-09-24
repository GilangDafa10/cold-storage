@extends('pdf.layout')

@section('title', 'Invoice')

@section('content')
    @php($lembar ??= \App\Models\Setting::current()->lembarFor('invoice'))
    {{-- Revisi P3-7: satu lembar per rangkap (Setting copies_invoice),
         tiap lembar diberi label "Lembar N / <label>". Lembar ke-2 dst
         diawali page break + kop ulang. --}}
    @foreach ($lembar as $nomor => $label)
        <div @if (! $loop->first) style="page-break-before: always;" @endif>
            @unless ($loop->first)
                @include('pdf.partials.kop', ['judul' => 'Invoice'])
            @endunless
            <div style="text-align: right; font-size: 10px; font-weight: bold; margin-bottom: 6px;">
                Lembar {{ $nomor }} / {{ $label }}
            </div>
            @include('pdf.partials.invoice-body')
        </div>
    @endforeach
@endsection
