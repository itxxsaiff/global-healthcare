<?php

namespace App\Http\Requests\Practitioner;

use App\Models\PractitionerProfile;
use App\Models\Setting;
use App\Rules\MaxWords;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AboutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->practitionerProfile?->verification_status->isEditable() ?? false;
    }

    public function rules(): array
    {
        $hasPhoto = filled($this->user()->practitionerProfile->headshot_path);

        return [
            'headline' => ['required', 'string', 'min:20', 'max:160'],
            'bio' => ['required', 'string', 'max:2000', new MaxWords(PractitionerProfile::BIO_MAX_WORDS, 40)],
            'headshot' => [
                Rule::requiredIf(! $hasPhoto), 'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp',
                'max:'.Setting::get('headshot_max_kb', 5120), 'dimensions:min_width=200,min_height=200',
            ],
        ];
    }

    public function messages(): array
    {
        $mb = round(Setting::get('headshot_max_kb', 5120) / 1024);

        return [
            'headshot.max' => "File size exceeds {$mb}MB. Please upload a smaller image.",
            'headshot.dimensions' => 'Please use an image at least 200×200 pixels.',
            'headshot.mimes' => 'Please upload a JPG, PNG or WebP image.',
            'headshot.mimetypes' => 'Please upload a JPG, PNG or WebP image.',
            'headshot.required' => 'Please add a profile picture. It can be any image you like, it does not have to be your photo.',
        ];
    }
}
