<?php

namespace App\Services;

use App\Models\DocumentRequest;
use App\Models\DocumentRequirement;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Everything the document request form needs: which types exist, what each one asks for,
 * which personal fields & IDs are already satisfied from the resident's verified registration
 * profile, and which of the resident's approved documents can be reused.
 */
class RequestFormData
{
    private const EDITABLE = ['pending', 'processing', 'needs_resubmission'];

    public function __construct(
        private DocumentFeeCalculator $fees,
        private DocumentProfileResolver $profileResolver,
    ) {}

    public function for(User $user): array
    {
        $requirements = Cache::remember(
            DocumentRequirement::CACHE_KEY,
            now()->addMinutes(5),
            fn () => DocumentRequirement::active()->orderBy('sort_order')->get(),
        );

        $linkable         = [];
        $inProgress       = [];
        $profileSatisfied = [];

        foreach ($requirements as $r) {
            if ($r->isSatisfiableByProfile($user)) {
                $profileSatisfied[$r->id] = $r->profile_source;
            }

            if ($r->kind === DocumentRequirement::KIND_ISSUED) {
                $linkable[$r->id] = DocumentRequest::usableFor($user->id, $r->satisfied_by_type, $r->max_age_days)
                    ->limit(5)->get()
                    ->map(fn ($d) => [
                        'id'              => $d->id,
                        'tracking_number' => $d->tracking_number,
                        'document_type'   => $d->document_type,
                        'issued_at'       => ($d->issued_at ?? $d->updated_at)?->toDateString(),
                    ])->values();

                $inProgress[$r->id] = $user->documentRequests()
                    ->where('document_type', $r->satisfied_by_type)
                    ->whereIn('status', self::EDITABLE)
                    ->latest('id')->first(['id', 'tracking_number', 'status']);
            }
        }

        $prefill = collect(DocumentRequest::TYPES)
            ->mapWithKeys(fn ($t) => [$t => $this->profileResolver->prefillFor($user, $t)])
            ->all();

        return [
            'groups' => [
                'barangay' => DocumentRequest::BARANGAY_TYPES,
                'city'     => DocumentRequest::CITY_TYPES,
            ],
            'purposeless' => DocumentRequest::PURPOSELESS_TYPES,
            'purposes' => collect(DocumentRequest::TYPES)
                ->mapWithKeys(fn ($t) => [$t => collect($this->fees->purposes($t))
                    ->map(fn ($p, $k) => [
                        'key' => $k, 'label' => $p['label'], 'fee' => (float) $p['fee'], 'student' => (bool) ($p['student'] ?? false),
                    ])->values()->all()])
                ->filter(fn ($p) => $p !== [])->all(),
            'personalFields' => config('nagasync_documents.personal_info'),
            'residentProfile' => [
                'verified'      => $user->isVerifiedResident(),
                'has_valid_id'  => $user->hasValidIdOnFile(),
                'valid_id_type' => $user->valid_id_type,
                'valid_id_name' => $user->valid_id_original_name,
                'has_id_photo'  => $user->hasIdPhotoOnFile(),
                'prefill'       => $prefill,
            ],
            'requirements' => $requirements
                ->map(fn ($r) => $r->only([
                    'id', 'document_type', 'name', 'description', 'is_required',
                    'kind', 'profile_source', 'satisfied_by_type', 'allow_upload_fallback', 'max_age_days', 'purpose_keys',
                ]))
                ->groupBy('document_type'),
            // (object) so an empty list reaches the browser as {} and not []
            'profileSatisfied' => (object) $profileSatisfied,
            'linkable'         => (object) $linkable,
            'inProgress'       => (object) $inProgress,
        ];
    }
}
