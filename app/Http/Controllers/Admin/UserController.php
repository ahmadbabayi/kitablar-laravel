<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $status = is_string($status) ? $status : null;

        $query = $status === 'deleted' ? User::onlyTrashed() : User::query();

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $role = $request->query('role');
        $role = is_string($role) ? $role : null;

        if (in_array($role, ['admin', 'member'], true)) {
            $query->where('role', $role);
        }

        $search = $request->query('q');
        $search = is_string($search) ? trim($search) : '';

        if ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $pattern = '%'.$escaped.'%';

            $query->where(function ($builder) use ($pattern): void {
                $builder->whereRaw("username LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("email LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        $users = $query->orderBy('username')->orderBy('id')->paginate(25)->appends($request->query());

        return view('admin.users.index', [
            'users' => $users,
            'search' => $search,
            'status' => $status,
            'role' => $role,
        ]);
    }

    public function create(): View
    {
        return view('admin.users.create', ['user' => new User(['role' => 'member', 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $password = $data['password'] ?? null;
        unset($data['password']);

        // An optional initial password may be supplied by the administrator.
        // When it is omitted the account starts without a usable password and
        // the existing password setup link flow remains available.
        $data['password'] = $password === null ? null : Hash::make($password);

        $user = User::query()->create($data);

        $this->audit->record('user.created', $user, ['role' => $user->role]);

        if ($password !== null) {
            $this->audit->record('user.password_set', $user);
        }

        return redirect()
            ->route('admin.users.show', $user->id)
            ->with('status', $password === null
                ? 'User created without a password. Send a password setup link when ready.'
                : 'User created with an initial password.');
    }

    public function show(int $user): View
    {
        $record = User::withTrashed()->findOrFail($user);

        return view('admin.users.show', ['user' => $record]);
    }

    public function edit(User $user): View
    {
        return view('admin.users.edit', ['user' => $user]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);
        $password = $data['password'] ?? null;
        unset($data['password']);

        $oldRole = $user->role;
        $oldActive = $user->isActive();

        DB::transaction(function () use ($user, $data, $password, $oldRole, $oldActive): void {
            $losesAdmin = $oldRole === 'admin' && $oldActive
                && ($data['role'] !== 'admin' || ! $data['is_active']);

            if ($losesAdmin) {
                $this->assertAnotherActiveAdmin($user);
            }

            if ($password !== null) {
                $data['password'] = Hash::make($password);
                $user->remember_token = Str::random(60);
            }

            $user->update($data);
        });

        $this->audit->record('user.updated', $user);

        if ($password !== null) {
            $this->audit->record('user.password_changed', $user);
        }

        if ($oldRole !== $user->role) {
            $this->audit->record('user.role_changed', $user, [
                'from' => $oldRole,
                'to' => $user->role,
            ]);
        }

        if ($oldActive !== $user->isActive()) {
            $this->audit->record($user->isActive() ? 'user.reactivated' : 'user.deactivated', $user);
        }

        return redirect()
            ->route('admin.users.show', $user->id)
            ->with('status', 'User updated.');
    }

    public function confirmDelete(User $user): View
    {
        return view('admin.users.delete', ['user' => $user]);
    }

    public function destroy(User $user): RedirectResponse
    {
        DB::transaction(function () use ($user): void {
            if ($user->isAdmin() && $user->isActive()) {
                $this->assertAnotherActiveAdmin($user);
            }

            $user->delete();
        });

        $this->audit->record('user.deleted', $user);

        return redirect()
            ->route('admin.users.index')
            ->with('status', 'User deleted. The account can be restored from the deleted list.');
    }

    public function restore(int $user): RedirectResponse
    {
        $record = User::onlyTrashed()->findOrFail($user);
        $record->restore();

        $this->audit->record('user.restored', $record);

        return redirect()
            ->route('admin.users.show', $record->id)
            ->with('status', 'User restored.');
    }

    public function deactivate(User $user): RedirectResponse
    {
        DB::transaction(function () use ($user): void {
            if ($user->isAdmin() && $user->isActive()) {
                $this->assertAnotherActiveAdmin($user);
            }

            $user->update(['is_active' => false]);
        });

        $this->audit->record('user.deactivated', $user);

        return back()->with('status', 'User deactivated. Existing admin sessions lose access on the next request.');
    }

    public function reactivate(User $user): RedirectResponse
    {
        $user->update(['is_active' => true]);
        $this->audit->record('user.reactivated', $user);

        return back()->with('status', 'User reactivated.');
    }

    public function sendPasswordReset(User $user): RedirectResponse
    {
        if (! $user->email) {
            throw ValidationException::withMessages([
                'email' => 'This user has no email address. Add one before sending a password link.',
            ]);
        }

        $status = Password::sendResetLink(['email' => $user->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            return back()->withErrors(['email' => __($status)]);
        }

        $this->audit->record('user.password_reset_requested', $user);

        return back()->with('status', 'A password setup or reset link was sent to the user.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:190', Rule::unique('users', 'username')->ignore($user?->id)],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::in(['member', 'admin'])],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['nullable', 'string', 'min:12', 'confirmed'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        if (! $request->filled('password')) {
            unset($data['password']);
        }

        return $data;
    }

    private function assertAnotherActiveAdmin(User $user): void
    {
        $others = User::query()
            ->active()
            ->admins()
            ->whereKeyNot($user->id)
            ->lockForUpdate()
            ->count();

        if ($others < 1) {
            throw ValidationException::withMessages([
                'role' => 'The last active administrator cannot be deleted, deactivated or demoted.',
            ]);
        }
    }
}
