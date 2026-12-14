<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            $table->string('receipt_path')->nullable()->after('reference'); // private disk
        });

        // Reports / files a patient attaches to a booking request (private disk).
        Schema::create('booking_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedInteger('size_bytes');
            $table->timestamps();
        });

        // Session reminders already sent (24 hours and 30 minutes before).
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('reminded_day_at')->nullable();
            $table->timestamp('reminded_soon_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $t) => $t->dropColumn(['reminded_day_at', 'reminded_soon_at']));
        Schema::dropIfExists('booking_attachments');
        Schema::table('payouts', fn (Blueprint $t) => $t->dropColumn('receipt_path'));
    }
};
