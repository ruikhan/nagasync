<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReliefWave extends Model
{
    use Auditable;

    protected $fillable = [
        'disaster_event_id',
        'barangay_id',
        'wave_name',
        'pack_contents',
        'total_packs_allocated',
        'packs_distributed',
        'unit_cost',
        'status',
        'opened_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'total_packs_allocated' => 'integer',
            'packs_distributed' => 'integer',
            'unit_cost' => 'float',
            'opened_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(DisasterEvent::class, 'disaster_event_id');
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(ReliefClaim::class);
    }
}
