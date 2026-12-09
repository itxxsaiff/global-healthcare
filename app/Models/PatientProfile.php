<?php

namespace App\Models;

use App\Enums\Gender;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientProfile extends Model
{
    protected $fillable = ['gender', 'date_of_birth', 'birth_year', 'phone', 'country_id'];

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'date_of_birth' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** From the date of birth (older accounts) or the optional age given at sign-up. */
    public function age(): ?int
    {
        return $this->date_of_birth?->age ?? ($this->birth_year ? now()->year - $this->birth_year : null);
    }
}
