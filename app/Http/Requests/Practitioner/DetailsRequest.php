<?php

namespace App\Http\Requests\Practitioner;

use App\Enums\Gender;
use App\Enums\VerificationStatus;
use App\Models\City;
use App\Models\PractitionerProfile;
use App\Models\Specialty;
use App\Support\Currencies;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->practitionerProfile?->verification_status->isEditable() ?? false;
    }

    public function rules(): array
    {
        $profile = $this->user()->practitionerProfile;
        $countryId = $profile->country_id;
        // One account per person: the same licence or CNIC / passport number can't open a second profile.
        $unique = fn (string $field) => function ($attr, $value, $fail) use ($field, $profile) {
            if (PractitionerProfile::duplicateOf($field, $value, $profile->id)) {
                $fail($field === 'id_number'
                    ? 'This CNIC / passport number is already registered with another account. If it is yours, please log in to that account or contact support.'
                    : 'This licence number is already registered with another account. If it is yours, please log in to that account or contact support.');
            }
        };

        return [
            'title' => ['nullable', Rule::in([...PractitionerProfile::TITLES, 'other'])],
            'title_other' => ['nullable', 'required_if:title,other', 'string', 'max:40', 'regex:/^[\pL\pM .\'()-]+$/u'],
            'gender' => ['required', Rule::in(collect(Gender::forPractitioners())->map->value)],
            'primary_specialty_id' => ['required', Rule::exists('specialties', 'id')->whereNull('parent_id')->where('is_active', true)],
            'qualifications' => ['required', 'string', 'max:300'],
            'license_number' => [Rule::requiredIf($this->needsLicence()), 'nullable', 'string', 'max:80', $unique('license_number')],
            // Required for new applications; verified doctors from before Dec 2026 can add it later.
            'id_number' => [Rule::requiredIf(blank($profile->id_number) && in_array($profile->verification_status, [VerificationStatus::Draft, VerificationStatus::Rejected], true)), 'nullable', 'string', 'min:5', 'max:30', 'regex:/^[A-Za-z0-9 \-]+$/', $unique('id_number')],
            'licensing_body' => [Rule::requiredIf($this->needsLicence()), 'nullable', 'string', 'max:120'],
            'years_experience' => ['required', 'integer', 'min:0', 'max:60'],
            'city_id' => ['nullable', function ($attr, $value, $fail) use ($countryId) {
                if ($value !== 'other' && ! City::query()->whereKey($value)->where('country_id', $countryId)->exists()) {
                    $fail('Please choose a city from the list, or choose "Other" and type it.');
                }
            }],
            'city_other' => ['nullable', 'required_if:city_id,other', 'string', 'max:80', 'regex:/^[\pL\pM .\'()-]+$/u'],
            'timezone' => ['required', 'timezone:all'],
            'fee' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'second_fee' => ['nullable', 'numeric', 'min:1', 'max:1000000'],
            'second_currency' => ['nullable', Rule::in(array_keys(Currencies::LOCAL))],
            'session_minutes' => ['required', Rule::in([20, 30, 45, 60])],
            'linkedin_url' => ['nullable', 'url:https', 'max:255', 'regex:~^https://([a-z]+\.)?linkedin\.com/~i'],
            'whatsapp_number' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9\s()-]{7,30}$/'],
        ];
    }

    /** PMDC-type licence is required for doctors only (see Specialty::NO_LICENCE_SLUGS). */
    private function needsLicence(): bool
    {
        $specialty = Specialty::query()->whereKey($this->input('primary_specialty_id'))->first();

        return $specialty?->requires_licence ?? true;
    }

    public function messages(): array
    {
        return [
            'linkedin_url.regex' => 'Please paste a linkedin.com profile link.',
            'primary_specialty_id.required' => 'Please choose your main specialty.',
            'title_other.required_if' => 'Please type your title.',
            'id_number.required' => 'Please add your CNIC or passport number. Only our verification team can see it.',
            'id_number.regex' => 'Use letters, numbers and dashes only.',
            'license_number.required' => 'Doctors need to add their PMDC (or other) licence number.',
            'licensing_body.required' => 'Doctors need to add their licensing body, e.g. PMDC.',
            'title_other.regex' => 'Titles can only use letters, spaces and . ( ) -',
            'city_other.required_if' => 'Please type your city.',
            'city_other.regex' => 'City names can only use letters, spaces and . ( ) -',
        ];
    }
}
