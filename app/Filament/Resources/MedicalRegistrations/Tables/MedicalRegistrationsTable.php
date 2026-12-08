<?php

namespace App\Filament\Resources\MedicalRegistrations\Tables;

use App\Enums\RegistrationStatus;
use App\Models\MedicalRegistration;
use App\Support\LastReviewSortFilter;
use App\Support\RegistrationDocuments;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MedicalRegistrationsTable
{
    public static function configure(Table $table): Table
    {
        return self::configureSearch($table)
            ->defaultSort('submitted_at', 'desc')
            ->columns(self::columns())
            ->filters([
                SelectFilter::make('status')
                    ->label('الحالة')
                    ->options(collect(RegistrationStatus::cases())->mapWithKeys(
                        fn (RegistrationStatus $status) => [$status->value => $status->label()]
                    )),
                SelectFilter::make('workplace')
                    ->label('الإدارة')
                    ->options(fn (): array => config('registration.workplaces', [])),
                self::cityFilter(),
                self::printStatusFilter(),
                LastReviewSortFilter::make(RegistrationStatus::Approved, RegistrationStatus::Declined),
                Filter::make('submitted_at')
                    ->label('تاريخ الإرسال')
                    ->schema([
                        DatePicker::make('submitted_from')
                            ->label('من تاريخ'),
                        DatePicker::make('submitted_until')
                            ->label('إلى تاريخ'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['submitted_from'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('submitted_at', '>=', $date),
                            )
                            ->when(
                                $data['submitted_until'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('submitted_at', '<=', $date),
                            );
                    }),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('الملف'),
            ])
            ->toolbarActions([]);
    }

    public static function configureReviewQueue(Table $table): Table
    {
        return self::configureSearch($table)
            ->defaultSort('submitted_at', 'desc')
            ->columns(self::reviewQueueColumns())
            ->filters([
                self::cityFilter(),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->columnManager(false)
            ->recordActions([
                ViewAction::make()
                    ->label('الملف'),
            ])
            ->toolbarActions([]);
    }

    public static function configureSearch(Table $table): Table
    {
        return $table
            ->searchable()
            ->searchPlaceholder('الاسم، الرقم الوطني، الهاتف، رقم البطاقة، رقم المرجع...')
            ->searchUsing(function (Builder $query, string $search): void {
                $query->matchingSearch($search);
            });
    }

    public static function cityFilter(): SelectFilter
    {
        return SelectFilter::make('city')
            ->label('المدينة')
            ->options(fn (): array => config('registration.cities', []));
    }

    public static function printStatusFilter(): SelectFilter
    {
        return SelectFilter::make('print_status')
            ->label('حالة الطباعة')
            ->options([
                'printed' => 'طُبعت بالكامل',
                'unprinted' => 'لم تُطبع',
                'partial' => 'طُبع بعضها',
            ])
            ->query(function (Builder $query, array $data): Builder {
                return match ($data['value'] ?? null) {
                    'printed' => $query->cardsFullyPrinted(),
                    'unprinted' => $query->cardsUnprinted(),
                    'partial' => $query->cardsPartiallyPrinted(),
                    default => $query,
                };
            });
    }

    /**
     * @return array<int, ImageColumn|TextColumn>
     */
    public static function reviewQueueColumns(): array
    {
        return collect(self::columns())
            ->map(function (ImageColumn|TextColumn $column): ImageColumn|TextColumn {
                if ($column->getName() === 'city') {
                    return $column->toggleable(isToggledHiddenByDefault: false);
                }

                if ($column->getName() === 'last_review') {
                    return $column->toggleable(isToggledHiddenByDefault: true);
                }

                return $column;
            })
            ->all();
    }

    /**
     * @return array<int, ImageColumn|TextColumn>
     */
    public static function columns(): array
    {
        return [
            ImageColumn::make('employee_photo_path')
                ->label('الصورة')
                ->circular()
                ->imageSize(40)
                ->getStateUsing(fn (MedicalRegistration $record): ?string => RegistrationDocuments::url(
                    $record,
                    RegistrationDocuments::EMPLOYEE_PHOTO,
                ))
                ->defaultImageUrl(url('/images/brand/tax-authority.png')),
            TextColumn::make('reference_number')
                ->label('رقم المرجع')
                ->sortable()
                ->placeholder('—')
                ->copyable(),
            TextColumn::make('full_name')
                ->label('الاسم')
                ->sortable(),
            TextColumn::make('employee_number')
                ->label('الرقم الوظيفي')
                ->sortable(),
            TextColumn::make('national_id')
                ->label('الرقم الوطني')
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true)
                ->copyable(),
            TextColumn::make('phone')
                ->label('الهاتف')
                ->placeholder('—')
                ->sortable()
                ->toggleable()
                ->copyable(),
            TextColumn::make('workplace')
                ->label('الإدارة')
                ->formatStateUsing(fn (?string $state, MedicalRegistration $record): string => $record->workplaceLabel() ?? '—')
                ->sortable()
                ->toggleable(),
            TextColumn::make('employee.office')
                ->label('المكتب')
                ->placeholder('—')
                ->sortable()
                ->toggleable(),
            TextColumn::make('city')
                ->label('المدينة')
                ->formatStateUsing(fn (?string $state, MedicalRegistration $record): string => $record->cityLabel() ?? '—')
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('status')
                ->label('الحالة')
                ->badge()
                ->formatStateUsing(fn (RegistrationStatus $state): string => $state->label())
                ->color(fn (RegistrationStatus $state): string => $state->color())
                ->sortable(),
            TextColumn::make('beneficiaries_count')
                ->label('المستفيدون')
                ->numeric()
                ->sortable(),
            TextColumn::make('reviewer.name')
                ->label('المراجع')
                ->placeholder('—')
                ->sortable()
                ->toggleable(),
            TextColumn::make('last_review')
                ->label('آخر إجراء')
                ->badge()
                ->state(fn (MedicalRegistration $record): ?string => match ($record->lastReview()?->action) {
                    RegistrationStatus::Approved => 'اعتماد',
                    RegistrationStatus::Declined => 'رفض',
                    default => null,
                })
                ->color(fn (?string $state): string => $state === 'اعتماد' ? 'success' : 'danger')
                ->description(fn (MedicalRegistration $record): ?string => ($review = $record->lastReview())
                    ? trim($review->created_at?->format('Y-m-d H:i').' '.($review->user?->name ?? ''))
                    : null)
                ->placeholder('—')
                ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByLastReview($direction))
                ->toggleable(),
            TextColumn::make('submitted_at')
                ->label('تاريخ الإرسال')
                ->dateTime('Y-m-d H:i')
                ->sortable()
                ->placeholder('—'),
            TextColumn::make('pending_age')
                ->label('عمر الانتظار')
                ->state(function (MedicalRegistration $record): ?string {
                    if (! $record->isPendingReview() || $record->submitted_at === null) {
                        return null;
                    }

                    return $record->submitted_at->diffForHumans(syntax: true);
                })
                ->placeholder('—')
                ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                    ->orderBy('submitted_at', $direction === 'asc' ? 'desc' : 'asc'))
                ->toggleable(),
            TextColumn::make('created_at')
                ->label('تاريخ الإنشاء')
                ->dateTime('Y-m-d H:i')
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
        ];
    }
}
