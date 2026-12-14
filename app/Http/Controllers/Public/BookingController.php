<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingAttachment;
use App\Models\PractitionerProfile;
use App\Services\Booking\BookingService;
use App\Services\Booking\SlotService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BookingController extends Controller
{
    public const MAX_REPORTS = 3;

    /** Slot picker. Anyone can browse times; requesting needs a patient account. */
    public function create(Request $request, string $slug, SlotService $slots): View|RedirectResponse
    {
        $profile = PractitionerProfile::query()->public()->where('slug', $slug)
            ->with(['user:id,name', 'primarySpecialty', 'activeMembership.plan', 'languages'])->firstOrFail();

        if ($profile->bookings_paused) {
            return redirect()->route('practitioners.show', $profile)->with('info', $profile->displayName().' is not taking new bookings right now.');
        }

        $tz = $this->patientTimezone($request);

        return view('public.book', [
            'profile' => $profile,
            'days' => $slots->forPatient($profile, $tz),
            'tz' => $tz,
        ]);
    }

    public function store(Request $request, string $slug, BookingService $bookings): RedirectResponse
    {
        $profile = PractitionerProfile::query()->public()->where('slug', $slug)->with('activeMembership.plan')->firstOrFail();

        $data = $request->validate([
            'slot' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
            'reports' => ['nullable', 'array', 'max:'.self::MAX_REPORTS],
            'reports.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'consent' => ['accepted'],
        ], [
            'consent.accepted' => 'Please confirm you understand this is not an emergency service.',
            'reports.max' => 'You can attach up to '.self::MAX_REPORTS.' files.',
            'reports.*.max' => 'Each file can be up to 5 MB.',
            'reports.*.mimes' => 'Attach PDF or image files (JPG, PNG).',
        ]);

        try {
            $start = CarbonImmutable::parse($data['slot'])->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['slot' => 'Please choose a time.']);
        }

        $booking = $bookings->request($request->user(), $profile, $start, $data['note'] ?? null, $this->patientTimezone($request));

        // Old reports, prescriptions, photos: only this practitioner (and admin) can open them.
        foreach ($request->file('reports', []) as $file) {
            $booking->attachments()->create([
                'path' => $file->store("booking-files/{$booking->id}", 'local'),
                'original_name' => Str::limit($file->getClientOriginalName(), 180, ''),
                'mime' => $file->getMimeType(),
                'size_bytes' => $file->getSize(),
            ]);
        }

        return redirect()->route('patient.bookings.show', $booking)
            ->with('success', "Request sent! {$profile->displayName()} usually replies within a few hours. We'll email you as soon as they do.");
    }

    /** Patient who booked, the practitioner, or admin. */
    public function attachment(Request $request, Booking $booking, BookingAttachment $attachment)
    {
        $user = $request->user();
        abort_unless($attachment->booking_id === $booking->id, 404);
        abort_unless($user->isAdmin() || $booking->patient_id === $user->id || $booking->practitioner_profile_id === $user->practitionerProfile?->id, 404);

        return Storage::disk('local')->response($attachment->path, $attachment->original_name, ['Cache-Control' => 'private, no-store']);
    }

    private function patientTimezone(Request $request): string
    {
        $tz = $request->user()?->timezone;
        $cookie = $request->cookie('tz');
        if ((! $tz || $tz === 'UTC') && $cookie && in_array($cookie, \DateTimeZone::listIdentifiers(), true)) {
            $tz = $cookie;
        }

        return $tz ?: 'Asia/Karachi';
    }
}
