<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SectoralPayroll extends Model
{
    use Auditable;

    protected $fillable = [
        'payroll_code',
        'quarter',
        'stipend_amount',
        'status',
        'generated_by',
        'completed_at',
    ];

    protected $attributes = [
        'status' => 'open',
    ];

    protected $casts = [
        'stipend_amount' => 'decimal:2',
        'completed_at'   => 'datetime',
    ];

    public static function generateCode(string $quarter): string
    {
        do {
            $code = 'PAY-' . strtoupper($quarter) . '-' . strtoupper(Str::random(4));
        } while (static::where('payroll_code', $code)->exists());

        return $code;
    }

    public function items() { return $this->hasMany(SectoralPayrollItem::class); }
    public function generator() { return $this->belongsTo(User::class, 'generated_by'); }
}
