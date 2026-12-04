<?php

namespace App\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Models\SectoralPayroll;
use App\Models\SectoralPayrollItem;
use App\Models\SectoralRegistration;
use App\Notifications\SectoralIdStatusChanged;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SectoralPayrollController extends Controller
{
    public function index(Request $request): Response
    {
        $selectedId = $request->integer('payroll_id');

        $payrolls = SectoralPayroll::withCount([
            'items',
            'items as pending_count' => fn ($q) => $q->where('status', 'pending'),
            'items as disbursed_count' => fn ($q) => $q->where('status', 'disbursed'),
        ])
            ->withSum('items as total_amount', 'amount')
            ->latest()
            ->get()
            ->map(fn (SectoralPayroll $p) => [
                'id'              => $p->id,
                'payroll_code'    => $p->payroll_code,
                'quarter'         => $p->quarter,
                'stipend_amount'  => (float) $p->stipend_amount,
                'status'          => $p->status,
                'items_count'     => (int) $p->items_count,
                'pending_count'   => (int) $p->pending_count,
                'disbursed_count' => (int) $p->disbursed_count,
                'total_amount'    => (float) ($p->total_amount ?? 0),
                'created_at'      => $p->created_at->toFormattedDateString(),
            ]);

        $activePayroll = $selectedId
            ? SectoralPayroll::with(['items.registration:id,tracking_number,id_number,full_name,sector_type', 'items.barangay:id,name', 'items.disburser:id,name'])->find($selectedId)
            : SectoralPayroll::with(['items.registration:id,tracking_number,id_number,full_name,sector_type', 'items.barangay:id,name', 'items.disburser:id,name'])->latest()->first();

        $eligibleCount = SectoralRegistration::where('is_indigent', true)
            ->whereIn('sector_type', ['senior', 'pwd'])
            ->whereIn('status', ['id_issued', 'payroll_active'])
            ->count();

        $defaultQuarter = now()->year . '-Q' . now()->quarter;

        return Inertia::render('Treasury/SectoralPayrolls', [
            'payrolls'       => $payrolls,
            'eligibleCount'  => $eligibleCount,
            'defaultQuarter' => $defaultQuarter,
            'activePayroll'  => $activePayroll ? [
                'id'           => $activePayroll->id,
                'payroll_code' => $activePayroll->payroll_code,
                'quarter'      => $activePayroll->quarter,
                'status'       => $activePayroll->status,
                'items'        => $activePayroll->items->map(fn (SectoralPayrollItem $i) => [
                    'id'               => $i->id,
                    'full_name'        => $i->registration?->full_name,
                    'sector_type'      => $i->registration?->sector_type,
                    'id_number'        => $i->registration?->id_number,
                    'barangay'         => $i->barangay?->name,
                    'amount'           => (float) $i->amount,
                    'status'           => $i->status,
                    'disbursement_ref' => $i->disbursement_ref,
                    'disbursed_at'     => $i->disbursed_at?->toDayDateTimeString(),
                    'disbursed_by'     => $i->disburser?->name,
                ])->values(),
            ] : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'quarter'        => ['required', 'string', 'regex:/^\d{4}-Q[1-4]$/'],
            'stipend_amount' => ['required', 'numeric', 'min:100', 'max:50000'],
        ], [
            'quarter.regex' => 'Use YYYY-Q1 through YYYY-Q4 format (e.g. 2026-Q4).',
        ]);

        $actor = $request->user();
        $quarter = strtoupper($data['quarter']);

        $payroll = DB::transaction(function () use ($quarter, $data, $actor) {
            $alreadyPaidInQuarter = SectoralPayrollItem::whereHas('payroll', fn ($q) => $q->where('quarter', $quarter))
                ->pluck('sectoral_registration_id');

            $eligible = SectoralRegistration::where('is_indigent', true)
                ->whereIn('sector_type', ['senior', 'pwd'])
                ->whereIn('status', ['id_issued', 'payroll_active'])
                ->whereNotIn('id', $alreadyPaidInQuarter)
                ->with('user')
                ->get();

            if ($eligible->isEmpty()) {
                throw ValidationException::withMessages([
                    'quarter' => "No remaining eligible indigent Senior/PWD members to sync for {$quarter}.",
                ]);
            }

            $payroll = SectoralPayroll::create([
                'payroll_code'   => SectoralPayroll::generateCode($quarter),
                'quarter'        => $quarter,
                'stipend_amount' => round((float) $data['stipend_amount'], 2),
                'status'         => 'open',
                'generated_by'   => $actor->id,
            ]);

            foreach ($eligible as $reg) {
                SectoralPayrollItem::create([
                    'sectoral_payroll_id'      => $payroll->id,
                    'sectoral_registration_id' => $reg->id,
                    'user_id'                  => $reg->user_id,
                    'barangay_id'              => $reg->barangay_id,
                    'amount'                   => $payroll->stipend_amount,
                    'status'                   => 'pending',
                ]);

                if ($reg->status === 'id_issued') {
                    $reg->update(['status' => 'payroll_active']);
                    $reg->user?->notify(new SectoralIdStatusChanged($reg));
                }
            }

            return $payroll;
        });

        return back()->with('success', "Generated {$payroll->payroll_code} for {$quarter} ({$payroll->items()->count()} beneficiaries synced).");
    }

    public function disburse(Request $request, SectoralPayrollItem $item): RedirectResponse
    {
        abort_if($item->status === 'disbursed', 422, 'Stipend already disbursed.');

        $data = $request->validate([
            'disbursement_ref' => ['nullable', 'string', 'max:64'],
        ]);

        DB::transaction(function () use ($item, $data, $request) {
            $locked = SectoralPayrollItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->status === 'disbursed', 422, 'Stipend already disbursed.');

            $ref = filled($data['disbursement_ref'] ?? null)
                ? trim($data['disbursement_ref'])
                : 'PEN-' . now()->format('Ymd') . '-' . strtoupper(Str::random(5));

            $locked->update([
                'status'           => 'disbursed',
                'disbursement_ref' => $ref,
                'disbursed_by'     => $request->user()->id,
                'disbursed_at'     => now(),
            ]);

            $payroll = $locked->payroll;
            if (! $payroll->items()->where('status', 'pending')->exists()) {
                $payroll->update(['status' => 'completed', 'completed_at' => now()]);
            }
        });

        return back()->with('success', 'Quarterly pension stipend marked as disbursed.');
    }

    public function export(SectoralPayroll $payroll): StreamedResponse
    {
        $items = $payroll->items()->with(['registration:id,id_number,full_name,sector_type', 'barangay:id,name', 'disburser:id,name'])->get();

        return response()->streamDownload(function () use ($payroll, $items) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Payroll Code', 'Quarter', 'ID Number', 'Beneficiary', 'Sector',
                'Barangay', 'Stipend (PHP)', 'Status', 'Disbursement Ref', 'Disbursed At', 'Disbursed By',
            ]);
            foreach ($items as $i) {
                fputcsv($out, [
                    $payroll->payroll_code,
                    $payroll->quarter,
                    $i->registration?->id_number,
                    $i->registration?->full_name,
                    $i->registration?->sector_type,
                    $i->barangay?->name,
                    number_format((float) $i->amount, 2, '.', ''),
                    $i->status,
                    $i->disbursement_ref,
                    $i->disbursed_at?->toDateTimeString(),
                    $i->disburser?->name,
                ]);
            }
            fclose($out);
        }, "nagasync-pension-{$payroll->payroll_code}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
