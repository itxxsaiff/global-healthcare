<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fingerprints (never the numbers) of verified practitioners whose account was deleted,
        // so the same person can't open a fresh account to get round the free plan rules.
        Schema::create('closed_identities', function (Blueprint $table) {
            $table->id();
            $table->string('license_key', 80)->nullable()->index();
            $table->char('id_number_hash', 64)->nullable()->index();
            $table->string('reason', 60)->nullable();
            $table->timestamp('closed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closed_identities');
    }
};
