<?php

namespace App\Services;

use App\Models\AssistanceApplication;
use App\Models\AssistanceProgram;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class AssistanceEligibilityService
{
    public function resolveHousehold(User $user): ?Household
    {
        $headed = Household::where('head_user_id', $user->id)->first();
        if ($headed) {
            return $headed;
        }

        $membership = HouseholdMember::with('household')->where('user_id', $user->id)->first();

        return $membership?->household;
    }

    public function validateEligibility(
        AssistanceProgram $program,
        User $user,
        ?Household $household,
        array $input
    ): void {
        if (! $program->is_active) {
            throw ValidationException::withMessages([
                'assistance_program_id' => 'This assistance program is currently inactive.',
            ]);
        }

        if ($program->module === '4ps') {
            if (! $household || ! $household->is_4ps) {
                throw ValidationException::withMessages([
                    'assistance_program_id' => "{$program->name} requires an active 4Ps-tagged household profile.",
                ]);
            }

            if (! $household->members()->exists()) {
                throw ValidationException::withMessages([
                    'assistance_program_id' => '4Ps applications require at least one registered household member.',
                ]);
            }
        }

        if ($program->module === 'educational') {
            $level = $input['education_level'] ?? null;
            if (! $level || ! in_array($level, $program->eligible_levels ?? [], true)) {
                throw ValidationException::withMessages([
                    'education_level' => "{$program->name} does not cover the selected education level.",
                ]);
            }

            $lrn = trim((string) ($input['student_lrn'] ?? ''));
            if ($lrn === '') {
                throw ValidationException::withMessages([
                    'student_lrn' => 'Student Learner Reference Number (LRN) is required for educational assistance.',
                ]);
            }

            if ($program->requires_4ps && (! $household || ! $household->is_4ps)) {
                throw ValidationException::withMessages([
                    'assistance_program_id' => "{$program->name} requires an active 4Ps-tagged household profile.",
                ]);
            }

            if ($program->excludes_national_grant && ! empty($input['has_other_national_grant'])) {
                throw ValidationException::withMessages([
                    'has_other_national_grant' => "{$program->name} is not available to scholars already receiving another government grant.",
                ]);
            }

            // LRN deduplication across active applications in the same semester/term
            $duplicateLrn = AssistanceApplication::query()
                ->where('student_lrn', $lrn)
                ->whereIn('status', AssistanceApplication::OPEN_STATUSES)
                ->whereHas('program', fn ($q) => $q
                    ->where('module', 'educational')
                    ->when($program->term, fn ($t) => $t->where('term', $program->term)))
                ->exists();

            if ($duplicateLrn) {
                throw ValidationException::withMessages([
                    'student_lrn' => "An active or approved educational assistance application already exists for LRN {$lrn} this term.",
                ]);
            }

            // Household scholar cap check
            if ($household && $program->household_cap) {
                $householdCount = AssistanceApplication::query()
                    ->where('household_id', $household->id)
                    ->whereIn('status', [...AssistanceApplication::OPEN_STATUSES, 'disbursed'])
                    ->whereHas('program', fn ($q) => $q
                        ->where('module', 'educational')
                        ->when($program->term, fn ($t) => $t->where('term', $program->term)))
                    ->count();

                if ($householdCount >= $program->household_cap) {
                    throw ValidationException::withMessages([
                        'assistance_program_id' => "Household limit of {$program->household_cap} scholars for {$program->term} has already been reached.",
                    ]);
                }
            }
        }
    }
}
