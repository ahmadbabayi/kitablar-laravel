<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\TestCase;

class MemberAccountTest extends TestCase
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

    public function test_member_login_is_redirected_to_my_account_by_default(): void
    {
        $member = $this->memberUser([
            'username' => 'ordinary-member',
            'password' => 'correct-horse-battery',
        ]);

        $this->post('/login', [
            'login' => 'ordinary-member',
            'password' => 'correct-horse-battery',
        ])->assertRedirect(route('account'));

        $this->assertAuthenticatedAs($member);
    }

    public function test_guest_is_denied_account_access(): void
    {
        $this->get('/account')->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_account_page_shows_only_the_signed_in_users_own_details(): void
    {
        $member = $this->memberUser([
            'username' => 'visible-member',
            'email' => 'visible@example.test',
        ]);
        $other = $this->memberUser([
            'username' => 'hidden-member',
            'email' => 'hidden@example.test',
        ]);

        $this->actingAs($member)
            ->get('/account')
            ->assertOk()
            ->assertSee('My account')
            ->assertSee('visible-member')
            ->assertSee('visible@example.test')
            ->assertDontSee('hidden-member')
            ->assertDontSee('hidden@example.test');

        // The account page must never expose a password or hash.
        $this->assertStringNotContainsString($member->password, $this->get('/account')->getContent());
    }

    public function test_member_navigation_shows_my_account_and_csrf_protected_logout(): void
    {
        $member = $this->memberUser();

        $response = $this->actingAs($member)->get('/');

        $response->assertOk()
            ->assertSee('My account')
            ->assertSee('href="'.route('account').'"', false)
            ->assertSee('Log out')
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('method="POST"', false)
            ->assertDontSee('Log in')
            ->assertDontSee('Register');
    }

    public function test_member_logout_ends_the_session(): void
    {
        $member = $this->memberUser();

        $this->actingAs($member)
            ->post('/logout')
            ->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_admin_login_redirect_is_unchanged(): void
    {
        $admin = $this->adminUser([
            'username' => 'site-admin',
            'password' => 'correct-horse-battery',
        ]);

        $this->post('/login', [
            'login' => 'site-admin',
            'password' => 'correct-horse-battery',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_member_is_never_redirected_into_an_admin_route(): void
    {
        $member = $this->memberUser([
            'username' => 'blocked-member',
            'password' => 'correct-horse-battery',
        ]);

        // A guest trying to reach an admin page gets an intended /admin URL.
        $this->get('/admin')->assertRedirect(route('login'));

        $this->post('/login', [
            'login' => 'blocked-member',
            'password' => 'correct-horse-battery',
        ])->assertRedirect(route('account'));

        $this->get('/admin')->assertForbidden();
    }

    public function test_intended_non_admin_destination_is_preserved_for_members(): void
    {
        $member = $this->memberUser([
            'username' => 'intended-member',
            'password' => 'correct-horse-battery',
        ]);

        $this->withSession(['url.intended' => '/books']);

        $this->post('/login', [
            'login' => 'intended-member',
            'password' => 'correct-horse-battery',
        ])->assertRedirect('/books');
    }

    public function test_authenticated_member_visiting_login_is_sent_to_account(): void
    {
        $member = $this->memberUser();

        $this->actingAs($member)
            ->get('/login')
            ->assertRedirect(route('account'));
    }

    public function test_account_route_requires_authentication_and_is_not_an_admin_route(): void
    {
        $member = $this->memberUser();

        $this->actingAs($member)->get('/account')->assertOk();
        $this->assertFalse($member->canAccessAdmin());
    }
}
