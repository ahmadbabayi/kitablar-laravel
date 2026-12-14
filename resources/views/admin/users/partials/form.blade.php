@csrf

<div class="grid gap-5 sm:grid-cols-2">
    <div>
        <label for="username" class="block text-sm font-medium">Username</label>
        <input id="username" name="username" type="text" required maxlength="190" value="{{ old('username', $user->username) }}" autocomplete="off" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
        @error('username')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
    </div>

    <div>
        <label for="email" class="block text-sm font-medium">Email</label>
        <input id="email" name="email" type="email" required maxlength="190" value="{{ old('email', $user->email) }}" autocomplete="off" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
        @error('email')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
    </div>

    <div>
        <label for="role" class="block text-sm font-medium">Role</label>
        <select id="role" name="role" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
            <option value="member" @selected(old('role', $user->role) === 'member')>Member</option>
            <option value="admin" @selected(old('role', $user->role) === 'admin')>Administrator</option>
        </select>
        @error('role')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
    </div>

    <div class="flex items-end">
        <input type="hidden" name="is_active" value="0">
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active)) class="rounded border-stone-300">
            Active account
        </label>
    </div>

    <div>
        <label for="password" class="block text-sm font-medium">{{ $user->exists ? 'New password' : 'Initial password' }}</label>
        <input id="password" name="password" type="password" autocomplete="new-password" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
        @error('password')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
        <p class="mt-1 text-sm text-stone-500 dark:text-stone-400">
            {{ $user->exists ? 'Leave blank to keep the current password.' : 'Leave blank to create the account without a password and send a setup link.' }}
            Use at least 12 characters.
        </p>
    </div>

    <div>
        <label for="password_confirmation" class="block text-sm font-medium">Confirm password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
        @error('password_confirmation')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
    </div>
</div>

<p class="mt-4 text-sm text-stone-500 dark:text-stone-400">
    Passwords are never displayed or prefilled. Leave both password fields blank to keep the existing password unchanged.
</p>

<div class="mt-6 flex flex-wrap gap-3">
    <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Save user</button>
    <a href="{{ route('admin.users.index') }}" class="inline-flex items-center justify-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Cancel</a>
</div>
