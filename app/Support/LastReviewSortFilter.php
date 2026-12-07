<?php

namespace App\Support;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Table filter that shows only approved and/or declined records,
 * ordered by when they were last approved or declined.
 */
class LastReviewSortFilter
{
    public const string APPROVED = 'approved';

    public const string DECLINED = 'declined';

    public const string ANY = 'any';

    public static function make(BackedEnum $approvedStatus, BackedEnum $declinedStatus): Filter
    {
        return Filter::make('last_review')
            ->label('آخر اعتماد أو رفض')
            ->schema([
                Select::make('decision')
                    ->label('ترتيب حسب')
                    ->placeholder('بدون')
                    ->options(self::decisionOptions()),
                Select::make('direction')
                    ->label('الاتجاه')
                    ->options(self::directionOptions())
                    ->default('desc')
                    ->selectablePlaceholder(false),
            ])
            ->query(function (Builder $query, array $data) use ($approvedStatus, $declinedStatus): Builder {
                $statuses = match ($data['decision'] ?? null) {
                    self::APPROVED => [$approvedStatus],
                    self::DECLINED => [$declinedStatus],
                    self::ANY => [$approvedStatus, $declinedStatus],
                    default => null,
                };

                if ($statuses === null) {
                    return $query;
                }

                return $query
                    ->whereIn($query->qualifyColumn('status'), $statuses)
                    ->whereNotNull($query->qualifyColumn('reviewed_at'));
            })
            /**
             * Filament nests `query()` inside a where group, which drops ordering,
             * so the order is placed on the base query, ahead of any column sort.
             */
            ->baseQuery(function (Builder $query, array $data): Builder {
                if (! array_key_exists($data['decision'] ?? '', self::decisionOptions())) {
                    return $query;
                }

                return $query->orderBy($query->qualifyColumn('reviewed_at'), self::direction($data));
            })
            ->indicateUsing(function (array $data): array {
                $decision = self::decisionOptions()[$data['decision'] ?? ''] ?? null;

                if ($decision === null) {
                    return [];
                }

                return [
                    Indicator::make($decision.' · '.self::directionOptions()[self::direction($data)])
                        ->removeField('decision'),
                ];
            });
    }

    /**
     * @return array<string, string>
     */
    private static function decisionOptions(): array
    {
        return [
            self::APPROVED => 'آخر اعتماد',
            self::DECLINED => 'آخر رفض',
            self::ANY => 'آخر اعتماد أو رفض',
        ];
    }

    /**
     * @return array{desc: string, asc: string}
     */
    private static function directionOptions(): array
    {
        return [
            'desc' => 'الأحدث أولاً',
            'asc' => 'الأقدم أولاً',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function direction(array $data): string
    {
        return ($data['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
    }
}
