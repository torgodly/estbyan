<?php

use App\Enums\FamilyMemberAdditionStatus;
use App\Enums\RegistrationStatus;
use App\Filament\Pages\DeliveredInsuranceCardsReport;
use App\Filament\Pages\FullyPrintedInsuranceCardsReport;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Filament\Resources\FamilyMemberAdditions\Pages\ListFamilyMemberAdditions;
use App\Filament\Resources\MedicalRegistrations\Pages\ListMedicalRegistrations;
use App\Filament\Resources\PendingReviews\Pages\ListPendingReviews;
use App\Filament\Resources\ReviewFlags\Pages\ListReviewFlags;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Beneficiary;
use App\Models\FamilyMemberAddition;
use App\Models\MedicalRegistration;
use App\Models\RegistrationReviewLog;
use App\Models\ReviewFlag;
use App\Models\User;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\ImageColumn;
use Livewire\Livewire;

/**
 * Columns that are pictures or show the same value on every row.
 */
const UNSORTABLE_TABLE_COLUMNS = ['photo', 'employee_photo_path', 'delivery_status', 'print_status'];

function seedSortableTableData(): void
{
    $registration = MedicalRegistration::factory()->approved()->create(['reviewed_by' => User::factory()]);
    MedicalRegistration::factory()->declined()->create();
    MedicalRegistration::factory()->submitted()->create();

    Beneficiary::factory()->create(['medical_registration_id' => $registration->id]);

    $registration->employee->forceFill([
        'card_printed_at' => now(),
        'cards_delivered_at' => now(),
    ])->save();

    FamilyMemberAddition::factory()->pending()->create(['medical_registration_id' => $registration->id]);
    FamilyMemberAddition::factory()->declined()->create(['medical_registration_id' => $registration->id]);

    ReviewFlag::factory()->create();
    ReviewFlag::factory()->resolved()->create([
        'flaggable_type' => (new Beneficiary)->getMorphClass(),
        'flaggable_id' => Beneficiary::factory()->create(['medical_registration_id' => $registration->id])->id,
    ]);
}

it('lets every column header of every table be sorted both ways', function (string $page, string $role) {
    seedSortableTableData();

    $this->actingAs(User::factory()->{$role}()->create());

    $component = Livewire::test($page)->assertSuccessful();

    $columns = collect($component->instance()->getTable()->getColumns())
        ->reject(fn (Column $column): bool => $column instanceof ImageColumn
            || in_array($column->getName(), UNSORTABLE_TABLE_COLUMNS, true));

    expect($columns)->not->toBeEmpty();

    foreach ($columns as $column) {
        expect($column->isSortable())->toBeTrue("{$page} column {$column->getName()} is not sortable");

        $component
            ->sortTable($column->getName())
            ->assertSuccessful()
            ->sortTable($column->getName(), 'desc')
            ->assertSuccessful();
    }
})->with([
    'registrations' => [ListMedicalRegistrations::class, 'hr'],
    'pending reviews' => [ListPendingReviews::class, 'reviewer'],
    'family additions' => [ListFamilyMemberAdditions::class, 'smartCare'],
    'employees' => [ListEmployees::class, 'hr'],
    'review flags' => [ListReviewFlags::class, 'smartCare'],
    'users' => [ListUsers::class, 'smartCare'],
    'delivered report' => [DeliveredInsuranceCardsReport::class, 'hr'],
    'fully printed report' => [FullyPrintedInsuranceCardsReport::class, 'hr'],
]);

it('sorts employees by their latest submitted registration', function () {
    $older = MedicalRegistration::factory()->submitted()->create(['submitted_at' => now()->subDays(3)]);
    $newer = MedicalRegistration::factory()->submitted()->create(['submitted_at' => now()->subDay()]);

    $this->actingAs(User::factory()->hr()->create());

    Livewire::test(ListEmployees::class)
        ->sortTable('latestSubmittedRegistration.submitted_at')
        ->assertCanSeeTableRecords([$older->employee, $newer->employee], inOrder: true)
        ->sortTable('latestSubmittedRegistration.submitted_at', 'desc')
        ->assertCanSeeTableRecords([$newer->employee, $older->employee], inOrder: true);
});

