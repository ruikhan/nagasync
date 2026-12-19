<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class DocumentRequirement extends Model
{
    public const CACHE_KEY = 'nagasync:active_document_requirements';
    public const KIND_UPLOAD = 'upload';
    public const KIND_ISSUED = 'issued_document';
    public const KIND_CAMERA = 'camera'; // live photo taken in the browser, no file picker

    public const PROFILE_VALID_ID = 'valid_id';
    public const PROFILE_ID_PHOTO = 'id_photo';

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    protected $fillable = [
        'document_type', 'name', 'description', 'kind', 'profile_source', 'satisfied_by_type',
        'allow_upload_fallback', 'max_age_days', 'is_required', 'is_active', 'sort_order', 'purpose_keys',
    ];

    protected $casts = [
        'is_required'           => 'boolean',
        'is_active'             => 'boolean',
        'allow_upload_fallback' => 'boolean',
        'purpose_keys'          => 'array',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeRequired($query)
    {
        return $query->where('is_required', true);
    }

    /** No purpose list = applies to every purpose; otherwise the chosen purpose must be listed. */
    public function scopeForPurpose($query, ?string $purposeKey)
    {
        return $query->where(function ($w) use ($purposeKey) {
            $w->whereNull('purpose_keys');

            if ($purposeKey) {
                $w->orWhereJsonContains('purpose_keys', $purposeKey);
            }
        });
    }

    public function isCameraKind(): bool
    {
        return $this->kind === self::KIND_CAMERA;
    }

    public function isIssuedKind(): bool
    {
        return $this->kind === self::KIND_ISSUED;
    }

    /** True when the verified resident already has this asset saved from registration/profile. */
    public function isSatisfiableByProfile(User $user): bool
    {
        return $this->profile_source !== null
            && $user->isVerifiedResident()
            && $user->hasProfileAsset($this->profile_source);
    }

    public function attachments()
    {
        return $this->hasMany(RequestAttachment::class);
    }
}
