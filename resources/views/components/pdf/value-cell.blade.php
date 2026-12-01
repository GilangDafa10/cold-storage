@props(['value', 'numeric' => false])

@php($missing = blank($value))
<td {{ $attributes->class(['pdf-value', 'pdf-number' => $numeric && ! $missing, 'pdf-empty' => $missing]) }}>{{ $missing ? '-' : $value }}</td>
