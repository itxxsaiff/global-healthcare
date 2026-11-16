<?php

namespace App\Http\Requests\Practitioner;

use App\Models\PractitionerProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Optional in-clinic practice: hospital/clinic name, city, days and timing (up to 3). */
class ClinicsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->practitionerProfile?->verification_status->isEditable() ?? false;
    }

    protected function prepareForValidation(): void
    {
        // Rows left completely empty are simply ignored.
        $rows = collect((array) $this->input('clinics', []))
            ->filter(fn ($r) => is_array($r))
            ->map(fn (array $r) => [
                'name' => trim((string) ($r['name'] ?? '')),
                'city' => trim((string) ($r['city'] ?? '')),
                'days' => array_values(array_unique(array_map('intval', (array) ($r['days'] ?? [])))),
                'from' => (string) ($r['from'] ?? ''),
                'to' => (string) ($r['to'] ?? ''),
            ])
            ->reject(fn ($r) => $r['name'] === '' && $r['city'] === '' && ! $r['days'] && $r['from'] === '' && $r['to'] === '')
            ->values()->all();

        $this->merge(['clinics' => $rows]);
    }

    public function rules(): array
    {
        return [
            'clinics' => ['present', 'array', 'max:'.PractitionerProfile::MAX_CLINICS],
            'clinics.*.name' => ['required', 'string', 'max:120'],
            'clinics.*.city' => ['required', 'string', 'max:80'],
            'clinics.*.days' => ['required', 'array', 'min:1'],
            'clinics.*.days.*' => ['integer', 'between:1,7'],
            'clinics.*.from' => ['required', 'date_format:H:i'],
            'clinics.*.to' => ['required', 'date_format:H:i'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            foreach ((array) $this->input('clinics') as $i => $row) {
                if (preg_match('/^\d\d:\d\d$/', $row['from'] ?? '') && preg_match('/^\d\d:\d\d$/', $row['to'] ?? '') && $row['to'] <= $row['from']) {
                    $v->errors()->add("clinics.$i.to", 'The end time must be after the start time.');
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'clinics.max' => 'You can add up to '.PractitionerProfile::MAX_CLINICS.' hospitals or clinics.',
            'clinics.*.name.required' => 'Enter the hospital or clinic name.',
            'clinics.*.city.required' => 'Enter the city.',
            'clinics.*.days.required' => 'Pick at least one day.',
            'clinics.*.from.required' => 'Enter the start time.',
            'clinics.*.to.required' => 'Enter the end time.',
            'clinics.*.from.date_format' => 'Enter a valid start time.',
            'clinics.*.to.date_format' => 'Enter a valid end time.',
        ];
    }
}
