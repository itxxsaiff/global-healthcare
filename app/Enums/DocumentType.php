<?php

namespace App\Enums;

enum DocumentType: string
{
    case GovernmentId = 'government_id';
    case Degree = 'degree';
    case License = 'license';
    case Certificate = 'certificate';

    public function label(): string
    {
        return match ($this) {
            self::GovernmentId => 'Government ID card / Passport',
            self::Degree => 'Educational degree',
            self::License => 'Medical licence / registration certificate',
            self::Certificate => 'Other certificates & courses',
        };
    }

    /** Needed before a profile can be submitted. Certificates are optional extras. */
    public function isRequired(): bool
    {
        return $this !== self::Certificate;
    }

    public function hint(): string
    {
        return match ($this) {
            self::GovernmentId => 'Front and back if it is a card.',
            self::Degree => 'Your degrees, e.g. MBBS, MS Psychology, BS Nutrition.',
            self::License => 'Your national or state licensing / registration body (e.g. GMC, DHA, CPSO, PMDC).',
            self::Certificate => 'Diplomas, short courses and trainings.',
        };
    }

    /** @return list<self> */
    public static function required(): array
    {
        return array_values(array_filter(self::cases(), fn (self $t) => $t->isRequired()));
    }
}
