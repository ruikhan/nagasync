<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AssistanceApplication;
use App\Models\AssistanceProgram;
use App\Models\DocumentRequest;
use App\Models\User;
use App\Notifications\AssistanceStatusChanged;
use App\Services\DepartmentAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AssistanceReviewController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        abort_unless($this->canOpenQueue($actor), 403);

        $status = (string) $request->query('status', '');
        $module = (string) $request->query('module', '');
        $q = trim((string) $request->query('q', ''));

        $base = AssistanceApplication::query()
            ->when($actor->role === 'barangay_staff', fn ($query) => $query->where('barangay_id', $actor->barangay_id ?? 0))
            ->when($actor->role === 'city_staff' && in_array($actor->office, ['cswdo', 'lingkod'], true), fn ($query) => $query
                ->whereIn('status', ['eligibility_pending', 'eligibility_approved', 'brgy_endorsed', 'brgy_verified', 'assessed', 'case_assessed', 'approved', 'approved_gl_cash']))
            ->when($actor->role === 'city_staff' && in_array($actor->office, ['budget', 'mayor'], true), fn ($query) => $query
                ->whereIn('status', ['assessed', 'case_assessed', 'approved', 'approved_gl_cash', 'disbursed', 'released']));

        $counts = [
            'all'         => (clone $base)->count(),
            'eligibility' => (clone $base)->where('status', 'eligibility_pending')->count(),
            'submitted'   => (clone $base)->where('status', 'submitted')->count(),
            'to_assess'   => (clone $base)->whereIn('status', ['brgy_endorsed', 'brgy_verified'])->count(),
            'to_approve'  => (clone $base)->whereIn('status', ['assessed', 'case_assessed'])->count(),
            'emergency'   => (clone $base)->where('is_emergency', true)->whereIn('status', ['submitted', 'brgy_verified', 'case_assessed'])->count(),
        ];

        $like = '%' . addcslashes($q, '%_\\') . '%';

        $applications = (clone $base)
            ->with(['program', 'barangay:id,name', 'household:id,household_code,is_4ps', 'user:id,name,email,phone,birth_date,civil_status,address,resident_verified_at', 'indigencyDocument:id,tracking_number', 'attachments'])
            ->when($status === 'to_assess', fn ($query) => $query->whereIn('status', ['brgy_endorsed', 'brgy_verified']))
            ->when($status === 'to_approve', fn ($query) => $query->whereIn('status', ['assessed', 'case_assessed']))
            ->when(in_array($status, ['eligibility_pending', 'eligibility_approved', 'submitted', 'approved', 'approved_gl_cash', 'disbursed', 'released', 'rejected'], true), fn ($query) => $query->where('status', $status))
            ->when(in_array($module, ['educational', 'aics'], true), fn ($query) => $query->whereHas('program', fn ($p) => $p->where('module', $module)))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('tracking_number', 'like', $like)
                ->orWhere('beneficiary_name', 'like', $like)
                ->orWhere('student_lrn', 'like', $like)))
            ->orderByDesc('is_emergency')
            ->orderBy('sla_due_at')
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (AssistanceApplication $a) => [
                'id'                      => $a->id,
                'tracking_number'         => $a->tracking_number,
                'program_id'              => $a->assistance_program_id,
                'program_name'            => $a->program?->name,
                'agency'                  => $a->program?->agency,
                'module'                  => $a->program?->module,
                'program_remaining'       => $a->program?->remainingBudget(),
                'category'                => $a->category,
                'is_emergency'            => $a->is_emergency,
                'sla_due_at'              => $a->sla_due_at?->toDayDateTimeString(),
                'status'                  => $a->status,
                'beneficiary_name'        => $a->beneficiary_name,
                'applicant_name'          => $a->user?->name,
                'applicant_email'         => $a->user?->email,
                'applicant_phone'         => $a->user?->phone,
                'applicant_address'       => $a->user?->address,
                'resident_verified'       => $a->user?->resident_verified_at !== null,
                'barangay'                => $a->barangay?->name,
                'household_code'          => $a->household?->household_code,
                'is_4ps'                  => (bool) $a->household?->is_4ps,
                'student_lrn'             => $a->student_lrn,
                'education_level'         => $a->education_level,
                'school_name'             => $a->school_name,
                'has_other_national_grant'=> (bool) $a->has_other_national_grant,
                'supporting_notes'        => $a->supporting_notes,
                'remarks'                 => $a->remarks,
                'indigency_tracking'      => $a->indigencyDocument?->tracking_number,
                'gis_data'                => $a->gis_data,
                'grant_amount'            => $a->grant_amount !== null ? (float) $a->grant_amount : null,
                'payout_mode'             => $a->payout_mode,
                'release_schedule_status' => $a->release_schedule_status ?? 'tba',
                'release_announcement'    => $a->release_announcement,
                'landbank_card_last4'     => $a->landbank_card_last4,
                'partner_facility'        => $a->partner_facility,
                'disbursement_ref'        => $a->disbursement_ref,
                'created_human'           => $a->created_at->diffForHumans(),
                'attachments'             => $a->attachments->map(fn ($f) => [
                    'id'    => $f->id,
                    'label' => $f->document_label,
                    'name'  => $f->original_name,
                ])->values(),
            ]);

        return Inertia::render('Staff/Assistance/Index', [
            'applications' => $applications,
            'counts'       => $counts,
            'filters'      => ['status' => $status, 'module' => $module, 'q' => $q],
            'permissions'  => [
                'canVerifyEligibility' => $actor->role === 'admin'
                    || ($actor->role === 'barangay_staff' && DepartmentAccess::barangayAllowed($actor, 'assistance'))
                    || ($actor->role === 'city_staff' && DepartmentAccess::cityAllowed($actor, 'assistance') && in_array($actor->office, [null, 'cswdo', 'lingkod'], true)),
                'canEndorse' => $actor->role === 'admin' || ($actor->role === 'barangay_staff' && DepartmentAccess::barangayAllowed($actor, 'assistance')),
                'canAssess'  => $actor->role === 'admin' || ($actor->role === 'city_staff' && DepartmentAccess::cityAllowed($actor, 'assistance') && in_array($actor->office, [null, 'cswdo', 'lingkod'], true)),
                'canApprove' => $actor->role === 'admin' || ($actor->role === 'city_staff' && DepartmentAccess::cityAllowed($actor, 'assistance') && in_array($actor->office, [null, 'budget', 'mayor'], true)),
            ],
        ]);
    }

    public function approveEligibility(Request $request, AssistanceApplication $application): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(
            $actor->role === 'admin'
                || ($actor->role === 'barangay_staff' && $actor->barangay_id && (int) $actor->barangay_id === (int) $application->barangay_id && DepartmentAccess::barangayAllowed($actor, 'assistance'))
                || ($actor->role === 'city_staff' && DepartmentAccess::cityAllowed($actor, 'assistance') && in_array($actor->office, [null, 'cswdo', 'lingkod'], true)),
            403
        );
        abort_unless($application->status === 'eligibility_pending', 422, 'Only pending eligibility checks can be approved.');

        $application->update([
            'status'  => 'eligibility_approved',
            'remarks' => null,
        ]);

        $application->user?->notify(new AssistanceStatusChanged($application));

        return back()->with('success', "Eligibility approved for {$application->tracking_number}. Requirements form unlocked for the citizen.");
    }

    public function endorse(Request $request, AssistanceApplication $application): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(
            $actor->role === 'admin'
                || ($actor->role === 'barangay_staff' && $actor->barangay_id && (int) $actor->barangay_id === (int) $application->barangay_id && DepartmentAccess::barangayAllowed($actor, 'assistance')),
            403
        );
        abort_unless($application->status === 'submitted', 422, 'Only newly submitted applications can be endorsed by the barangay.');

        // Auto-attach a usable Barangay Indigency or Residency certificate if one exists
        $indigency = DocumentRequest::usableFor($application->user_id, 'Certificate of Indigency', 90)->first()
            ?? DocumentRequest::usableFor($application->user_id, 'Certificate of Residency', 180)->first();

        $nextStatus = $application->isAics() ? 'brgy_verified' : 'brgy_endorsed';

        $application->update([
            'status'               => $nextStatus,
            'indigency_document_id'=> $application->indigency_document_id ?? $indigency?->id,
            'barangay_endorsed_by' => $actor->id,
            'barangay_endorsed_at' => now(),
            'sla_due_at'           => $application->is_emergency ? now()->addHours(24) : $application->sla_due_at,
        ]);

        $application->user?->notify(new AssistanceStatusChanged($application));

        return back()->with('success', "Endorsed {$application->tracking_number} to City Social Welfare (CSWDO).");
    }

    public function assess(Request $request, AssistanceApplication $application): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(
            $actor->role === 'admin'
                || ($actor->role === 'city_staff' && DepartmentAccess::cityAllowed($actor, 'assistance') && in_array($actor->office, [null, 'cswdo', 'lingkod'], true)),
            403
        );
        abort_unless(
            in_array($application->status, ['brgy_endorsed', 'brgy_verified'], true),
            422,
            'Application must be endorsed by the barangay before CSWDO GIS assessment.'
        );

        $data = $request->validate([
            'grant_amount'            => ['required', 'numeric', 'min:1', 'max:500000'],
            'payout_mode'             => ['required', 'string', Rule::in(AssistanceApplication::PAYOUT_MODES)],
            'partner_facility'        => ['required_if:payout_mode,guarantee_letter', 'nullable', 'string', 'max:255'],
            'release_schedule_status' => ['nullable', 'string', Rule::in(['tba', 'announced', 'released'])],
            'release_announcement'    => ['nullable', 'string', 'max:255'],
            'interview_mode'          => ['required', 'string', Rule::in(['in_person', 'video', 'phone', 'document_review'])],
            'crisis_summary'          => ['required', 'string', 'min:5', 'max:500'],
            'recommendation'          => ['nullable', 'string', 'max:500'],
        ]);

        $nextStatus = $application->isAics() ? 'case_assessed' : 'assessed';

        $application->update([
            'status'                  => $nextStatus,
            'grant_amount'            => round((float) $data['grant_amount'], 2),
            'payout_mode'             => $data['payout_mode'],
            'release_schedule_status' => $data['release_schedule_status'] ?? $application->release_schedule_status ?? 'tba',
            'release_announcement'    => $data['release_announcement'] ?? $application->release_announcement,
            'partner_facility'        => $data['payout_mode'] === 'guarantee_letter' ? trim((string) $data['partner_facility']) : null,
            'gis_data'         => [
                'interview_mode' => $data['interview_mode'],
                'crisis_summary' => trim($data['crisis_summary']),
                'recommendation' => $data['recommendation'] ?? null,
                'assessed_by'    => $actor->name,
            ],
            'assessed_by'      => $actor->id,
            'assessed_at'      => now(),
        ]);

        $application->user?->notify(new AssistanceStatusChanged($application));

        return back()->with('success', "GIS assessment saved for {$application->tracking_number}.");
    }

    public function approve(Request $request, AssistanceApplication $application): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(
            $actor->role === 'admin'
                || ($actor->role === 'city_staff' && in_array($actor->office, [null, 'budget', 'mayor'], true)),
            403
        );
        abort_unless(
            in_array($application->status, ['assessed', 'case_assessed'], true),
            422,
            'Application must be assessed by CSWDO before Budget/Mayor approval.'
        );

        DB::transaction(function () use ($application, $actor) {
            $app = AssistanceApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            $program = AssistanceProgram::whereKey($app->assistance_program_id)->lockForUpdate()->firstOrFail();

            $amount = (float) $app->grant_amount;
            if ((float) $program->budget_allocated > 0 && $program->remainingBudget() < $amount) {
                throw ValidationException::withMessages([
                    'status' => 'Insufficient remaining program budget to approve this grant.',
                ]);
            }

            $program->increment('budget_reserved', $amount);

            $prefix = $app->payout_mode === 'guarantee_letter' ? 'GL' : 'VCH';
            $ref = $prefix . '-' . now()->format('Ymd') . '-' . strtoupper(Str::random(5));

            $app->update([
                'status'           => $app->isAics() ? 'approved_gl_cash' : 'approved',
                'approved_by'      => $actor->id,
                'approved_at'      => now(),
                'disbursement_ref' => $ref,
            ]);
        });

        $application->refresh()->user?->notify(new AssistanceStatusChanged($application));

        return back()->with('success', "Approved {$application->tracking_number} and generated claim/GL reference.");
    }

    public function reject(Request $request, AssistanceApplication $application): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->canOpenQueue($actor), 403);
        abort_if(
            $actor->role === 'barangay_staff' && (int) $actor->barangay_id !== (int) $application->barangay_id,
            403
        );
        abort_if($application->isReleased() || $application->status === 'rejected', 422, 'This application is already finalised.');

        $data = $request->validate([
            'remarks' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        DB::transaction(function () use ($application, $data) {
            $app = AssistanceApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();

            if ($app->isApprovedForRelease() && (float) $app->grant_amount > 0) {
                $program = AssistanceProgram::whereKey($app->assistance_program_id)->lockForUpdate()->firstOrFail();
                $program->update([
                    'budget_reserved' => max(0, (float) $program->budget_reserved - (float) $app->grant_amount),
                ]);
            }

            $app->update([
                'status'  => 'rejected',
                'remarks' => trim($data['remarks']),
            ]);
        });

        $application->refresh()->user?->notify(new AssistanceStatusChanged($application));

        return back()->with('success', "Rejected {$application->tracking_number}.");
    }

    private function canOpenQueue(User $actor): bool
    {
        return match ($actor->role) {
            'admin'          => true,
            'barangay_staff' => (bool) $actor->barangay_id && DepartmentAccess::barangayAllowed($actor, 'assistance'),
            'city_staff'     => DepartmentAccess::cityAllowed($actor, 'assistance'),
            default          => false,
        };
    }
}
