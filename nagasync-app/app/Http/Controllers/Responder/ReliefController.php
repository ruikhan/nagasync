<?php

namespace App\Http\Controllers\Responder;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use App\Models\DamageReport;
use App\Models\DisasterEvent;
use App\Models\Household;
use App\Models\ReliefClaim;
use App\Models\ReliefWave;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReliefController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $isScopedBarangay = $user->role === 'barangay_staff';
        $barangayId = $isScopedBarangay
            ? $user->barangay_id
            : ($request->integer('barangay_id') ?: null);

        $events = DisasterEvent::with('creator:id,name')
            ->latest('started_at')
            ->latest('id')
            ->get();

        $selectedEventId = $request->integer('event_id')
            ?: ($events->firstWhere('status', 'active')?->id ?? $events->first()?->id);

        $householdQuery = Household::with(['barangay:id,name', 'head:id,name', 'members'])
            ->when($barangayId, fn ($q) => $q->where('barangay_id', $barangayId));

        $householdsCollection = $householdQuery->latest('id')->get();

        $hazardStats = [
            'total_households' => $householdsCollection->count(),
            'hazard_exposed' => $householdsCollection->where('hazard_zone', '!=', 'none')->count(),
            'flood_zone' => $householdsCollection->where('hazard_zone', 'flood')->count(),
            'landslide_zone' => $householdsCollection->where('hazard_zone', 'landslide')->count(),
            'coastal_zone' => $householdsCollection->where('hazard_zone', 'coastal')->count(),
            'multi_hazard' => $householdsCollection->where('hazard_zone', 'multi')->count(),
            'vulnerable_members' => $householdsCollection->sum(function (Household $household) {
                return $household->members->filter(fn ($m) => ! empty($m->sector_flags))->count();
            }),
        ];

        $households = $householdsCollection->take(150)->map(fn (Household $h) => [
            'id' => $h->id,
            'household_code' => $h->household_code,
            'barangay_id' => $h->barangay_id,
            'barangay_name' => $h->barangay?->name,
            'purok' => $h->purok,
            'address_line' => $h->address_line,
            'hazard_zone' => $h->hazard_zone,
            'head_name' => $h->head?->name ?? $h->members->firstWhere('relationship', 'head')?->full_name ?? 'Unassigned Head',
            'members_count' => $h->members->count(),
            'vulnerable_count' => $h->members->filter(fn ($m) => ! empty($m->sector_flags))->count(),
        ])->values();

        $damageReports = $selectedEventId
            ? DamageReport::with(['barangay:id,name', 'household:id,household_code,purok,hazard_zone', 'reporter:id,name'])
                ->where('disaster_event_id', $selectedEventId)
                ->when($barangayId, fn ($q) => $q->where('barangay_id', $barangayId))
                ->latest('reported_at')
                ->latest('id')
                ->limit(100)
                ->get()
            : collect();

        $reliefWaves = $selectedEventId
            ? ReliefWave::with([
                'barangay:id,name',
                'claims' => fn ($q) => $q->with(['household:id,household_code,purok,barangay_id', 'distributor:id,name'])
                    ->latest('claimed_at'),
            ])
                ->where('disaster_event_id', $selectedEventId)
                ->when($barangayId, fn ($q) => $q->where(fn ($sub) => $sub->whereNull('barangay_id')->orWhere('barangay_id', $barangayId)))
                ->latest('id')
                ->get()
            : collect();

        return Inertia::render('Responder/Relief/Index', [
            'events' => $events,
            'selectedEventId' => $selectedEventId,
            'hazardStats' => $hazardStats,
            'households' => $households,
            'damageReports' => $damageReports,
            'reliefWaves' => $reliefWaves,
            'barangays' => Barangay::orderBy('name')->get(['id', 'name']),
            'isScopedBarangay' => $isScopedBarangay,
            'userBarangayId' => $user->barangay_id,
        ]);
    }

    public function storeEvent(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'incident_code' => ['nullable', 'string', 'max:60'],
            'event_type' => ['required', 'in:typhoon,flood,earthquake,fire,landslide,other'],
            'severity' => ['required', 'in:advisory,alert,emergency,calamity'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DisasterEvent::create([
            ...$validated,
            'status' => 'active',
            'started_at' => now(),
            'created_by' => $request->user()->id,
        ]);

        return back()->with('flash', ['success' => 'Disaster event activated for DRRMO operations.']);
    }

    public function storeDamage(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'disaster_event_id' => ['required', 'exists:disaster_events,id'],
            'household_id' => ['nullable', 'exists:households,id'],
            'barangay_id' => ['nullable', 'exists:barangays,id'],
            'damage_level' => ['required', 'in:minor,moderate,severe,total'],
            'evacuation_status' => ['required', 'in:home,evac_center,relatives,missing'],
            'evac_center_name' => ['nullable', 'string', 'max:255'],
            'gps_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'synced_from_offline' => ['nullable', 'boolean'],
            'reported_at' => ['nullable', 'date'],
            'photo' => ['nullable', 'image', 'max:5120'],
        ]);

        $household = ! empty($validated['household_id'])
            ? Household::find($validated['household_id'])
            : null;

        if ($user->role === 'barangay_staff') {
            if ($household && $household->barangay_id !== $user->barangay_id) {
                abort(403, 'Barangay staff may only tag households in their own barangay.');
            }
            $barangayId = $user->barangay_id;
        } else {
            $barangayId = $validated['barangay_id'] ?? $household?->barangay_id;
        }

        if (! $barangayId) {
            throw ValidationException::withMessages([
                'barangay_id' => 'Please select a barangay or a registered household.',
            ]);
        }

        $photoPath = $request->hasFile('photo')
            ? $request->file('photo')->store('damage-reports', 'public')
            : null;

        $report = DamageReport::create([
            'disaster_event_id' => $validated['disaster_event_id'],
            'household_id' => $household?->id,
            'barangay_id' => $barangayId,
            'reported_by' => $user->id,
            'damage_level' => $validated['damage_level'],
            'evacuation_status' => $validated['evacuation_status'],
            'evac_center_name' => $validated['evac_center_name'] ?? null,
            'gps_lat' => $validated['gps_lat'] ?? null,
            'gps_lng' => $validated['gps_lng'] ?? null,
            'photo_path' => $photoPath,
            'notes' => $validated['notes'] ?? null,
            'synced_from_offline' => (bool) ($validated['synced_from_offline'] ?? false),
            'reported_at' => $validated['reported_at'] ?? now(),
        ]);

        if ($request->expectsJson()) {
            return response()->json(['status' => 'ok', 'report' => $report], 201);
        }

        return back()->with('flash', ['success' => 'Damage and evacuation assessment recorded.']);
    }

    public function storeWave(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'disaster_event_id' => ['required', 'exists:disaster_events,id'],
            'barangay_id' => ['nullable', 'exists:barangays,id'],
            'wave_name' => ['required', 'string', 'max:255'],
            'pack_contents' => ['nullable', 'string', 'max:255'],
            'total_packs_allocated' => ['required', 'integer', 'min:1', 'max:100000'],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        ReliefWave::create([
            'disaster_event_id' => $validated['disaster_event_id'],
            'barangay_id' => $validated['barangay_id'] ?? null,
            'wave_name' => $validated['wave_name'],
            'pack_contents' => $validated['pack_contents'] ?? 'Family Food & Hygiene Pack',
            'total_packs_allocated' => $validated['total_packs_allocated'],
            'packs_distributed' => 0,
            'unit_cost' => $validated['unit_cost'] ?? 0,
            'status' => 'open',
            'opened_at' => now(),
            'created_by' => $request->user()->id,
        ]);

        return back()->with('flash', ['success' => 'Relief distribution wave created.']);
    }

    public function claimPack(Request $request, ReliefWave $wave): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'household_code' => ['required_without:household_id', 'nullable', 'string', 'max:80'],
            'household_id' => ['required_without:household_code', 'nullable', 'integer'],
            'packs_count' => ['nullable', 'integer', 'min:1', 'max:10'],
            'claim_method' => ['nullable', 'in:qr_scan,household_code,manual_desk'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $household = ! empty($validated['household_id'])
            ? Household::find($validated['household_id'])
            : Household::where('household_code', strtoupper(trim((string) $validated['household_code'])))->first();

        if (! $household) {
            throw ValidationException::withMessages([
                'household_code' => 'Household code not found in the NagaSync registry.',
            ]);
        }

        if ($user->role === 'barangay_staff' && $household->barangay_id !== $user->barangay_id) {
            abort(403, 'Barangay staff may only distribute relief to households in their own barangay.');
        }

        if ($wave->barangay_id !== null && $wave->barangay_id !== $household->barangay_id) {
            throw ValidationException::withMessages([
                'household_code' => 'This relief wave is allocated exclusively to another barangay.',
            ]);
        }

        $packsCount = (int) ($validated['packs_count'] ?? 1);

        DB::transaction(function () use ($wave, $household, $user, $packsCount, $validated) {
            $lockedWave = ReliefWave::whereKey($wave->id)->lockForUpdate()->firstOrFail();

            if ($lockedWave->status !== 'open') {
                throw ValidationException::withMessages([
                    'household_code' => 'This relief wave is already closed.',
                ]);
            }

            if ($lockedWave->packs_distributed + $packsCount > $lockedWave->total_packs_allocated) {
                throw ValidationException::withMessages([
                    'household_code' => 'Insufficient relief packs remaining in this wave.',
                ]);
            }

            $alreadyClaimed = ReliefClaim::where('relief_wave_id', $lockedWave->id)
                ->where('household_id', $household->id)
                ->exists();

            if ($alreadyClaimed) {
                throw ValidationException::withMessages([
                    'household_code' => "Duplicate claim blocked: {$household->household_code} has already claimed relief in this wave.",
                ]);
            }

            ReliefClaim::create([
                'relief_wave_id' => $lockedWave->id,
                'household_id' => $household->id,
                'distributed_by' => $user->id,
                'packs_count' => $packsCount,
                'claim_method' => $validated['claim_method'] ?? 'qr_scan',
                'claimed_at' => now(),
                'notes' => $validated['notes'] ?? null,
            ]);

            $lockedWave->packs_distributed += $packsCount;
            if ($lockedWave->packs_distributed >= $lockedWave->total_packs_allocated) {
                $lockedWave->status = 'completed';
            }
            $lockedWave->save();
        });

        return back()->with('flash', [
            'success' => "Relief pack released to {$household->household_code} ({$packsCount} pack).",
        ]);
    }

    public function exportLiquidation(Request $request): StreamedResponse
    {
        $eventId = $request->integer('event_id');

        $claims = ReliefClaim::with([
            'wave.event:id,title,incident_code',
            'wave.barangay:id,name',
            'household.barangay:id,name',
            'distributor:id,name',
        ])
            ->when($eventId, fn ($q) => $q->whereHas('wave', fn ($w) => $w->where('disaster_event_id', $eventId)))
            ->latest('claimed_at')
            ->get();

        $filename = 'drrmo-relief-liquidation-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($claims) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Event',
                'Incident Code',
                'Wave Name',
                'Barangay',
                'Household Code',
                'Purok',
                'Packs Count',
                'Unit Cost (PHP)',
                'Total Value (PHP)',
                'Claim Method',
                'Claimed At',
                'Distributed By',
            ]);

            foreach ($claims as $claim) {
                $unitCost = (float) ($claim->wave?->unit_cost ?? 0);
                fputcsv($out, [
                    $claim->wave?->event?->title ?? 'N/A',
                    $claim->wave?->event?->incident_code ?? '',
                    $claim->wave?->wave_name ?? 'N/A',
                    $claim->household?->barangay?->name ?? $claim->wave?->barangay?->name ?? 'Citywide',
                    $claim->household?->household_code ?? '',
                    $claim->household?->purok ?? '',
                    $claim->packs_count,
                    number_format($unitCost, 2, '.', ''),
                    number_format($unitCost * $claim->packs_count, 2, '.', ''),
                    $claim->claim_method,
                    $claim->claimed_at?->toIso8601String(),
                    $claim->distributor?->name ?? '',
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
