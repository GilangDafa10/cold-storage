<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Role per prd.md §4: Admin, Supervisor, Forklift Driver,
            // Gate/Security. Existing users default to 'admin' so the
            // account created in Fase 0 (cold@getcore.id) keeps full access.
            // Per-screen ENFORCEMENT of this role (middleware/policies
            // restricting Driver/Security to mobile scan screens only) is
            // NOT part of this migration — see PROGRESS.md Fase 0, still
            // marked partial. This only adds the column Master User (screen
            // 8) needs to assign a role; login stays email-based (already
            // deployed/working) rather than prd.md's literal "username" —
            // flagged in PROGRESS.md, not silently changed.
            $table->string('role')->default('admin')->after('email');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
