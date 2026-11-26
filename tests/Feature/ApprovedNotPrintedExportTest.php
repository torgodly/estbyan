<?php

use App\Filament\Resources\MedicalRegistrations\Pages\ListMedicalRegistrations;
use App\Models\MedicalRegistration;
use App\Models\User;
use App\Support\FullyPrintedEmployeesExport;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @return list<array{0: string, 1: string, 2: string}>
 */
function approvedNotPrintedSheetRows(StreamedResponse $response): array
{
    ob_start();
    $response->sendContent();
    $temp = tempnam(sys_get_temp_dir(), 'approved-not-printed-');
    file_put_contents($temp, ob_get_clean());

    $sheet = IOFactory::load($temp)->getActiveSheet();
    @unlink($temp);

    $rows = [];

    for ($row = 2; $sheet->getCell("A{$row}")->getValue() !== null; $row++) {
        $rows[] = [
            (string) $sheet->getCell("A{$row}")->getValue(),
            (string) $sheet->getCell("E{$row}")->getValue(),
            (string) $sheet->getCell("F{$row}")->getValue(),
        ];
    }

    return $rows;
}

it('exports only approved employees whose card is not printed', function () {
    $awaiting = MedicalRegistration::factory()->approved()->create();
    $awaiting->employee->update(['employee_number' => '100001']);
    $awaiting->update(['reference_number' => 'SC26-0042']);

    $printed = MedicalRegistration::factory()->approved()->create();
    $printed->employee->update(['employee_number' => '100002']);
    $printed->employee->markCardPrinted();

    $pending = MedicalRegistration::factory()->submitted()->create();
    $pending->employee->update(['employee_number' => '100003']);

    $this->actingAs(User::factory()->hr()->create());

    $page = Livewire::test(ListMedicalRegistrations::class)
        ->assertActionVisible('exportApprovedNotPrinted')
        ->callAction('exportApprovedNotPrinted')
        ->assertFileDownloaded(FullyPrintedEmployeesExport::APPROVED_NOT_PRINTED_FILENAME);

    expect(approvedNotPrintedSheetRows($page->instance()->exportApprovedNotPrinted()))
        ->toBe([['100001', FullyPrintedEmployeesExport::APPROVED_NOT_PRINTED_STATUS, 'SC26-0042']]);
});
