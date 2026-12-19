<?php

namespace App\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Models\AssistanceApplication;
use App\Models\AssistanceProgram;
use App\Notifications\AssistanceStatusChanged;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DisbursementController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $summary = [
            'readyCount'          => AssistanceApplication::whereIn('status', ['approved', 'approved_gl_cash'])->count(),
            'readyAmount'         => (float) AssistanceApplication::whereIn('status', ['approved', 'approved_gl_cash'])->sum('grant_amount'),
            'disbursedTodayCount' => AssistanceApplication::whereIn('status', ['disbursed', 'released'])->whereDate('disbursed_at', today())->count(),
            'disbursedTodayAmount'=> (float) AssistanceApplication::whereIn('status', ['disbursed', 'released'])->whereDate('disbursed_at', today())->sum('grant_amount'),
            'totalDisbursed'      => (float) AssistanceApplication::whereIn('status', ['disbursed', 'released'])->sum('grant_amount'),
        ];

        $programs = AssistanceProgram::orderBy('module')->get()->map(fn (AssistanceProgram $p) => [
            'id'        => $p->id,
            'name'      => $p->name,
            'module'    => $p->module,
            'allocated' => (float) $p->budget_allocated,
            'reserved'  => (float) $p->budget_reserved,
            'disbursed' => (float) $p->budget_disbursed,
            'remaining' => $p->remainingBudget(),
        ]);

        $like = '%' . addcslashes($q, '%_\\') . '%';

        $applications = AssistanceApplication::with(['program:id,name,module,agency', 'barangay:id,name', 'user:id,name', 'disburser:id,name'])
            ->whereIn('status', ['approved', 'approved_gl_cash', 'disbursed', 'released'])
            ->when($status === 'ready', fn ($query) => $query->whereIn('status', ['approved', 'approved_gl_cash']))
            ->when($status === 'done', fn ($query) => $query->whereIn('status', ['disbursed', 'released']))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('tracking_number', 'like', $like)
                ->orWhere('disbursement_ref', 'like', $like)
                ->orWhere('beneficiary_name', 'like', $like)))
            ->orderByRaw("CASE WHEN status IN ('approved', 'approved_gl_cash') THEN 0 ELSE 1 END")
            ->latest('approved_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (AssistanceApplication $a) => [
                'id'               => $a->id,
                'tracking_number'  => $a->tracking_number,
                'disbursement_ref' => $a->disbursement_ref,
                'program_name'     => $a->program?->name,
                'module'           => $a->program?->module,
                'agency'           => $a->program?->agency,
                'category'         => $a->category,
                'status'           => $a->status,
                'beneficiary_name' => $a->beneficiary_name,
                'barangay'         => $a->barangay?->name,
                'grant_amount'            => (float) $a->grant_amount,
                'payout_mode'             => $a->payout_mode,
                'release_schedule_status' => $a->release_schedule_status ?? 'tba',
                'release_announcement'    => $a->release_announcement,
                'landbank_card_last4'     => $a->landbank_card_last4,
                'partner_facility'        => $a->partner_facility,
                'approved_at'      => $a->approved_at?->toDayDateTimeString(),
                'disbursed_at'     => $a->disbursed_at?->toDayDateTimeString(),
                'disbursed_by'     => $a->disburser?->name,
                'verify_url'       => $a->verificationUrl(),
            ]);

        return Inertia::render('Treasury/Disbursements', [
            'summary'      => $summary,
            'programs'     => $programs,
            'applications' => $applications,
            'filters'      => ['q' => $q, 'status' => $status],
        ]);
    }

    public function release(Request $request, AssistanceApplication $application): RedirectResponse
    {
        $data = $request->validate([
            'disbursement_ref' => ['nullable', 'string', 'max:64'],
            'id_checked'       => ['accepted'],
        ]);

        DB::transaction(function () use ($application, $data, $request) {
            $app = AssistanceApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            abort_unless($app->isApprovedForRelease(), 422, 'This grant is not ready for disbursement or was already released.');

            $program = AssistanceProgram::whereKey($app->assistance_program_id)->lockForUpdate()->firstOrFail();
            $program->increment('budget_disbursed', (float) $app->grant_amount);

            $app->update([
                'status'                  => $app->isAics() ? 'released' : 'disbursed',
                'release_schedule_status' => 'released',
                'disbursed_by'            => $request->user()->id,
                'disbursed_at'            => now(),
                'disbursement_ref'        => filled($data['disbursement_ref'] ?? null) ? trim($data['disbursement_ref']) : $app->disbursement_ref,
            ]);
        });

        $application->refresh()->user?->notify(new AssistanceStatusChanged($application));

        return back()->with('success', "Released {$application->tracking_number}. COA liquidation log updated.");
    }

    public function export(): StreamedResponse
    {
        $rows = AssistanceApplication::with(['program:id,name,agency,module', 'barangay:id,name', 'disburser:id,name'])
            ->whereIn('status', ['disbursed', 'released'])
            ->latest('disbursed_at')
            ->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Tracking Number', 'Voucher / GL Ref', 'Program', 'Agency', 'Module',
                'Beneficiary', 'Barangay', 'Payout Mode', 'Partner Facility',
                'Grant Amount (PHP)', 'Approved At', 'Disbursed At', 'Disbursed By', 'Status',
            ]);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->tracking_number,
                    $r->disbursement_ref,
                    $r->program?->name,
                    $r->program?->agency,
                    $r->program?->module,
                    $r->beneficiary_name,
                    $r->barangay?->name,
                    $r->payout_mode,
                    $r->partner_facility,
                    number_format((float) $r->grant_amount, 2, '.', ''),
                    $r->approved_at?->toDateTimeString(),
                    $r->disbursed_at?->toDateTimeString(),
                    $r->disburser?->name,
                    $r->status,
                ]);
            }
            fclose($out);
        }, 'nagasync-coa-disbursements-' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
