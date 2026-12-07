<?php

namespace App\Rules;

use App\Models\Beneficiary;
use App\Models\Employee;
use App\Models\FamilyMemberAddition;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniqueBeneficiaryNationalId implements ValidationRule
{
    /**
     * @param  list<string>  $siblingNationalIds
     */
    public function __construct(
        public readonly ?int $ignoreRegistrationId = null,
        public readonly ?string $employeeNationalId = null,
        public readonly array $siblingNationalIds = [],
        public readonly ?int $ignoreAdditionId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return;
        }

        $nationalId = trim((string) $value);

        if ($nationalId === '') {
            return;
        }

        if (filled($this->employeeNationalId) && $nationalId === trim($this->employeeNationalId)) {
            $fail('لا يمكن استخدام الرقم الوطني للموظف نفسه كمستفيد.');

            return;
        }

        if (in_array($nationalId, $this->normalizedSiblingNationalIds(), true)) {
            $fail('هذا الرقم الوطني مضاف بالفعل لمستفيد آخر في هذه الاستمارة.');

            return;
        }

        $existingEmployee = Employee::query()
            ->whereNotNull('national_id')
            ->where('national_id', '!=', '')
            ->where('national_id', $nationalId)
            ->first();

        if ($existingEmployee !== null) {
            $fail('هذا الرقم الوطني يخص موظفاً مسجّلاً ('.$existingEmployee->full_name.'). لا يمكن إضافته كفرد عائلة.');

            return;
        }

        $existing = Beneficiary::query()
            ->with('medicalRegistration')
            ->whereNotNull('national_id')
            ->where('national_id', '!=', '')
            ->where('national_id', $nationalId)
            ->when(
                $this->ignoreRegistrationId !== null,
                fn ($query) => $query->where('medical_registration_id', '!=', $this->ignoreRegistrationId),
            )
            ->first();

        if ($existing === null) {
            $this->failWhenAwaitingApprovalElsewhere($nationalId, $fail);

            return;
        }

        $owner = $existing->medicalRegistration?->full_name;

        $fail($owner
            ? "هذا الرقم الوطني مسجّل بالفعل ضمن عائلة {$owner}."
            : 'هذا الرقم الوطني مسجّل بالفعل كمستفيد لموظف آخر.');
    }

    /**
     * A family member added after approval in another family still holds
     * their national ID while it waits for review.
     */
    protected function failWhenAwaitingApprovalElsewhere(string $nationalId, Closure $fail): void
    {
        $addition = FamilyMemberAddition::query()
            ->outstanding()
            ->with('medicalRegistration')
            ->where('national_id', $nationalId)
            ->when(
                $this->ignoreRegistrationId !== null,
                fn ($query) => $query->where('medical_registration_id', '!=', $this->ignoreRegistrationId),
            )
            ->when(
                $this->ignoreAdditionId !== null,
                fn ($query) => $query->whereKeyNot($this->ignoreAdditionId),
            )
            ->first();

        if ($addition === null) {
            return;
        }

        $owner = $addition->medicalRegistration?->full_name;

        $fail($owner
            ? "هذا الرقم الوطني مضاف بالفعل ضمن عائلة {$owner} وبانتظار المراجعة."
            : 'هذا الرقم الوطني مضاف بالفعل لموظف آخر وبانتظار المراجعة.');
    }

    /**
     * @return list<string>
     */
    protected function normalizedSiblingNationalIds(): array
    {
        return array_values(array_filter(
            array_map(
                fn (string $nationalId): string => trim($nationalId),
                $this->siblingNationalIds,
            ),
            fn (string $nationalId): bool => $nationalId !== '',
        ));
    }
}
