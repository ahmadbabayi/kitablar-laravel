<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\TestCase;

class AccountPasswordChangeTest extends TestCase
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

    public function test_seven_character_password_is_rejected_and_eight_is_accepted(): void
    {
        $member = $this->memberUser(['password' => 'correct-horse-battery']);

        $this->actingAs($member)
            ->post('/account/password', [
                'current_password' => 'correct-horse-battery',
                'password' => '1234567',
                'password_confirmation' => '1234567',
            ])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('correct-horse-battery', $member->fresh()->password));

        $this->actingAs($member)
            ->post('/account/password', [
                'current_password' => 'correct-horse-battery',
                'password' => '12345678',
                'password_confirmation' => '12345678',
            ])
            ->assertRedirect(route('account'));

        $this->assertTrue(Hash::check('12345678', $member->fresh()->password));
    }

    public function test_guest_cannot_view_account_or_change_a_password(): void
    {
        $member = $this->memberUser(['password' => 'correct-horse-battery']);
        $original = $member->password;

        $this->get('/account')->assertRedirect(route('login'));

        $this->post('/account/password', [
            'current_password' => 'correct-horse-battery',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSame($original, $member->fresh()->password);
    }

    public function test_incorrect_current_password_is_rejected(): void
    {
        $member = $this->memberUser(['password' => 'correct-horse-battery']);
        $original = $member->password;

        $this->actingAs($member)
            ->post('/account/password', [
                'current_password' => 'wrong-current-password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertSame($original, $member->fresh()->password);
        $this->assertTrue(Hash::check('correct-horse-battery', $member->fresh()->password));
    }

    public function test_confirmation_mismatch_is_rejected(): void
    {
        $member = $this->memberUser(['password' => 'correct-horse-battery']);
        $original = $member->password;

        $this->actingAs($member)
            ->post('/account/password', [
                'current_password' => 'correct-horse-battery',
                'password' => 'new-password-123',
                'password_confirmation' => 'different-password-456',
            ])
            ->assertSessionHasErrors('password');

        $this->assertSame($original, $member->fresh()->password);

        $oldInput = session('_old_input', []);

        $this->assertArrayNotHasKey('password', $oldInput);
        $this->assertArrayNotHasKey('password_confirmation', $oldInput);
        $this->assertArrayNotHasKey('current_password', $oldInput);
    }

    public function test_member_can_successfully_replace_their_password(): void
    {
        $member = $this->memberUser([
            'username' => 'password-changer',
            'password' => 'correct-horse-battery',
        ]);

        $originalHash = $member->password;
        $originalToken = $member->remember_token;

        $this->actingAs($member)
            ->post('/account/password', [
                'current_password' => 'correct-horse-battery',
                'password' => 'brand-new-password-9',
                'password_confirmation' => 'brand-new-password-9',
            ])
            ->assertRedirect(route('account'))
            ->assertSessionHas('status');

        $fresh = $member->fresh();

        $this->assertNotSame($originalHash, $fresh->password);
        $this->assertFalse(Hash::check('correct-horse-battery', $fresh->password));
        $this->assertTrue(Hash::check('brand-new-password-9', $fresh->password));
        $this->assertNotSame($originalToken, $fresh->remember_token);

        // The old password no longer authenticates and the new one does.
        $this->post('/logout')->assertRedirect(route('home'));

        $this->post('/login', [
            'login' => 'password-changer',
            'password' => 'correct-horse-battery',
        ])->assertSessionHasErrors('login');

        $this->post('/login', [
            'login' => 'password-changer',
            'password' => 'brand-new-password-9',
        ])->assertRedirect(route('account'));

        $this->assertAuthenticatedAs($member);
    }

    public function test_password_change_response_never_exposes_password_or_hash(): void
    {
        $member = $this->memberUser(['password' => 'correct-horse-battery']);
        $hash = $member->password;

        $content = $this->actingAs($member)->get('/account')->getContent();

        $this->assertStringNotContainsString($hash, $content);
        $this->assertStringNotContainsString('correct-horse-battery', $content);

        $response = $this->actingAs($member)->post('/account/password', [
            'current_password' => 'correct-horse-battery',
            'password' => 'brand-new-password-9',
            'password_confirmation' => 'brand-new-password-9',
        ]);

        $this->assertStringNotContainsString('brand-new-password-9', $response->getContent());
        $this->assertStringNotContainsString($member->fresh()->password, $response->getContent());
    }

    public function test_registration_password_boundary_is_eight_characters(): void
    {
        $this->post('/register', [
            'name' => 'Short Password',
            'email' => 'short@example.test',
            'password' => '1234567',
            'password_confirmation' => '1234567',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseCount('users', 0);

        $this->post('/register', [
            'name' => 'Eight Password',
            'email' => 'eight@example.test',
            'password' => '12345678',
            'password_confirmation' => '12345678',
        ])->assertRedirect(route('home'));

        $user = User::query()->where('email', 'eight@example.test')->firstOrFail();

        $this->assertTrue(Hash::check('12345678', $user->password));
    }

    public function test_password_reset_boundary_is_eight_characters(): void
    {
        $member = $this->memberUser([
            'username' => 'reset-member',
            'email' => 'reset-member@example.test',
            'password' => 'correct-horse-battery',
        ]);

        $this->post('/reset-password', [
            'token' => Password::broker()->createToken($member),
            'email' => $member->email,
            'password' => '1234567',
            'password_confirmation' => '1234567',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('correct-horse-battery', $member->fresh()->password));

        $this->post('/reset-password', [
            'token' => Password::broker()->createToken($member),
            'email' => $member->email,
            'password' => '12345678',
            'password_confirmation' => '12345678',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('12345678', $member->fresh()->password));
    }

    public function test_change_password_form_is_on_my_account_and_never_prefilled(): void
    {
        $member = $this->memberUser(['password' => 'correct-horse-battery']);

        $this->actingAs($member)
            ->get('/account')
            ->assertOk()
            ->assertSee('Change password')
            ->assertSee('data-change-password-trigger', false)
            ->assertSee('aria-haspopup="dialog"', false)
            ->assertSee('aria-controls="change-password-dialog"', false)
            ->assertSee('data-change-password-dialog', false)
            ->assertSee('action="'.route('account.password').'"', false)
            ->assertSee('name="current_password"', false)
            ->assertSee('name="password"', false)
            ->assertSee('name="password_confirmation"', false)
            ->assertDontSee('value="correct-horse-battery"', false);
    }

    public function test_password_validation_failure_reopens_dialog_without_repopulating_fields(): void
    {
        $member = $this->memberUser(['password' => 'correct-horse-battery']);

        $this->actingAs($member)
            ->from('/account')
            ->post('/account/password', [
                'current_password' => 'wrong-current-password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertRedirect('/account')
            ->assertSessionHasErrors('current_password');

        $this->actingAs($member)
            ->get('/account')
            ->assertOk()
            ->assertSee('data-open-on-load', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('id="current-password-error"', false)
            ->assertDontSee('value="wrong-current-password"', false)
            ->assertDontSee('value="new-password-123"', false);
    }
}
