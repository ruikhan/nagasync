<?php

namespace App\Http\Controllers\Citizen;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ReviewAccess;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Services\DocumentProfileResolver;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * PDF certificate for a RELEASED barangay document or Business Permit.
 * Restricted strictly to authorized reviewing staff / admins so citizens
 * claim tampered-resistant office-printed copies using their QR code.
 */
class CertificateController extends Controller
{
    private const IMAGES = ['image/jpeg', 'image/png'];

    public function show(Request $request, DocumentRequest $documentRequest, DocumentProfileResolver $resolver)
    {
        $user = $request->user();

        $isBusinessPermit = $documentRequest->isBusinessPermit();

        abort_unless(ReviewAccess::canReview($user, $documentRequest), 403);
        abort_if($documentRequest->isCityLevel() && ! $isBusinessPermit, 404);
        abort_unless($documentRequest->status === 'released', 404); // only valid documents get a certificate

        AuditLog::create([
            'user_id'        => $user->id,
            'action'         => 'certificate_downloaded',
            'auditable_type' => DocumentRequest::class,
            'auditable_id'   => $documentRequest->id,
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        $doc = $documentRequest->load(['user', 'barangay', 'attachments.requirement', 'endorsements.reviewer:id,name']);

        $qr = 'data:image/svg+xml;base64,' . base64_encode(
            (string) QrCode::format('svg')->size(110)->margin(0)->generate($doc->verificationUrl())
        );
        $issued = ($doc->released_at ?? $doc->issued_at)?->format('F j, Y');

        $raw = array_merge(
            $doc->user ? $resolver->prefillFor($doc->user, $doc->document_type) : [],
            $doc->personal_info ?? []
        );

        if ($isBusinessPermit) {
            $pdf = Pdf::loadView('certificates.business_permit', [
                'doc'          => $doc,
                'name'         => mb_strtoupper($doc->user->name),
                'barangay'     => $doc->barangay?->name,
                'raw'          => $raw,
                'endorsements' => $doc->endorsements,
                'qr'           => $qr,
                'issued'       => $issued,
            ])->setPaper('a4');

            return $pdf->stream($doc->tracking_number . '-permit.pdf');
        }

        $fields = collect($resolver->fieldsFor($doc->document_type))->keyBy('key');
        $info = collect($raw)->mapWithKeys(function ($v, $k) use ($fields) {
            $f = $fields[$k] ?? null;
            if (($f['type'] ?? null) === 'date') {
                try { $v = Carbon::parse($v)->format('F j, Y'); } catch (\Throwable) { /* print as entered */ }
            }

            return [($f['label'] ?? ucfirst(str_replace('_', ' ', $k))) => $v];
        });

        $sigPath = $doc->signatory_signature_path
            ?: (($doc->signatory_name === null || $doc->signatory_name === $doc->barangay?->captain_name)
                ? $doc->barangay?->captain_signature_path : null);

        // Use the request's 1x1 photo attachment, falling back to the resident's saved registration photo
        $photoAtt = $doc->attachments->first(fn ($a) => $a->requirement?->name === 'Recent 1x1 photo');
        $photoPath = $photoAtt?->file_path ?: $doc->user?->id_photo_path;

        $pdf = Pdf::loadView('certificates.barangay', [
            'doc'       => $doc,
            'name'      => mb_strtoupper($doc->user->name),
            'barangay'  => $doc->barangay?->name,
            'info'      => $info,
            'raw'       => $raw,
            'captain'   => $doc->signatory_name ?: $doc->barangay?->captain_name,
            'signature' => $this->dataUri($sigPath),
            'photo'     => $photoPath ? $this->dataUri($photoPath) : null,
            'qr'        => $qr,
            'issued'    => $issued,
        ])->setPaper('a4');

        return $pdf->stream($doc->tracking_number . '.pdf');
    }

    /** Embed a private image (jpg/png) as a data URI so dompdf needs no public URL. */
    private function dataUri(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($path) || $disk->size($path) > 5 * 1024 * 1024) {
            return null;
        }

        $mime = $disk->mimeType($path);

        return in_array($mime, self::IMAGES, true) ? "data:{$mime};base64," . base64_encode($disk->get($path)) : null;
    }
}
