<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The legal business behind the site (Safepay / SBP website requirements) and the
 * policy values the legal pages quote. Everything comes from admin Settings.
 */
final class Business
{
    public static function name(): string
    {
        return (string) Setting::get('business_name');
    }

    public static function owner(): string
    {
        return (string) Setting::get('business_owner');
    }

    public static function structure(): string
    {
        return (string) Setting::get('business_structure');
    }

    public static function address(): string
    {
        return (string) Setting::get('business_address');
    }

    public static function email(): string
    {
        return (string) Setting::get('support_email');
    }

    public static function phone(): string
    {
        return (string) (Setting::get('support_phone') ?: Setting::get('platform_whatsapp'));
    }

    public static function whatsapp(): string
    {
        return (string) Setting::get('platform_whatsapp');
    }

    public static function website(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    public static function telLink(string $number): string
    {
        return 'tel:'.preg_replace('/[^0-9+]/', '', $number);
    }

    public static function waLink(): string
    {
        return 'https://wa.me/'.preg_replace('/\D/', '', self::whatsapp());
    }

    public static function courts(): string
    {
        $city = trim((string) Setting::get('jurisdiction_city'));

        return $city !== '' ? 'the competent courts at '.$city.', Pakistan' : 'the competent courts of Pakistan';
    }

    /** Timeline values the business has not confirmed yet. */
    public static function unconfirmed(): array
    {
        return collect(['complaint_response_days', 'complaint_resolution_days', 'refund_processing_days'])
            ->filter(fn ($k) => blank(Setting::get($k)))->values()->all();
    }

    /**
     * Placeholders usable in admin-edited legal pages, e.g. {business_name}.
     *
     * @return array<string, string> placeholder => safe HTML
     */
    public static function tokens(): array
    {
        $days = function (string $key): string {
            $value = trim((string) Setting::get($key));
            if (is_numeric($value) && (int) $value > 0) {
                return (int) $value.' working '.str('day')->plural((int) $value);
            }

            // Text such as "24 hours" or "3–5 working days".
            return $value !== '' && ! is_numeric($value) ? e($value) : '<span class="tbc">[to be confirmed]</span>';
        };
        $hours = fn (string $key) => ((int) Setting::get($key)).' hours';

        return [
            '{app_name}' => e(config('app.name')),
            '{business_name}' => e(self::name()),
            '{business_owner}' => e(self::owner()),
            '{business_structure}' => e(self::structure()),
            '{business_address}' => e(self::address()),
            '{website}' => '<a href="'.e(self::website()).'">'.e(preg_replace('~^https?://~', '', self::website())).'</a>',
            '{support_email}' => '<a href="mailto:'.e(self::email()).'">'.e(self::email()).'</a>',
            '{support_phone}' => '<a href="'.e(self::telLink(self::phone())).'">'.e(self::phone()).'</a>',
            '{whatsapp}' => '<a href="'.e(self::waLink()).'" rel="noopener">'.e(self::whatsapp()).'</a>',
            '{courts}' => e(self::courts()),
            '{contact_page}' => '<a href="'.e(route('contact')).'">Contact us</a>',
            '{complaint_response_days}' => $days('complaint_response_days'),
            '{complaint_resolution_days}' => $days('complaint_resolution_days'),
            '{refund_processing_days}' => $days('refund_processing_days'),
            '{free_cancellation_hours}' => $hours('free_cancellation_hours'),
            '{request_response_hours}' => $hours('request_response_hours'),
            '{payment_window_hours}' => $hours('payment_window_hours'),
            '{no_show_report_hours}' => $hours('no_show_report_hours'),
        ];
    }

    public static function render(string $html): string
    {
        return strtr($html, self::tokens());
    }
}
