<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class HouseholdMember extends Model
{
    use Auditable;

    public const RELATIONSHIPS = ['head', 'spouse', 'child', 'parent', 'sibling', 'dependent', 'other'];

    public const SECTOR_FLAGS = ['senior', 'pwd', 'solo_parent', '4ps_monitored', 'infant', 'bedridden', 'pregnant'];

    protected $fillable = [
        'household_id',
        'user_id',
        'full_name',
        'relationship',
        'birth_date',
        'student_lrn',
        'sector_flags',
    ];

    protected $casts = [
        'birth_date'   => 'date',
        'sector_flags' => 'array',
    ];

    public function household()
    {
        return $this->belongsTo(Household::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
