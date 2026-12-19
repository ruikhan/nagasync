<?php

namespace App\Http\Controllers\Citizen;

use App\Http\Controllers\Controller;
use App\Models\AssistanceApplication;
use App\Models\AssistanceAttachment;
use App\Models\AssistanceProgram;
use App\Models\DocumentRequest;
use App\Services\AssistanceEligibilityService;
use Database\Seeders\AssistanceProgramSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AssistanceController extends Controller
{
    public function index(Request $request, AssistanceEligibilityService $eligibility): Response
    {
        $user = $request->user();
        $household = $eligibility->resolveHousehold($user);
        $household?->load('members:id,household_id,full_name,relationship,student_lrn,sector_flags');

        if (! AssistanceProgram::where('is_active', true)->exists()) {
            app(AssistanceProgramSeeder::class)->run();
        }

        $programs = AssistanceProgram::where('is_active', true)
            ->orderBy('module')
            ->orderBy('id')
            ->get()
            ->map(fn (AssistanceProgram $p) => [
                'id'                      => $p->id,
                'code'                    => $p->code,
                'name'                    => $p->name,
                'module'                  => $p->module,
                'agency'                  => $p->agency,
                'tier_scope'              => $p->tier_scope,
                'term'                    => $p->term,
                'eligible_levels'         => $p->eligible_levels ?? [],
                'grant_tiers'             => $p->grant_tiers ?? [],
                'required_documents'      => $this->normalizeEducationalDocs($p->module, $p->required_documents ?? []),
                'household_cap'           => $p->household_cap,
                'requires_4ps'            => $p->requires_4ps,
                'excludes_national_grant' => $p->excludes_national_grant,
            ]);

        $applications = AssistanceApplication::where('user_id', $user->id)
            ->with(['program:id,name,agency,module,required_documents,grant_tiers,household_cap', 'indigencyDocument:id,document_type,tracking_number', 'attachments:id,assistance_application_id,document_label,original_name'])
            ->latest()
            ->get()
            ->map(fn (AssistanceApplication $a) => [
                'id'                      => $a->id,
                'assistance_program_id'   => $a->assistance_program_id,
                'tracking_number'         => $a->tracking_number,
                'program_name'            => $a->program?->name,
                'agency'                  => $a->program?->agency,
                'module'                  => $a->program?->module,
                'required_documents'      => $this->normalizeEducationalDocs($a->program?->module, $a->program?->required_documents ?? []),
                'indigency_tracking'      => $a->indigencyDocument?->tracking_number,
                'indigency_doc_type'      => $a->indigencyDocument?->document_type,
                'category'                => $a->category,
                'is_emergency'            => $a->is_emergency,
                'status'                  => $a->status,
                'beneficiary_name'        => $a->beneficiary_name,
                'student_lrn'             => $a->student_lrn,
                'education_level'         => $a->education_level,
                'school_name'             => $a->school_name,
                'has_other_national_grant'=> (bool) $a->has_other_national_grant,
                'supporting_notes'        => $a->supporting_notes,
                'grant_amount'            => $a->grant_amount !== null ? (float) $a->grant_amount : null,
                'payout_mode'             => $a->payout_mode,
                'release_schedule_status' => $a->release_schedule_status ?? 'tba',
                'release_announcement'    => $a->release_announcement,
                'landbank_card_last4'     => $a->landbank_card_last4,
                'partner_facility'        => $a->partner_facility,
                'disbursement_ref'        => $a->disbursement_ref,
                'remarks'                 => $a->remarks,
                'created_at'              => $a->created_at->toDayDateTimeString(),
                'verify_url'              => ($a->isApprovedForRelease() || $a->isReleased()) ? $a->verificationUrl() : null,
                'attachments'             => $a->attachments->map(fn ($f) => [
                    'id'    => $f->id,
                    'label' => $f->document_label,
                    'name'  => $f->original_name,
                ])->values(),
            ]);

        $usableResidencyCert = DocumentRequest::usableFor($user->id, 'Certificate of Indigency', 90)->first()
            ?? DocumentRequest::usableFor($user->id, 'Certificate of Residency', 180)->first();

        return Inertia::render('Citizen/Assistance/Index', [
            'programs'            => $programs,
            'applications'        => $applications,
            'usableResidencyCert' => $usableResidencyCert ? [
                'id'              => $usableResidencyCert->id,
                'document_type'   => $usableResidencyCert->document_type,
                'tracking_number' => $usableResidencyCert->tracking_number,
                'issued_at'       => $usableResidencyCert->issued_at?->toFormattedDateString(),
            ] : null,
            'household'           => $household ? [
                'id'             => $household->id,
                'household_code' => $household->household_code,
                'is_4ps'         => $household->is_4ps,
                'members'        => $household->members->map(fn ($m) => [
                    'id'           => $m->id,
                    'full_name'    => $m->full_name,
                    'relationship' => $m->relationship,
                    'student_lrn'  => $m->student_lrn,
                ])->values(),
            ] : null,
        ]);
    }

    public function store(Request $request, AssistanceEligibilityService $eligibility): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->barangay_id, 422, 'Your account must belong to a barangay before applying.');

        $data = $request->validate([
            'assistance_program_id'    => ['required', 'exists:assistance_programs,id'],
            'category'                 => ['required', 'string', Rule::in(AssistanceApplication::CATEGORIES)],
            'beneficiary_name'         => ['required', 'string', 'max:255'],
            'student_lrn'              => ['nullable', 'string', 'max:20'],
            'education_level'          => ['nullable', 'string', Rule::in(AssistanceProgram::EDUCATION_LEVELS)],
            'school_name'              => ['nullable', 'string', 'max:255'],
            'has_other_national_grant' => ['nullable', 'boolean'],
            'is_emergency'             => ['nullable', 'boolean'],
            'payout_mode'              => ['nullable', 'string', Rule::in(AssistanceApplication::PAYOUT_MODES)],
            'landbank_card_last4'      => ['nullable', 'digits:4'],
            'supporting_notes'         => ['nullable', 'string', 'max:500'],
            'attachment_labels'        => ['nullable', 'array'],
            'attachment_labels.*'      => ['nullable', 'string', 'max:120'],
            'files'                    => ['nullable', 'array', 'max:6'],
            'files.*'                  => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $program = AssistanceProgram::findOrFail($data['assistance_program_id']);
        $household = $eligibility->resolveHousehold($user);

        $eligibility->validateEligibility($program, $user, $household, $data);

        $isAics = $program->module === 'aics';
        $is4ps = $program->module === '4ps';
        $isEmergency = $isAics && $request->boolean('is_emergency', true);

        $app = DB::transaction(function () use ($data, $program, $user, $household, $isEmergency, $is4ps, $request) {
            $app = AssistanceApplication::create([
                'tracking_number'          => AssistanceApplication::generateTrackingNumber(),
                'assistance_program_id'    => $program->id,
                'user_id'                  => $user->id,
                'household_id'             => $household?->id,
                'barangay_id'              => $user->barangay_id,
                'category'                 => match ($program->module) {
                    'educational' => 'educational',
                    '4ps'         => '4ps',
                    default       => $data['category'],
                },
                'is_emergency'             => $isEmergency,
                'sla_due_at'               => $isEmergency ? now()->addHours(4) : null,
                'status'                   => 'submitted',
                'beneficiary_name'         => trim($data['beneficiary_name']),
                'student_lrn'              => filled($data['student_lrn'] ?? null) ? trim($data['student_lrn']) : null,
                'education_level'          => in_array($program->module, ['educational', '4ps'], true) ? ($data['education_level'] ?? null) : null,
                'school_name'              => filled($data['school_name'] ?? null) ? trim($data['school_name']) : null,
                'has_other_national_grant' => (bool) ($data['has_other_national_grant'] ?? false),
                'supporting_notes'         => $data['supporting_notes'] ?? null,
                'grant_amount'             => $program->defaultGrantFor($data['education_level'] ?? null),
                'payout_mode'              => $is4ps ? ($data['payout_mode'] ?? 'landbank_atm') : ($data['payout_mode'] ?? 'cash'),
                'release_schedule_status'  => 'tba',
                'release_announcement'     => $is4ps ? 'To be updated / announced for releasing of money' : null,
                'landbank_card_last4'      => $data['landbank_card_last4'] ?? null,
            ]);

            foreach ($request->file('files', []) as $i => $file) {
                $path = $file->store("assistance/{$app->id}", 'local');
                AssistanceAttachment::create([
                    'assistance_application_id' => $app->id,
                    'document_label'            => $data['attachment_labels'][$i] ?? 'Supporting Document',
                    'file_path'                 => $path,
                    'original_name'             => $file->getClientOriginalName(),
                    'mime_type'                 => $file->getMimeType(),
                    'size'                      => $file->getSize(),
                ]);
            }

            return $app;
        });

        return back()->with('success', "Application {$app->tracking_number} submitted for barangay validation.");
    }

    /**
     * Phase 1 (Educational Assistance): Check program eligibility and submit School ID for staff verification.
     */
    public function checkEligibility(Request $request, AssistanceEligibilityService $eligibility): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->barangay_id, 422, 'Your account must belong to a barangay before applying.');

        $data = $request->validate([
            'assistance_program_id'    => ['required', 'exists:assistance_programs,id'],
            'beneficiary_name'         => ['required', 'string', 'max:255'],
            'student_lrn'              => ['required', 'string', 'max:20'],
            'education_level'          => ['required', 'string', Rule::in(AssistanceProgram::EDUCATION_LEVELS)],
            'school_name'              => ['required', 'string', 'max:255'],
            'has_other_national_grant' => ['nullable', 'boolean'],
            'supporting_notes'         => ['nullable', 'string', 'max:500'],
            'school_id'                => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ], [
            'school_id.required' => 'Please attach a clear photo or PDF of your School ID for eligibility verification.',
        ]);

        $program = AssistanceProgram::findOrFail($data['assistance_program_id']);
        abort_unless($program->module === 'educational', 422, 'Eligibility pre-screening applies to Educational Assistance programs.');

        $household = $eligibility->resolveHousehold($user);
        $eligibility->validateEligibility($program, $user, $household, $data);

        $app = DB::transaction(function () use ($data, $program, $user, $household, $request) {
            $app = AssistanceApplication::create([
                'tracking_number'          => AssistanceApplication::generateTrackingNumber(),
                'assistance_program_id'    => $program->id,
                'user_id'                  => $user->id,
                'household_id'             => $household?->id,
                'barangay_id'              => $user->barangay_id,
                'category'                 => 'educational',
                'is_emergency'             => false,
                'status'                   => 'eligibility_pending',
                'beneficiary_name'         => trim($data['beneficiary_name']),
                'student_lrn'              => trim($data['student_lrn']),
                'education_level'          => $data['education_level'],
                'school_name'              => trim($data['school_name']),
                'has_other_national_grant' => (bool) ($data['has_other_national_grant'] ?? false),
                'supporting_notes'         => filled($data['supporting_notes'] ?? null) ? trim($data['supporting_notes']) : null,
                'grant_amount'             => $program->defaultGrantFor($data['education_level']),
                'payout_mode'              => 'cash',
                'release_schedule_status'  => 'tba',
            ]);

            $file = $request->file('school_id');
            $path = $file->store("assistance/{$app->id}", 'local');
            AssistanceAttachment::create([
                'assistance_application_id' => $app->id,
                'document_label'            => 'School ID',
                'file_path'                 => $path,
                'original_name'             => $file->getClientOriginalName(),
                'mime_type'                 => $file->getMimeType(),
                'size'                      => $file->getSize(),
            ]);

            return $app;
        });

        return back()->with('success', "Eligibility check {$app->tracking_number} submitted with your School ID! Staff will review your eligibility before unlocking the requirements form.");
    }

    /**
     * Phase 3 (Educational Assistance): Citizen uploads required documents after staff eligibility approval.
     */
    public function submitRequirements(Request $request, AssistanceApplication $application): RedirectResponse
    {
        $user = $request->user();
        abort_unless((int) $application->user_id === (int) $user->id || $user->role === 'admin', 403);
        abort_unless(
            $application->status === 'eligibility_approved',
            422,
            'Staff must verify and approve your eligibility before you can submit requirements.'
        );

        $data = $request->validate([
            'supporting_notes'        => ['nullable', 'string', 'max:500'],
            'use_linked_cert'         => ['nullable', 'boolean'],
            'residency_indigency_cert'=> ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'attachment_labels'       => ['nullable', 'array'],
            'attachment_labels.*'     => ['nullable', 'string', 'max:120'],
            'files'                   => ['nullable', 'array', 'max:6'],
            'files.*'                 => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $usableCert = $request->boolean('use_linked_cert')
            ? (DocumentRequest::usableFor($user->id, 'Certificate of Indigency', 90)->first()
                ?? DocumentRequest::usableFor($user->id, 'Certificate of Residency', 180)->first())
            : null;

        if ($request->boolean('use_linked_cert') && ! $usableCert) {
            return back()->withErrors([
                'residency_indigency_cert' => 'No active Barangay Certificate of Residency / Indigency found. Please upload a copy.',
            ]);
        }

        if (! $request->hasFile('residency_indigency_cert') && ! $usableCert && ! $application->indigency_document_id) {
            return back()->withErrors([
                'residency_indigency_cert' => 'Certificate of Residency / Indigency is required. Upload a copy or link your verified Barangay certificate.',
            ]);
        }

        if (! $request->hasFile('residency_indigency_cert') && ! $usableCert && ! $request->hasFile('files')) {
            return back()->withErrors([
                'files' => 'Please attach your Certificate of Residency / Indigency and required documents before submitting.',
            ]);
        }

        DB::transaction(function () use ($application, $data, $request, $usableCert) {
            if ($request->hasFile('residency_indigency_cert')) {
                $certFile = $request->file('residency_indigency_cert');
                $certPath = $certFile->store("assistance/{$application->id}", 'local');
                AssistanceAttachment::create([
                    'assistance_application_id' => $application->id,
                    'document_label'            => 'Certificate of Residency / Indigency',
                    'file_path'                 => $certPath,
                    'original_name'             => $certFile->getClientOriginalName(),
                    'mime_type'                 => $certFile->getMimeType(),
                    'size'                      => $certFile->getSize(),
                ]);
            }

            foreach ($request->file('files', []) as $i => $file) {
                $path = $file->store("assistance/{$application->id}", 'local');
                AssistanceAttachment::create([
                    'assistance_application_id' => $application->id,
                    'document_label'            => $data['attachment_labels'][$i] ?? 'Supporting Document',
                    'file_path'                 => $path,
                    'original_name'             => $file->getClientOriginalName(),
                    'mime_type'                 => $file->getMimeType(),
                    'size'                      => $file->getSize(),
                ]);
            }

            $application->update([
                'status'                => 'submitted',
                'indigency_document_id' => $usableCert?->id ?? $application->indigency_document_id,
                'supporting_notes'      => filled($data['supporting_notes'] ?? null) ? trim($data['supporting_notes']) : $application->supporting_notes,
            ]);
        });

        return back()->with('success', "Requirements submitted for {$application->tracking_number}. Forwarded for Barangay validation.");
    }

    /**
     * Ensure every educational program includes Certificate of Residency / Indigency in its checklist.
     */
    private function normalizeEducationalDocs(?string $module, array $docs): array
    {
        if ($module !== 'educational') {
            return $docs;
        }

        if ($docs === []) {
            return [
                ['label' => 'Authenticated Matriculation of Student', 'copies' => 3, 'required' => true],
                ['label' => 'Valid ID / School ID', 'copies' => 3, 'required' => true],
                ['label' => 'Certificate of Residency / Indigency', 'copies' => 3, 'required' => true],
                ['label' => 'Letter of Intent', 'copies' => 3, 'required' => true],
            ];
        }

        return array_map(function ($doc) {
            if (is_array($doc) && ($doc['label'] ?? '') === 'Certificate of Indigency') {
                $doc['label'] = 'Certificate of Residency / Indigency';
            }
            return $doc;
        }, $docs);
    }

    public function attachment(Request $request, AssistanceAttachment $attachment)
    {
        $user = $request->user();
        $app = $attachment->application;

        $allowed = $app->user_id === $user->id
            || in_array($user->role, ['admin', 'city_staff', 'treasury'], true)
            || ($user->role === 'barangay_staff' && $user->barangay_id && (int) $user->barangay_id === (int) $app->barangay_id);

        abort_unless($allowed, 403);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($attachment->file_path), 404);

        return $disk->response($attachment->file_path, $attachment->original_name, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }
}
