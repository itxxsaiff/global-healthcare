<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Specialty extends Model
{
    /**
     * Not doctors, so no PMDC licence: the licence number, licensing body and licence
     * certificate are optional for these (they may add PPA / PNDS membership instead).
     */
    public const NO_LICENCE_SLUGS = ['clinical-psychologists-counselors', 'dietitians-clinical-nutritionists', 'speech-occupational-therapists'];

    protected $fillable = ['parent_id', 'name', 'slug', 'practitioner_label', 'summary', 'icon', 'requires_licence', 'sort', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'requires_licence' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort')->orderBy('name');
    }

    public function conditions(): BelongsToMany
    {
        return $this->belongsToMany(Condition::class);
    }

    public function practitioners(): HasMany
    {
        return $this->hasMany(PractitionerProfile::class, 'primary_specialty_id');
    }

    public function scopeTopLevel(Builder $query): void
    {
        $query->whereNull('parent_id')->where('is_active', true)->orderBy('sort');
    }

    /**
     * Top-level specialties with their children, used across forms and nav.
     * Memoised per request (Laravel 13 refuses to unserialize models from cache by default).
     */
    public static function tree()
    {
        return once(fn () => self::topLevel()
            ->with(['children' => fn ($q) => $q->where('is_active', true)])
            ->get());
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
