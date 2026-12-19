<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReliefClaim extends Model
{
    use Auditable;

    protected $fillable = [
        'relief_wave_id',
        'household_id',
        'distributed_by',
        'packs_count',
        'claim_method',
        'claimed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'packs_count' => 'integer',
            'claimed_at' => 'datetime',
        ];
    }

    public function wave(): BelongsTo
    {
        return $this->belongsTo(ReliefWave::class, 'relief_wave_id');
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function distributor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'distributed_by');
    }
}
