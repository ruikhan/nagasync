<?php

namespace App\Services;

use App\Models\DocumentRequest;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Central department-level access policy managed by the Administrator.
 * Stored as JSON in local storage (`department_access.json`) so changes persist
 * without requiring schema migrations, while failing closed to safe defaults.
 */
class DepartmentAccess
{
    private const POLICY_FILE = 'department_access.json';

    public const CITY_CAPABILITIES = [
        'documents'        => 'Document Queue & Counter',
        'business_permits' => 'Business Permits (BPLO)',
        'endorsements'     => 'Departmental Endorsements',
        'assistance'       => 'Assistance & GIS Review',
        'sectoral'         => 'Sectoral ID Registry',
        'businesses'       => 'Business Directory & Prices',
    ];

    public const BARANGAY_DESKS = [
        'documents'  => ['label' => 'Document Requests & Releases', 'hint' => 'Review, verify, approve, and release barangay certificates'],
        'residents'  => ['label' => 'Resident Verification', 'hint' => 'Inspect Valid IDs, verify residents, and log walk-ins'],
        'households' => ['label' => 'Household & 4Ps Registry', 'hint' => 'Manage barangay households and member records'],
        'assistance' => ['label' => 'Educational & AICS Screening', 'hint' => 'Verify student eligibility and endorse applications to CSWDO'],
        'sectoral'   => ['label' => 'Sectoral ID Residency Check', 'hint' => 'Confirm barangay residency for Senior, PWD, and Solo Parent IDs'],
        'payments'   => ['label' => 'Municipal Counter Payments', 'hint' => 'Collect and record fees at the barangay hall desk'],
        'emergency'  => ['label' => 'Emergency Alerts & DRRMO Relief', 'hint' => 'Trigger emergency alerts and log relief operations'],
    ];

    public const CITY_LABELS = [
        'general'     => ['name' => 'General City Hall Clerk', 'hint' => 'Unassigned city_staff accounts (non-business city docs)'],
        'bplo'        => ['name' => 'BPLO (Business Permits)', 'hint' => 'Business Permits & Licensing Office'],
        'treasurer'   => ['name' => 'City Treasurer', 'hint' => 'Community Tax Certificates & Treasury'],
        'mayor'       => ['name' => 'Office of the Mayor', 'hint' => "Mayor's Clearances, Good Moral & Final Approvals"],
        'cswdo'       => ['name' => 'CSWDO', 'hint' => 'Social Welfare, GIS Intake & City Indigency'],
        'lingkod'     => ['name' => 'Lingkod Bayan', 'hint' => 'Medical Assistance & Crisis Referrals'],
        'zoning'      => ['name' => 'Zoning / CPDO', 'hint' => 'Business Permit Zoning Endorsements'],
        'health'      => ['name' => 'City Health Office', 'hint' => 'Business Permit Sanitary & Health Endorsements'],
        'engineering' => ['name' => 'City Engineering', 'hint' => 'Building & Safety Endorsements'],
        'bfp'         => ['name' => 'Bureau of Fire Protection (BFP)', 'hint' => 'Fire Safety Inspection Endorsements'],
        'osca'        => ['name' => 'OSCA', 'hint' => 'Senior Citizen ID Validation'],
        'pdao'        => ['name' => 'PDAO', 'hint' => 'Persons with Disability ID Validation'],
        'budget'      => ['name' => 'City Budget Office', 'hint' => 'LEP Consolidation, Allotment Releases & OBR Verification'],
    ];

    public static function defaults(): array
    {
        $city = [
            'general' => [
                'enabled'          => true,
                'documents'        => true,
                'business_permits' => false,
                'endorsements'     => false,
                'assistance'       => true,
                'sectoral'         => true,
                'businesses'       => true,
            ],
        ];

        foreach (DocumentRequest::OFFICES as $office) {
            $city[$office] = [
                'enabled'          => true,
                'documents'        => true,
                'business_permits' => $office === 'bplo',
                'endorsements'     => in_array($office, ['zoning', 'health', 'engineering', 'bfp'], true),
                'assistance'       => in_array($office, ['cswdo', 'lingkod', 'budget', 'mayor'], true),
                'sectoral'         => in_array($office, ['osca', 'pdao', 'cswdo'], true),
                'businesses'       => true,
            ];
        }

        $barangayDesks = [];
        foreach (array_keys(self::BARANGAY_DESKS) as $desk) {
            $barangayDesks[$desk] = true;
        }

        return [
            'city'               => $city,
            'barangay_desks'     => $barangayDesks,
            'disabled_barangays' => [],
        ];
    }

