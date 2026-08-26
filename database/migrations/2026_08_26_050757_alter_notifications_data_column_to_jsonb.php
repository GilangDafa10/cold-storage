<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `data` dibuat `text` oleh stub default Laravel (bukan bug kita --
     * `php artisan notifications:table` selalu generate begitu, di semua
     * driver). Di Postgres itu memutus fitur notifikasi Filament: dia query
     * `data->>'format'` (operator JSON), yang error "operator does not
     * exist: text ->> unknown" kalau kolomnya bukan json/jsonb. MySQL/SQLite
     * tidak kena masalah ini (makanya lolos dari test suite yang pakai
     * SQLite) -- fix cuma perlu dijalankan di Postgres.
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE notifications ALTER COLUMN data TYPE jsonb USING data::jsonb');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE notifications ALTER COLUMN data TYPE text USING data::text');
        }
    }
};
