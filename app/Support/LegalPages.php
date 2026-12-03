<?php

namespace App\Support;

/**
 * The legal / policy pages required by Safepay. The text lives in resources/legal/*.html
 * and may contain placeholders such as {business_name} (see Business::tokens()).
 */
final class LegalPages
{
    /** slug => [title, meta description] */
    public const PAGES = [
        'terms' => ['Terms & Conditions', 'The terms for using our platform as a patient or practitioner, and the business that operates it.'],
        'privacy' => ['Privacy Policy', 'How we collect, use and protect your personal and health information.'],
        'refund-policy' => ['Refund & Cancellation Policy', 'When you can cancel an appointment and how refunds work.'],
        'complaints' => ['Complaints Policy', 'How to make a complaint and how long it takes us to respond and resolve it.'],
        'service-delivery' => ['Service Delivery & Appointments', 'How online consultations are booked, paid for and delivered. No physical goods are shipped.'],
    ];

    /** @return array<string, array{0: string, 1: string, 2: string}> slug => [title, meta, body] */
    public static function all(): array
    {
        return collect(self::PAGES)->map(fn ($p, $slug) => [$p[0], $p[1], trim((string) file_get_contents(resource_path("legal/{$slug}.html")))])->all();
    }
}
