<?php

use App\Enums\BeneficiaryCancellationReason;
use App\Models\Beneficiary;
use App\Models\Employee;
use App\Models\MedicalRegistration;
use App\Support\InsuranceCardNumber;

it('gives the employee and every active family member new unique card numbers', function () {
    $registration = MedicalRegistration::factory()->create();
    $employee = $registration->employee;
    $employee->forceFill(['employee_number' => '002788'])->save();
    $employee->markCardPrinted();

    $wife = Beneficiary::factory()->create(['medical_registration_id' => $registration->id]);
    $son = Beneficiary::factory()->create(['medical_registration_id' => $registration->id]);
    $wife->markCardPrinted();

    $cancelled = Beneficiary::factory()->create(['medical_registration_id' => $registration->id]);
    $cancelled->cancel(BeneficiaryCancellationReason::EmployeeDuplicate);

    $otherEmployee = Employee::factory()->create();

    $before = [
        'employee' => $employee->fresh()->card_number,
        'wife' => $wife->fresh()->card_number,
        'son' => $son->fresh()->card_number,
        'cancelled' => Beneficiary::queryWithCancelled()->find($cancelled->id)->card_number,
        'other' => $otherEmployee->card_number,
    ];

    $this->artisan('insurance-cards:renumber', ['employee_number' => '002788'])
        ->expectsConfirmation('Give all these people new card numbers? Printed cards will need to be printed again.', 'yes')
        ->expectsOutputToContain('Card numbers changed:')
        ->assertSuccessful();

    $employee->refresh();
    $wife->refresh();
    $son->refresh();

    $after = [$employee->card_number, $wife->card_number, $son->card_number];

    expect($employee->card_number)->not->toBe($before['employee'])
        ->and($wife->card_number)->not->toBe($before['wife'])
        ->and($son->card_number)->not->toBe($before['son'])
        ->and(collect($after)->every(fn (string $number): bool => InsuranceCardNumber::isCurrent($number)))->toBeTrue()
        ->and(collect($after)->unique())->toHaveCount(3)
        ->and($after)->not->toContain($before['cancelled'])
        ->and($after)->not->toContain($before['other'])
        ->and($employee->card_printed_at)->toBeNull()
        ->and($wife->card_printed_at)->toBeNull()
        ->and(Beneficiary::queryWithCancelled()->find($cancelled->id)->card_number)->toBe($before['cancelled'])
        ->and($otherEmployee->fresh()->card_number)->toBe($before['other']);
});

it('keeps one shared number for the same person registered twice under the employee', function () {
    $employee = Employee::factory()->create(['employee_number' => '002788']);
    $first = MedicalRegistration::factory()->create(['employee_id' => $employee->id]);
    $second = MedicalRegistration::factory()->create(['employee_id' => $employee->id]);

    $original = Beneficiary::factory()->create(['medical_registration_id' => $first->id]);
    $copy = Beneficiary::factory()->create([
        'medical_registration_id' => $second->id,
        'national_id' => $original->national_id,
        'full_name' => $original->full_name,
    ]);

    $this->artisan('insurance-cards:renumber', ['employee_number' => '002788', '--force' => true])
        ->assertSuccessful();

    expect($copy->fresh()->card_number)->toBe($original->fresh()->card_number)
        ->and($original->fresh()->card_number)->not->toBe($employee->fresh()->card_number);
});

it('changes nothing on a dry run or when not confirmed', function () {
    $registration = MedicalRegistration::factory()->create();
    $registration->employee->forceFill(['employee_number' => '002788'])->save();
    $member = Beneficiary::factory()->create(['medical_registration_id' => $registration->id]);

    $employeeNumber = $registration->employee->fresh()->card_number;
    $memberNumber = $member->fresh()->card_number;

    $this->artisan('insurance-cards:renumber', ['employee_number' => '002788', '--dry-run' => true])
        ->expectsOutputToContain('Dry run: nothing changed.')
        ->assertSuccessful();

    $this->artisan('insurance-cards:renumber', ['employee_number' => '002788'])
        ->expectsConfirmation('Give all these people new card numbers? Printed cards will need to be printed again.', 'no')
        ->expectsOutputToContain('Nothing changed.')
        ->assertSuccessful();

    expect($registration->employee->fresh()->card_number)->toBe($employeeNumber)
        ->and($member->fresh()->card_number)->toBe($memberNumber);
});

it('fails when the employee does not exist', function () {
    $this->artisan('insurance-cards:renumber', ['employee_number' => '002788'])
        ->expectsOutputToContain('Employee #002788 not found.')
        ->assertFailed();
});
