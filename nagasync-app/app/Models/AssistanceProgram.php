<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class AssistanceProgram extends Model
{
    use Auditable;

    public const MODULES = ['educational', '4ps', 'aics'];

    public const EDUCATION_LEVELS = ['elementary', 'jhs', 'shs', 'vocational', 'college'];

    protected $fillable = [
        'code',
        'name',
        'module',
        'agency',
        'tier_scope',
        'term',
        'eligible_levels',
        'grant_tiers',
        'required_documents',
        'household_cap',
        'budget_allocated',
        'budget_reserved',
        'budget_disbursed',
        'requires_4ps',
        'excludes_national_grant',
        'is_active',
    ];

    protected $casts = [
        'eligible_levels'         => 'array',
        'grant_tiers'             => 'array',
        'required_documents'      => 'array',
        'household_cap'           => 'integer',
        'budget_allocated'        => 'decimal:2',
        'budget_reserved'         => 'decimal:2',
        'budget_disbursed'        => 'decimal:2',
        'requires_4ps'            => 'boolean',
        'excludes_national_grant' => 'boolean',
        'is_active'               => 'boolean',
    ];

    public function applications()
    {
        return $this->hasMany(AssistanceApplication::class);
    }

    public function remainingBudget(): float
    {
        return max(0.0, (float) $this->budget_allocated - (float) $this->budget_reserved);
    }

    public function defaultGrantFor(?string $level): ?float
    {
        if (! $level || empty($this->grant_tiers)) {
            return null;
        }

        return isset($this->grant_tiers[$level]) ? (float) $this->grant_tiers[$level] : null;
    }
}
