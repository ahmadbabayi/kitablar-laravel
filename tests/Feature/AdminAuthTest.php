<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\TestCase;

class AdminAuthTest extends TestCase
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

    public function test_anonymous_visitors_are_redirected_to_login_for_admin_routes(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));
        $this->get('/admin/books')->assertRedirect(route('login'));
        $this->get('/admin/users')->assertRedirect(route('login'));
        $this->get('/admin/files')->assertRedirect(route('login'));
        $this->get('/admin/messages')->assertRedirect(route('login'));

        $this->post('/admin/books/1/publish')->assertRedirect(route('login'));
        $this->delete('/admin/messages/1')->assertRedirect(route('login'));
    }

    public function test_non_admin_authenticated_users_receive_forbidden(): void
    {
        $member = $this->memberUser();

        $this->actingAs($member)->get('/admin')->assertForbidden();
        $this->actingAs($member)->get('/admin/books')->assertForbidden();
        $this->actingAs($member)->get('/admin/books/create')->assertForbidden();
        $this->actingAs($member)->get('/admin/users/create')->assertForbidden();
        $this->actingAs($member)->get('/admin/messages')->assertForbidden();
    }

    public function test_inactive_admin_is_logged_out_and_redirected(): void
    {
        $admin = $this->adminUser(['is_active' => false]);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_deleted_admin_cannot_access_admin(): void
    {
        $admin = $this->adminUser([
            'username' => 'deleted-admin',
            'password' => 'correct-horse-battery',
        ]);

        $this->post('/login', [
            'login' => 'deleted-admin',
            'password' => 'correct-horse-battery',
        ])->assertRedirect(route('admin.dashboard'));

        $admin->delete();
        $this->app['auth']->forgetGuards();

        $this->get('/admin')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_login_accepts_username_or_email_and_logout_works(): void
    {
        $admin = $this->adminUser([
            'username' => 'owner',
            'email' => 'owner@example.test',
            'password' => 'correct-horse-battery',
        ]);

        $this->get('/login')
            ->assertOk()
            ->assertSee('name="_token"', false)
            ->assertSee('name="login"', false);

        $this->post('/login', [
            'login' => 'owner',
            'password' => 'correct-horse-battery',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);

        $this->post('/logout')->assertRedirect(route('home'));
        $this->assertGuest();

        $this->post('/login', [
            'login' => 'owner@example.test',
            'password' => 'correct-horse-battery',
        ])->assertRedirect(route('admin.dashboard'));
    }

    public function test_invalid_login_is_rejected(): void
    {
        $this->adminUser(['username' => 'owner', 'password' => 'correct-horse-battery']);

        $this->post('/login', [
            'login' => 'owner',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_deactivation_or_demotion_removes_access_on_the_next_request(): void
    {
        $admin = $this->adminUser([
            'username' => 'session-admin',
            'password' => 'correct-horse-battery',
        ]);

        $this->post('/login', [
            'login' => 'session-admin',
            'password' => 'correct-horse-battery',
        ])->assertRedirect(route('admin.dashboard'));

        $this->get('/admin')->assertOk();

        DB::table('users')->where('id', $admin->id)->update(['role' => 'member']);
        $this->app['auth']->forgetGuards();

        $this->get('/admin')->assertForbidden();

        DB::table('users')->where('id', $admin->id)->update(['role' => 'admin', 'is_active' => false]);
        $this->app['auth']->forgetGuards();

        $this->get('/admin')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        $this->adminUser(['username' => 'rate-admin']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'login' => 'rate-admin',
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('login');
        }

        $this->post('/login', [
            'login' => 'rate-admin',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }
}
