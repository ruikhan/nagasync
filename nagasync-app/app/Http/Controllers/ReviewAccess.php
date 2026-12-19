<?php

namespace App\Http\Controllers;

use App\Models\DocumentRequest;
use App\Models\User;
use App\Services\DepartmentAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may inspect and act on which document request.
 * Uses Admin-configured DepartmentAccess policy alongside office/barangay scoping.
 */
class ReviewAccess
{
    public const ROLES = ['admin', 'city_staff', 'barangay_staff'];

    public static function canReview(User $user, DocumentRequest $doc): bool
    {
        return match ($user->role) {
            'admin'          => true,
            'city_staff'     => $doc->isCityLevel() && (
                $doc->isBusinessPermit()
                    ? (DepartmentAccess::cityAllowed($user, 'business_permits')
                        || ($user->office !== null
                            && DepartmentAccess::cityAllowed($user, 'endorsements')
                            && $doc->endorsements()->where('department', $user->office)->exists()))
                    : (DepartmentAccess::cityAllowed($user, 'documents')
                        && ($user->office === null || $user->office === $doc->office))
            ),
            'barangay_staff' => ! $doc->isCityLevel()
                && $user->barangay_id !== null
                && (int) $doc->barangay_id === (int) $user->barangay_id
                && DepartmentAccess::barangayAllowed($user, 'documents'),
            default          => false,
        };
    }

    /**
     * Whether this user may verify attachments, assess fees, approve/reject the overall
     * request, or release it at the counter (excludes departmental endorsement-only clerks
     * and follows DepartmentAccess policy for BPLO / City Hall / Barangay).
     */
    public static function canDecideRequest(User $user, DocumentRequest $doc): bool
    {
        return match ($user->role) {
            'admin'          => true,
            'city_staff'     => $doc->isCityLevel() && (
                $doc->isBusinessPermit()
                    ? DepartmentAccess::cityAllowed($user, 'business_permits')
                    : (DepartmentAccess::cityAllowed($user, 'documents')
                        && ($user->office === null || $user->office === $doc->office))
            ),
            'barangay_staff' => self::canReview($user, $doc),
            default          => false,
        };
    }

    /** Restrict a DocumentRequest query to what this user is allowed to view/review. */
    public static function scopeQueue(User $user, Builder $query): Builder
    {
        if ($user->role === 'admin') {
            return $query;
        }

        if ($user->role === 'barangay_staff') {
            if (! DepartmentAccess::barangayAllowed($user, 'documents')) {
                return $query->whereRaw('1 = 0');
            }

            return $query
                ->where('level', DocumentRequest::LEVEL_BARANGAY)
                ->where('barangay_id', $user->barangay_id ?? 0);
        }

        if ($user->role === 'city_staff') {
            $canDocs = DepartmentAccess::cityAllowed($user, 'documents');
            $canBiz = DepartmentAccess::cityAllowed($user, 'business_permits');
            $canEndorse = DepartmentAccess::cityAllowed($user, 'endorsements') && $user->office !== null;

            if (! $canDocs && ! $canBiz && ! $canEndorse) {
                return $query->whereRaw('1 = 0');
            }

            return $query
                ->where('level', DocumentRequest::LEVEL_CITY)
                ->when(
                    $user->office,
                    fn ($q) => $q->where(function ($w) use ($user, $canDocs, $canBiz, $canEndorse) {
                        $matched = false;
                        if ($canDocs) {
                            $w->where(function ($d) use ($user, $canBiz) {
                                $d->where('office', $user->office);
                                if (! $canBiz) {
                                    $d->whereNotIn('document_type', DocumentRequest::PURPOSELESS_TYPES);
                                }
                            });
                            $matched = true;
                        }
                        if ($canBiz) {
                            $method = $matched ? 'orWhere' : 'where';
                            $w->{$method}('office', 'bplo');
                            $matched = true;
                        }
                        if ($canEndorse) {
                            $method = $matched ? 'orWhereHas' : 'whereHas';
                            $w->{$method}('endorsements', fn ($e) => $e->where('department', $user->office));
                        }
                    }),
                    function ($q) use ($canDocs, $canBiz) {
                        if (! $canDocs && ! $canBiz) {
                            return $q->whereRaw('1 = 0');
                        }
                        if ($canDocs && ! $canBiz) {
                            return $q->where(fn ($w) => $w->whereNull('office')->orWhere('office', '!=', 'bplo'));
                        }
                        if (! $canDocs && $canBiz) {
                            return $q->where('office', 'bplo');
                        }

                        return $q;
                    }
                );
        }

        return $query->whereRaw('1 = 0');
    }
}
