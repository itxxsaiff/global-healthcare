<?php

namespace App\Http\Requests\Practitioner;

use App\Enums\DocumentType;
use App\Models\PractitionerProfile;
use App\Models\Setting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Each document type takes several files (name="degree[]"), up to
 * PractitionerProfile::MAX_FILES_PER_DOCUMENT including the ones already uploaded.
 */
class DocumentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->practitionerProfile?->verification_status->isEditable() ?? false;
    }

    /** Older pages (and the API-less tests) send one file per type: treat it as a list of one. */
    protected function prepareForValidation(): void
    {
        foreach (DocumentType::cases() as $t) {
            $file = $this->files->get($t->value);
            if ($file instanceof UploadedFile) {
                $this->files->set($t->value, [$file]);
            }
        }
        $this->convertedFiles = null;
    }

    public function rules(): array
    {
        $maxKb = (int) Setting::get('document_max_kb', 5120);
        $file = ['file', 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:'.$maxKb];
        $existing = $this->user()->practitionerProfile->documents()->get()->countBy(fn ($d) => $d->type->value);

        return collect(DocumentType::cases())->flatMap(fn ($t) => [
            $t->value => ['nullable', 'array', 'max:'.max(0, PractitionerProfile::MAX_FILES_PER_DOCUMENT - ($existing[$t->value] ?? 0))],
            $t->value.'.*' => $file,
        ])->all();
    }

    public function messages(): array
    {
        $mb = round(Setting::get('document_max_kb', 5120) / 1024);
        $max = PractitionerProfile::MAX_FILES_PER_DOCUMENT;
        $messages = [];
        foreach (DocumentType::cases() as $t) {
            // Exact wording from the client document.
            $messages[$t->value.'.*.max'] = "File size exceeds {$mb}MB. Please upload a compressed document to ensure fast processing";
            $messages[$t->value.'.*.mimes'] = 'Please upload a PDF, JPG or PNG file.';
            $messages[$t->value.'.*.mimetypes'] = 'Please upload a PDF, JPG or PNG file.';
            $messages[$t->value.'.*.uploaded'] = "That file didn't reach us. It may be bigger than {$mb}MB, please try a smaller one.";
            $messages[$t->value.'.max'] = "You can keep up to {$max} files here. Remove one to add another.";
        }

        return $messages;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if (! collect(DocumentType::cases())->contains(fn ($t) => $this->hasFile($t->value))) {
                $v->errors()->add('documents', 'Choose at least one document to upload.');
            }
        });
    }
}
