<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Services\ResidentDocumentStorage;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('phone')) {
            $this->merge(['phone' => PhoneNumber::clean($this->input('phone'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'phone'              => ['nullable', 'regex:' . PhoneNumber::REGEX],
            'barangay_id'        => ['nullable', 'exists:barangays,id'],
            'birth_date'         => ['nullable', 'date', 'before_or_equal:today'],
            'civil_status'       => ['nullable', Rule::in(User::CIVIL_STATUSES)],
            'address'            => ['nullable', 'string', 'max:255'],
            'years_of_residency' => ['nullable', 'integer', 'min:0', 'max:120'],
            'household_members'  => ['nullable', 'integer', 'min:1', 'max:50'],
            'monthly_income'     => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'occupation'         => ['nullable', 'string', 'max:120'],
            'valid_id_type'      => ['nullable', Rule::in(User::VALID_ID_TYPES)],
            'valid_id'           => ['nullable', ...ResidentDocumentStorage::FILE_RULES],
            'id_photo'           => ['nullable', ...ResidentDocumentStorage::PHOTO_RULES],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a valid Philippine mobile number, e.g. 0917 123 4567.',
        ];
    }
}
