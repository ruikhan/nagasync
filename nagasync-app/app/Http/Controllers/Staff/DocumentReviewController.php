<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ReviewAccess;
use App\Models\DocumentRequest;
use App\Notifications\DocumentStatusChanged;
use App\Services\DocumentProfileResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class DocumentReviewController extends Controller
{
    private const QUEUE_STATUSES = ['processing', 'approved', 'rejected', 'revoked', 'needs_resubmission'];
    private const NOTIFY_STATUSES = ['approved', 'released', 'rejected', 'revoked', 'needs_resubmission'];
    private const FILTER_STATUSES = ['pending', 'processing', 'needs_resubmission', 'approved', 'released', 'rejected', 'revoked'];

    public function index(Request $request, DocumentProfileResolver $resolver)
    {
        $user = $request->user();
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('q', ''));

        $q = ReviewAccess::scopeQueue(
            $user,
            DocumentRequest::with([
                'user.barangay:id,name',
                'user.verifier:id,name',
                'barangay:id,name',
                'endorsements',
                'attachments.linkedDocument',
                'attachments.requirement',
            ])->latest()
        )
            ->when($status !== '', function ($query) use ($status) {
                $wanted = $status === 'open' ? ['pending', 'processing'] : [$status];
                $wanted = array_values(array_intersect($wanted, self::FILTER_STATUSES));
                if ($wanted) {
                    $query->whereIn('status', $wanted);
                }
            })
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $query->where(function ($w) use ($like) {
                    $w->where('tracking_number', 'like', $like)
                        ->orWhere('document_type', 'like', $like)
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like))
                        ->orWhereHas('barangay', fn ($b) => $b->where('name', 'like', $like));
                });
            });

        $byStatus = ReviewAccess::scopeQueue($user, DocumentRequest::query())
            ->select('status', DB::raw('count(*) as c'))->groupBy('status')->pluck('c', 'status');

        $counts = collect(self::FILTER_STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($byStatus[$s] ?? 0)])->all();
        $counts['all'] = (int) $byStatus->sum();
        $counts['open'] = $counts['pending'] + $counts['processing'];

        return Inertia::render('Staff/Documents/Index', [
            'documents' => $q->paginate(20)->withQueryString()->through(fn ($d) => [
                'id'                     => $d->id,
                'tracking_number'        => $d->tracking_number,
                'document_type'          => $d->document_type,
                'purpose'                => $d->purpose,
                'level'                  => $d->level,
                'office'                 => $d->office,
                'fee_total'              => $d->fee_total,
                'is_business_permit'     => $d->isBusinessPermit(),
                'endorsements_cleared'   => $d->endorsements->where('status', 'cleared')->count(),
                'endorsements_total'     => $d->endorsements->count(),
                'requirements_complete'  => $d->requirementsComplete(),
                'required_personal_info' => $resolver->resolveRequiredForRequest($d),
                'resident'               => $resolver->residentSummary($d->user, true),
                'status'                 => $d->status,
                'remarks'                => $d->remarks,
                'citizen'                => $d->user?->name,
                'barangay'               => $d->barangay?->name,
                'created_at'             => $d->created_at->toDateTimeString(),
                'created_human'          => $d->created_at->diffForHumans(),
            ]),
            'transitions' => collect(DocumentRequest::TRANSITIONS)
                ->map(fn ($to) => array_values(array_intersect($to, self::QUEUE_STATUSES)))
                ->all(),
            'counts'  => $counts,
            'filters' => ['status' => $status, 'q' => $search],
        ]);
    }

    public function update(Request $request, DocumentRequest $documentRequest)
    {
        $user = $request->user();

        abort_unless(ReviewAccess::canDecideRequest($user, $documentRequest), 403);

        $data = $request->validate([
            'status'  => ['required', Rule::in(self::QUEUE_STATUSES)],
            'remarks' => [
                Rule::requiredIf(fn () => in_array($request->input('status'), ['rejected', 'revoked', 'needs_resubmission'], true)),
                'nullable', 'string', 'max:500',
            ],
        ]);

        $document = DB::transaction(function () use ($documentRequest, $data, $user) {
            $doc = DocumentRequest::whereKey($documentRequest->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                in_array($data['status'], DocumentRequest::TRANSITIONS[$doc->status] ?? [], true),
                422,
                'Invalid status change.'
            );

            $approving = $data['status'] === 'approved';

            $doc->update([
                'status'         => $data['status'],
                'remarks'        => $data['remarks'] ?? $doc->remarks,
                'processed_by'   => $user->id,
                'issued_at'      => $approving ? now() : $doc->issued_at,
                'signatory_name' => $approving && ! $doc->isCityLevel()
                    ? ($doc->barangay?->captain_name ?? $doc->signatory_name)
                    : $doc->signatory_name,
            ]);

            // A free barangay document needs no payment: it is issued the moment it is approved.
            if ($approving && ! $doc->isCityLevel() && ! $doc->requiresPayment()) {
                $doc->update([
                    'status'      => 'released',
                    'amount_paid' => 0,
                    'released_at' => now(),
                    'released_by' => $user->id,
                ]);
            }

            return $doc;
        });

        if (in_array($data['status'], self::NOTIFY_STATUSES, true)) {
            $document->user?->notify(new DocumentStatusChanged($document));
        }

        return back()->with('success', 'Status updated.');
    }
}
