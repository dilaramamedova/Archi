<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use App\Support\Phone;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'identifier' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim((string) $request->input('identifier'));
        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';

        // Brute force: 5 wrong passwords per identifier and IP a minute (pre-launch QA
        // 16.12.2026 — there was no limit at all). The error goes where the form shows errors.
        $throttleKey = 'login:'.mb_strtolower($identifier).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'identifier' => [t('login.errors.throttle', ['seconds' => RateLimiter::availableIn($throttleKey)])],
            ]);
        }

        // A phone matches whatever way it is typed («050 123 45 67», «+994501234567»);
        // numbers stored before normalising still match as typed.
        $user = $field === 'email'
            ? User::where('email', $identifier)->first()
            : User::whereIn('phone', array_values(array_unique(array_filter([Phone::normalize($identifier), $identifier]))))->first();

        if (! $user || $user->role === UserRole::Admin || ! Hash::check($request->input('password'), $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'identifier' => [t('login.errors.invalid_credentials')],
            ]);
        }
        RateLimiter::clear($throttleKey);

        if ($user->status === UserStatus::Pending) {
            throw ValidationException::withMessages([
                'identifier' => [t('login.errors.pending_approval')],
            ]);
        }

        if ($user->status === UserStatus::Rejected) {
            throw ValidationException::withMessages([
                'identifier' => [t('login.errors.rejected')],
            ]);
        }

        if ($user->status === UserStatus::Blocked) {
            throw ValidationException::withMessages([
                'identifier' => [t('login.errors.blocked')],
            ]);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                // The page that sent the visitor to sign in («Tender yarat» → /tenders/create)
                // wins over the role's home, as redirect()->intended() does below.
                'redirect' => $this->intended($request) ?? $this->redirectTo($user),
            ]);
        }

        return redirect()->intended($this->redirectTo($user));
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('home');
    }

    /** The URL the auth middleware remembered, if it is one of ours. */
    private function intended(Request $request): ?string
    {
        $url = $request->session()->pull('url.intended');

        return is_string($url) && parse_url($url, PHP_URL_HOST) === $request->getHost() ? $url : null;
    }

    private function redirectTo(User $user): string
    {
        return match ($user->role) {
            UserRole::Seller => route('business.profile'),
            UserRole::Master => route('specialist.cabinet'),
            default => route('home'),
        };
    }
}
