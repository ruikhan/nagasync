<?php

namespace App\Services;

use App\Models\RequestAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Manages private disk storage for resident registration documents (Valid ID & 1x1 photo).
 * Files stay on the private 'local' disk and are never deleted while still referenced by a request.
 */
class ResidentDocumentStorage
{
    public const FILE_RULES  = ['file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'];
    public const PHOTO_RULES = ['file', 'mimes:jpg,jpeg,png', 'max:5120'];

    public function storeValidId(User $user, UploadedFile $file, ?string $idType = null): string
    {
        $oldPath = $user->valid_id_path;
        $path = $file->store("residents/{$user->id}", 'local');

        $user->forceFill([
            'valid_id_type'          => $idType ?: $user->valid_id_type,
            'valid_id_path'          => $path,
            'valid_id_original_name' => $file->getClientOriginalName(),
            'valid_id_mime_type'     => $file->getMimeType(),
            'valid_id_size'          => $file->getSize(),
        ])->save();

        $this->deleteIfUnreferenced($oldPath, $path);

        return $path;
    }

    public function storeIdPhoto(User $user, UploadedFile $file): string
    {
        $oldPath = $user->id_photo_path;
        $path = $file->store("residents/{$user->id}", 'local');

        $user->forceFill([
            'id_photo_path'          => $path,
            'id_photo_original_name' => $file->getClientOriginalName(),
            'id_photo_mime_type'     => $file->getMimeType(),
            'id_photo_size'          => $file->getSize(),
        ])->save();

        $this->deleteIfUnreferenced($oldPath, $path);

        return $path;
    }

    private function deleteIfUnreferenced(?string $oldPath, string $newPath): void
    {
        if (! $oldPath || $oldPath === $newPath) {
            return;
        }

        if (! RequestAttachment::where('file_path', $oldPath)->exists()) {
            Storage::disk('local')->delete($oldPath);
        }
    }
}
