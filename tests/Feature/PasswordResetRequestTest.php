<?php

namespace Tests\Feature;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\TestCase;

class PasswordResetRequestTest extends TestCase
{
    use CreatesAdminFixtures;
    use RefreshDatabase;

    private const NEUTRAL_STATUS = 'If an account exists for that email address, we have sent a password reset link. Check your inbox and spam folder. If you do not receive it within a few minutes, contact site support.';

    private const SUPPORT_STATUS = 'Email delivery is not configured yet, so a password reset link cannot be sent right now. Contact site support and they can help you regain access.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_login_page_links_to_the_guest_forgot_password_page(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Reset your password')
            ->assertSee(route('password.request'), false);

        $route = Route::getRoutes()->getByName('password.request');

        $this->assertNotNull($route);
        $this->assertContains('guest', $route->gatherMiddleware());
    }

    public function test_forgot_password_page_is_guest_accessible_with_csrf_form_and_support_link(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertOk();
        $response->assertSee('name="_token"', false);
        $response->assertSee('name="email"', false);
        $response->assertSee('action="'.route('password.email').'"', false);

        // The support link must always be visible, regardless of the outcome.
        $response->assertSee('Contact site support');
        $response->assertSee(route('contact.show'), false);
        $response->assertSee('no email address on your account');
        $response->assertSee('requested a reset link and did not receive it');
        $response->assertSee('current or new password');

        $route = Route::getRoutes()->getByName('password.email');

        $this->assertNotNull($route);
        $this->assertContains('throttle:password-email', $route->gatherMiddleware());
    }

    public function test_forgot_password_form_requires_a_valid_email(): void
    {
        Notification::fake();

        $this->post('/forgot-password', [])->assertSessionHasErrors('email');
        $this->post('/forgot-password', ['email' => 'not-an-email'])->assertSessionHasErrors('email');

        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_known_address_receives_a_single_use_reset_notification(): void
    {
        Notification::fake();

        $member = $this->memberUser(['email' => 'known-address@example.test']);

        $response = $this->post('/forgot-password', ['email' => $member->email]);

        $response->assertRedirect(route('password.request'));
        $response->assertSessionHas('status', self::NEUTRAL_STATUS);

        Notification::assertSentTo($member, ResetPassword::class);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $member->email]);
    }

    public function test_known_and_unknown_addresses_receive_identical_responses(): void
    {
        Notification::fake();

        $this->memberUser(['email' => 'known-address@example.test']);

        $known = $this->post('/forgot-password', ['email' => 'known-address@example.test']);
        $unknown = $this->post('/forgot-password', ['email' => 'unknown-address@example.test']);

        $known->assertRedirect(route('password.request'));
        $unknown->assertRedirect(route('password.request'));

        $knownStatus = null;
        $known->assertSessionHas('status', function ($value) use (&$knownStatus): bool {
            $knownStatus = $value;

            return true;
        });

        $unknownStatus = null;
        $unknown->assertSessionHas('status', function ($value) use (&$unknownStatus): bool {
            $unknownStatus = $value;

            return true;
        });

        $this->assertSame(self::NEUTRAL_STATUS, $knownStatus);
        $this->assertSame($knownStatus, $unknownStatus);

        // Only the known address triggered a notification, but the response
        // does not reveal that.
        Notification::assertCount(1);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'unknown-address@example.test']);
    }

    public function test_log_only_mail_transport_does_not_create_or_send_a_link(): void
    {
        Notification::fake();
        config(['mail.default' => 'log']);

        $member = $this->memberUser(['email' => 'log-only@example.test']);

        $response = $this->post('/forgot-password', ['email' => $member->email]);

        $response->assertRedirect(route('password.request'));
        $response->assertSessionHas('status', self::SUPPORT_STATUS);

        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_log_only_transport_gives_the_same_support_message_for_unknown_addresses(): void
    {
        Notification::fake();
        config(['mail.default' => 'log']);

        $this->memberUser(['email' => 'log-only@example.test']);

        $known = $this->post('/forgot-password', ['email' => 'log-only@example.test']);
        $unknown = $this->post('/forgot-password', ['email' => 'unknown-address@example.test']);

        $known->assertSessionHas('status', self::SUPPORT_STATUS);
        $unknown->assertSessionHas('status', self::SUPPORT_STATUS);

        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_reset_completes_through_the_existing_reset_form(): void
    {
        Notification::fake();

        $member = $this->memberUser([
            'email' => 'completion@example.test',
            'password' => 'correct-horse-battery',
        ]);

        $this->post('/forgot-password', ['email' => $member->email])
            ->assertRedirect(route('password.request'));

        $token = null;

        Notification::assertSentTo(
            $member,
            ResetPassword::class,
            function (ResetPassword $notification) use (&$token): bool {
                $token = $notification->token;

                return true;
            }
        );

        $this->assertIsString($token);
        $this->assertNotSame('', $token);

        // The token from the notification drives the existing reset form.
        $this->post('/reset-password', [
            'token' => $token,
            'email' => $member->email,
            'password' => 'brand-new-password-9',
            'password_confirmation' => 'brand-new-password-9',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('brand-new-password-9', $member->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $member->email]);

        // The reset token is single use; replaying it fails.
        $this->post('/reset-password', [
            'token' => $token,
            'email' => $member->email,
            'password' => 'another-password-10',
            'password_confirmation' => 'another-password-10',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('brand-new-password-9', $member->fresh()->password));

        $this->post('/login', [
            'login' => $member->username,
            'password' => 'brand-new-password-9',
        ])->assertRedirect(route('account'));

        $this->assertAuthenticatedAs($member);
    }

    public function test_reset_request_pages_and_response_never_expose_a_token(): void
    {
        Notification::fake();

        $member = $this->memberUser(['email' => 'secret-token@example.test']);

        $response = $this->post('/forgot-password', ['email' => $member->email]);

        $this->assertStringNotContainsString('/reset-password/', $response->getContent());

        $form = $this->get('/forgot-password');
        $form->assertOk();
        $this->assertStringNotContainsString('/reset-password/', $form->getContent());
    }

    public function test_authenticated_users_are_redirected_away_from_the_forgot_password_page(): void
    {
        $member = $this->memberUser();

        $this->actingAs($member)
            ->get('/forgot-password')
            ->assertRedirect(route('home'));
    }

    public function test_forgot_password_requests_are_rate_limited(): void
    {
        Notification::fake();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['email' => 'rate-limited@example.test'])
                ->assertRedirect(route('password.request'));
        }

        $this->post('/forgot-password', ['email' => 'rate-limited@example.test'])
            ->assertStatus(429);
    }
}
