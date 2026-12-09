<?php

use App\Models\Specialty;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client feedback, 10 Dec 2026:
 * - PMDC licence is only for doctors: psychologists, dietitians and therapists may leave it empty,
 * - patients give an optional age instead of a date of birth,
 * - more Pakistani languages in the lists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('specialties', function (Blueprint $table) {
            $table->boolean('requires_licence')->default(true)->after('icon');
        });
        DB::table('specialties')->whereIn('slug', Specialty::NO_LICENCE_SLUGS)->update(['requires_licence' => false]);

        Schema::table('patient_profiles', function (Blueprint $table) {
            $table->unsignedSmallInteger('birth_year')->nullable()->after('date_of_birth');
        });

        $sort = (int) DB::table('languages')->max('sort');
        foreach (['pa' => 'Punjabi', 'ps' => 'Pashto', 'sd' => 'Sindhi', 'skr' => 'Saraiki', 'bal' => 'Balochi'] as $code => $name) {
            if (! DB::table('languages')->where('code', $code)->exists()) {
                DB::table('languages')->insert(['code' => $code, 'name' => $name, 'is_preset' => true, 'sort' => ++$sort, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('specialties', fn (Blueprint $table) => $table->dropColumn('requires_licence'));
        Schema::table('patient_profiles', fn (Blueprint $table) => $table->dropColumn('birth_year'));
    }
};
