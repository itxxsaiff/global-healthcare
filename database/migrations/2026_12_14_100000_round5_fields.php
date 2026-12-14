<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('practitioner_profiles', function (Blueprint $table) {
            // Overseas doctors: their own currency for local clients (PK doctors' second fee is always USD).
            $table->char('second_currency', 3)->nullable()->after('second_fee_minor');
        });
        // Overseas doctors who already set a second fee did so in PKR.
        DB::table('practitioner_profiles')->where('fee_currency', '!=', 'PKR')->whereNotNull('second_fee_minor')->update(['second_currency' => 'PKR']);
    }

    public function down(): void
    {
        Schema::table('practitioner_profiles', fn (Blueprint $table) => $table->dropColumn('second_currency'));
    }
};
