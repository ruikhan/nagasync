<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ReviewAccess;
use App\Models\DocumentRequest;
use App\Models\DocumentRequirement;
use App\Models\RequestAttachment;
use App\Services\DocumentProfileResolver;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Staff/admin review of the requirements attached to a request.
 * Automatically surfaces the exact personal information required for the request's
 * document type from the citizen's snapshot and verified profile.
 */
class RequirementReviewController extends Controller
{
    private const OPEN = ['pending', 'processing', 'needs_resubmission'];

    public function show(Request $request, DocumentRequest $documentRequest, DocumentProfileResolver $resolver)
    {
        $this->authorizeReview($request, $documentRequest);

        $documentRequest->load([
            'user.barangay:id,name',
            'user.verifier:id,name',
            'barangay:id,name',
            'attachments.reviewer:id,name',
            'attachments.linkedDocument',
            'attachments.requirement',
            'endorsements.reviewer:id,name',
        ]);

        $requirements = DocumentRequirement::active()
            ->where('document_type', $documentRequest->document_type)
            ->forPurpose($documentRequest->purpose_key)
            ->orderBy('sort_order')
            ->get();

        $byRequirement = $documentRequest->attachments->keyBy('document_requirement_id');

        $actor                = $request->user();
        $canManage            = ReviewAccess::canDecideRequest($actor, $documentRequest);
        $feeMissing           = ! $documentRequest->feeAssessed();
        $endorsementsComplete = $documentRequest->endorsementsComplete();

        $endorsements = $documentRequest->endorsements
            ->sortBy(fn ($e) => array_search($e->department, \App\Models\BusinessEndorsement::DEPARTMENTS, true))
            ->map(fn ($e) => [
                'id'          => $e->id,
                'department'  => $e->department,
                'status'      => $e->status,
                'remarks'     => $e->remarks,
                'reviewed_by' => $e->reviewer?->name,
                'reviewed_at' => $e->reviewed_at?->toDayDateTimeString(),
                'can_act'     => in_array($documentRequest->status, self::OPEN, true) && (
                    $actor->role === 'admin'
                    || ($actor->role === 'city_staff' && ($actor->office === null || $actor->office === $e->department))
                ),
            ])->values();

        return Inertia::render('Staff/Documents/Review', [
            'request' => $documentRequest->only([
                    'id', 'document_type', 'level', 'purpose', 'tracking_number', 'status', 'remarks', 'created_at',
                    'fee_total', 'fee_breakdown', 'office', 'purpose_key', 'personal_info',
                ]) + [
                    'citizen'            => $documentRequest->user?->name,
                    'barangay'           => $documentRequest->barangay?->name,
                    'is_business_permit' => $documentRequest->isBusinessPermit(),
                ],
            'resident'               => $resolver->residentSummary($documentRequest->user, true),
            'required_personal_info' => $resolver->resolveRequiredForRequest($documentRequest),
            'items'                  => $requirements->map(function ($req) use ($byRequirement, $documentRequest) {
                $a = $byRequirement->get($req->id);

                return [
                    'requirement_id' => $req->id,
                    'name'           => $req->name,
                    'description'    => $req->description,
                    'is_required'    => $req->is_required,
                    'kind'           => $req->kind,
                    'profile_source' => $req->profile_source,
                    'attachment'     => $a ? [
                        'id'            => $a->id,
                        'original_name' => $a->original_name,
                        'mime_type'     => $a->mime_type,
                        'review_status' => $a->review_status,
                        'remarks'       => $a->reviewer_remarks,
                        'reviewed_by'   => $a->reviewer?->name,
                        'reviewed_at'   => $a->reviewed_at,
                        'from_profile'  => is_string($a->file_path) && str_starts_with($a->file_path, 'residents/'),
                        'linked'        => $a->isLinked() ? [
                            'tracking_number' => $a->linkedDocument?->tracking_number,
                            'document_type'   => $a->linkedDocument?->document_type,
                            'status'          => $a->linkedDocument?->status,
                            'valid'           => $a->isStillValid($documentRequest->user_id),
                            'verify_url'      => $a->linkedDocument?->verificationUrl(),
                        ] : null,
                    ] : null,
                ];
            })->values(),
            'endorsements'          => $endorsements,
            'endorsements_complete' => $endorsementsComplete,
            'can_manage_request'    => $canManage,
            'can_approve'           => $canManage
                && $documentRequest->requirementsComplete()
                && $endorsementsComplete
                && ! $feeMissing
                && in_array('approved', DocumentRequest::TRANSITIONS[$documentRequest->status] ?? [], true),
            'needs_fee'   => $feeMissing && in_array($documentRequest->status, self::OPEN, true),
            'missing'     => $documentRequest->missingRequirements()->pluck('name')->values(),
        ]);
    }

    public function verify(Request $request, RequestAttachment $attachment)
    {
        $doc = $attachment->documentRequest;
        abort_unless(ReviewAccess::canDecideRequest($request->user(), $doc), 403);
        $this->ensureReviewable($doc);

        $attachment->update([
            'review_status'    => 'verified',
            'reviewer_remarks' => null,
            'reviewed_by'      => $request->user()->id,
            'reviewed_at'      => now(),
        ]);

        $this->markProcessing($doc, $request);

        return back()->with('success', 'Document verified.');
    }

    public function reject(Request $request, RequestAttachment $attachment)
    {
        $doc = $attachment->documentRequest;
        abort_unless(ReviewAccess::canDecideRequest($request->user(), $doc), 403);
        $this->ensureReviewable($doc);

        $data = $request->validate([
            'remarks' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $attachment->update([
            'review_status'    => 'rejected',
            'reviewer_remarks' => $data['remarks'],
            'reviewed_by'      => $request->user()->id,
            'reviewed_at'      => now(),
        ]);

        $this->moveTo($doc, 'needs_resubmission', $request, 'A required document needs to be re-submitted.');

        return back()->with('success', 'Document rejected. The citizen has been asked to re-submit.');
    }

    /** ReviewAccess is level-aware: barangay staff cannot touch City Hall requests, and vice versa. */
    private function authorizeReview(Request $request, DocumentRequest $doc): void
    {
        abort_unless(ReviewAccess::canReview($request->user(), $doc), 403);
    }

    /** Finalised requests can no longer have their documents re-reviewed. */
    private function ensureReviewable(DocumentRequest $doc): void
    {
        if (! in_array($doc->status, self::OPEN, true)) {
            throw ValidationException::withMessages([
                'status' => 'This request is already finalised and can no longer be reviewed.',
            ]);
        }
    }

    private function markProcessing(DocumentRequest $doc, Request $request): void
    {
        if ($doc->status === 'pending') {
            $this->moveTo($doc, 'processing', $request);
        }
    }

    private function moveTo(DocumentRequest $doc, string $status, Request $request, ?string $remarks = null): void
    {
        if ($doc->status === $status) {
            return;
        }

        if (! in_array($status, DocumentRequest::TRANSITIONS[$doc->status] ?? [], true)) {
            return;
        }

        $doc->update(array_filter([
            'status'       => $status,
            'processed_by' => $request->user()->id,
            'remarks'      => $remarks,
        ], fn ($v) => $v !== null));
    }
}
