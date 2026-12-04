<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssistanceAttachment extends Model
{
    protected $fillable = [
        'assistance_application_id',
        'document_label',
        'file_path',
        'original_name',
        'mime_type',
        'size',
    ];

    public function application()
    {
        return $this->belongsTo(AssistanceApplication::class, 'assistance_application_id');
    }
}
