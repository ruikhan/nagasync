<?php

namespace App\Http\Controllers\Citizen;

use App\Http\Controllers\Controller;
use App\Models\SectoralAttachment;
use App\Models\SectoralRegistration;
use App\Services\AssistanceEligibilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class SectoralIdController extends Controller
{
    public function index(Request $request, AssistanceEligibilityService $eligibility): Response
    {
        $user = $request->user();
        $household = $eligibility->resolveHousehold($user);

        $registrations = SectoralRegistration::where('user_id', $user->id)
            ->with([
                'barangay:id,name',
                'attachments:id,sectoral_registration_id,document_label,original_name',
                'payrollItems.payroll:id,payroll_code,quarter',
            ])
            ->latest()
            ->get()
            ->map(fn (SectoralRegistration $r) => [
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
                'renewal_due_at'     => $r->renewal_due_at?->toFormattedDateString(),
                'pvc_print_status'   => $r->pvc_print_status,
                'remarks'            => $r->remarks,
                'barangay'           => $r->barangay?->name,
                'verify_url'         => $r->hasActiveId() ? $r->verificationUrl() : null,
                'qr_url'             => $r->hasActiveId() ? route('sectoral.qr', $r) : null,
                'created_at'         => $r->created_at->toDayDateTimeString(),
                'payouts'            => $r->payrollItems->map(fn ($p) => [
                    'quarter' => $p->payroll?->quarter,
                    'amount'  => (float) $p->amount,
                    'status'  => $p->status,
                    'ref'     => $p->disbursement_ref,
                ])->values(),
            ]);

        return Inertia::render('Citizen/Sectoral/Index', [
            'registrations' => $registrations,
            'household'     => $household ? [
                'id'             => $household->id,
                'household_code' => $household->household_code,
            ] : null,
        ]);
    }

    public function store(Request $request, AssistanceEligibilityService $eligibility): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->barangay_id, 422, 'Your account must belong to a barangay.');

        $data = $request->validate([
            'sector_type'        => ['required', 'string', Rule::in(SectoralRegistration::SECTORS)],
            'full_name'          => ['required', 'string', 'max:255'],
            'birth_date'         => ['required', 'date', 'before_or_equal:today'],
            'disability_type'    => ['required_if:sector_type,pwd', 'nullable', 'string', 'max:120'],
            'solo_parent_reason' => ['required_if:sector_type,solo_parent', 'nullable', 'string', 'max:120'],
            'dependents_count'   => ['nullable', 'integer', 'min:0', 'max:30'],
            'is_indigent'        => ['nullable', 'boolean'],
            'attachment_labels'  => ['nullable', 'array'],
            'attachment_labels.*'=> ['nullable', 'string', 'max:120'],
            'files'              => ['nullable', 'array', 'max:5'],
            'files.*'            => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $duplicate = SectoralRegistration::where('user_id', $user->id)
            ->where('sector_type', $data['sector_type'])
            ->whereNotIn('status', ['rejected'])
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'sector_type' => 'You already have an active or pending registration for this sector.',
            ]);
        }

        $household = $eligibility->resolveHousehold($user);

        $reg = DB::transaction(function () use ($data, $user, $household, $request) {
            $reg = SectoralRegistration::create([
                'tracking_number'    => SectoralRegistration::generateTrackingNumber(),
                'user_id'            => $user->id,
                'household_id'       => $household?->id,
                'barangay_id'        => $user->barangay_id,
                'sector_type'        => $data['sector_type'],
                'status'             => 'registry_pending',
                'full_name'          => trim($data['full_name']),
                'birth_date'         => $data['birth_date'],
                'disability_type'    => $data['sector_type'] === 'pwd' ? trim((string) $data['disability_type']) : null,
                'solo_parent_reason' => $data['sector_type'] === 'solo_parent' ? trim((string) $data['solo_parent_reason']) : null,
                'dependents_count'   => (int) ($data['dependents_count'] ?? 0),
                'is_indigent'        => (bool) ($data['is_indigent'] ?? false),
            ]);

            foreach ($request->file('files', []) as $i => $file) {
                $path = $file->store("sectoral/{$reg->id}", 'local');
                SectoralAttachment::create([
                    'sectoral_registration_id' => $reg->id,
                    'document_label'           => $data['attachment_labels'][$i] ?? 'Supporting Document',
                    'file_path'                => $path,
                    'original_name'            => $file->getClientOriginalName(),
                    'mime_type'                => $file->getMimeType(),
                    'size'                     => $file->getSize(),
                ]);
            }

            return $reg;
        });

        return back()->with('success', "Sectoral ID application {$reg->tracking_number} submitted for barangay confirmation.");
    }

    public function qr(Request $request, SectoralRegistration $sectoralRegistration)
    {
        $user = $request->user();
        $allowed = $sectoralRegistration->user_id === $user->id
            || in_array($user->role, ['admin', 'city_staff', 'barangay_staff', 'treasury'], true);

        abort_unless($allowed, 403);
        abort_unless($sectoralRegistration->hasActiveId(), 404);

        $svg = QrCode::format('svg')->size(220)->margin(1)->generate($sectoralRegistration->verificationUrl());

        return response($svg, 200, ['Content-Type' => 'image/svg+xml']);
    }

    public function attachment(Request $request, SectoralAttachment $attachment)
    {
        $user = $request->user();
        $reg = $attachment->registration;

        $allowed = $reg->user_id === $user->id
            || in_array($user->role, ['admin', 'city_staff'], true)
            || ($user->role === 'barangay_staff' && $user->barangay_id && (int) $user->barangay_id === (int) $reg->barangay_id);

        abort_unless($allowed, 403);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($attachment->file_path), 404);

        return $disk->response($attachment->file_path, $attachment->original_name, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }
}
