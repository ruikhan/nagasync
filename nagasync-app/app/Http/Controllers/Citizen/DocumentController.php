<?php

namespace App\Http\Controllers\Citizen;

use App\Http\Controllers\Controller;
use App\Models\AssistanceApplication;
use App\Models\DocumentRequest;
use App\Models\DocumentRequirement;
use App\Models\RequestAttachment;
use App\Services\DocumentFeeCalculator;
use App\Services\DocumentProfileResolver;
use App\Services\RequestFormData;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class DocumentController extends Controller
{
    private const FILE_RULES = ['file', 'mimes:jpg,jpeg,png,pdf', 'max:5120']; // 5 MB
    private const EDITABLE   = ['pending', 'processing', 'needs_resubmission'];

    public function index(Request $request, RequestFormData $form)
    {
        $user = $request->user();

        $docs = $user->documentRequests()
            ->with(['attachments.linkedDocument', 'attachments.requirement', 'endorsements'])
            ->latest()
            ->get()
            ->map(fn ($d) => $d->only([
                    'id', 'document_type', 'level', 'purpose', 'tracking_number', 'status',
                    'remarks', 'issued_at', 'created_at', 'updated_at', 'office', 'purpose_key', 'personal_info',
                    // City Hall fee assessment and counter release
                    'fee_total', 'fee_breakdown', 'released_at', 'official_receipt_no',
                ]) + [
                    'is_business_permit' => $d->isBusinessPermit(),
                    'endorsements'       => $d->endorsements->map(fn ($e) => [
                        'department'  => $e->department,
                        'status'      => $e->status,
                        'remarks'     => $e->remarks,
                        'reviewed_at' => $e->reviewed_at?->toDayDateTimeString(),
                    ])->values(),
                    'verify_url'  => in_array($d->status, ['approved', 'released'], true) ? $d->verificationUrl() : null,
                    'attachments' => $d->attachments->map(fn ($a) => [
                        'id'                      => $a->id,
                        'document_requirement_id' => $a->document_requirement_id,
                        'original_name'           => $a->original_name,
                        'review_status'           => $a->review_status,
                        'reviewer_remarks'        => $a->reviewer_remarks,
                        'from_profile'            => is_string($a->file_path) && str_starts_with($a->file_path, 'residents/'),
                        'linked'                  => $a->isLinked() ? [
                            'tracking_number' => $a->linkedDocument?->tracking_number,
                            'valid'           => $a->isStillValid($d->user_id),
                        ] : null,
                        'needs_action'            => $a->isReplaceable($d->user_id),
                    ])->values(),
                ]);

        $assistanceApps = AssistanceApplication::where('user_id', $user->id)
            ->with(['program:id,name,agency,module', 'attachments:id,assistance_application_id,document_label,original_name'])
            ->latest()
            ->get()
            ->map(fn (AssistanceApplication $a) => [
                'id'                      => $a->id,
                'tracking_number'         => $a->tracking_number,
                'program_name'            => $a->program?->name,
                'agency'                  => $a->program?->agency,
                'module'                  => $a->program?->module,
                'category'                => $a->category,
                'is_emergency'            => $a->is_emergency,
                'status'                  => $a->status,
                'beneficiary_name'        => $a->beneficiary_name,
                'student_lrn'             => $a->student_lrn,
                'education_level'         => $a->education_level,
                'school_name'             => $a->school_name,
                'grant_amount'            => $a->grant_amount !== null ? (float) $a->grant_amount : null,
                'payout_mode'             => $a->payout_mode,
                'release_schedule_status' => $a->release_schedule_status ?? 'tba',
                'release_announcement'    => $a->release_announcement,
                'landbank_card_last4'     => $a->landbank_card_last4,
                'partner_facility'        => $a->partner_facility,
                'disbursement_ref'        => $a->disbursement_ref,
                'remarks'                 => $a->remarks,
                'created_at'              => $a->created_at?->toIso8601String(),
                'created_display'         => $a->created_at?->toDayDateTimeString(),
                'verify_url'              => ($a->isApprovedForRelease() || $a->isReleased()) ? $a->verificationUrl() : null,
                'attachments'             => $a->attachments->map(fn ($f) => [
                    'id'    => $f->id,
                    'label' => $f->document_label,
                    'name'  => $f->original_name,
                ])->values(),
            ]);

        // ?type=Barangay Clearance opens the form on that document (links from elsewhere in the app)
        $type = $request->query('type');
        $tab = $request->query('tab') === 'assistance' ? 'assistance' : 'documents';

        return Inertia::render('Citizen/Documents/Index', $form->for($user) + [
            'documents'              => $docs,
            'assistanceApplications' => $assistanceApps,
            'initialTab'             => $tab,
            'preselect'              => is_string($type) && in_array($type, DocumentRequest::TYPES, true) ? $type : null,
            'convenienceFee'         => (float) config('nagasync.convenience_fee') / 100, // centavos -> pesos
        ]);
    }

    public function store(Request $request, DocumentFeeCalculator $fees, DocumentProfileResolver $resolver)
    {
        $user = $request->user();

        $type     = is_string($request->input('document_type')) ? $request->input('document_type') : '';
        $purposes = $fees->purposes($type);
        $fields   = $resolver->fieldsFor($type);

        // Auto-fill personal_info from the citizen's verified registration profile so one-tap
        // requests don't need manual re-entry, while preserving explicit overrides.
        if ($type !== '') {
            $prefill = $resolver->prefillFor($user, $type);
            $submitted = is_array($request->input('personal_info')) ? $request->input('personal_info') : [];
            $merged = array_merge(
                $prefill,
                array_filter($submitted, fn ($v) => $v !== null && $v !== '')
            );
            if ($merged !== []) {
                $request->merge(['personal_info' => $merged]);
            }
        }

        $personalRules = [];
        foreach ($fields as $f) {
            $personalRules["personal_info.{$f['key']}"] = $this->personalRule($f);
        }

        $data = $request->validate([
            'document_type' => ['required', Rule::in(DocumentRequest::TYPES)],
            'purpose_key'   => $purposes ? ['required', Rule::in(array_keys($purposes))] : ['nullable'],
            'purpose'       => [
                Rule::requiredIf(! $purposes && ! in_array($type, DocumentRequest::PURPOSELESS_TYPES, true)),
                'nullable', 'string', 'max:255',
            ],
            'personal_info' => ['nullable', 'array'],
            ...$personalRules,
            'files'         => ['nullable', 'array'],
            'files.*'       => self::FILE_RULES,
            'links'         => ['nullable', 'array'],
            'links.*'       => ['nullable', 'integer'],
        ]);

        $purposeKey = $purposes ? $data['purpose_key'] : null;
        $data['purpose'] = $purposeKey
            ? $purposes[$purposeKey]['label']
            : (filled($data['purpose'] ?? null) ? $data['purpose'] : 'Business operation');

        // Keep only the declared fields, drop blanks
        $personalInfo = collect($fields)
            ->mapWithKeys(fn ($f) => [$f['key'] => data_get($data, "personal_info.{$f['key']}")])
            ->filter(fn ($v) => filled($v))->all();

        if (! $user->barangay_id) {
            return back()->withErrors(['document_type' => 'Set your barangay before requesting documents.']);
        }

        // One open City Hall request per document type
        if (in_array($data['document_type'], DocumentRequest::CITY_TYPES, true)
            && $user->documentRequests()
                ->where('document_type', $data['document_type'])
                ->whereIn('status', [...self::EDITABLE, 'approved'])
                ->exists()
        ) {
            return back()->withErrors([
                'document_type' => 'You already have an open request for this document. Check its status under My requests.',
            ]);
        }

        // Some documents can be obtained only once (RA 11261: First-Time Jobseeker)
        if (in_array($type, DocumentRequest::ONCE_ONLY, true)
            && $user->documentRequests()
                ->where('document_type', $type)
                ->whereIn('status', [...self::EDITABLE, 'approved', 'released'])
                ->exists()
        ) {
            return back()->withErrors([
                'document_type' => 'You already have this document. It can be obtained only once.',
            ]);
        }

        $requirements = DocumentRequirement::active()
            ->where('document_type', $data['document_type'])
            ->forPurpose($purposeKey)
            ->orderBy('sort_order')
            ->get();

        $errors      = [];
        $linked      = []; // requirement id => approved DocumentRequest to link
        $hasFile     = []; // requirement id => bool (file uploaded for this request)
        $fromProfile = []; // requirement id => profile_source ('valid_id' | 'id_photo')

        foreach ($requirements as $req) {
            $linkId = $request->input("links.{$req->id}");

            if ($req->isIssuedKind() && $linkId) {
                $doc = DocumentRequest::usableFor($user->id, $req->satisfied_by_type, $req->max_age_days)
                    ->whereKey($linkId)->first();

                if ($doc) {
                    $linked[$req->id] = $doc;
                } else {
                    $errors["files.{$req->id}"] = "That {$req->satisfied_by_type} can't be used (not yours, not approved, or too old).";
                }
            }

            $hasFile[$req->id] = $request->hasFile("files.{$req->id}")
                && (! $req->isIssuedKind() || $req->allow_upload_fallback);

            if ($hasFile[$req->id] && $req->isCameraKind() && ! $this->isImage($request->file("files.{$req->id}"))) {
                $errors["files.{$req->id}"] = 'Take the photo with your camera (JPG or PNG).';
            }

            if (! $hasFile[$req->id] && ! isset($linked[$req->id]) && $req->isSatisfiableByProfile($user)) {
                $fromProfile[$req->id] = $req->profile_source;
            }

            if ($req->is_required
                && ! isset($linked[$req->id])
                && ! $hasFile[$req->id]
                && ! isset($fromProfile[$req->id])
                && ! isset($errors["files.{$req->id}"])
            ) {
                $errors["files.{$req->id}"] = $req->isIssuedKind()
                    ? "Link your approved {$req->satisfied_by_type}" . ($req->allow_upload_fallback ? ' or upload a copy.' : '.')
                    : "{$req->name} is required.";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $storedPaths = [];

        try {
            $doc = DB::transaction(function () use (
                $user, $data, $requirements, $linked, $hasFile, $fromProfile,
                $request, $fees, $resolver, $purposeKey, $personalInfo, &$storedPaths
            ) {
                $doc = $user->documentRequests()->create(
                    Arr::only($data, ['document_type', 'purpose']) + [
                        'purpose_key'     => $purposeKey,
                        'personal_info'   => $personalInfo ?: null,
                        'barangay_id'     => $user->barangay_id,
                        'tracking_number' => DocumentRequest::generateTrackingNumber(),
                    ]
                );

                $resolver->syncBlankOptionalFields($user, $personalInfo);

                if (! $fees->needsDeclaredAmount($doc->document_type)) {
                    $fee = $fees->compute($doc);
                    $doc->update(['fee_total' => $fee['total'], 'fee_breakdown' => $fee, 'fee_computed_at' => now()]);
                }

                foreach ($requirements as $req) {
                    if (isset($linked[$req->id])) {
                        $doc->attachments()->create([
                            'document_requirement_id'    => $req->id,
                            'linked_document_request_id' => $linked[$req->id]->id,
                            'review_status'              => 'verified',
                            'reviewed_at'                => now(),
                        ]);
                    } elseif ($hasFile[$req->id]) {
                        $file = $request->file("files.{$req->id}");
                        $path = $file->store("requirements/{$doc->id}", 'local');
                        $storedPaths[] = $path;

                        $doc->attachments()->create([
                            'document_requirement_id' => $req->id,
                            'file_path'               => $path,
                            'original_name'           => $file->getClientOriginalName(),
                            'mime_type'               => $file->getMimeType(),
                            'size'                    => $file->getSize(),
                        ]);

                        // Save first-time 1x1 photo back to the user profile so subsequent requests are 1-tap
                        if ($req->profile_source === DocumentRequirement::PROFILE_ID_PHOTO && ! $user->hasIdPhotoOnFile()) {
                            $profilePhotoPath = "residents/{$user->id}/photo-" . basename($path);
                            Storage::disk('local')->copy($path, $profilePhotoPath);
                            $storedPaths[] = $profilePhotoPath;

                            $user->forceFill([
                                'id_photo_path'          => $profilePhotoPath,
                                'id_photo_original_name' => $file->getClientOriginalName(),
                                'id_photo_mime_type'     => $file->getMimeType(),
                                'id_photo_size'          => $file->getSize(),
                            ])->save();
                        }
                    } elseif (isset($fromProfile[$req->id])) {
                        $this->attachFromProfile($doc, $req, $user, $fromProfile[$req->id]);
                    }
                }

                return $doc;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storedPaths);
            throw $e;
        }

        return back()
            ->with('success', "Request submitted. Your tracking number is {$doc->tracking_number}. Staff will review your request.")
            ->with('tracking_number', $doc->tracking_number);
    }

    /**
     * Citizen uploads (or replaces) one requirement on their own request.
     */
    public function resubmit(Request $request, DocumentRequest $documentRequest, DocumentRequirement $requirement)
    {
        $this->authorizeEdit($request, $documentRequest, $requirement);

        abort_if($requirement->isIssuedKind() && ! $requirement->allow_upload_fallback, 422);

        $request->validate(['file' => array_merge(['required'], self::FILE_RULES)]);

        if ($requirement->isCameraKind() && ! $this->isImage($request->file('file'))) {
            throw ValidationException::withMessages(['file' => 'Take the photo with your camera (JPG or PNG).']);
        }

        $existing = $documentRequest->attachments()
            ->where('document_requirement_id', $requirement->id)
            ->first();

        abort_if($existing && ! $existing->isReplaceable($documentRequest->user_id), 422);

        $file    = $request->file('file');
        $newPath = $file->store("requirements/{$documentRequest->id}", 'local');

        $fields = [
            'linked_document_request_id' => null,
            'file_path'        => $newPath,
            'original_name'    => $file->getClientOriginalName(),
            'mime_type'        => $file->getMimeType(),
            'size'             => $file->getSize(),
            'review_status'    => 'pending',
            'reviewer_remarks' => null,
            'reviewed_by'      => null,
            'reviewed_at'      => null,
        ];

        $this->saveAttachment($documentRequest, $requirement, $existing, $fields);
        $this->reopenIfClear($documentRequest);

        return back()->with('success', 'Document submitted for review.');
    }

    /** Citizen links one of their approved documents to a requirement on their own request. */
    public function link(Request $request, DocumentRequest $documentRequest, DocumentRequirement $requirement)
    {
        $this->authorizeEdit($request, $documentRequest, $requirement);
        abort_unless($requirement->isIssuedKind(), 404);

        $data = $request->validate(['document_id' => ['required', 'integer']]);

        $linked = DocumentRequest::usableFor($request->user()->id, $requirement->satisfied_by_type, $requirement->max_age_days)
            ->whereKey($data['document_id'])->first();

        if (! $linked) {
            throw ValidationException::withMessages([
                'document_id' => "That {$requirement->satisfied_by_type} can't be used (not yours, not approved, or too old).",
            ]);
        }

        $existing = $documentRequest->attachments()
            ->where('document_requirement_id', $requirement->id)
            ->first();

        abort_if($existing && ! $existing->isReplaceable($documentRequest->user_id), 422);

        $this->saveAttachment($documentRequest, $requirement, $existing, [
            'linked_document_request_id' => $linked->id,
            'file_path'        => null,
            'original_name'    => null,
            'mime_type'        => null,
            'size'             => null,
            'review_status'    => 'verified',
            'reviewer_remarks' => null,
            'reviewed_by'      => null,
            'reviewed_at'      => now(),
        ]);
        $this->reopenIfClear($documentRequest);

        return back()->with('success', "{$requirement->satisfied_by_type} linked.");
    }

    public function qr(Request $request, DocumentRequest $documentRequest)
    {
        abort_unless($documentRequest->user_id === $request->user()->id, 403);
        abort_unless(in_array($documentRequest->status, ['approved', 'released'], true), 404);

        $url = $documentRequest->verificationUrl();
        $svg = Cache::remember('qr:' . md5($url), now()->addDay(), fn () =>
            (string) QrCode::format('svg')->size(220)->margin(1)->generate($url));

        $headers = [
            'Content-Type'  => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=86400',
        ];
        if ($request->boolean('download')) {
            $headers['Content-Disposition'] = 'attachment; filename="' . $documentRequest->tracking_number . '-qr.svg"';
        }

        return response($svg, 200, $headers);
    }

    // ---- helpers ---------------------------------------------------------

    private function attachFromProfile(DocumentRequest $doc, DocumentRequirement $req, $user, string $source): void
    {
        $isPhoto = $source === DocumentRequirement::PROFILE_ID_PHOTO;

        $doc->attachments()->create([
            'document_requirement_id' => $req->id,
            'file_path'               => $isPhoto ? $user->id_photo_path : $user->valid_id_path,
            'original_name'           => $isPhoto
                ? ($user->id_photo_original_name ?? 'Registered 1x1 Photo')
                : ($user->valid_id_original_name ?? ($user->valid_id_type ? "Verified {$user->valid_id_type}" : 'Registered Valid ID')),
            'mime_type'               => $isPhoto ? $user->id_photo_mime_type : $user->valid_id_mime_type,
            'size'                    => $isPhoto ? $user->id_photo_size : $user->valid_id_size,
            'review_status'           => 'verified',
            'reviewed_by'             => $user->resident_verified_by,
            'reviewed_at'             => $user->resident_verified_at ?? now(),
        ]);
    }

    /** Validation rules for one personal-info field (see config/nagasync_documents.php). */
    private function personalRule(array $f): array
    {
        return array_merge(
            [($f['required'] ?? false) ? 'required' : 'nullable'],
            match ($f['type'] ?? 'text') {
                'date'   => ['date', 'before_or_equal:today'],
                'number' => ['numeric', 'min:0', 'max:100000000'],
                'select' => [Rule::in($f['options'] ?? [])],
                default  => ['string', 'max:150'],
            }
        );
    }

    private function isImage(?\Illuminate\Http\UploadedFile $file): bool
    {
        return $file !== null && in_array($file->getMimeType(), ['image/jpeg', 'image/png'], true);
    }

    private function authorizeEdit(Request $request, DocumentRequest $doc, DocumentRequirement $requirement): void
    {
        abort_unless($doc->user_id === $request->user()->id, 403);
        abort_unless(in_array($doc->status, self::EDITABLE, true), 422);
        abort_unless(
            $requirement->is_active && $requirement->document_type === $doc->document_type,
            404
        );
    }

    /** Create or replace the attachment row, removing a replaced per-request file (never a shared profile file). */
    private function saveAttachment(DocumentRequest $doc, DocumentRequirement $requirement, ?RequestAttachment $existing, array $fields): void
    {
        if ($existing) {
            $oldPath = $existing->file_path;
            $existing->update($fields);

            if ($oldPath && $oldPath !== ($fields['file_path'] ?? null) && str_starts_with($oldPath, 'requirements/')) {
                Storage::disk('local')->delete($oldPath);
            }
        } else {
            $doc->attachments()->create($fields + ['document_requirement_id' => $requirement->id]);
        }
    }

    /** Back to the staff queue once nothing is left rejected or invalid. */
    private function reopenIfClear(DocumentRequest $doc): void
    {
        if ($doc->status !== 'needs_resubmission') {
            return;
        }

        $stillBroken = $doc->attachments()->with(['linkedDocument', 'requirement'])->get()
            ->contains(fn ($a) => $a->isReplaceable($doc->user_id));

        if (! $stillBroken) {
            $doc->update(['status' => 'pending']);
        }
    }
}
