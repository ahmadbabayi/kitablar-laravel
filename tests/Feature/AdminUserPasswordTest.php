<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\TestCase;

class AdminUserPasswordTest extends TestCase
{
    use CreatesAdminFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_admin_can_set_an_initial_password_when_creating_a_user(): void
    {
        $admin = $this->adminUser();
        $password = 'initial-password-123';

        $this->actingAs($admin)
            ->post('/admin/users', [
                'username' => 'password-user',
                'email' => 'password-user@example.test',
                'role' => 'member',
                'is_active' => '1',
                'password' => $password,
                'password_confirmation' => $password,
            ])
            ->assertRedirect();

        $user = User::query()->where('username', 'password-user')->firstOrFail();

        $this->assertNotNull($user->password);
        $this->assertNotSame($password, $user->password);
        $this->assertTrue(Hash::check($password, $user->password));

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'user.password_set',
            'auditable_id' => $user->id,
        ]);

        $this->assertAuditLogsDoNotContain($password);
    }

    public function test_admin_can_replace_a_password_on_edit(): void
    {
        $admin = $this->adminUser();
        $user = $this->memberUser([
            'username' => 'replace-password',
            'password' => 'old-password-123',
        ]);

        $oldHash = $user->password;
        $oldRememberToken = $user->remember_token;
        $newPassword = 'new-password-456';

        $this->actingAs($admin)
            ->put('/admin/users/'.$user->id, [
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->role,
                'is_active' => '1',
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ])
            ->assertRedirect(route('admin.users.show', $user->id));

        $fresh = $user->fresh();

        $this->assertNotSame($oldHash, $fresh->password);
        $this->assertFalse(Hash::check('old-password-123', $fresh->password));
        $this->assertTrue(Hash::check($newPassword, $fresh->password));
        $this->assertNotSame($oldRememberToken, $fresh->remember_token);

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'user.password_changed',
            'auditable_id' => $user->id,
        ]);

        $this->assertAuditLogsDoNotContain($newPassword);
    }

    public function test_blank_password_fields_on_edit_leave_the_password_unchanged(): void
    {
        $admin = $this->adminUser();
        $user = $this->memberUser([
            'username' => 'blank-password',
            'password' => 'unchanged-password-123',
        ]);

        $oldHash = $user->password;
        $oldRememberToken = $user->remember_token;

        $this->actingAs($admin)
            ->put('/admin/users/'.$user->id, [
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->role,
                'is_active' => '1',
                'password' => '',
                'password_confirmation' => '',
            ])
            ->assertRedirect(route('admin.users.show', $user->id));

        $fresh = $user->fresh();

        $this->assertSame($oldHash, $fresh->password);
        $this->assertSame($oldRememberToken, $fresh->remember_token);
        $this->assertTrue(Hash::check('unchanged-password-123', $fresh->password));
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'user.password_changed',
            'auditable_id' => $user->id,
        ]);
    }

    public function test_password_confirmation_mismatch_is_rejected_without_changing_the_password(): void
    {
        $admin = $this->adminUser();
        $user = $this->memberUser([
            'username' => 'mismatched-password',
            'password' => 'unchanged-password-123',
        ]);

        $oldHash = $user->password;

        $this->actingAs($admin)
            ->put('/admin/users/'.$user->id, [
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->role,
                'is_active' => '1',
                'password' => 'new-password-456',
                'password_confirmation' => 'different-password-789',
            ])
            ->assertSessionHasErrors('password');

        $this->assertSame($oldHash, $user->fresh()->password);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'user.password_changed',
            'auditable_id' => $user->id,
        ]);

        $oldInput = session('_old_input', []);

        $this->assertArrayNotHasKey('password', $oldInput);
        $this->assertArrayNotHasKey('password_confirmation', $oldInput);
    }

    public function test_non_admins_cannot_create_users_or_change_passwords(): void
    {
        $member = $this->memberUser(['username' => 'not-an-admin']);
        $target = $this->memberUser([
            'username' => 'password-target',
            'password' => 'unchanged-password-123',
        ]);

        $oldHash = $target->password;

        $this->actingAs($member)
            ->post('/admin/users', [
                'username' => 'forbidden-user',
                'email' => 'forbidden-user@example.test',
                'role' => 'member',
                'is_active' => '1',
                'password' => 'initial-password-123',
                'password_confirmation' => 'initial-password-123',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['username' => 'forbidden-user']);

        $this->actingAs($member)
            ->put('/admin/users/'.$target->id, [
                'username' => $target->username,
                'email' => $target->email,
                'role' => $target->role,
                'is_active' => '1',
                'password' => 'new-password-456',
                'password_confirmation' => 'new-password-456',
            ])
            ->assertForbidden();

        $this->assertSame($oldHash, $target->fresh()->password);
    }

    private function assertAuditLogsDoNotContain(string $secret): void
    {
        foreach (AuditLog::query()->get() as $log) {
            $this->assertStringNotContainsString($secret, (string) $log->details);
            $this->assertStringNotContainsString($secret, (string) $log->action);
        }
    }
}
