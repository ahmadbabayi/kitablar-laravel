<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\TestCase;

class RegistrationTest extends TestCase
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

    public function test_registration_page_is_discoverable_to_guests(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Register')
            ->assertSee('href="'.route('register').'"', false);

        $this->get('/login')
            ->assertOk()
            ->assertSee('Register')
            ->assertSee('href="'.route('register').'"', false);

        $this->get('/register')
            ->assertOk()
            ->assertSee('name="name"', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="password"', false)
            ->assertSee('name="password_confirmation"', false)
            ->assertDontSee('name="role"', false);
    }

    public function test_a_guest_can_register_and_is_signed_in(): void
    {
        $password = 'registration-password-123';

        $this->post('/register', [
            'name' => 'New Reader',
            'email' => 'new-reader@example.test',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertRedirect(route('home'));

        $this->assertAuthenticated();

        $user = User::query()->where('email', 'new-reader@example.test')->firstOrFail();

        $this->assertSame('New Reader', $user->username);
        $this->assertSame('New Reader', $user->name);
        $this->assertSame('member', $user->role);
        $this->assertTrue($user->isActive());
        $this->assertNull($user->email_verified_at);
        $this->assertNotSame($password, $user->password);
        $this->assertTrue(Hash::check($password, $user->password));
    }

    public function test_registration_rejects_a_duplicate_email(): void
    {
        $this->memberUser([
            'username' => 'existing-reader',
            'email' => 'duplicate@example.test',
        ]);

        $this->post('/register', [
            'name' => 'Another Reader',
            'email' => 'duplicate@example.test',
            'password' => 'registration-password-123',
            'password_confirmation' => 'registration-password-123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_rejects_invalid_input(): void
    {
        $this->post('/register', [
            'name' => '',
            'email' => 'not-an-email',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertSessionHasErrors(['name', 'email', 'password']);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);

        $oldInput = session('_old_input', []);

        $this->assertArrayNotHasKey('password', $oldInput);
        $this->assertArrayNotHasKey('password_confirmation', $oldInput);
    }

    public function test_client_supplied_role_and_privilege_fields_are_ignored(): void
    {
        $this->post('/register', [
            'name' => 'Escalating Reader',
            'email' => 'escalating@example.test',
            'password' => 'registration-password-123',
            'password_confirmation' => 'registration-password-123',
            'role' => 'admin',
            'is_active' => '0',
            'email_verified_at' => now()->toDateTimeString(),
        ])->assertRedirect(route('home'));

        $user = User::query()->where('email', 'escalating@example.test')->firstOrFail();

        $this->assertSame('member', $user->role);
        $this->assertTrue($user->isActive());
        $this->assertNull($user->email_verified_at);
        $this->assertFalse($user->isAdmin());
    }

    public function test_newly_registered_users_cannot_access_admin_routes(): void
    {
        $this->post('/register', [
            'name' => 'Ordinary Reader',
            'email' => 'ordinary@example.test',
            'password' => 'registration-password-123',
            'password_confirmation' => 'registration-password-123',
        ])->assertRedirect(route('home'));

        $this->get('/admin')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
    }

    public function test_registration_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/register', [
                'name' => '',
                'email' => 'not-an-email',
                'password' => 'short',
                'password_confirmation' => 'different',
            ])->assertSessionHasErrors();
        }

        $this->post('/register', [
            'name' => 'Rate Limited',
            'email' => 'rate-limited@example.test',
            'password' => 'registration-password-123',
            'password_confirmation' => 'registration-password-123',
        ])->assertStatus(429);
    }
}
