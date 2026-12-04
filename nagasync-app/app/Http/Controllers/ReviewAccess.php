<?php

namespace App\Http\Controllers;

use App\Models\DocumentRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may inspect and act on which document request.
 *   admin           : everything
 *   city_staff      : City Hall requests. users.office = null means every office;
 *                     direct office clerks handle requests routed to their office;
 *                     departmental endorsement clerks (zoning, health, engineering, bfp)
 *                     can open business permits to sign off their department endorsement.
 *   barangay_staff  : barangay-level requests of their own barangay only
 */
class ReviewAccess
{
    public const ROLES = ['admin', 'city_staff', 'barangay_staff'];

    public static function canReview(User $user, DocumentRequest $doc): bool
    {
        return match ($user->role) {
            'admin'          => true,
            'city_staff'     => $doc->isCityLevel() && (
                $user->office === null
                || $user->office === $doc->office
                || $doc->endorsements()->where('department', $user->office)->exists()
            ),
            'barangay_staff' => ! $doc->isCityLevel()
                && $user->barangay_id !== null
                && (int) $doc->barangay_id === (int) $user->barangay_id,
            default          => false,
        };
    }

    /**
     * Whether this user may verify attachments, assess fees, approve/reject the overall
     * request, or release it at the counter (excludes departmental endorsement-only clerks).
     */
    public static function canDecideRequest(User $user, DocumentRequest $doc): bool
    {
        return match ($user->role) {
            'admin'          => true,
            'city_staff'     => $doc->isCityLevel() && ($user->office === null || $user->office === $doc->office),
            'barangay_staff' => self::canReview($user, $doc),
            default          => false,
        };
    }

    /** Restrict a DocumentRequest query to what this user is allowed to view/review. */
    public static function scopeQueue(User $user, Builder $query): Builder
    {
        return match ($user->role) {
            'admin'          => $query,
            'city_staff'     => $query
                ->where('level', DocumentRequest::LEVEL_CITY)
                ->when($user->office, fn ($q) => $q->where(fn ($w) => $w
                    ->where('office', $user->office)
                    ->orWhereHas('endorsements', fn ($e) => $e->where('department', $user->office)))),
            'barangay_staff' => $query
                ->where('level', DocumentRequest::LEVEL_BARANGAY)
                ->where('barangay_id', $user->barangay_id ?? 0),
            default          => $query->whereRaw('1 = 0'),
        };
    }
}
