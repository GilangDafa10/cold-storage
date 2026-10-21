<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Get;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class OrderDateCorrectionFields
{
    public static function isBackdate(Get $get, ?Model $record): bool
    {
        $date = $get('tanggal');

        return $record?->exists && filled($date)
            && Carbon::parse($date)->startOfDay()->lt($record->tanggal->copy()->startOfDay());
    }

    public static function reason(): Textarea
    {
        return Textarea::make('date_correction_reason')
            ->label('Alasan koreksi tanggal')
            ->helperText('Wajib jika tanggal dimundurkan. Tanggal lama, tanggal baru, alasan, dan pengguna dicatat dalam riwayat koreksi.')
            ->rows(2)->columnSpanFull()->minLength(5)->maxLength(1000)
            ->visible(fn (?Model $record): bool => $record?->exists ?? false)
            ->required(fn (Get $get, ?Model $record): bool => self::isBackdate($get, $record))
            ->dehydrated(fn (Get $get, ?Model $record): bool => self::isBackdate($get, $record))
            ->afterStateHydrated(fn (Textarea $component) => $component->state(null));
    }
}
