<?php

namespace App\Services;

use App\Models\DocumentRequest;
use App\Models\DocumentRequirement;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Everything the document request form needs: which types exist, what each one asks for, and which
 * of the resident's approved documents can be reused. One place builds it, so the Documents page
 * and the popup on the Services page always show the same form.
 */
class RequestFormData
{
    private const EDITABLE = ['pending', 'processing', 'needs_resubmission'];

    public function __construct(private DocumentFeeCalculator $fees) {}

    public function for(User $user): array
    {
        $requirements = Cache::remember(
            DocumentRequirement::CACHE_KEY,
            now()->addMinutes(5),
            fn () => DocumentRequirement::active()->orderBy('sort_order')->get(),
        );

        // For every "issued document" requirement: which of the resident's approved documents
        // could satisfy it, and whether one is already on its way.
        $linkable   = [];
        $inProgress = [];
        foreach ($requirements->where('kind', DocumentRequirement::KIND_ISSUED) as $r) {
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

        return [
            'groups' => [
                'barangay' => DocumentRequest::BARANGAY_TYPES,
                'city'     => DocumentRequest::CITY_TYPES,
            ],
            // Types where the business itself is the purpose: the form skips "What is it for?"
            'purposeless' => DocumentRequest::PURPOSELESS_TYPES,
            // Per type: the purposes a citizen picks from (with their fee) and the details asked for
            'purposes' => collect(DocumentRequest::TYPES)
                ->mapWithKeys(fn ($t) => [$t => collect($this->fees->purposes($t))
                    ->map(fn ($p, $k) => [
                        'key' => $k, 'label' => $p['label'], 'fee' => (float) $p['fee'], 'student' => (bool) ($p['student'] ?? false),
                    ])->values()->all()])
                ->filter(fn ($p) => $p !== [])->all(),
            'personalFields' => config('nagasync_documents.personal_info'),
            'requirements' => $requirements
                ->map(fn ($r) => $r->only([
                    'id', 'document_type', 'name', 'description', 'is_required',
                    'kind', 'satisfied_by_type', 'allow_upload_fallback', 'max_age_days', 'purpose_keys',
                ]))
                ->groupBy('document_type'),
            // (object) so an empty list reaches the browser as {} and not []
            'linkable'   => (object) $linkable,
            'inProgress' => (object) $inProgress,
        ];
    }
}