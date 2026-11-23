<?php

namespace App\Filament\Auth;

use App\Models\User;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class Login extends BaseLogin
{
    /**
     * Show a clear message when the right password is used on a disabled account.
     */
    public function authenticate(): ?LoginResponse
    {
        try {
            return parent::authenticate();
        } catch (ValidationException $exception) {
            if ($this->isDisabledAccountWithCorrectPassword()) {
                throw ValidationException::withMessages([
                    'data.email' => 'هذا الحساب معطّل. تواصل مع الدعم الفني لإعادة تفعيله.',
                ]);
            }

            throw $exception;
        }
    }

    protected function isDisabledAccountWithCorrectPassword(): bool
    {
        $email = $this->data['email'] ?? null;
        $password = $this->data['password'] ?? null;

        if (! is_string($email) || ! is_string($password) || $email === '' || $password === '') {
            return false;
        }

        $user = User::query()->where('email', $email)->first();

        return $user !== null
            && ! $user->is_active
            && Hash::check($password, $user->password);
    }
}
