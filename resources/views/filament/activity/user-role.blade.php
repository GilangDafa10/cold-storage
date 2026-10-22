@php($color = match ($role) { \App\UserRole::SUPERVISOR => 'success', \App\UserRole::ADMIN => 'info', \App\UserRole::FORKLIFT_DRIVER => 'warning', default => 'gray' })
<x-filament::badge :color="$color">{{ $role->label() }}</x-filament::badge>
