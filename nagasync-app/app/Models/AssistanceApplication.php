<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class AssistanceApplication extends Model
{
    use Auditable;

    public const CATEGORIES = ['educational', '4ps', 'medical', 'burial', 'food_transport'];

    public const PAYOUT_MODES = ['cash', 'ewallet', 'guarantee_letter', 'landbank_atm'];

    public const EDUCATIONAL_STATUSES = ['eligibility_pending', 'eligibility_approved', 'submitted', 'brgy_endorsed', 'assessed', 'approved', 'disbursed', 'rejected'];
    public const AICS_STATUSES = ['submitted', 'brgy_verified', 'case_assessed', 'approved_gl_cash', 'released', 'rejected'];

    public const OPEN_STATUSES = [
        'eligibility_pending',
        'eligibility_approved',
        'submitted',
        'brgy_endorsed',
        'brgy_verified',
        'assessed',
        'case_assessed',
        'approved',
        'approved_gl_cash',
    ];

    protected $fillable = [
        'tracking_number',
        'assistance_program_id',
        'user_id',
        'household_id',
        'barangay_id',
        'category',
        'is_emergency',
        'sla_due_at',
        'status',
        'beneficiary_name',
        'student_lrn',
        'education_level',
        'school_name',
        'has_other_national_grant',
        'supporting_notes',
        'remarks',
        'indigency_document_id',
        'barangay_endorsed_by',
        'barangay_endorsed_at',
        'gis_data',
        'grant_amount',
        'payout_mode',
        'release_schedule_status',
        'release_announcement',
        'landbank_card_last4',
        'partner_facility',
        'assessed_by',
        'assessed_at',
        'approved_by',
        'approved_at',
        'disbursed_by',
        'disbursed_at',
        'disbursement_ref',
    ];

    protected $attributes = [
        'status'                   => 'submitted',
        'is_emergency'             => false,
        'has_other_national_grant' => false,
        'payout_mode'              => 'cash',
        'release_schedule_status'  => 'tba',
    ];

    protected $casts = [
        'is_emergency'             => 'boolean',
        'has_other_national_grant' => 'boolean',
        'sla_due_at'               => 'datetime',
        'barangay_endorsed_at'     => 'datetime',
        'assessed_at'              => 'datetime',
        'approved_at'              => 'datetime',
        'disbursed_at'             => 'datetime',
        'gis_data'                 => 'array',
        'grant_amount'             => 'decimal:2',
    ];

    public static function generateTrackingNumber(): string
    {
        do {
            $number = 'AS-' . now()->format('Y') . '-' . strtoupper(Str::random(7));
        } while (static::where('tracking_number', $number)->exists());

        return $number;
    }

    public function verificationUrl(): string
    {
        return URL::signedRoute('assistance.verify', ['assistanceApplication' => $this->tracking_number]);
    }

    public function isAics(): bool
    {
        return ! in_array($this->category, ['educational', '4ps'], true);
    }

    public function isApprovedForRelease(): bool
    {
        return in_array($this->status, ['approved', 'approved_gl_cash'], true);
    }

    public function isReleased(): bool
    {
        return in_array($this->status, ['disbursed', 'released'], true);
    }

    public function program() { return $this->belongsTo(AssistanceProgram::class, 'assistance_program_id'); }
    public function user() { return $this->belongsTo(User::class); }
    public function household() { return $this->belongsTo(Household::class); }
    public function barangay() { return $this->belongsTo(Barangay::class); }
    public function indigencyDocument() { return $this->belongsTo(DocumentRequest::class, 'indigency_document_id'); }
    public function endorser() { return $this->belongsTo(User::class, 'barangay_endorsed_by'); }
    public function assessor() { return $this->belongsTo(User::class, 'assessed_by'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
    public function disburser() { return $this->belongsTo(User::class, 'disbursed_by'); }
    public function attachments() { return $this->hasMany(AssistanceAttachment::class); }
}
