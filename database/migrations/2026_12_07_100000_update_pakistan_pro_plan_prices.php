<?php

use App\Models\Plan;
use Illuminate\Database\Migrations\Migration;

/**
 * New Pakistan Pro prices from the client (2026-12-07). Starter stays free + 20%.
 * Existing paid memberships keep what they paid; only new purchases use these prices.
 */
return new class extends Migration
{
    private const NEW = [
        'pk_pro_1m' => [250000, 'Zero commission, direct patient dealing.'],
        'pk_pro_6m' => [500000, 'Six months of Pro in one payment.'],
        'pk_pro_12m' => [800000, 'Best value: a full year of Pro.'],
    ];

    private const OLD = [
        'pk_pro_1m' => [500000, 'Zero commission, direct patient dealing.'],
        'pk_pro_6m' => [2700000, 'Save 10% on six months.'],
        'pk_pro_12m' => [5000000, 'Best value. Save over 15%.'],
    ];

    public function up(): void
    {
        foreach (self::NEW as $code => [$price, $tagline]) {
            Plan::query()->where('code', $code)->update(['price_minor' => $price, 'tagline' => $tagline]);
        }
    }

    public function down(): void
    {
        foreach (self::OLD as $code => [$price, $tagline]) {
            Plan::query()->where('code', $code)->update(['price_minor' => $price, 'tagline' => $tagline]);
        }
    }
};
