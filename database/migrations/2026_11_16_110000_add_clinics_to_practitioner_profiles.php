<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Optional in-person practice: up to 3 hospitals/clinics with days and timing. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('practitioner_profiles', function (Blueprint $table) {
            $table->json('clinics')->nullable()->after('intro_video_seconds');
        });
    }

    public function down(): void
    {
        Schema::table('practitioner_profiles', function (Blueprint $table) {
            $table->dropColumn('clinics');
        });
    }
};
