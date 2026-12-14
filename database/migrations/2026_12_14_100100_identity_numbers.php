<?php

use App\Models\PractitionerProfile;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('practitioner_profiles', function (Blueprint $table) {
            // CNIC / passport number: stored encrypted; the hash finds a second account with the same number.
            $table->text('id_number')->nullable()->after('licensing_body');
            $table->char('id_number_hash', 64)->nullable()->after('id_number')->index();
            // Licence number in a comparable form (upper case, letters and digits only).
            $table->string('license_key', 80)->nullable()->after('license_number')->index();
            $table->boolean('bookings_paused')->default(false)->after('is_public');
        });

        DB::table('practitioner_profiles')->whereNotNull('license_number')->orderBy('id')->each(function ($p) {
            DB::table('practitioner_profiles')->where('id', $p->id)->update(['license_key' => PractitionerProfile::licenceKey($p->license_number)]);
        });
    }

    public function down(): void
    {
        Schema::table('practitioner_profiles', function (Blueprint $table) {
            $table->dropColumn(['id_number', 'id_number_hash', 'license_key', 'bookings_paused']);
        });
    }
};
