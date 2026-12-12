<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\TestCase;

class AdminUserTest extends TestCase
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

    public function test_index_lists_and_filters_users(): void
    {
        $admin = $this->adminUser(['username' => 'owner']);
        $member = $this->memberUser(['username' => 'reader']);
        $inactive = $this->memberUser(['username' => 'sleepy', 'is_active' => false]);
        $deleted = $this->memberUser(['username' => 'gone']);
        $deleted->delete();

        $this->actingAs($admin)
            ->get('/admin/users')
            ->assertOk()
            ->assertSee('owner')
            ->assertSee('reader')
            ->assertSee('sleepy')
            ->assertDontSee('gone');

        $this->actingAs($admin)
            ->get('/admin/users?role=admin')
            ->assertOk()
            ->assertSee('owner')
            ->assertDontSee('reader');

        $this->actingAs($admin)
            ->get('/admin/users?status=inactive')
            ->assertOk()
            ->assertSee('sleepy')
            ->assertDontSee('reader');

        $this->actingAs($admin)
            ->get('/admin/users?status=deleted')
            ->assertOk()
            ->assertSee('gone');

        $this->actingAs($admin)
            ->get('/admin/users?q=reader')
            ->assertOk()
            ->assertSee('reader')
            ->assertDontSee('sleepy');
    }

    public function test_create_user_without_password_and_update_role(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post('/admin/users', [
                'username' => 'newmember',
                'email' => 'newmember@example.test',
                'role' => 'member',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $user = User::query()->where('username', 'newmember')->firstOrFail();

        $this->assertNull($user->password);
        $this->assertSame('member', $user->role);
        $this->assertTrue($user->isActive());

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'user.created',
            'auditable_id' => $user->id,
        ]);

        $this->actingAs($admin)
            ->put('/admin/users/'.$user->id, [
                'username' => 'newmember',
                'email' => 'newmember@example.test',
                'role' => 'admin',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.users.show', $user->id));

        $this->assertSame('admin', $user->fresh()->role);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.role_changed', 'auditable_id' => $user->id]);
    }

    public function test_user_validation_rejects_duplicates_and_invalid_values(): void
    {
        $admin = $this->adminUser(['username' => 'owner', 'email' => 'owner@example.test']);

        $this->actingAs($admin)
            ->post('/admin/users', [
                'username' => 'owner',
                'email' => 'owner@example.test',
                'role' => 'superuser',
            ])
            ->assertSessionHasErrors(['username', 'email', 'role']);
    }

    public function test_deactivate_and_reactivate_toggle_access(): void
    {
        $admin = $this->adminUser();
        $other = $this->adminUser(['username' => 'second']);

        $this->actingAs($admin)
            ->post('/admin/users/'.$other->id.'/deactivate')
            ->assertRedirect();

        $this->assertFalse($other->fresh()->isActive());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.deactivated', 'auditable_id' => $other->id]);

        $this->actingAs($admin)
            ->post('/admin/users/'.$other->id.'/reactivate')
            ->assertRedirect();

        $this->assertTrue($other->fresh()->isActive());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.reactivated', 'auditable_id' => $other->id]);
    }

    public function test_last_active_administrator_cannot_be_deactivated_demoted_or_deleted(): void
    {
        $admin = $this->adminUser(['username' => 'only-admin']);

        $this->actingAs($admin)
            ->post('/admin/users/'.$admin->id.'/deactivate')
            ->assertSessionHasErrors('role');

        $this->assertTrue($admin->fresh()->isActive());

        $this->actingAs($admin)
            ->put('/admin/users/'.$admin->id, [
                'username' => 'only-admin',
                'email' => $admin->email,
                'role' => 'member',
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('role');

        $this->assertSame('admin', $admin->fresh()->role);

        $this->actingAs($admin)
            ->delete('/admin/users/'.$admin->id)
            ->assertSessionHasErrors('role');

        $this->assertNotSoftDeleted('users', ['id' => $admin->id]);
    }

    public function test_another_active_administrator_allows_demotion_and_deactivation(): void
    {
        $admin = $this->adminUser(['username' => 'first']);
        $second = $this->adminUser(['username' => 'second']);

        $this->actingAs($admin)
            ->post('/admin/users/'.$second->id.'/deactivate')
            ->assertRedirect();

        $this->assertFalse($second->fresh()->isActive());

        $this->actingAs($admin)
            ->post('/admin/users/'.$second->id.'/reactivate')
            ->assertRedirect();

        $this->actingAs($admin)
            ->put('/admin/users/'.$admin->id, [
                'username' => 'first',
                'email' => $admin->email,
                'role' => 'member',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $this->assertSame('member', $admin->fresh()->role);
    }

    public function test_deleted_user_can_be_restored(): void
    {
        $admin = $this->adminUser();
        $other = $this->adminUser(['username' => 'restorable']);

        $this->actingAs($admin)
            ->delete('/admin/users/'.$other->id)
            ->assertRedirect(route('admin.users.index'));

        $this->assertSoftDeleted('users', ['id' => $other->id]);

        $this->actingAs($admin)
            ->post('/admin/users/'.$other->id.'/restore')
            ->assertRedirect(route('admin.users.show', $other->id));

        $this->assertNotSoftDeleted('users', ['id' => $other->id]);
    }

    public function test_password_reset_requires_an_email_and_sends_a_link(): void
    {
        Notification::fake();

        $admin = $this->adminUser();
        $noEmail = $this->memberUser(['username' => 'no-email', 'email' => null]);

        $this->actingAs($admin)
            ->post('/admin/users/'.$noEmail->id.'/password')
            ->assertSessionHasErrors('email');

        $withEmail = $this->memberUser(['username' => 'has-email', 'email' => 'has-email@example.test']);

        $this->actingAs($admin)
            ->post('/admin/users/'.$withEmail->id.'/password')
            ->assertRedirect();

        Notification::assertSentTo(
            $withEmail,
            \Illuminate\Auth\Notifications\ResetPassword::class
        );

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.password_reset_requested',
            'auditable_id' => $withEmail->id,
        ]);
    }

    public function test_audit_entries_never_contain_passwords_or_reset_tokens(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)->post('/admin/users', [
            'username' => 'secretless',
            'email' => 'secretless@example.test',
            'role' => 'member',
            'is_active' => '1',
        ]);

        $logs = AuditLog::query()->get();

        $this->assertNotEmpty($logs);

        foreach ($logs as $log) {
            $this->assertStringNotContainsString('password', strtolower((string) $log->details));
            $this->assertStringNotContainsString('token', strtolower((string) $log->details));
        }
    }

    public function test_get_routes_do_not_mutate_users(): void
    {
        $admin = $this->adminUser();
        $other = $this->memberUser(['username' => 'untouched']);

        $this->actingAs($admin)->get('/admin/users')->assertOk();
        $this->actingAs($admin)->get('/admin/users/'.$other->id)->assertOk();
        $this->actingAs($admin)->get('/admin/users/'.$other->id.'/edit')->assertOk();
        $this->actingAs($admin)->get('/admin/users/'.$other->id.'/delete')->assertOk();

        $this->assertTrue($other->fresh()->isActive());
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
