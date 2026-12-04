<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Household extends Model
{
    use Auditable;

    public const HAZARD_ZONES = ['none', 'flood', 'landslide', 'coastal', 'multi'];

    protected $fillable = [
        'household_code',
        'barangay_id',
        'head_user_id',
        'address_line',
        'purok_zone',
        'hazard_zone',
        'is_4ps',
        'monthly_income',
        'notes',
    ];

    protected $attributes = [
        'hazard_zone' => 'none',
        'is_4ps'      => false,
    ];

    protected $casts = [
        'is_4ps'         => 'boolean',
        'monthly_income' => 'integer',
        'verified_at'    => 'datetime',
    ];

    public static function generateCode(): string
    {
        do {
            $code = 'HH-' . now()->format('Y') . '-' . strtoupper(Str::random(5));
        } while (static::where('household_code', $code)->exists());

        return $code;
    }

    public function barangay()
    {
        return $this->belongsTo(Barangay::class);
    }

    public function head()
    {
        return $this->belongsTo(User::class, 'head_user_id');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function members()
    {
        return $this->hasMany(HouseholdMember::class);
    }
}