    public static function all(): array
    {
        $defaults = self::defaults();

        try {
            $disk = Storage::disk('local');
            if (! $disk->exists(self::POLICY_FILE)) {
                return $defaults;
            }

            $raw = json_decode((string) $disk->get(self::POLICY_FILE), true);
            if (! is_array($raw)) {
                return $defaults;
            }

            $city = $defaults['city'];
            foreach ($city as $office => $caps) {
                if (isset($raw['city'][$office]) && is_array($raw['city'][$office])) {
                    foreach (array_keys($caps) as $key) {
                        if (array_key_exists($key, $raw['city'][$office])) {
                            $city[$office][$key] = (bool) $raw['city'][$office][$key];
                        }
                    }
                }
            }

            $desks = $defaults['barangay_desks'];
            if (isset($raw['barangay_desks']) && is_array($raw['barangay_desks'])) {
                foreach (array_keys($desks) as $desk) {
                    if (array_key_exists($desk, $raw['barangay_desks'])) {
                        $desks[$desk] = (bool) $raw['barangay_desks'][$desk];
                    }
                }
            }

            $disabledBarangays = array_values(array_unique(array_map(
                'intval',
                is_array($raw['disabled_barangays'] ?? null) ? $raw['disabled_barangays'] : []
            )));

            return [
                'city'               => $city,
                'barangay_desks'     => $desks,
                'disabled_barangays' => $disabledBarangays,
            ];
        } catch (\Throwable) {
            return $defaults;
        }
    }

    public static function save(array $policy): void
    {
        Storage::disk('local')->put(
            self::POLICY_FILE,
            json_encode($policy, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );
    }

    public static function reset(): void
    {
        Storage::disk('local')->delete(self::POLICY_FILE);
    }

    public static function cityAllowed(User $user, string $capability): bool
    {
        if ($user->role === 'admin') {
            return true;
        }

        if ($user->role !== 'city_staff') {
            return false;
        }

        $officeKey = $user->office ?: 'general';
        $policy = self::all()['city'][$officeKey] ?? null;

        if (! $policy || ! ($policy['enabled'] ?? false)) {
            return false;
        }

        return (bool) ($policy[$capability] ?? false);
    }

    public static function barangayAllowed(User $user, string $desk): bool
    {
        if ($user->role === 'admin') {
            return true;
        }

        if ($user->role !== 'barangay_staff' || ! $user->barangay_id) {
            return false;
        }

        $policy = self::all();
        if (in_array((int) $user->barangay_id, $policy['disabled_barangays'], true)) {
            return false;
        }

        return (bool) ($policy['barangay_desks'][$desk] ?? false);
    }

    /** Capability summary shared with frontend navigation and dashboards. */
    public static function permissionsFor(?User $user): array
    {
        if (! $user) {
            return [];
        }

        if ($user->role === 'admin') {
            return [
                'documents'        => true,
                'business_permits' => true,
                'endorsements'     => true,
                'assistance'       => true,
                'sectoral'         => true,
                'businesses'       => true,
                'residents'        => true,
                'households'       => true,
                'payments'         => true,
                'emergency'        => true,
            ];
        }

        if ($user->role === 'city_staff') {
            return collect(array_keys(self::CITY_CAPABILITIES))
                ->mapWithKeys(fn ($cap) => [$cap => self::cityAllowed($user, $cap)])
                ->all();
        }

        if ($user->role === 'barangay_staff') {
            return collect(array_keys(self::BARANGAY_DESKS))
                ->mapWithKeys(fn ($desk) => [$desk => self::barangayAllowed($user, $desk)])
                ->all();
        }

        return [];
    }
}
