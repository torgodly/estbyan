<?php

use App\Enums\BeneficiaryRelationship;
use App\Enums\CardDeliveryRecipient;
use App\Filament\Pages\FullyPrintedInsuranceCardsReport;
use App\Filament\Widgets\FullyPrintedCardsStatsOverview;
use App\Models\Beneficiary;
use App\Models\Employee;
use App\Models\MedicalRegistration;
use App\Models\User;
use App\Support\FullyPrintedEmployeesExport;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\StreamedResponse;

it('hides the fully printed report from reviewers and delivery accounts', function () {
    $reviewer = User::factory()->reviewer()->create();
    $delivery = User::factory()->cardDelivery()->create();

    $this->actingAs($reviewer);
    Livewire::test(FullyPrintedInsuranceCardsReport::class)->assertForbidden();

    $this->actingAs($delivery);
    Livewire::test(FullyPrintedInsuranceCardsReport::class)->assertForbidden();
});

it('lets hr open the fully printed report with excel export', function () {
    $hr = User::factory()->hr()->create();

    $this->actingAs($hr);

    Livewire::test(FullyPrintedInsuranceCardsReport::class)
        ->assertSuccessful()
        ->assertSee('تقرير العائلات المطبوعة بالكامل')
        ->assertSeeLivewire(FullyPrintedCardsStatsOverview::class)
        ->assertActionVisible('exportExcel');
});

it('lists only families where the employee and every beneficiary are printed', function () {
    $admin = User::factory()->smartCare()->create();

    $complete = MedicalRegistration::factory()->submitted()->create();
    $complete->employee->update(['full_name' => 'عائلة مكتملة الطباعة']);
    $complete->employee->markCardPrinted();
    $spouse = Beneficiary::factory()->create([
        'medical_registration_id' => $complete->id,
        'relationship' => BeneficiaryRelationship::Spouse,
    ]);
    $spouse->markCardPrinted();

    $partial = MedicalRegistration::factory()->submitted()->create();
    $partial->employee->update(['full_name' => 'عائلة ناقصة']);
    $partial->employee->markCardPrinted();
    Beneficiary::factory()->create([
        'medical_registration_id' => $partial->id,
        'relationship' => BeneficiaryRelationship::Father,
        'card_printed_at' => null,
    ]);

    $unprinted = MedicalRegistration::factory()->submitted()->create();
    $unprinted->employee->update(['full_name' => 'غير مطبوع']);

    $this->actingAs($admin);

    Livewire::test(FullyPrintedInsuranceCardsReport::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$complete->employee])
        ->assertCanNotSeeTableRecords([$partial->employee, $unprinted->employee])
        ->assertSee('عائلة مكتملة الطباعة')
        ->assertSee('طُبعت بالكامل');
});

it('exports fully printed families to excel', function () {
    $admin = User::factory()->hr()->create();

    $complete = MedicalRegistration::factory()->submitted()->create();
    $complete->employee->update([
        'full_name' => 'موظف للتصدير المطبوع',
        'employee_number' => '001433',
        'workplace' => 'tripoli',
    ]);
    $complete->employee->markCardPrinted();
    $child = Beneficiary::factory()->create([
        'medical_registration_id' => $complete->id,
        'relationship' => BeneficiaryRelationship::Son,
    ]);
    $child->markCardPrinted();

    Employee::factory()->create([
        'full_name' => 'غير مكتمل',
        'card_printed_at' => null,
    ]);

    $this->actingAs($admin);

    Livewire::test(FullyPrintedInsuranceCardsReport::class)
        ->callAction('exportExcel')
        ->assertFileDownloaded(FullyPrintedEmployeesExport::FILENAME);

    $binary = FullyPrintedEmployeesExport::binary(
        Employee::query()->cardsFullyPrinted(),
    );
    $temp = tempnam(sys_get_temp_dir(), 'printed-export-');
    file_put_contents($temp, $binary);

    $sheet = IOFactory::load($temp)->getActiveSheet();

    expect($sheet->getCell('A1')->getValue())->toBe('الرقم الوظيفي')
        ->and($sheet->getCell('B1')->getValue())->toBe('الاسم')
        ->and($sheet->getCell('C1')->getValue())->toBe('الإدارة')
        ->and($sheet->getCell('D1')->getValue())->toBe('المكتب')
        ->and($sheet->getCell('E1')->getValue())->toBe('الحالة')
        ->and($sheet->getCell('A2')->getValue())->toBe('001433')
        ->and($sheet->getCell('B2')->getValue())->toBe('موظف للتصدير المطبوع')
        ->and($sheet->getCell('C2')->getValue())->toBe('طرابلس')
        ->and($sheet->getCell('E2')->getValue())->toBe('تمت الطباعه')
        ->and($sheet->getCell('A3')->getValue())->toBeNull();

    @unlink($temp);
});

