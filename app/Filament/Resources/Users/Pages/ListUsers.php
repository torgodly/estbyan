<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return 'الحساب المعطّل لا يستطيع تسجيل الدخول، ويُسجَّل خروجه فوراً.';
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