it('filters registrations to the latest approvals or rejections in either order', function () {
    $oldApproval = MedicalRegistration::factory()->approved()->create(['reviewed_at' => now()->subDays(5)]);
    $newApproval = MedicalRegistration::factory()->approved()->create(['reviewed_at' => now()->subDay()]);
    $oldRejection = MedicalRegistration::factory()->declined()->create(['reviewed_at' => now()->subDays(4)]);
    $newRejection = MedicalRegistration::factory()->declined()->create(['reviewed_at' => now()->subHours(2)]);
    $pending = MedicalRegistration::factory()->submitted()->create();

    $this->actingAs(User::factory()->hr()->create());

    Livewire::test(ListMedicalRegistrations::class)
        ->set('activeTab', 'all')
        ->filterTable('last_review', ['decision' => 'approved', 'direction' => 'desc'])
        ->assertCanSeeTableRecords([$newApproval, $oldApproval], inOrder: true)
        ->assertCanNotSeeTableRecords([$oldRejection, $newRejection, $pending])
        ->filterTable('last_review', ['decision' => 'approved', 'direction' => 'asc'])
        ->assertCanSeeTableRecords([$oldApproval, $newApproval], inOrder: true)
        ->filterTable('last_review', ['decision' => 'declined', 'direction' => 'desc'])
        ->assertCanSeeTableRecords([$newRejection, $oldRejection], inOrder: true)
        ->assertCanNotSeeTableRecords([$oldApproval, $newApproval, $pending])
        ->filterTable('last_review', ['decision' => 'any', 'direction' => 'desc'])
        ->assertCanSeeTableRecords([$newRejection, $newApproval, $oldRejection, $oldApproval], inOrder: true)
        ->assertCanNotSeeTableRecords([$pending])
        ->filterTable('last_review', ['decision' => 'any', 'direction' => 'asc'])
        ->assertCanSeeTableRecords([$oldApproval, $oldRejection, $newApproval, $newRejection], inOrder: true);
});

it('filters family additions to the latest approvals or rejections in either order', function () {
    $registration = MedicalRegistration::factory()->approved()->create();
    $approved = FamilyMemberAddition::factory()->pending()->create([
        'medical_registration_id' => $registration->id,
        'status' => FamilyMemberAdditionStatus::Approved,
        'reviewed_at' => now()->subDays(2),
    ]);
    $declined = FamilyMemberAddition::factory()->declined()->create([
        'medical_registration_id' => $registration->id,
        'reviewed_at' => now()->subDay(),
    ]);
    $pending = FamilyMemberAddition::factory()->pending()->create(['medical_registration_id' => $registration->id]);

    $this->actingAs(User::factory()->smartCare()->create());

    Livewire::test(ListFamilyMemberAdditions::class)
        ->filterTable('status', null)
        ->filterTable('last_review', ['decision' => 'any', 'direction' => 'desc'])
        ->assertCanSeeTableRecords([$declined, $approved], inOrder: true)
        ->assertCanNotSeeTableRecords([$pending])
        ->filterTable('last_review', ['decision' => 'any', 'direction' => 'asc'])
        ->assertCanSeeTableRecords([$approved, $declined], inOrder: true)
        ->filterTable('last_review', ['decision' => 'approved', 'direction' => 'desc'])
        ->assertCanSeeTableRecords([$approved])
        ->assertCanNotSeeTableRecords([$declined, $pending]);
});

it('shows the last approve or reject on each registration and sorts by it', function () {
    $reviewer = User::factory()->reviewer()->create(['name' => 'مراجع الطلبات']);

    $approvedLongAgo = MedicalRegistration::factory()->approved()->create(['reviewed_at' => now()->subDays(10)]);
    RegistrationReviewLog::factory()->create([
        'medical_registration_id' => $approvedLongAgo->id,
        'user_id' => $reviewer->id,
        'action' => RegistrationStatus::Approved,
        'created_at' => now()->subDays(10),
    ]);

    $rejectedThenResubmitted = MedicalRegistration::factory()->submitted()->create(['reviewed_at' => null]);
    RegistrationReviewLog::factory()->create([
        'medical_registration_id' => $rejectedThenResubmitted->id,
        'user_id' => $reviewer->id,
        'action' => RegistrationStatus::Declined,
        'created_at' => now()->subDay(),
    ]);

    $approvedWithoutLog = MedicalRegistration::factory()->approved()->create(['reviewed_at' => now()->subDays(5)]);
    $neverReviewed = MedicalRegistration::factory()->submitted()->create();

    $this->actingAs(User::factory()->hr()->create());

    Livewire::test(ListMedicalRegistrations::class)
        ->set('activeTab', 'all')
        ->assertTableColumnStateSet('last_review', 'اعتماد', $approvedLongAgo)
        ->assertTableColumnStateSet('last_review', 'رفض', $rejectedThenResubmitted)
        ->assertTableColumnStateSet('last_review', 'اعتماد', $approvedWithoutLog)
        ->assertTableColumnStateNotSet('last_review', 'اعتماد', $neverReviewed)
        ->assertSee('مراجع الطلبات')
        ->sortTable('last_review', 'desc')
        ->assertCanSeeTableRecords([$rejectedThenResubmitted, $approvedWithoutLog, $approvedLongAgo, $neverReviewed], inOrder: true)
        ->sortTable('last_review', 'asc')
        ->assertCanSeeTableRecords([$neverReviewed, $approvedLongAgo, $approvedWithoutLog, $rejectedThenResubmitted], inOrder: true);
});
