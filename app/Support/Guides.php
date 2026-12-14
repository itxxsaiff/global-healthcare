<?php

namespace App\Support;

use App\Models\PractitionerProfile;
use App\Models\Setting;

/**
 * Short how-to guides for new users. Each can show a YouTube / Vimeo video (link set in admin
 * Settings, so no heavy files on our server) above the written steps.
 */
final class Guides
{
    public const BOOKING = 'how-to-book';

    public const PRACTITIONER_PK = 'practitioners-pakistan';

    public const PRACTITIONER_INTL = 'practitioners-overseas';

    /** @return array<string, array{title: string, audience: string, intro: string, video_setting: string, steps: list<array{0: string, 1: string}>, note?: string}> */
    public static function all(): array
    {
        $app = config('app.name');

        return [
            self::BOOKING => [
                'title' => 'How to book a session',
                'audience' => 'For patients',
                'intro' => "Booking an online consultation on {$app} takes a few minutes. Here's the whole journey, from finding a practitioner to joining the call.",
                'video_setting' => 'guide_video_booking',
                'steps' => [
                    ['Find a practitioner', 'Open Find a doctor and search by specialty, symptom, city, language or gender. Every listed practitioner has had their documents checked by our team.'],
                    ['Check their profile', 'See their fee, online hours, qualifications, reviews and intro video. Overseas patients may see a fee in their own currency.'],
                    ['Choose a time', 'Press "Choose a time" and pick a day and a free slot. Times are shown in your own time zone.'],
                    ['Describe your problem', 'Write your symptoms, how long they have been going on and any medicines you take. You can attach up to 3 old reports, prescriptions or photos (PDF or image, up to 5 MB each). Only your practitioner can open them.'],
                    ['Send the request', 'Log in or create a free account, confirm you understand this is not an emergency service, and send. The practitioner accepts or suggests another time, and we email you either way.'],
                    ['Pay if asked', 'Some bookings are paid securely through '.$app.' after the practitioner accepts: pay before the deadline shown to confirm. Others are paid directly to the practitioner; your booking page tells you which.'],
                    ['Join your session', 'The Zoom / Google Meet link appears in My bookings and in your email. We remind you 24 hours and 30 minutes before. Join a couple of minutes early from a quiet place.'],
                ],
                'note' => 'Not for emergencies. In an emergency call 1122 (Rescue) in Pakistan or your local emergency number, or go to the nearest hospital.',
            ],
            self::PRACTITIONER_PK => [
                'title' => 'How to complete your profile & upload documents',
                'audience' => 'For practitioners in Pakistan',
                'intro' => 'Seven short steps from sign-up to a verified profile patients can book. You can save each step and come back later.',
                'video_setting' => 'guide_video_practitioner_pk',
                'steps' => [
                    ['Create your account', 'Sign up as a practitioner and enter the 6-digit code we email you. Check your spam folder if it doesn\'t arrive within a few minutes.'],
                    ['Professional details', 'Your title, main specialty, qualifications and PMDC licence number (doctors only; psychologists, dietitians and therapists can add a PPA / PNDS membership or leave it empty). Add your CNIC or passport number: only our team sees it. Set your fee in PKR, and optionally a USD fee for patients outside Pakistan, then your online days and hours.'],
                    ['Specialties & languages', 'Choose your sub-specialties, the symptoms you treat and the languages you speak. Use "Other" if yours isn\'t listed.'],
                    ['Bio, photo & video', 'Write 40 to 200 words in plain language for patients. Add any picture you\'re comfortable with (your photo or your clinic logo). An intro video is optional: a YouTube link is best.'],
                    ['Upload documents', 'CNIC front and back, your degree and your PMDC certificate (certificates are optional). Up to 5 files each, PDF, JPG or PNG. Phone photos are made smaller automatically; keep the page open until the progress bar says "Uploaded successfully".'],
                    ['Choose your plan', 'Starter is free with 20% commission per paid booking: add your JazzCash, EasyPaisa or bank account so we can send your earnings. Pro plans have no commission and show your own WhatsApp and LinkedIn; you pay by card when you submit and don\'t need a payout account.'],
                    ['Submit and get verified', 'Our team checks your documents, usually within 1–2 working days. If a file needs replacing we tell you which one and why, by email and on your screen; upload just that file and submit again. Once approved, your profile goes live.'],
                ],
                'note' => 'After you go live: add a Zoom / Google Meet link to each booking, and use "Pause bookings" on your dashboard when you\'re away.',
            ],
            self::PRACTITIONER_INTL => [
                'title' => 'How to complete your profile & upload documents',
                'audience' => 'For practitioners outside Pakistan',
                'intro' => 'The same seven steps as everyone, with the parts that are different for overseas practitioners: your licensing body, your currencies and your plan.',
                'video_setting' => 'guide_video_practitioner_intl',
                'steps' => [
                    ['Create your account', 'Sign up as a practitioner, choose the country you practise in and enter the 6-digit code we email you.'],
                    ['Professional details', 'Add your active licence, registration or membership number and the name of your regulatory council or board, for example GMC or HCPC (UK), DHA or MOHAP (UAE), CPSO or your provincial college (Canada), AHPRA (Australia) or your State Medical Board (US). Write N/A if it doesn\'t apply to your profession. Add your national ID or passport number (private).'],
                    ['Your fees', 'Set your main fee in USD. You can also set a fee in your own currency for your local clients (for example GBP, EUR, CAD, AUD or AED): patients in your country see and pay that one, everyone else pays USD.'],
                    ['Hours, bio, photo & video', 'Set your online days and hours in your own time zone; patients see them converted to theirs. Write a short bio for patients, add a picture and, if you like, a YouTube intro video.'],
                    ['Upload documents', 'Your passport or national ID, your degree and your licence or registration certificate from your licensing body. Up to 5 files each, PDF, JPG or PNG, photos are made smaller automatically.'],
                    ['Choose your plan', 'Overseas practitioners choose a monthly, 6-month or yearly plan in USD, paid by card and renewed automatically (cancel anytime). Your own WhatsApp and LinkedIn are shown. A payout account is optional.'],
                    ['Submit and get verified', 'Our team checks your documents. If a file needs replacing we tell you which one and why; upload just that file and submit again. Once approved, your profile goes live.'],
                ],
                'note' => 'After you go live: add a Zoom / Google Meet link to each booking, and use "Pause bookings" on your dashboard when you\'re away.',
            ],
        ];
    }

    public static function get(string $slug): ?array
    {
        return self::all()[$slug] ?? null;
    }

    public static function forPractitioner(PractitionerProfile $profile): string
    {
        return $profile->fee_currency === 'PKR' ? self::PRACTITIONER_PK : self::PRACTITIONER_INTL;
    }

    /** Click-to-play embed for the guide's video, or null when admin hasn't added one. */
    public static function video(array $guide): ?array
    {
        $parsed = PractitionerProfile::parseVideoUrl((string) Setting::get($guide['video_setting']));
        if (! $parsed) {
            return null;
        }

        return $parsed['provider'] === 'youtube'
            ? ['embed' => 'https://www.youtube-nocookie.com/embed/'.$parsed['id'], 'thumb' => 'https://i.ytimg.com/vi/'.$parsed['id'].'/hqdefault.jpg']
            : ['embed' => 'https://player.vimeo.com/video/'.$parsed['id'], 'thumb' => null];
    }
}
