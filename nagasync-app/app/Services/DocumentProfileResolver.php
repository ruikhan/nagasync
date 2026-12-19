<?php

namespace App\Services;

use App\Models\DocumentRequest;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Resolves personal information fields between a resident's saved registration profile
 * and each certificate/permit's declared requirements (config/nagasync_documents.php).
 */
class DocumentProfileResolver
{
    /** Optional fields that can be remembered back to the user profile on first request. */
    private const CACHEABLE_OPTIONAL_FIELDS = ['household_members', 'monthly_income', 'occupation'];

    /** @return list<array{key: string, label: string, type: string, required: bool, options: array}> */
    public function fieldsFor(string $documentType): array
    {
        return config('nagasync_documents.personal_info')[$documentType] ?? [];
    }

    /**
     * Build prefill values for a specific document type from the resident's saved profile.
     * Business Clearance also checks the user's latest registered business listing.
     */
    public function prefillFor(User $user, string $documentType): array
    {
        $fields = $this->fieldsFor($documentType);
        if ($fields === []) {
            return [];
        }

        $profile = $user->profilePersonalInfo();

        if (in_array($documentType, ['Business Clearance', 'Business Permit (New)', 'Business Permit (Renewal)'], true)) {
            $biz = $user->businesses()->latest('id')->first(['name', 'address', 'category']);
            if ($biz) {
                $profile += array_filter([
                    'business_name'    => $biz->name,
                    'business_address' => $biz->address,
                    'business_nature'  => $biz->category ? ucfirst($biz->category) : null,
                ]);
            }
        }

        $out = [];
        foreach ($fields as $f) {
            $key = $f['key'];
            if (array_key_exists($key, $profile) && $profile[$key] !== null && $profile[$key] !== '') {
                $out[$key] = $profile[$key];
            }
        }

        return $out;
    }

    /**
     * Structured field list for staff review: shows the exact personal info required for
     * $doc->document_type, its formatted value, and whether it matches the resident's profile.
     *
     * @return list<array<string, mixed>>
     */
    public function resolveRequiredForRequest(DocumentRequest $doc): array
    {
        $fields = $this->fieldsFor($doc->document_type);
        $rawRequest = $doc->personal_info ?? [];
        $profile = $doc->user ? $doc->user->profilePersonalInfo() : [];

        $rows = [];
        $seenKeys = [];

        foreach ($fields as $f) {
            $key = $f['key'];
            $seenKeys[$key] = true;

            $reqVal = data_get($rawRequest, $key);
            $profVal = data_get($profile, $key);
            $hasReq = $reqVal !== null && $reqVal !== '';
            $hasProf = $profVal !== null && $profVal !== '';

            $value = $hasReq ? $reqVal : ($hasProf ? $profVal : null);
            $source = $hasReq ? 'request' : ($hasProf ? 'profile' : 'missing');

            $matchesProfile = null;
            if ($hasReq && $hasProf) {
                $matchesProfile = $this->valuesMatch($f['type'] ?? 'text', $reqVal, $profVal);
            }

            $rows[] = [
                'key'             => $key,
                'label'           => $f['label'],
                'type'            => $f['type'] ?? 'text',
                'required'        => (bool) ($f['required'] ?? false),
                'value'           => $value,
                'display_value'   => $this->formatValue($key, $f['type'] ?? 'text', $value),
                'source'          => $source,
                'profile_value'   => $hasProf ? $this->formatValue($key, $f['type'] ?? 'text', $profVal) : null,
                'matches_profile' => $matchesProfile,
            ];
        }

        // Preserve any extra legacy keys stored on older requests
        foreach ($rawRequest as $k => $v) {
            if (isset($seenKeys[$k]) || $v === null || $v === '') {
                continue;
            }
            $rows[] = [
                'key'             => $k,
                'label'           => ucfirst(str_replace('_', ' ', (string) $k)),
                'type'            => 'text',
                'required'        => false,
                'value'           => $v,
                'display_value'   => (string) $v,
                'source'          => 'request',
                'profile_value'   => null,
                'matches_profile' => null,
            ];
        }

        return $rows;
    }

