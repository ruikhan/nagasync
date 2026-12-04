<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class SectoralRegistration extends Model
{
    use Auditable;

    public const SECTORS = ['senior', 'pwd', 'solo_parent'];

    public const STATUSES = [
        'registry_pending',
        'brgy_confirmed',
        'verified_member',
        'id_issued',
        'payroll_active',
        'rejected',
    ];

    public const PVC_STATUSES = ['none', 'queued', 'printed', 'claimed'];

    public const OFFICE_FOR_SECTOR = [
        'senior'      => 'osca',
        'pwd'         => 'pdao',
        'solo_parent' => 'cswdo',
    ];

    protected $fillable = [
        'tracking_number',
        'user_id',
        'household_id',
        'barangay_id',
        'sector_type',
        'status',
        'full_name',
        'birth_date',
        'disability_type',
        'solo_parent_reason',
        'dependents_count',
        'is_indigent',
        'id_number',
        'renewal_due_at',
        'last_reminder_sent_at',
        'pvc_print_status',
        'remarks',
        'brgy_confirmed_by',
        'brgy_confirmed_at',
        'validated_by',
        'validated_at',
        'issued_by',
        'issued_at',
    ];

    protected $attributes = [
        'status'           => 'registry_pending',
        'dependents_count' => 0,
        'is_indigent'      => false,
        'pvc_print_status' => 'none',
    ];

    protected $casts = [
        'birth_date'            => 'date',
        'renewal_due_at'        => 'date',
        'dependents_count'      => 'integer',
        'is_indigent'           => 'boolean',
        'last_reminder_sent_at' => 'datetime',
        'brgy_confirmed_at'     => 'datetime',
        'validated_at'          => 'datetime',
        'issued_at'             => 'datetime',
    ];

    public static function generateTrackingNumber(): string
    {
        do {
            $number = 'SEC-' . now()->format('Y') . '-' . strtoupper(Str::random(7));
        } while (static::where('tracking_number', $number)->exists());

        return $number;
    }

    public static function generateSectoralIdNumber(string $sector): string
    {
        $prefix = match ($sector) {
            'senior'      => 'OSCA',
            'pwd'         => 'PDAO',
            'solo_parent' => 'SOLO',
            default       => 'SEC',
        };

        do {
            $id = $prefix . '-' . now()->format('Y') . '-' . strtoupper(Str::random(6));
        } while (static::where('id_number', $id)->exists());

        return $id;
    }

    public function verificationUrl(): string
    {
        return URL::signedRoute('sectoral.verify', ['sectoralRegistration' => $this->tracking_number]);
    }

    public function hasActiveId(): bool
    {
        return in_array($this->status, ['id_issued', 'payroll_active'], true);
    }

    public function eligibleForPension(): bool
    {
        return $this->is_indigent
            && in_array($this->sector_type, ['senior', 'pwd'], true)
            && $this->hasActiveId();
    }

    public function user() { return $this->belongsTo(User::class); }
    public function household() { return $this->belongsTo(Household::class); }
    public function barangay() { return $this->belongsTo(Barangay::class); }
    public function attachments() { return $this->hasMany(SectoralAttachment::class); }
    public function payrollItems() { return $this->hasMany(SectoralPayrollItem::class); }
    public function brgyConfirmer() { return $this->belongsTo(User::class, 'brgy_confirmed_by'); }
    public function validator() { return $this->belongsTo(User::class, 'validated_by'); }
    public function issuer() { return $this->belongsTo(User::class, 'issued_by'); }
}
