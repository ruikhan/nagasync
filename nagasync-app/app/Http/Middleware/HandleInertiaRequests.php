<?php

namespace App\Http\Middleware;

use App\Services\DepartmentAccess;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
                // false only for a citizen whom staff have not verified yet.
                // The front end uses it to trim the menu; the server enforces it via 'resident.verified'.
                'resident_verified' => $user === null
                    ? false
                    : ($user->role !== 'citizen' || $user->resident_verified_at !== null),
                'has_valid_id' => $user?->hasValidIdOnFile() ?? false,
                'resident_rejection_remarks' => $user && $user->role === 'citizen' && $user->resident_verified_at === null
                    ? $user->resident_rejection_remarks
                    : null,
                'department_access' => DepartmentAccess::permissionsFor($user),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error'   => fn () => $request->session()->get('error'),
            ],
        ];
    }
}