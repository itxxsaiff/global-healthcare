<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client feedback, 9 Dec 2026:
 * - longer titles ("Clinical Psychologist") and a custom title,
 * - "Other" city typed by hand,
 * - free-text specialties and conditions not in our lists,
 * - 5 MB uploads (documents and profile photo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('practitioner_profiles', function (Blueprint $table) {
            $table->string('title', 40)->nullable()->change();
            $table->string('city_other', 80)->nullable()->after('city_id');
            $table->string('other_specialties', 300)->nullable()->after('other_languages');
            $table->string('other_conditions', 300)->nullable()->after('other_specialties');
        });

        foreach (['document_max_kb', 'headshot_max_kb'] as $key) {
            $row = DB::table('settings')->where('key', $key)->first();
            if ($row && (int) json_decode((string) $row->value) < 5120) {
                DB::table('settings')->where('key', $key)->update(['value' => json_encode(5120), 'updated_at' => now()]);
            }
        }
        Cache::forget('settings.all');
    }

    public function down(): void
    {
        Schema::table('practitioner_profiles', function (Blueprint $table) {
            $table->dropColumn(['city_other', 'other_specialties', 'other_conditions']);
        });
    }
};
