<?php

namespace App\Http\Controllers;

use App\Models\DocumentRequest;
use App\Models\RequestAttachment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Streams a citizen's uploaded requirement or registration ID from PRIVATE storage.
 * Files are never reachable by a public URL: only the owner, or staff/admin who are
 * allowed to review that resident or request, can open them.
 */
class AttachmentController extends Controller
{
    private const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'application/pdf'];

    public function show(Request $request, RequestAttachment $attachment)
    {
        $doc  = $attachment->documentRequest;
        $user = $request->user();

        abort_unless(
            $doc && ($doc->user_id === $user->id || ReviewAccess::canReview($user, $doc)),
            403
        );

        // A linked NagaSync document has no file of its own.
        abort_if(! $attachment->file_path, 404);

        return $this->streamPrivateFile(
            $attachment->file_path,
            $attachment->original_name ?? 'attachment',
            $attachment->mime_type
        );
    }

    public function residentValidId(Request $request, User $resident)
    {
        $this->authorizeResidentAsset($request->user(), $resident);
        abort_if(! $resident->valid_id_path, 404);

        return $this->streamPrivateFile(
            $resident->valid_id_path,
            $resident->valid_id_original_name ?? 'valid-id',
            $resident->valid_id_mime_type
        );
    }

    public function residentIdPhoto(Request $request, User $resident)
    {
        $this->authorizeResidentAsset($request->user(), $resident);
        abort_if(! $resident->id_photo_path, 404);

        return $this->streamPrivateFile(
            $resident->id_photo_path,
            $resident->id_photo_original_name ?? 'id-photo.jpg',
            $resident->id_photo_mime_type
        );
    }

    private function authorizeResidentAsset(User $actor, User $resident): void
    {
        if ($actor->id === $resident->id || $actor->role === 'admin') {
            return;
        }

        if ($actor->role === 'barangay_staff'
            && $actor->barangay_id !== null
            && (int) $actor->barangay_id === (int) $resident->barangay_id
        ) {
            return;
        }

        if ($actor->role === 'city_staff') {
            $hasReviewableCityRequest = ReviewAccess::scopeQueue(
                $actor,
                DocumentRequest::where('user_id', $resident->id)
            )->exists();

            if ($hasReviewableCityRequest) {
                return;
            }
        }

        abort(403);
    }

    private function streamPrivateFile(string $path, string $originalName, ?string $mimeType)
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        // Only ever serve the types we accept at upload, and never let the browser guess.
        $type = in_array($mimeType, self::ALLOWED_TYPES, true)
            ? $mimeType
            : 'application/octet-stream';

        return $disk->response($path, $originalName, [
            'Content-Type'           => $type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }
}
