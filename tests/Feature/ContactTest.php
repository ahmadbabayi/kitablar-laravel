<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class ContactTest extends TestCase
{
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

    public function test_contact_page_is_linked_and_has_a_csrf_protected_form(): void
    {
        $response = $this->get('/contact');

        $response->assertOk();
        $response->assertSee('Contact');
        $response->assertSee('name="sender_name"', false);
        $response->assertSee('name="email"', false);
        $response->assertSee('name="phone"', false);
        $response->assertSee('name="body"', false);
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

    public function test_valid_submission_reaches_the_private_inbox_and_confirms_after_save(): void
    {
        $payload = [
            'sender_name' => 'Synthetic Sender',
            'email' => 'sender@example.test',
            'phone' => '+1 555 0100',
            'body' => "Hello,\nThis is a synthetic message.",
        ];

        $response = $this->post('/contact', $payload);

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
        $this->post('/contact', [
            'sender_name' => 'Sender',
            'email' => 'sender@example.test',
            'body' => '<script>alert("x")</script>',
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
        ];

        for ($i = 0; $i < 5; $i++) {
            $this->post('/contact', $payload)->assertRedirect(route('contact.show'));
        }

        $this->post('/contact', $payload)->assertStatus(429);

        $this->assertSame(5, DB::table('contact_messages')->count());
    }
}
