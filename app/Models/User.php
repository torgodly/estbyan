<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'role', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) $this->is_active;
    }

    /**
     * Only Smart Care support users can enable or disable accounts.
     */
    public function canManageAccounts(): bool
    {
        return $this->isSmartCare();
    }

    /**
     * Block login and end the user's current sessions and "remember me" logins.
     */
    public function disableLogin(): void
    {
        $this->forceFill([
            'is_active' => false,
            'remember_token' => Str::random(60),
        ])->save();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $this->getKey())
                ->delete();
        }
    }

    public function enableLogin(): void
    {
        $this->forceFill(['is_active' => true])->save();
    }

    public function deliveredEmployees(): HasMany
    {
        return $this->hasMany(Employee::class, 'cards_delivered_by');
    }

    public function isSmartCare(): bool
    {
        return $this->role === UserRole::SmartCare;
    }

    public function isHr(): bool
    {
        return $this->role === UserRole::Hr;
    }

    public function isReviewer(): bool
    {
        return $this->role === UserRole::Reviewer;
    }

    public function isCardDelivery(): bool
    {
        return $this->role === UserRole::CardDelivery;
    }

    public function canAccessFullAdmin(): bool
    {
        return ! $this->isReviewer() && ! $this->isCardDelivery();
    }

    public function canManageInsuranceCards(): bool
    {
        return $this->isSmartCare();
    }

    public function canDeliverInsuranceCards(): bool
    {
        return $this->isCardDelivery()
            || $this->isSmartCare()
            || $this->isHr();
    }

    public static function authenticatedCanAccessFullAdmin(): bool
    {
        $user = Auth::user();

        return $user instanceof self && $user->canAccessFullAdmin();
    }

    public static function authenticatedIsReviewer(): bool
    {
        $user = Auth::user();

        return $user instanceof self && $user->isReviewer();
    }

    public static function authenticatedIsCardDelivery(): bool
    {
        $user = Auth::user();

        return $user instanceof self && $user->isCardDelivery();
    }

    public static function authenticatedCanDeliverInsuranceCards(): bool
    {
        $user = Auth::user();

        return $user instanceof self && $user->canDeliverInsuranceCards();
    }
}
