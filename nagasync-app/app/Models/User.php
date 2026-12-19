<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /**
     * @use HasFactory<UserFactory>
     */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLES = [
        'citizen',
        'barangay_staff',
        'city_staff',
        'treasury',
        'mdrrmo',
        'admin',
    ];

    public const CIVIL_STATUSES = [
        'Single',
        'Married',
        'Widowed',
        'Separated',
    ];

    public const VALID_ID_TYPES = [
        'PhilSys / National ID',
        "Driver's License",
        'Passport',
        'UMID / SSS / GSIS',
        'Postal ID',
        "Voter's ID / COMELEC",
        'PRC ID',
        'Senior Citizen / PWD ID',
        'School / Student ID',
        'Other Government ID',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'barangay_id',
        'birth_date',
        'civil_status',
        'address',
        'years_of_residency',
        'household_members',
        'monthly_income',
        'occupation',
        'valid_id_type',
    ];

    protected $attributes = ['role' => 'citizen'];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at'    => 'datetime',
            'password'             => 'hashed',
            'resident_verified_at' => 'datetime',
            'privacy_consent_at'   => 'datetime',
            'birth_date'           => 'date',
            'years_of_residency'   => 'integer',
            'household_members'    => 'integer',
            'monthly_income'       => 'decimal:2',
        ];
    }

    public function isVerifiedResident(): bool
    {
        return $this->role !== 'citizen' || $this->resident_verified_at !== null;
    }

    public function hasValidIdOnFile(): bool
    {
        return filled($this->valid_id_path);
    }

    public function hasIdPhotoOnFile(): bool
    {
        return filled($this->id_photo_path);
    }

    public function hasProfileAsset(string $source): bool
    {
        return match ($source) {
            DocumentRequirement::PROFILE_VALID_ID => $this->hasValidIdOnFile(),
            DocumentRequirement::PROFILE_ID_PHOTO => $this->hasIdPhotoOnFile(),
            default                               => false,
        };
    }

    /**
     * Map saved resident profile fields (with optional household fallback) to personal_info keys.
     */
    public function profilePersonalInfo(): array
    {
        $address = $this->address;
        $birthDate = $this->birth_date?->toDateString();
        $householdMembers = $this->household_members;
        $monthlyIncome = $this->monthly_income !== null ? (float) $this->monthly_income : null;

        if ($address === null || $householdMembers === null || $monthlyIncome === null || $birthDate === null) {
            $household = $this->headedHouseholds()->withCount('members')->first()
                ?? $this->householdMemberships()->with('household')->first()?->household;

            if ($household) {
                $address ??= trim($household->address_line . ($household->purok_zone ? ", {$household->purok_zone}" : ''));
                $monthlyIncome ??= $household->monthly_income !== null ? (float) $household->monthly_income : null;
                $householdMembers ??= $household->members_count ?? $household->members()->count();
            }

            if ($birthDate === null) {
                $member = $this->householdMemberships()->first(['birth_date']);
                $birthDate = $member?->birth_date?->toDateString();
            }
        }

        return array_filter([
            'birth_date'         => $birthDate,
            'civil_status'       => $this->civil_status,
            'address'            => $address,
            'years_of_residency' => $this->years_of_residency,
            'household_members'  => $householdMembers,
            'monthly_income'     => $monthlyIncome,
            'occupation'         => $this->occupation,
        ], fn ($v) => $v !== null && $v !== '');
    }

        public function barangay()
    {
        return $this->belongsTo(Barangay::class);
    }

    public function documentRequests()
    {
        return $this->hasMany(DocumentRequest::class);
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function routeNotificationForSms(): ?string
{
    return $this->phone;
}
public function verifier()
{
    return $this->belongsTo(User::class, 'resident_verified_by');
}

public function businesses()
{
    return $this->hasMany(Business::class, 'owner_id');
}

public function householdMemberships()
{
    return $this->hasMany(HouseholdMember::class);
}

public function headedHouseholds()
{
    return $this->hasMany(Household::class, 'head_user_id');
}
}