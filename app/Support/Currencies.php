<?php

namespace App\Support;

/**
 * Local currencies an overseas practitioner can set a second fee in ("Fee in your own currency
 * for your local clients"). Only 2-decimal currencies, so minor units stay ×100 everywhere.
 */
final class Currencies
{
    /** code => label */
    public const LOCAL = [
        'GBP' => 'GBP (£) British pound',
        'EUR' => 'EUR (€) Euro',
        'CAD' => 'CAD (C$) Canadian dollar',
        'AUD' => 'AUD (A$) Australian dollar',
        'NZD' => 'NZD (NZ$) New Zealand dollar',
        'AED' => 'AED UAE dirham',
        'SAR' => 'SAR Saudi riyal',
        'QAR' => 'QAR Qatari riyal',
        'SGD' => 'SGD Singapore dollar',
        'MYR' => 'MYR Malaysian ringgit',
        'PKR' => 'PKR (Rs) Pakistani rupee',
    ];

    private const EUROZONE = ['AT', 'BE', 'CY', 'DE', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PT', 'SI', 'SK'];

    private const BY_COUNTRY = [
        'PK' => 'PKR', 'US' => 'USD', 'GB' => 'GBP', 'CA' => 'CAD', 'AU' => 'AUD', 'NZ' => 'NZD',
        'AE' => 'AED', 'SA' => 'SAR', 'QA' => 'QAR', 'SG' => 'SGD', 'MY' => 'MYR',
    ];

    /** The everyday currency of a country (null when we don't offer it). */
    public static function forCountry(?string $iso2): ?string
    {
        $iso2 = strtoupper((string) $iso2);

        return self::BY_COUNTRY[$iso2] ?? (in_array($iso2, self::EUROZONE, true) ? 'EUR' : null);
    }

    public static function symbol(string $code): string
    {
        return match (strtoupper($code)) {
            'PKR' => 'Rs', 'USD' => '$', 'GBP' => '£', 'EUR' => '€', 'CAD' => 'C$', 'AUD' => 'A$', 'NZD' => 'NZ$',
            default => strtoupper($code),
        };
    }
}
