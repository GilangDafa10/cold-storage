<?php

use App\Http\Controllers\CageLabelController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Cetak Label Cage (screen 11) — dipanggil dari App\Filament\Pages\Penimbangan.
// Butuh login (guard 'web', sama dengan panel Filament admin) supaya tidak
// bisa diakses publik lewat tebak-tebak URL Cage ID.
Route::middleware('auth')->get('/cages/{cage}/label', [CageLabelController::class, 'show'])
    ->name('cages.label');
