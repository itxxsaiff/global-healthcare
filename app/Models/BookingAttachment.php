<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A report or file the patient attached to their booking request. Private disk only. */
class BookingAttachment extends Model
{
    protected $fillable = ['path', 'original_name', 'mime', 'size_bytes'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function sizeLabel(): string
    {
        return $this->size_bytes >= 1048576 ? round($this->size_bytes / 1048576, 1).' MB' : max(1, round($this->size_bytes / 1024)).' KB';
    }
}
