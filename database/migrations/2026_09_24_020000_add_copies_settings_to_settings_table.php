<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Revisi P3-7 (spek 10): jumlah rangkap per dokumen + label tiap lembar.
// Label disimpan sebagai daftar dipisah koma, urut per lembar
// ("Asli,Arsip" => Lembar 1 / Asli, Lembar 2 / Arsip).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('copies_invoice')->default(2);
            $table->unsignedTinyInteger('copies_tanda_terima')->default(3);
            $table->unsignedTinyInteger('copies_surat_jalan')->default(3);
            $table->string('lembar_labels_invoice')->default('Asli,Arsip');
            $table->string('lembar_labels_tanda_terima')->default('Arsip,Customer,Sopir');
            $table->string('lembar_labels_surat_jalan')->default('Arsip,Customer,Sopir');
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn([
                'copies_invoice', 'copies_tanda_terima', 'copies_surat_jalan',
                'lembar_labels_invoice', 'lembar_labels_tanda_terima', 'lembar_labels_surat_jalan',
            ]);
        });
    }
};
