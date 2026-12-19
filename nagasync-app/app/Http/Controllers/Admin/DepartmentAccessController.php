<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\User;
use App\Services\DepartmentAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DepartmentAccessController extends Controller
{
    public function index(): Response
    {
        $policy = DepartmentAccess::all();

        $cityStaffCounts = User::where('role', 'city_staff')
            ->selectRaw("COALESCE(office, 'general') as office_key, count(*) as total")
            ->groupBy('office_key')
            ->pluck('total', 'office_key');

        $cityDepartments = collect(DepartmentAccess::CITY_LABELS)
            ->map(function ($meta, $key) use ($policy, $cityStaffCounts) {
                $perms = $policy['city'][$key] ?? [];

                return [
                    'key'         => $key,
                    'name'        => $meta['name'],
                    'hint'        => $meta['hint'],
                    'staff_count' => (int) ($cityStaffCounts[$key] ?? 0),
                    'permissions' => $perms,
                ];
            })
            ->values();

        $barangayStaffCounts = User::where('role', 'barangay_staff')
            ->select('barangay_id', DB::raw('count(*) as total'))
            ->groupBy('barangay_id')
            ->pluck('total', 'barangay_id');

        $barangayDesks = collect(DepartmentAccess::BARANGAY_DESKS)
            ->map(fn ($meta, $key) => [
                'key'     => $key,
                'label'   => $meta['label'],
                'hint'    => $meta['hint'],
                'enabled' => (bool) ($policy['barangay_desks'][$key] ?? true),
            ])
            ->values();

        $barangays = Barangay::orderBy('name')->get(['id', 'name'])
            ->map(fn (Barangay $b) => [
                'id'          => $b->id,
                'name'        => $b->name,
                'staff_count' => (int) ($barangayStaffCounts[$b->id] ?? 0),
                'authorized'  => ! in_array((int) $b->id, $policy['disabled_barangays'], true),
            ])
            ->values();

        $recentAudit = AuditLog::with('user:id,name')
            ->where('action', 'department_access_updated')
            ->latest()
            ->take(10)
            ->get()
            ->map(fn ($a) => [
                'id'      => $a->id,
                'by'      => $a->user?->name ?? 'Admin',
                'summary' => $a->new_values['summary'] ?? 'Updated department access',
                'at'      => $a->created_at?->diffForHumans(),
            ]);

        return Inertia::render('Admin/Access/Index', [
            'cityDepartments'  => $cityDepartments,
            'cityCapabilities' => DepartmentAccess::CITY_CAPABILITIES,
            'barangayDesks'    => $barangayDesks,
            'barangays'        => $barangays,
            'totalBrgyStaff'   => (int) $barangayStaffCounts->sum(),
            'totalCityStaff'   => (int) $cityStaffCounts->sum(),
            'recentAudit'      => $recentAudit,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'scope'       => ['required', 'string', Rule::in(['city', 'barangay_desk', 'barangay', 'reset'])],
            'target'      => ['nullable', 'string', 'max:64'],
            'capability'  => ['nullable', 'string', 'max:64'],
            'enabled'     => ['nullable', 'boolean'],
        ]);

        $policy = DepartmentAccess::all();
        $summary = 'Updated department authorization policy';

        if ($data['scope'] === 'reset') {
            DepartmentAccess::reset();
            $summary = 'Reset all City Hall and Barangay department permissions to defaults';
        } elseif ($data['scope'] === 'city') {
            $office = (string) ($data['target'] ?? '');
            $cap = (string) ($data['capability'] ?? '');
            $validCaps = ['enabled', ...array_keys(DepartmentAccess::CITY_CAPABILITIES)];
            abort_unless(
                array_key_exists($office, $policy['city']) && in_array($cap, $validCaps, true),
                422,
                'Invalid City Hall department or capability.'
            );

            $next = (bool) $data['enabled'];
            $policy['city'][$office][$cap] = $next;
            DepartmentAccess::save($policy);

            $officeName = DepartmentAccess::CITY_LABELS[$office]['name'] ?? strtoupper($office);
            $capName = $cap === 'enabled' ? 'Department Portal Access' : (DepartmentAccess::CITY_CAPABILITIES[$cap] ?? $cap);
            $summary = ($next ? 'Authorized ' : 'Revoked ') . "{$capName} for {$officeName}";
        } elseif ($data['scope'] === 'barangay_desk') {
            $desk = (string) ($data['target'] ?? '');
            abort_unless(array_key_exists($desk, $policy['barangay_desks']), 422, 'Invalid barangay department desk.');

            $next = (bool) $data['enabled'];
            $policy['barangay_desks'][$desk] = $next;
            DepartmentAccess::save($policy);

            $deskName = DepartmentAccess::BARANGAY_DESKS[$desk]['label'] ?? $desk;
            $summary = ($next ? 'Authorized ' : 'Revoked ') . "{$deskName} across Barangay Staff";
        } elseif ($data['scope'] === 'barangay') {
            $barangayId = (int) ($data['target'] ?? 0);
            $barangay = Barangay::findOrFail($barangayId);
            $next = (bool) $data['enabled'];

            $disabled = collect($policy['disabled_barangays'])->map(fn ($id) => (int) $id);
            if ($next) {
                $disabled = $disabled->reject(fn ($id) => $id === $barangayId);
            } elseif (! $disabled->contains($barangayId)) {
                $disabled->push($barangayId);
            }

            $policy['disabled_barangays'] = $disabled->values()->all();
            DepartmentAccess::save($policy);

            $summary = ($next ? 'Authorized ' : 'Suspended ') . "Barangay Staff portal access for Brgy. {$barangay->name}";
        }

        AuditLog::create([
            'user_id'        => $request->user()->id,
            'action'         => 'department_access_updated',
            'auditable_type' => User::class,
            'auditable_id'   => $request->user()->id,
            'new_values'     => ['summary' => $summary, 'scope' => $data['scope'], 'target' => $data['target'] ?? null],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', $summary . '.');
    }
}
