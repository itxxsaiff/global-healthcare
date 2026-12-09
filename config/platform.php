<?php

/*
|--------------------------------------------------------------------------
| Platform business rules
|--------------------------------------------------------------------------
| Defaults chosen where the client document was silent (see docs/DECISIONS.md).
| Any key can be overridden at runtime by admin via the `settings` table
| (App\Models\Setting::get()).
*/

return [

    // The 14 top-level specialties from the client document (URL slugs, e.g. /dermatologists).
    'specialty_slugs' => [
        'dermatologists', 'endocrinologists', 'gastroenterologists', 'psychiatrists', 'urologists',
        'clinical-psychologists-counselors', 'general-physicians', 'gynecologists-obstetricians',
        'pediatricians', 'neurologists', 'general-surgeons', 'dietitians-clinical-nutritionists',
        'sexologists', 'speech-occupational-therapists',
    ],

    // Email verification: a 6-digit code instead of a link.
    'email_code_minutes' => 10,           // code expires after
    'email_code_attempts' => 5,           // wrong tries before a new code is needed
    'email_code_resend_seconds' => 60,    // wait between "send a new code"

    // Booking windows
    'request_response_hours' => (int) env('BOOKING_RESPONSE_HOURS', 24),
    'payment_window_hours' => (int) env('BOOKING_PAYMENT_HOURS', 12),
    'min_notice_hours' => 3,              // earliest bookable slot from now
    'booking_horizon_days' => 30,         // how far ahead patients can book
    'max_open_requests_per_patient' => 3,
    'free_cancellation_hours' => 24,      // patient cancels ≥ 24h before → full refund
    'auto_complete_after_hours' => 2,     // confirmed → completed after ends_at + 2h

    // Memberships
    'membership_grace_days' => 3,
    'pk_paid_expiry_fallback' => 'pk_free', // Plan 2 not renewed → moved to Plan 1 (stays listed)
    'renewal_reminder_days' => [7, 3, 1],

    // Uploads (client document)
    'headshot_max_kb' => 5120,
    'document_max_kb' => 5120,
    'article_image_max_upload_kb' => 2048,  // stored output is compressed to ≤ 200 KB WebP
    'article_image_target_kb' => 200,
    'intro_video_max_mb' => 50,          // direct upload; a YouTube/Vimeo link has no size limit
    'intro_video_max_seconds' => 120,     // 2 minutes keeps intros short and files small

    // Contact
    'platform_whatsapp' => env('PLATFORM_WHATSAPP', '+923000000000'),

    // Legal business details (Safepay / SBP website requirements). Shown in the footer,
    // Contact page and policies; admin can correct them in Settings.
    'business_name' => 'AlBariCare',
    'business_owner' => 'Ammara Idrees',
    'business_structure' => 'Sole Proprietorship',
    'business_address' => 'Liaqat Rd, Ghulam Ali Street, Street No. 4, Lalazar Cly, Wah Cantt, Punjab, Pakistan',
    'support_phone' => env('SUPPORT_PHONE'),     // empty = use the platform WhatsApp number
    'jurisdiction_city' => null,                 // e.g. "Rawalpindi"; empty = "the competent courts of Pakistan"

    // Policy timelines. Left empty on purpose until the business confirms them; the
    // public pages show "to be confirmed" until they are set in admin Settings.
    'complaint_response_days' => null,           // acknowledge a complaint within N working days
    'complaint_resolution_days' => null,         // resolve or give an answer within N working days
    'refund_processing_days' => null,            // approved refunds sent within N working days
    'no_show_report_hours' => 48,                // already stated in the original refund policy
    'support_email' => env('SUPPORT_EMAIL', 'support@allbari.com'),
    'admin_alert_email' => env('ADMIN_ALERT_EMAIL', 'admin@allbari.com'),

    // Admins must turn on two-factor authentication in production. Set ADMIN_REQUIRE_2FA=false
    // in .env only while testing, then remove it again: the admin panel shows ID cards and licences.
    'admin_require_2fa' => (bool) env('ADMIN_REQUIRE_2FA', true),

    // Forum / blog
    'questions_per_page' => 12,
    'answers_require_approval' => false,

    // Payment gateways per market
    'gateways' => [
        'pk' => env('PK_GATEWAY', 'fake'),
        'intl' => env('INTL_GATEWAY', 'fake'),
    ],
];