it('exports only fully printed families that were not delivered yet', function () {
    $admin = User::factory()->hr()->create();

    $waiting = MedicalRegistration::factory()->submitted()->create();
    $waiting->employee->update(['full_name' => 'مطبوع ينتظر التسليم', 'employee_number' => '001433']);
    $waiting->employee->markCardPrinted();

    $delivered = MedicalRegistration::factory()->submitted()->create();
    $delivered->employee->update(['full_name' => 'مطبوع وتم تسليمه']);
    $delivered->employee->markCardPrinted();
    $delivered->employee->markCardsDelivered($admin, CardDeliveryRecipient::Administration);

    $this->actingAs($admin);

    $page = Livewire::test(FullyPrintedInsuranceCardsReport::class);
    $page->callAction('exportNotDeliveredExcel')
        ->assertFileDownloaded(FullyPrintedEmployeesExport::NOT_DELIVERED_FILENAME);

    ob_start();
    $page->instance()->exportNotDeliveredExcel()->sendContent();
    $temp = tempnam(sys_get_temp_dir(), 'not-delivered-');
    file_put_contents($temp, ob_get_clean());

    $sheet = IOFactory::load($temp)->getActiveSheet();

    expect($sheet->getCell('A1')->getValue())->toBe('الرقم الوظيفي')
        ->and($sheet->getCell('A2')->getValue())->toBe('001433')
        ->and($sheet->getCell('B2')->getValue())->toBe('مطبوع ينتظر التسليم')
        ->and($sheet->getCell('E2')->getValue())->toBe('مطبوعة ولم تُسلَّم')
        ->and($sheet->getCell('A3')->getValue())->toBeNull();

    @unlink($temp);
});

/**
 * @return array{early: Employee, inside: Employee, late: Employee}
 */
function fullyPrintedEmployeesAcrossTheMorning(): array
{
    // Libya time is UTC+2, so 10:15 in Tripoli is stored as 08:15 UTC.
    return [
        'early' => Employee::factory()->create([
            'full_name' => 'طبع قبل الفترة',
            'employee_number' => '000001',
            'card_printed_at' => '2026-11-09 06:30:00',
        ]),
        'inside' => Employee::factory()->create([
            'full_name' => 'طبع داخل الفترة',
            'employee_number' => '000002',
            'card_printed_at' => '2026-11-09 08:15:00',
        ]),
        'late' => Employee::factory()->create([
            'full_name' => 'طبع بعد الفترة',
            'employee_number' => '000003',
            'card_printed_at' => '2026-11-09 10:00:00',
        ]),
    ];
}

/**
 * @return list<string|null>
 */
function exportedEmployeeNumbers(StreamedResponse $response): array
{
    ob_start();
    $response->sendContent();
    $temp = tempnam(sys_get_temp_dir(), 'fully-printed-filtered-');
    file_put_contents($temp, ob_get_clean());

    $sheet = IOFactory::load($temp)->getActiveSheet();
    @unlink($temp);

    $numbers = [];

    for ($row = 2; $sheet->getCell("A{$row}")->getValue() !== null; $row++) {
        $numbers[] = (string) $sheet->getCell("A{$row}")->getValue();
    }

    return $numbers;
}

it('filters fully printed families by a from and to time in Libya time', function () {
    $employees = fullyPrintedEmployeesAcrossTheMorning();

    $this->actingAs(User::factory()->hr()->create());

    Livewire::test(FullyPrintedInsuranceCardsReport::class)
        ->filterTable('card_printed_at', [
            'printed_from' => '2026-11-09 10:00:00',
            'printed_until' => '2026-11-09 11:00:00',
        ])
        ->assertCanSeeTableRecords([$employees['inside']])
        ->assertCanNotSeeTableRecords([$employees['early'], $employees['late']]);
});

it('exports only the families inside the selected time filter', function () {
    fullyPrintedEmployeesAcrossTheMorning();

    $this->actingAs(User::factory()->hr()->create());

    $page = Livewire::test(FullyPrintedInsuranceCardsReport::class)
        ->filterTable('card_printed_at', [
            'printed_from' => '2026-11-09 10:00:00',
            'printed_until' => '2026-11-09 11:00:00',
        ]);

    $page->callAction('exportExcel')
        ->assertFileDownloaded(FullyPrintedEmployeesExport::FILENAME);

    expect(exportedEmployeeNumbers($page->instance()->exportExcel()))->toBe(['000002'])
        ->and(exportedEmployeeNumbers($page->instance()->exportNotDeliveredExcel()))->toBe(['000002']);
});

it('shows the total printed cards for employees and family members', function () {
    $twoMembers = MedicalRegistration::factory()->submitted()->create();
    $twoMembers->employee->update(['workplace' => 'tripoli']);
    $twoMembers->employee->markCardPrinted();
    Beneficiary::factory()->count(2)->create([
        'medical_registration_id' => $twoMembers->id,
        'relationship' => BeneficiaryRelationship::Son,
    ])->each->markCardPrinted();

    $alone = MedicalRegistration::factory()->submitted()->create();
    $alone->employee->update(['workplace' => 'benghazi']);
    $alone->employee->markCardPrinted();

    $partial = MedicalRegistration::factory()->submitted()->create();
    $partial->employee->markCardPrinted();
    Beneficiary::factory()->create([
        'medical_registration_id' => $partial->id,
        'relationship' => BeneficiaryRelationship::Father,
        'card_printed_at' => null,
    ]);

    $this->actingAs(User::factory()->hr()->create());

    Livewire::test(FullyPrintedCardsStatsOverview::class)
        ->assertSeeInOrder(['إجمالي البطاقات المطبوعة', '4', 'بطاقات الموظفين', '2', 'بطاقات أفراد العائلة', '2']);

    Livewire::test(FullyPrintedCardsStatsOverview::class, [
        'tableFilters' => ['workplace' => ['value' => 'benghazi']],
    ])
        ->assertSeeInOrder(['إجمالي البطاقات المطبوعة', '1', 'بطاقات الموظفين', '1', 'بطاقات أفراد العائلة', '0']);
});
