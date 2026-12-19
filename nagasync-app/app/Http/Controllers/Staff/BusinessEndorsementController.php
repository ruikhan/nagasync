<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\BusinessEndorsement;
use App\Models\DocumentRequest;
use App\Notifications\DocumentStatusChanged;
use App\Services\DepartmentAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BusinessEndorsementController extends Controller
{
    private const OPEN = ['pending', 'processing', 'needs_resubmission'];

    private const LABELS = [
        'zoning'      => 'Zoning',
        'health'      => 'City Health',
        'engineering' => 'Engineering',
        'bfp'         => 'BFP',
    ];

    public function update(Request $request, BusinessEndorsement $endorsement): RedirectResponse
    {
        $actor = $request->user();

        abort_unless(
            $actor->role === 'admin'
                || ($actor->role === 'city_staff'
                    && $actor->office === $endorsement->department
                    && DepartmentAccess::cityAllowed($actor, 'endorsements')),
            403
        );

        $data = $request->validate([
            'status'  => ['required', 'string', Rule::in(BusinessEndorsement::STATUSES)],
            'remarks' => [
                Rule::requiredIf(fn () => $request->input('status') === 'flagged'),
                'nullable',
                'string',
                'min:5',
                'max:500',
            ],
        ]);

        $doc = DB::transaction(function () use ($endorsement, $data, $actor) {
            $doc = DocumentRequest::whereKey($endorsement->document_request_id)->lockForUpdate()->firstOrFail();

            if (! in_array($doc->status, self::OPEN, true)) {
                throw ValidationException::withMessages([
                    'status' => 'This permit application is already finalised.',
                ]);
            }

            $endorsement->update([
                'status'      => $data['status'],
                'remarks'     => $data['remarks'] ?? null,
                'reviewed_by' => $data['status'] === 'pending' ? null : $actor->id,
                'reviewed_at' => $data['status'] === 'pending' ? null : now(),
            ]);

            if ($data['status'] === 'flagged') {
                $deptLabel = self::LABELS[$endorsement->department] ?? strtoupper($endorsement->department);
                if (in_array('needs_resubmission', DocumentRequest::TRANSITIONS[$doc->status] ?? [], true)) {
                    $doc->update([
                        'status'       => 'needs_resubmission',
                        'processed_by' => $actor->id,
                        'remarks'      => "{$deptLabel}: {$data['remarks']}",
                    ]);
                }
            } elseif ($doc->status === 'pending') {
                $doc->update([
                    'status'       => 'processing',
                    'processed_by' => $actor->id,
                ]);
            } elseif ($doc->status === 'needs_resubmission') {
                $hasFlagged = $doc->endorsements()->where('status', 'flagged')->exists();
                $hasRejectedAtt = $doc->attachments()->where('review_status', 'rejected')->exists();
                if (! $hasFlagged && ! $hasRejectedAtt) {
                    $doc->update([
                        'status'       => 'processing',
                        'processed_by' => $actor->id,
                    ]);
                }
            }

            return $doc;
        });

        if ($data['status'] === 'flagged') {
            $doc->user?->notify(new DocumentStatusChanged($doc));
        }

        $label = self::LABELS[$endorsement->department] ?? strtoupper($endorsement->department);

        return back()->with('success', "{$label} endorsement marked as {$data['status']}.");
    }
}
