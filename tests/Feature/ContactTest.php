<?php

namespace Tests\Feature;

use App\Http\Controllers\ContactController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class ContactTest extends TestCase
{
    use CreatesAdminFixtures;
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    /**
     * Seed a known, still-valid CAPTCHA challenge for the next request.
     *
     * @return array<string, array<string, int|string>>
     */
    private function captchaSession(string $code = '12345', ?int $expiresAt = null): array
    {
        return [
            ContactController::CAPTCHA_SESSION_KEY => [
                'code' => $code,
                'nonce' => 'test-nonce',
                'expires_at' => $expiresAt ?? now()->addMinutes(5)->getTimestamp(),
            ],
        ];
    }

    public function test_contact_page_is_linked_and_has_a_csrf_protected_form(): void
    {
        $response = $this->get('/contact');

        $response->assertOk();
        $response->assertSee('Contact');
        $response->assertSee('name="sender_name"', false);
        $response->assertSee('name="email"', false);
        $response->assertSee('name="phone"', false);
        $response->assertSee('name="body"', false);
        $response->assertSee('name="captcha_answer"', false);
        $response->assertSee('name="website"', false);
        $response->assertSee('name="_token"', false);
        $response->assertSee('action="'.route('contact.store').'"', false);

        $route = Route::getRoutes()->getByName('contact.store');
        $this->assertContains('web', $route->gatherMiddleware());

        $this->get('/')->assertSee(route('contact.show'), false);
    }

    public function test_contact_details_are_not_invented_when_not_configured(): void
    {
        config([
            'contact.address' => null,
            'contact.email' => null,
            'contact.phone' => null,
        ]);

        $response = $this->get('/contact');

        $response->assertOk();
        $response->assertDontSee('Contact details');
        $response->assertDontSee('@');
    }

    public function test_configured_contact_details_are_shown(): void
    {
        config([
            'contact.address' => '1 Example Street',
            'contact.email' => 'contact@example.test',
            'contact.phone' => '+000 000',
        ]);

        $response = $this->get('/contact');

        $response->assertOk();
        $response->assertSee('Contact details');
        $response->assertSee('1 Example Street');
        $response->assertSee('contact@example.test');
        $response->assertSee('+000 000');
    }

    public function test_captcha_image_is_uncacheable_png_and_the_code_never_leaks(): void
    {
        $response = $this->withSession($this->captchaSession('98765'))
            ->get('/contact');

        $response->assertOk();
        $response->assertSee(route('contact.captcha', ['v' => 'test-nonce']), false);

        // The code must never appear as text in the page, alt text, or URL.
        $response->assertDontSee('98765');
        $response->assertDontSee('alt="98765"', false);

        $image = $this->get(route('contact.captcha', ['v' => 'test-nonce']));

        $image->assertOk();
        $image->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('no-store', (string) $image->headers->get('Cache-Control'));
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $image->getContent());
    }

    public function test_loading_the_captcha_image_does_not_regenerate_the_challenge(): void
    {
        $this->withSession($this->captchaSession('54321'))->get('/contact')->assertOk();

        $this->get(route('contact.captcha'))->assertOk();
        $this->get(route('contact.captcha'))->assertOk();

        $challenge = session(ContactController::CAPTCHA_SESSION_KEY);

        $this->assertIsArray($challenge);
        $this->assertSame('54321', $challenge['code']);
    }

    public function test_captcha_answer_accepts_persian_and_arabic_indic_digits(): void
    {
        foreach (['12345', '۱۲۳۴۵', '١٢٣٤٥'] as $answer) {
            $response = $this->withSession($this->captchaSession())
                ->post('/contact', [
                    'sender_name' => 'Digit Sender',
                    'email' => 'digits@example.test',
                    'body' => 'Message',
                    'captcha_answer' => $answer,
                ]);

            $response->assertRedirect(route('contact.show'));
            $response->assertSessionHasNoErrors();
        }

        $this->assertSame(3, DB::table('contact_messages')->count());
    }

    public function test_wrong_captcha_answer_shows_a_fresh_challenge_and_preserves_fields(): void
    {
        $response = $this->withSession($this->captchaSession('12345'))
            ->post('/contact', [
                'sender_name' => 'Preserved Sender',
                'email' => 'preserved@example.test',
                'phone' => '+1 555 0199',
                'body' => 'Preserved message',
                'captcha_answer' => '00000',
            ]);

        $response->assertSessionHasErrors(['captcha_answer']);
        $response->assertSessionHasInput('sender_name', 'Preserved Sender');
        $response->assertSessionHasInput('email', 'preserved@example.test');
        $response->assertSessionHasInput('body', 'Preserved message');
        $this->assertSame(0, DB::table('contact_messages')->count());

        // The wrong answer is consumed and a fresh challenge is issued.
        $this->assertNull(session(ContactController::CAPTCHA_SESSION_KEY));

        $fresh = $this->get('/contact');
        $fresh->assertOk();
        $fresh->assertSee(route('contact.captcha'), false);

        $challenge = session(ContactController::CAPTCHA_SESSION_KEY);
        $this->assertIsArray($challenge);
        $this->assertSame(5, strlen($challenge['code']));
        $this->assertNotSame('test-nonce', $challenge['nonce']);
    }

    public function test_expired_captcha_answer_is_rejected(): void
    {
        $this->withSession($this->captchaSession('12345', now()->subMinute()->getTimestamp()))
            ->post('/contact', [
                'sender_name' => 'Expired Sender',
                'email' => 'expired@example.test',
                'body' => 'Message',
                'captcha_answer' => '12345',
            ])
            ->assertSessionHasErrors(['captcha_answer']);

        $this->assertSame(0, DB::table('contact_messages')->count());
    }

    public function test_captcha_challenge_is_single_use(): void
    {
        $payload = [
            'sender_name' => 'Once Sender',
            'email' => 'once@example.test',
            'body' => 'Message',
            'captcha_answer' => '12345',
        ];

        $this->withSession($this->captchaSession())
            ->post('/contact', $payload)
            ->assertRedirect(route('contact.show'));

        $this->post('/contact', $payload)
            ->assertSessionHasErrors(['captcha_answer']);

        $this->assertSame(1, DB::table('contact_messages')->count());
    }

    public function test_captcha_is_required_for_guests_only(): void
    {
        // Guests must answer, so a missing answer fails and saves nothing.
        $this->withSession($this->captchaSession())
            ->post('/contact', [
                'sender_name' => 'Guest Sender',
                'email' => 'guest@example.test',
                'body' => 'Guest message',
            ])
            ->assertSessionHasErrors(['captcha_answer']);

        $this->assertSame(0, DB::table('contact_messages')->count());

        // The guest view shows the image and the answer field.
        $this->get('/contact')
            ->assertOk()
            ->assertSee('name="captcha_answer"', false)
            ->assertSee(route('contact.captcha'), false);

        // Signed-in members are never asked for a CAPTCHA.
        $member = $this->memberUser();

        $this->actingAs($member)->get('/contact')
            ->assertOk()
            ->assertDontSee('name="captcha_answer"', false)
            ->assertDontSee('contact/captcha');

        $this->actingAs($member)
            ->post('/contact', [
                'sender_name' => 'Member Sender',
                'email' => 'member@example.test',
                'body' => 'Member message',
            ])
            ->assertRedirect(route('contact.show'))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('contact_messages')->count());
    }

    public function test_reload_code_button_is_rendered_for_guests_only(): void
    {
        $this->get('/contact')
            ->assertOk()
            ->assertSee('Reload code')
            ->assertSee(route('contact.captcha.reload'), false);

        $member = $this->memberUser();

        $this->actingAs($member)->get('/contact')
            ->assertOk()
            ->assertDontSee('Reload code')
            ->assertDontSee('contact/captcha/reload');
    }

    public function test_reload_code_issues_a_fresh_challenge_and_preserves_contact_fields(): void
    {
        $response = $this->withSession($this->captchaSession('12345'))
            ->post(route('contact.captcha.reload'), [
                'sender_name' => 'Preserved Sender',
                'email' => 'preserved@example.test',
                'phone' => '+1 555 0199',
                'body' => 'Preserved message',
                'captcha_answer' => '12345',
            ]);

        $response->assertRedirect(route('contact.show'));

        // The old code is discarded and a brand new challenge is in place.
        $challenge = session(ContactController::CAPTCHA_SESSION_KEY);
        $this->assertIsArray($challenge);
        $this->assertSame(5, strlen($challenge['code']));
        $this->assertNotSame('test-nonce', $challenge['nonce']);

        // Contact fields survive; the CAPTCHA answer is cleared.
        $response->assertSessionHasInput('sender_name', 'Preserved Sender');
        $response->assertSessionHasInput('email', 'preserved@example.test');
        $response->assertSessionHasInput('body', 'Preserved message');
        $this->assertFalse(session()->hasOldInput('captcha_answer'));

        // Reloading never saves a message.
        $this->assertSame(0, DB::table('contact_messages')->count());

        // The reloaded page shows the preserved values and no stale answer.
        $page = $this->get('/contact');
        $page->assertOk();
        $page->assertSee('value="Preserved Sender"', false);
        $page->assertSee(route('contact.captcha'), false);
        $page->assertDontSee('value="12345"', false);
    }

    public function test_reload_captcha_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('contact.captcha.reload'))->assertRedirect(route('contact.show'));
        }

        $this->post(route('contact.captcha.reload'))->assertStatus(429);
    }

    public function test_honeypot_submission_succeeds_without_saving_anything(): void
    {
        $response = $this->post('/contact', [
            'sender_name' => 'Bot',
            'email' => 'bot@example.test',
            'body' => 'Spam',
            'captcha_answer' => '12345',
            'website' => 'https://spam.example',
        ]);

        $response->assertRedirect(route('contact.show'));
        $response->assertSessionHas('contact_status', 'Thank you. Your message has been received.');
        $this->assertSame(0, DB::table('contact_messages')->count());
    }

    public function test_valid_submission_reaches_the_private_inbox_and_confirms_after_save(): void
    {
        $payload = [
            'sender_name' => 'Synthetic Sender',
            'email' => 'sender@example.test',
            'phone' => '+1 555 0100',
            'body' => "Hello,\nThis is a synthetic message.",
            'captcha_answer' => '12345',
        ];

        $response = $this->withSession($this->captchaSession())
            ->post('/contact', $payload);

        $response->assertRedirect(route('contact.show'));
        $response->assertSessionHas('contact_status', 'Thank you. Your message has been received.');

        $this->assertSame(1, DB::table('contact_messages')->count());

        $message = DB::table('contact_messages')->first();

        $this->assertSame('Synthetic Sender', $message->sender_name);
        $this->assertSame('sender@example.test', $message->email);
        $this->assertSame('+1 555 0100', $message->phone);
        $this->assertSame($payload['body'], $message->body);
        $this->assertSame('unread', $message->status);

        $this->get('/contact')
            ->assertOk()
            ->assertSee('Your message has been received.');
    }

    public function test_confirmation_is_not_shown_before_a_successful_save(): void
    {
        $this->get('/contact')
            ->assertOk()
            ->assertDontSee('Your message has been received.');
    }

    public function test_invalid_submissions_do_not_create_messages(): void
    {
        $this->post('/contact', [])
            ->assertSessionHasErrors(['sender_name', 'email', 'body']);

        $this->post('/contact', [
            'sender_name' => 'Sender',
            'email' => 'not-an-email',
            'body' => 'Message',
        ])->assertSessionHasErrors(['email']);

        $this->post('/contact', [
            'sender_name' => str_repeat('a', 121),
            'email' => 'sender@example.test',
            'phone' => str_repeat('1', 51),
            'body' => str_repeat('x', 5001),
        ])->assertSessionHasErrors(['sender_name', 'phone', 'body']);

        $this->assertSame(0, DB::table('contact_messages')->count());
    }

    public function test_message_body_is_rendered_as_text_not_html_on_public_pages(): void
    {
        $this->withSession($this->captchaSession())
            ->post('/contact', [
                'sender_name' => 'Sender',
                'email' => 'sender@example.test',
                'body' => '<script>alert("x")</script>',
                'captcha_answer' => '12345',
            ])->assertRedirect();

        $response = $this->get('/contact');

        $response->assertOk();
        $response->assertDontSee('<script>alert("x")</script>', false);
        $response->assertDontSee('alert("x")');
    }

    public function test_stored_messages_are_not_publicly_listed(): void
    {
        DB::table('contact_messages')->insert([
            'sender_name' => 'Private Sender',
            'email' => 'private@example.test',
            'body' => 'A private message body',
            'status' => 'unread',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/contact')
            ->assertOk()
            ->assertDontSee('Private Sender')
            ->assertDontSee('private@example.test')
            ->assertDontSee('A private message body');

        $this->get('/messages')->assertNotFound();
        $this->get('/contact/messages')->assertNotFound();
    }

    public function test_contact_submission_is_rate_limited(): void
    {
        $payload = [
            'sender_name' => 'Rate Sender',
            'email' => 'rate@example.test',
            'body' => 'Rate limited message',
            'captcha_answer' => '12345',
        ];

        for ($i = 0; $i < 5; $i++) {
            $this->withSession($this->captchaSession())
                ->post('/contact', $payload)
                ->assertRedirect(route('contact.show'));
        }

        $this->withSession($this->captchaSession())
            ->post('/contact', $payload)
            ->assertStatus(429);

        $this->assertSame(5, DB::table('contact_messages')->count());
    }
}
