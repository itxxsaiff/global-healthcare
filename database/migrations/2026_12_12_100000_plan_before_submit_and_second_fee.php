<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client feedback, 12 Dec 2026:
 * - practitioners choose their plan before submitting (recorded for admin),
 * - payout account (JazzCash / EasyPaisa / bank) for free-plan payouts, stored encrypted,
 * - an optional fee in the other currency (USD for Pakistani doctors' overseas patients,
 *   PKR for overseas doctors' patients in Pakistan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('practitioner_profiles', function (Blueprint $table) {
            $table->foreignId('selected_plan_id')->nullable()->after('market')->constrained('plans')->nullOnDelete();
            $table->text('payout_account')->nullable()->after('whatsapp_number');
            $table->unsignedBigInteger('second_fee_minor')->nullable()->after('fee_currency');
        });
    }

    public function down(): void
    {
        Schema::table('practitioner_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('selected_plan_id');
            $table->dropColumn(['payout_account', 'second_fee_minor']);
        });
    }
};
