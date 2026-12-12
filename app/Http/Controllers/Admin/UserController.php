<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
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

        // New accounts start without a usable password. An administrator sends
        // a password setup link; no plaintext password is ever created here.
        $data['password'] = null;

        $user = User::query()->create($data);

        $this->audit->record('user.created', $user, ['role' => $user->role]);

        return redirect()
            ->route('admin.users.show', $user->id)
            ->with('status', 'User created without a password. Send a password setup link when ready.');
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
        $oldRole = $user->role;
        $oldActive = $user->isActive();

        DB::transaction(function () use ($user, $data, $oldRole, $oldActive): void {
            $losesAdmin = $oldRole === 'admin' && $oldActive
                && ($data['role'] !== 'admin' || ! $data['is_active']);

            if ($losesAdmin) {
                $this->assertAnotherActiveAdmin($user);
            }

            $user->update($data);
        });

        $this->audit->record('user.updated', $user);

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
        ]);

        $data['is_active'] = $request->boolean('is_active');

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
