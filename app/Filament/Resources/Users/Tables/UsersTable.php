<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\UserRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('البريد الإلكتروني')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('role')
                    ->label('الصلاحية')
                    ->badge()
                    ->formatStateUsing(fn (?UserRole $state): ?string => $state?->label())
                    ->sortable(),
                TextColumn::make('is_active')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'مفعّل' : 'معطّل')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('الحالة')
                    ->placeholder('الكل')
                    ->trueLabel('مفعّل')
                    ->falseLabel('معطّل'),
                SelectFilter::make('role')
                    ->label('الصلاحية')
                    ->options(collect(UserRole::cases())->mapWithKeys(fn (UserRole $role): array => [$role->value => $role->label()])->all()),
            ])
            ->recordActions([
                Action::make('disable')
                    ->label('تعطيل')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->visible(fn (User $record): bool => $record->is_active && ! $record->is(Auth::user()))
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $record): string => 'تعطيل حساب '.$record->name)
                    ->modalDescription('لن يستطيع صاحب الحساب تسجيل الدخول حتى يُعاد تفعيله.')
                    ->modalSubmitActionLabel('نعم، عطّل الحساب')
                    ->action(function (User $record): void {
                        abort_unless(UserResource::authenticatedCanManageAccounts(), 403);
                        abort_if($record->is(Auth::user()), 403);

                        $record->disableLogin();

                        Notification::make()
                            ->title('تم تعطيل حساب '.$record->name)
                            ->success()
                            ->send();
                    }),
                Action::make('enable')
                    ->label('تفعيل')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (User $record): bool => ! $record->is_active)
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $record): string => 'تفعيل حساب '.$record->name)
                    ->modalSubmitActionLabel('نعم، فعّل الحساب')
                    ->action(function (User $record): void {
                        abort_unless(UserResource::authenticatedCanManageAccounts(), 403);

                        $record->enableLogin();

                        Notification::make()
                            ->title('تم تفعيل حساب '.$record->name)
                            ->success()
                            ->send();
                    }),
            ]);
    }
}
