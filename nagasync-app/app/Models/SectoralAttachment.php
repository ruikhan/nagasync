<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SectoralAttachment extends Model
{
    protected $fillable = [
        'sectoral_registration_id',
        'document_label',
        'file_path',
        'original_name',
        'mime_type',
        'size',
    ];

    public function registration()
    {
        return $this->belongsTo(SectoralRegistration::class, 'sectoral_registration_id');
    }
}
