<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DamageReport extends Model
{
    use Auditable;

    protected $fillable = [
        'disaster_event_id',
        'household_id',
        'barangay_id',
        'reported_by',
        'damage_level',
        'evacuation_status',
        'evac_center_name',
        'gps_lat',
        'gps_lng',
        'photo_path',
        'notes',
        'synced_from_offline',
        'reported_at',
    ];

    protected function casts(): array
    {
        return [
            'gps_lat' => 'float',
            'gps_lng' => 'float',
            'synced_from_offline' => 'boolean',
            'reported_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(DisasterEvent::class, 'disaster_event_id');
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
