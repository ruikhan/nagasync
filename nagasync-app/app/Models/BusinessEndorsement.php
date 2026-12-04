<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class BusinessEndorsement extends Model
{
    use Auditable;

    public const DEPARTMENTS = ['zoning', 'health', 'engineering', 'bfp'];

    public const DOCUMENT_TYPES = ['Business Permit (New)', 'Business Permit (Renewal)'];

    public const STATUSES = ['pending', 'cleared', 'flagged'];

    protected $fillable = [
        'document_request_id',
        'department',
        'status',
        'remarks',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $attributes = [
        'status' => 'pending',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];

    public function documentRequest()
    {
        return $this->belongsTo(DocumentRequest::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
