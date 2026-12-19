<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\SectoralRegistration;
use App\Models\User;
use App\Notifications\SectoralIdStatusChanged;
use App\Services\DepartmentAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SectoralReviewController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        abort_unless($this->canOpenRegistry($actor), 403);

        $sector = (string) $request->query('sector', '');
        $status = (string) $request->query('status', '');
        $q = trim((string) $request->query('q', ''));

        $base = SectoralRegistration::query()
            ->when($actor->role === 'barangay_staff', fn ($query) => $query->where('barangay_id', $actor->barangay_id ?? 0))
            ->when($actor->role === 'city_staff' && $actor->office === 'osca', fn ($query) => $query->where('sector_type', 'senior'))
            ->when($actor->role === 'city_staff' && $actor->office === 'pdao', fn ($query) => $query->where('sector_type', 'pwd'))
            ->when($actor->role === 'city_staff' && $actor->office === 'cswdo', fn ($query) => $query->where(fn ($w) => $w
                ->where('sector_type', 'solo_parent')
                ->orWhere('is_indigent', true)));

        $counts = [
            'all'             => (clone $base)->count(),
            'registry_pending'=> (clone $base)->where('status', 'registry_pending')->count(),
            'brgy_confirmed'  => (clone $base)->where('status', 'brgy_confirmed')->count(),
            'verified_member' => (clone $base)->where('status', 'verified_member')->count(),
            'active_ids'      => (clone $base)->whereIn('status', ['id_issued', 'payroll_active'])->count(),
        ];

        $like = '%' . addcslashes($q, '%_\\') . '%';

        $registrations = (clone $base)
            ->with(['barangay:id,name', 'household:id,household_code', 'attachments:id,sectoral_registration_id,document_label,original_name'])
            ->when(in_array($sector, SectoralRegistration::SECTORS, true), fn ($query) => $query->where('sector_type', $sector))
            ->when($status === 'active_ids', fn ($query) => $query->whereIn('status', ['id_issued', 'payroll_active']))
            ->when(in_array($status, SectoralRegistration::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('tracking_number', 'like', $like)
                ->orWhere('full_name', 'like', $like)
                ->orWhere('id_number', 'like', $like)))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (SectoralRegistration $r) => [
                'id'                 => $r->id,
                'tracking_number'    => $r->tracking_number,
                'sector_type'        => $r->sector_type,
                'status'             => $r->status,
                'full_name'          => $r->full_name,
                'birth_date'         => $r->birth_date?->toDateString(),
                'disability_type'    => $r->disability_type,
                'solo_parent_reason' => $r->solo_parent_reason,
                'dependents_count'   => $r->dependents_count,
                'is_indigent'        => $r->is_indigent,
                'id_number'          => $r->id_number,
                'renewal_due_at'     => $r->renewal_due_at?->toDateString(),
                'pvc_print_status'   => $r->pvc_print_status,
                'remarks'            => $r->remarks,
                'barangay'           => $r->barangay?->name,
                'household_code'     => $r->household?->household_code,
                'created_human'      => $r->created_at->diffForHumans(),
                'can_confirm_brgy'   => ($actor->role === 'admin' || $actor->role === 'barangay_staff') && $r->status === 'registry_pending',
                'can_validate_sector'=> $this->canValidateSector($actor, $r) && $r->status === 'brgy_confirmed',
                'can_issue_id'       => $this->canValidateSector($actor, $r) && in_array($r->status, ['verified_member', 'id_issued', 'payroll_active'], true),
                'attachments'        => $r->attachments->map(fn ($f) => [
                    'id'    => $f->id,
                    'label' => $f->document_label,
                    'name'  => $f->original_name,
                ])->values(),
            ]);

        return Inertia::render('Staff/Sectoral/Index', [
            'registrations' => $registrations,
            'counts'        => $counts,
            'filters'       => ['sector' => $sector, 'status' => $status, 'q' => $q],
            'pvcStatuses'   => SectoralRegistration::PVC_STATUSES,
        ]);
    }

    public function confirmBarangay(Request $request, SectoralRegistration $registration): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(
            $actor->role === 'admin'
                || ($actor->role === 'barangay_staff' && $actor->barangay_id && (int) $actor->barangay_id === (int) $registration->barangay_id && DepartmentAccess::barangayAllowed($actor, 'sectoral')),
            403
        );
        abort_unless($registration->status === 'registry_pending', 422, 'Only pending registrations can undergo barangay living check.');

        $data = $request->validate([
            'dependents_count' => ['nullable', 'integer', 'min:0', 'max:30'],
            'is_indigent'      => ['nullable', 'boolean'],
        ]);

        $registration->update([
            'status'            => 'brgy_confirmed',
            'dependents_count'  => $data['dependents_count'] ?? $registration->dependents_count,
            'is_indigent'       => $request->has('is_indigent') ? $request->boolean('is_indigent') : $registration->is_indigent,
            'brgy_confirmed_by' => $actor->id,
            'brgy_confirmed_at' => now(),
        ]);

        $registration->user?->notify(new SectoralIdStatusChanged($registration));

        return back()->with('success', "Residency & household check confirmed for {$registration->tracking_number}.");
    }

    public function validateSector(Request $request, SectoralRegistration $registration): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->canValidateSector($actor, $registration), 403);
        abort_unless($registration->status === 'brgy_confirmed', 422, 'Barangay confirmation is required before sectoral validation.');

        $data = $request->validate([
            'id_number'      => ['nullable', 'string', 'max:40', Rule::unique('sectoral_registrations', 'id_number')->ignore($registration->id)],
            'renewal_due_at' => ['nullable', 'date', 'after:today'],
            'is_indigent'    => ['nullable', 'boolean'],
        ]);

        $defaultRenewal = match ($registration->sector_type) {
            'solo_parent' => now()->addYear()->toDateString(),
            'pwd'         => now()->addYears(5)->toDateString(),
            default       => null,
        };

        $registration->update([
            'status'         => 'verified_member',
            'id_number'      => filled($data['id_number'] ?? null)
                ? trim($data['id_number'])
                : ($registration->id_number ?: SectoralRegistration::generateSectoralIdNumber($registration->sector_type)),
            'renewal_due_at' => $data['renewal_due_at'] ?? $defaultRenewal,
            'is_indigent'    => $request->has('is_indigent') ? $request->boolean('is_indigent') : $registration->is_indigent,
            'validated_by'   => $actor->id,
            'validated_at'   => now(),
        ]);

        $registration->user?->notify(new SectoralIdStatusChanged($registration));

        return back()->with('success', "Member validated with ID {$registration->id_number}.");
    }

    public function issueId(Request $request, SectoralRegistration $registration): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->canValidateSector($actor, $registration), 403);
        abort_unless(
            in_array($registration->status, ['verified_member', 'id_issued', 'payroll_active'], true),
            422,
            'Member must be validated before QR & PVC ID issuance.'
        );

        $data = $request->validate([
            'pvc_print_status' => ['required', 'string', Rule::in(['queued', 'printed', 'claimed'])],
        ]);

        $newlyIssued = $registration->status === 'verified_member';

        $registration->update([
            'status'           => $newlyIssued ? 'id_issued' : $registration->status,
            'pvc_print_status' => $data['pvc_print_status'],
            'issued_by'        => $registration->issued_by ?? $actor->id,
            'issued_at'        => $registration->issued_at ?? now(),
        ]);

        if ($newlyIssued) {
            $registration->user?->notify(new SectoralIdStatusChanged($registration));
        }

        return back()->with('success', "QR Digital ID active; PVC card marked as {$data['pvc_print_status']}.");
    }

    public function reject(Request $request, SectoralRegistration $registration): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(
            $actor->role === 'admin'
                || ($actor->role === 'barangay_staff' && (int) $actor->barangay_id === (int) $registration->barangay_id)
                || $this->canValidateSector($actor, $registration),
            403
        );
        abort_if($registration->status === 'rejected', 422, 'Registration is already rejected.');

        $data = $request->validate([
            'remarks' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $registration->update([
            'status'  => 'rejected',
            'remarks' => trim($data['remarks']),
        ]);

        $registration->user?->notify(new SectoralIdStatusChanged($registration));

        return back()->with('success', "Rejected sectoral registration {$registration->tracking_number}.");
    }

    private function canOpenRegistry(User $actor): bool
    {
        return match ($actor->role) {
            'admin'          => true,
            'barangay_staff' => (bool) $actor->barangay_id && DepartmentAccess::barangayAllowed($actor, 'sectoral'),
            'city_staff'     => DepartmentAccess::cityAllowed($actor, 'sectoral'),
            default          => false,
        };
    }

    private function canValidateSector(User $actor, SectoralRegistration $reg): bool
    {
        if ($actor->role === 'admin') {
            return true;
        }

        if ($actor->role !== 'city_staff' || ! DepartmentAccess::cityAllowed($actor, 'sectoral')) {
            return false;
        }

        return $actor->office === null
            || $actor->office === (SectoralRegistration::OFFICE_FOR_SECTOR[$reg->sector_type] ?? null)
            || ($actor->office === 'cswdo' && $reg->is_indigent);
    }
}