    /**
     * Fill blank optional profile attributes when a citizen provides them on a request
     * so future requests of the same type (e.g. Certificate of Indigency) are one-tap too.
     */
    public function syncBlankOptionalFields(User $user, array $personalInfo): void
    {
        $updates = [];

        foreach (self::CACHEABLE_OPTIONAL_FIELDS as $key) {
            if (($user->{$key} === null || $user->{$key} === '') && isset($personalInfo[$key]) && $personalInfo[$key] !== '') {
                $updates[$key] = $personalInfo[$key];
            }
        }

        if ($updates !== []) {
            $user->forceFill($updates)->save();
        }
    }

    /**
     * Consistent resident profile summary used by verification and document review screens.
     */
    public function residentSummary(?User $user, bool $includeFileUrls = false): ?array
    {
        if (! $user) {
            return null;
        }

        $user->loadMissing(['barangay:id,name', 'verifier:id,name']);

        return [
            'id'                     => $user->id,
            'name'                   => $user->name,
            'email'                  => $user->email,
            'phone'                  => $user->phone,
            'barangay'               => $user->barangay?->name,
            'registered'             => $user->created_at?->toFormattedDateString(),
            'registered_human'       => $user->created_at?->diffForHumans(),
            'verified'               => $user->resident_verified_at !== null,
            'verified_at'            => $user->resident_verified_at?->toFormattedDateString(),
            'verified_by'            => $user->verifier?->name,
            'rejection_remarks'      => $user->resident_rejection_remarks,
            'birth_date'             => $user->birth_date?->toDateString(),
            'birth_date_formatted'   => $user->birth_date?->format('F j, Y'),
            'civil_status'           => $user->civil_status,
            'address'                => $user->address,
            'years_of_residency'     => $user->years_of_residency,
            'household_members'      => $user->household_members,
            'monthly_income'         => $user->monthly_income !== null ? (float) $user->monthly_income : null,
            'monthly_income_formatted' => $user->monthly_income !== null ? '₱' . number_format((float) $user->monthly_income, 2) : null,
            'occupation'             => $user->occupation,
            'valid_id_type'          => $user->valid_id_type,
            'has_valid_id'           => $user->hasValidIdOnFile(),
            'valid_id_original_name' => $user->valid_id_original_name,
            'valid_id_mime_type'     => $user->valid_id_mime_type,
            'valid_id_url'           => $includeFileUrls && $user->hasValidIdOnFile() ? route('residents.valid-id', $user->id) : null,
            'has_id_photo'           => $user->hasIdPhotoOnFile(),
            'id_photo_mime_type'     => $user->id_photo_mime_type,
            'id_photo_url'           => $includeFileUrls && $user->hasIdPhotoOnFile() ? route('residents.id-photo', $user->id) : null,
        ];
    }

    public function formatValue(string $key, string $type, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($type === 'date') {
            try {
                return Carbon::parse((string) $value)->format('F j, Y');
            } catch (\Throwable) {
                return (string) $value;
            }
        }

        if (in_array($key, ['monthly_income', 'declared_capital'], true) && is_numeric($value)) {
            return '₱' . number_format((float) $value, 2);
        }

        if ($key === 'years_of_residency' && is_numeric($value)) {
            $years = (int) $value;

            return $years . ' ' . ($years === 1 ? 'year' : 'years');
        }

        return (string) $value;
    }

    private function valuesMatch(string $type, mixed $a, mixed $b): bool
    {
        if ($type === 'number' && is_numeric($a) && is_numeric($b)) {
            return abs((float) $a - (float) $b) < 0.01;
        }

        return mb_strtolower(trim((string) $a)) === mb_strtolower(trim((string) $b));
    }
}
