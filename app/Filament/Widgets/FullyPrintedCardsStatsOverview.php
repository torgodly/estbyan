<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\FullyPrintedInsuranceCardsReport;
use App\Models\Beneficiary;
use App\Models\Employee;
use App\Models\MedicalRegistration;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Reactive;

use function Livewire\trigger;

class FullyPrintedCardsStatsOverview extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    /**
     * @var array<string, mixed>|null
     */
    #[Reactive]
    public ?array $tableFilters = null;

    #[Reactive]
    public ?string $tableSearch = '';

    /**
     * @var array<string, string|array<string, string|null>|null>
     */
    #[Reactive]
    public array $tableColumnSearches = [];

    public static function canView(): bool
    {
        return User::authenticatedCanAccessFullAdmin();
    }

    protected function getStats(): array
    {
        $employeeIds = $this->fullyPrintedFamiliesQuery()
            ->reorder()
            ->select('employees.id');

        $families = (clone $employeeIds)->count();

        $latestRegistrationIds = MedicalRegistration::query()
            ->whereIn('status', Employee::submittedFormStatuses())
            ->whereIn('employee_id', $employeeIds)
            ->groupBy('employee_id')
            ->selectRaw('max(id)');

        $familyMemberCards = Beneficiary::query()
            ->whereIn('medical_registration_id', $latestRegistrationIds)
            ->count();

        return [
            Stat::make('إجمالي البطاقات المطبوعة', number_format($families + $familyMemberCards))
                ->description('بطاقات الموظفين وأفراد العائلة')
                ->color('success')
                ->icon('heroicon-o-identification'),
            Stat::make('بطاقات الموظفين', number_format($families))
                ->description('عائلات مطبوعة بالكامل')
                ->color('primary')
                ->icon('heroicon-o-user'),
            Stat::make('بطاقات أفراد العائلة', number_format($familyMemberCards))
                ->description('الأزواج والأبناء والوالدين')
                ->color('info')
                ->icon('heroicon-o-user-group'),
        ];
    }

    /**
     * The report's table query with the same filters and search the user applied on the page.
     *
     * @return Builder<Employee>
     */
    protected function fullyPrintedFamiliesQuery(): Builder
    {
        $page = app('livewire')->new(FullyPrintedInsuranceCardsReport::class);

        trigger('mount', $page, [], null, null, []);

        $page->tableFilters = $this->tableFilters;
        $page->tableSearch = $this->tableSearch;
        $page->tableColumnSearches = $this->tableColumnSearches;

        $page->bootedInteractsWithTable();

        return $page->getFilteredTableQuery() ?? Employee::query()->cardsFullyPrinted();
    }
}
