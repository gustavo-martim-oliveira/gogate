<?php

namespace App\Livewire\Auth;

use App\Services\InstallationManager;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::guest')]
#[Title('Sign In — GoGate Control Plane')]
class Login extends Component
{
    public function mount(InstallationManager $installation): void
    {
        if (! $installation->isInstalled()) {
            $this->redirectRoute('install', navigate: false);
        }
    }

    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function authenticate(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = Str::transliterate(Str::lower($this->email).'|'.request()->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => 'Invalid administrator credentials.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $user = Auth::user();
        if (! $user || (! $user->is_admin && ! $user->hasAnyRole(['Super Admin', 'Administrator', 'Operator', 'Viewer']))) {
            Auth::logout();
            throw ValidationException::withMessages([
                'email' => 'Administrator access is required.',
            ]);
        }
        $user->forceFill(['last_login_at' => now()])->save();
        session()->regenerate();

        $this->redirectIntended(default: route('dashboard'), navigate: false);
    }

    public function render(): View
    {
        return view('livewire.auth.login');
    }
}
