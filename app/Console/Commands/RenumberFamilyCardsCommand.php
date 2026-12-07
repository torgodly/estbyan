<?php

namespace App\Console\Commands;

use App\Models\Beneficiary;
use App\Models\Employee;
use App\Services\InsuranceCardNumberAssigner;
use App\Support\InsuranceCardNumber;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

#[Signature('insurance-cards:renumber {employee_number : The exact employee number, e.g. 002788} {--dry-run : Only show what would change} {--force : Skip the confirmation}')]
#[Description('Give an employee and all their active family members new unique card numbers (printed cards must be printed again)')]
class RenumberFamilyCardsCommand extends Command
{
    public function handle(InsuranceCardNumberAssigner $assigner): int
    {
        $employeeNumber = (string) $this->argument('employee_number');

        $employee = Employee::query()->where('employee_number', $employeeNumber)->first();

        if ($employee === null) {
            $this->error("Employee #{$employeeNumber} not found.");

            return self::FAILURE;
        }

        $familyMembers = $this->familyMembers($employee);

        $this->info("#{$employee->employee_number} {$employee->full_name}");
        $this->table(
            ['Who', 'Name', 'Card number', 'Printed'],
            [
                ['Employee', $employee->full_name, $employee->cardNumberLabel(), $employee->card_printed_at ? 'yes' : 'no'],
                ...$familyMembers->map(fn (Beneficiary $member): array => [
                    "Family #{$member->id}",
                    $member->full_name,
                    $member->cardNumberLabel(),
                    $member->card_printed_at ? 'yes' : 'no',
                ])->all(),
            ],
        );

        if ($employee->cardsAreDelivered()) {
            $this->warn('Cards of this family are already marked delivered. The delivered cards carry the old numbers.');
        }

        if ($this->option('dry-run')) {
            $this->line('Dry run: nothing changed.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Give all these people new card numbers? Printed cards will need to be printed again.')) {
            $this->line('Nothing changed.');

            return self::SUCCESS;
        }

        $changes = DB::transaction(fn (): array => $this->renumber($assigner, $employee, $familyMembers));

        $this->info('Card numbers changed:');
        $this->table(['Who', 'Old', 'New'], $changes);

        return self::SUCCESS;
    }

    /**
     * Active family members from every registration of the employee. Cancelled members keep
     * their numbers so those stay reserved.
     *
     * @return Collection<int, Beneficiary>
     */
    private function familyMembers(Employee $employee): Collection
    {
        return Beneficiary::query()
            ->whereHas('medicalRegistration', fn ($query) => $query->where('employee_id', $employee->id))
            ->orderBy('id')
            ->get();
    }

    /**
     * New numbers are saved one by one inside the transaction, so each new number is seen as
     * taken before the next one is picked. The same person registered twice under this employee
     * keeps sharing one number.
     *
     * @param  Collection<int, Beneficiary>  $familyMembers
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function renumber(InsuranceCardNumberAssigner $assigner, Employee $employee, Collection $familyMembers): array
    {
        $changes = [];

        $oldNumber = $employee->cardNumberLabel();
        $employee->forceFill([
            'card_number' => $assigner->nextUniqueCardNumber(),
            'card_printed_at' => null,
        ])->save();
        $changes[] = ['Employee', $oldNumber, $employee->cardNumberLabel()];

        /** @var array<string, string> $numbersByIdentity */
        $numbersByIdentity = [];

        foreach ($familyMembers as $member) {
            $identityKey = InsuranceCardNumber::identityKey(
                $member->national_id,
                $member->passport_number,
                $member->full_name,
                $member->date_of_birth,
            );

            $numbersByIdentity[$identityKey] ??= $assigner->nextUniqueCardNumber();

            $oldNumber = $member->cardNumberLabel();
            $member->forceFill([
                'card_number' => $numbersByIdentity[$identityKey],
                'card_printed_at' => null,
            ])->save();
            $changes[] = ["Family #{$member->id} {$member->full_name}", $oldNumber, $member->cardNumberLabel()];
        }

        return $changes;
    }
}
