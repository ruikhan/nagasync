<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class SectoralPayrollItem extends Model
{
    use Auditable;

    protected $fillable = [
        'sectoral_payroll_id',
        'sectoral_registration_id',
        'user_id',
        'barangay_id',
        'amount',
        'status',
        'disbursement_ref',
        'disbursed_by',
        'disbursed_at',
    ];

    protected $attributes = [
        'status' => 'pending',
    ];

    protected $casts = [
        'amount'       => 'decimal:2',
        'disbursed_at' => 'datetime',
    ];

    public function payroll() { return $this->belongsTo(SectoralPayroll::class, 'sectoral_payroll_id'); }
    public function registration() { return $this->belongsTo(SectoralRegistration::class, 'sectoral_registration_id'); }
    public function user() { return $this->belongsTo(User::class); }
    public function barangay() { return $this->belongsTo(Barangay::class); }
    public function disburser() { return $this->belongsTo(User::class, 'disbursed_by'); }
}
