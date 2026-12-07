<?php

use App\Filament\Auth\Login;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;

it('lets support disable an account', function () {
    config(['session.driver' => 'database']);
    $support = User::factory()->smartCare()->create();
    $hrUser = User::factory()->hr()->create(['remember_token' => 'old-token']);
    $this->actingAs($support);

    DB::table('sessions')->insert([
        'id' => 'hr-session',
        'user_id' => $hrUser->id,
        'payload' => '',
        'last_activity' => now()->timestamp,
    ]);

    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$support, $hrUser])
        ->callAction(TestAction::make('disable')->table($hrUser))
        ->assertNotified('تم تعطيل حساب '.$hrUser->name);

    $hrUser->refresh();

    expect($hrUser->is_active)->toBeFalse()
        ->and($hrUser->remember_token)->not->toBe('old-token')
        ->and(DB::table('sessions')->where('user_id', $hrUser->id)->exists())->toBeFalse();
});

it('lets support enable a disabled account', function () {
    $this->actingAs(User::factory()->smartCare()->create());
    $hrUser = User::factory()->hr()->create(['is_active' => false]);

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('disable')->table($hrUser))
        ->callAction(TestAction::make('enable')->table($hrUser))
        ->assertNotified('تم تفعيل حساب '.$hrUser->name);

    expect($hrUser->fresh()->is_active)->toBeTrue();
});

it('does not let support disable their own account', function () {
    $support = User::factory()->smartCare()->create();
    $this->actingAs($support);

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('disable')->table($support));
});

it('hides the accounts page from non-support users', function (string $role) {
    $this->actingAs(User::factory()->{$role}()->create());

    expect(UserResource::canViewAny())->toBeFalse();

    $this->get(UserResource::getUrl())->assertForbidden();
})->with(['hr', 'reviewer', 'cardDelivery']);

it('blocks login for a disabled account with a clear message', function () {
    $user = User::factory()->hr()->create(['is_active' => false]);

    Livewire::test(Login::class)
        ->fillForm([
            'email' => $user->email,
            'password' => 'password',
        ])
        ->call('authenticate')
        ->assertHasFormErrors(['email'])
        ->assertSee('هذا الحساب معطّل');

    assertGuest();
});

it('does not reveal a disabled account to a wrong password', function () {
    $user = User::factory()->hr()->create(['is_active' => false]);

    Livewire::test(Login::class)
        ->fillForm([
            'email' => $user->email,
            'password' => 'wrong-password',
        ])
        ->call('authenticate')
        ->assertHasFormErrors(['email'])
        ->assertDontSee('هذا الحساب معطّل');

    assertGuest();
});

it('still lets active accounts log in', function () {
    $user = User::factory()->hr()->create();

    Livewire::test(Login::class)
        ->fillForm([
            'email' => $user->email,
            'password' => 'password',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    assertAuthenticatedAs($user);
});

it('forbids a disabled user who is still signed in', function () {
    $this->actingAs(User::factory()->hr()->create(['is_active' => false]));

    $this->get('/admin')->assertForbidden();
});
