<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PasswordResetController extends Controller
{
    private const NEUTRAL_STATUS = 'If an account exists for that email address, we have sent a password reset link. Check your inbox and spam folder. If you do not receive it within a few minutes, contact site support.';

    private const SUPPORT_STATUS = 'Email delivery is not configured yet, so a password reset link cannot be sent right now. Contact site support and they can help you regain access.';

    public function requestForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'],
        ]);

        // When mail is only written to the application log, a reset link
        // would never reach the account owner but would still be stored in
        // the log. Never create a token in that case; direct users to
        // support instead.
        if ($this->mailIsLogOnly()) {
            return redirect()
                ->route('password.request')
                ->with('status', self::SUPPORT_STATUS);
        }

        try {
            // Mail delivery failures must not reveal whether the address
            // belongs to an account, so the outcome is intentionally kept
            // indistinguishable from a successful request.
            Password::sendResetLink($request->only('email'));
        } catch (Throwable) {
            Log::warning('Password reset email delivery failed.');
        }

        // The broker status is deliberately discarded: known and unknown
        // addresses receive the same response.
        return redirect()
            ->route('password.request')
            ->with('status', self::NEUTRAL_STATUS);
    }

    public function show(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }

        return redirect()
            ->route('login')
            ->with('status', 'Your password has been reset. You can sign in now.');
    }

    private function mailIsLogOnly(): bool
    {
        $default = config('mail.default');

        if ($default === 'log') {
            return true;
        }

        return is_string($default)
            && config('mail.mailers.'.$default.'.transport') === 'log';
    }
}
