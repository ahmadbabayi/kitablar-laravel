<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function show(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->to($this->homeFor(Auth::user()));
        }

        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'login' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string'],
        ]);

        $login = trim($credentials['login']);

        $user = User::query()
            ->where(function ($query) use ($login): void {
                $query->where('email', $login)->orWhere('username', $login);
            })
            ->first();

        if ($user === null || ! $user->isActive() || ! Auth::attempt([
            'id' => $user->id,
            'password' => $credentials['password'],
        ], $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'login' => 'These credentials do not match an active account.',
            ]);
        }

        $request->session()->regenerate();

        $default = $this->homeFor($user);
        $intended = $request->session()->pull('url.intended');

        // Preserve intended destinations, but never send an ordinary member
        // to an administration route.
        if (is_string($intended) && $intended !== '' && ($user->canAccessAdmin() || ! $this->isAdminUrl($intended))) {
            return redirect()->to($intended);
        }

        return redirect()->to($default);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    private function homeFor(User $user): string
    {
        return $user->canAccessAdmin()
            ? route('admin.dashboard')
            : route('account');
    }

    private function isAdminUrl(string $url): bool
    {
        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && str_starts_with($path, '/admin');
    }
}
