<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Page;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Stevebauman\Purify\Facades\Purify;

class SettingsController extends Controller
{
    /** key => [label, help, rules] */
    public const FIELDS = [
        // Business details (shown in the footer, Contact page and legal pages)
        'business_name' => ['Legal business name', 'As registered, e.g. on the Safepay application.', ['required', 'string', 'max:120']],
        'business_owner' => ['Business owner', 'Named in the Terms & Conditions.', ['required', 'string', 'max:120']],
        'business_structure' => ['Business structure', 'e.g. Sole Proprietorship. Match the registration documents.', ['required', 'string', 'max:80']],
        'business_address' => ['Registered business address', 'Shown in the footer, Contact page and Terms.', ['required', 'string', 'max:255']],
        'support_phone' => ['Customer support phone', 'Shown on the Contact page and footer. Leave empty to use the WhatsApp number.', ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9\s()-]{7,30}$/']],
        'jurisdiction_city' => ['Courts city (governing law)', 'Optional, e.g. Rawalpindi. Empty = "the competent courts of Pakistan".', ['nullable', 'string', 'max:60']],
        // Policy timelines (empty = "to be confirmed" on the public pages)
        'complaint_response_days' => ['Complaint reply time', 'Complaints Policy: "we acknowledge your complaint within …", e.g. 24 hours. A plain number means working days.', ['nullable', 'string', 'max:40']],
        'complaint_resolution_days' => ['Complaint resolution time', 'Complaints Policy: "we give a resolution within …", e.g. 3–5 working days.', ['nullable', 'string', 'max:40']],
        'refund_processing_days' => ['Refund processing (working days)', 'Refund Policy: approved refunds are sent within this.', ['nullable', 'integer', 'min:1', 'max:60']],
        'no_show_report_hours' => ['Report a no-show within (hours)', 'Refund Policy: how long patients have to report a practitioner no-show.', ['required', 'integer', 'min:1', 'max:720']],
        'platform_whatsapp' => ['Platform WhatsApp number', 'Used for the site-wide enquiry button and Plan 1 profiles.', ['required', 'string', 'max:30']],
        'support_email' => ['Support email', 'Shown in the footer and used as reply-to.', ['required', 'email']],
        'request_response_hours' => ['Hours to accept a request', 'Requests expire after this.', ['required', 'integer', 'min:1', 'max:72']],
        'payment_window_hours' => ['Hours to pay after acceptance', 'Unpaid bookings are released after this.', ['required', 'integer', 'min:1', 'max:72']],
        'min_notice_hours' => ['Minimum notice (hours)', 'Earliest bookable slot from now.', ['required', 'integer', 'min:0', 'max:72']],
        'booking_horizon_days' => ['Booking horizon (days)', 'How far ahead patients can book.', ['required', 'integer', 'min:7', 'max:90']],
        'max_open_requests_per_patient' => ['Max open requests per patient', 'Prevents slot-blocking.', ['required', 'integer', 'min:1', 'max:10']],
        'free_cancellation_hours' => ['Free cancellation (hours before)', 'Patients cancelling earlier than this get a full refund.', ['required', 'integer', 'min:0', 'max:168']],
        'membership_grace_days' => ['Grace period (days)', 'After a failed/expired paid plan, before hiding the profile.', ['required', 'integer', 'min:0', 'max:30']],
        'guide_video_booking' => ['Guide video: How to book (patients)', 'YouTube (public or unlisted) or Vimeo link. Shown above the written steps on the Help page and booking page.', ['nullable', 'url', 'max:255']],
        'guide_video_practitioner_pk' => ['Guide video: profile & documents (Pakistan)', 'YouTube or Vimeo link for practitioners in Pakistan.', ['nullable', 'url', 'max:255']],
        'guide_video_practitioner_intl' => ['Guide video: profile & documents (overseas)', 'YouTube or Vimeo link for international practitioners.', ['nullable', 'url', 'max:255']],
        'document_max_kb' => ['Document upload limit (KB)', '5120 = 5 MB, 10240 = 10 MB. Check the server allows it (upload_max_filesize).', ['required', 'integer', 'min:1024', 'max:10240']],
    ];

    public function edit(): View
    {
        return view('admin.settings', ['fields' => self::FIELDS]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(collect(self::FIELDS)->map(fn ($f) => $f[2])->all());
        foreach ($data as $key => $value) {
            Setting::put($key, match (true) {
                $value === null || $value === '' => null,
                is_numeric($value) && ! preg_match('/^(\+|0\d)/', (string) $value) => (int) $value, // keep phone numbers as text
                default => $value,
            });
        }
        AuditLog::record('settings.updated', null, $data);

        return back()->with('success', 'Settings saved.');
    }

    public function pages(): View
    {
        return view('admin.pages', ['pages' => Page::query()->orderBy('title')->get()]);
    }

    public function updatePage(Request $request, Page $page): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'meta_description' => ['nullable', 'string', 'max:170'],
            'body' => ['required', 'string', 'max:100000'],
        ]);
        $page->update(['title' => $data['title'], 'meta_description' => $data['meta_description'], 'body' => Purify::clean($data['body'])]);
        AuditLog::record('page.updated', null, ['page' => $page->slug]);

        return back()->with('success', $page->title.' saved.');
    }

    public function audit(Request $request): View
    {
        return view('admin.audit', [
            'logs' => AuditLog::query()->with('actor:id,name')
                ->when($request->query('action'), fn ($q, $a) => $q->where('action', 'like', $a.'%'))
                ->latest('id')->paginate(50)->withQueryString(),
        ]);
    }
}
