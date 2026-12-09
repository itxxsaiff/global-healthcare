<?php

namespace App\Services\Media;

use App\Enums\DocumentType;
use App\Enums\ModerationStatus;
use App\Models\PractitionerDocument;
use App\Models\PractitionerProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Verification documents (ID, degree, licence) on the PRIVATE disk.
 * Random file names; original name kept only in the database.
 */
class DocumentStore
{
    public const DISK = 'local';

    /** Adds a file. A doctor can keep several per type (PractitionerProfile::MAX_FILES_PER_DOCUMENT). */
    public function store(PractitionerProfile $profile, DocumentType $type, UploadedFile $file): PractitionerDocument
    {
        $ext = match ($file->getMimeType()) {
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            default => 'jpg',
        };
        $path = Storage::disk(self::DISK)->putFileAs(
            "documents/{$profile->id}",
            $file,
            Str::uuid().'.'.$ext,
        );

        return $profile->documents()->create([
            'type' => $type,
            'path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 180, ''),
            'mime' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'status' => ModerationStatus::Pending,
        ]);
    }

    public function delete(PractitionerDocument $document): void
    {
        Storage::disk(self::DISK)->delete($document->path);
        $document->delete();
    }

    public function response(PractitionerDocument $document)
    {
        abort_unless(Storage::disk(self::DISK)->exists($document->path), 404);

        return Storage::disk(self::DISK)->response($document->path, $document->original_name, [
            'Content-Type' => $document->mime,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ], 'inline');
    }
}
