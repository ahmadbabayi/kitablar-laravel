<?php

namespace Tests\Feature;

use App\Services\Telegram\TelegramBookSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class AdminTelegramSendTest extends TestCase
{
    use CreatesAdminFixtures;
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        config([
            'telegram.bot_token' => '123456:test-token',
            'telegram.channel' => '@kitablar_test',
            'telegram.test_channel' => null,
        ]);

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_only_administrators_can_send_a_book_to_telegram(): void
    {
        $bookId = $this->publishedBookWithAssets();
        $this->fakeTelegram();

        $this->post(route('admin.books.telegram.send', $bookId))
            ->assertRedirect(route('login'));
        Http::assertNothingSent();

        $this->actingAs($this->memberUser())
            ->post(route('admin.books.telegram.send', $bookId))
            ->assertForbidden();
        Http::assertNothingSent();

        $this->actingAs($this->adminUser())
            ->post(route('admin.books.telegram.send', $bookId))
            ->assertRedirect();
        Http::assertSentCount(4);
    }

    public function test_send_button_is_placed_below_covers_and_images(): void
    {
        $bookId = $this->publishedBookWithAssets(['title' => 'Visible Book', 'slug' => 'visible-book']);

        $response = $this->actingAs($this->adminUser())->get(route('admin.books.show', $bookId));

        $response->assertOk();
        $response->assertSeeInOrder(['Covers and images', 'Send to Telegram']);
        $response->assertSee('action="'.route('admin.books.telegram.send', $bookId).'"', false);
        $response->assertSee('data-confirm="Send', false);
        $response->assertSee('Visible Book');
        $response->assertSee('@kitablar_test');
    }

    public function test_send_is_scoped_to_the_selected_book(): void
    {
        $first = $this->publishedBookWithAssets(['title' => 'First Book', 'slug' => 'first-book']);
        $this->publishedBookWithAssets(['title' => 'Second Book', 'slug' => 'second-book']);

        $this->fakeTelegram();

        $this->actingAs($this->adminUser())
            ->post(route('admin.books.telegram.send', $first))
            ->assertRedirect();

        Http::assertSentCount(4);

        Http::assertSent(function (Request $request): bool {
            if (! str_ends_with($request->url(), '/sendMessage')) {
                return false;
            }

            $text = (string) ($request->data()['text'] ?? '');

            return str_contains($text, 'First Book') && ! str_contains($text, 'Second Book');
        });
    }

    public function test_only_published_books_can_be_sent(): void
    {
        $draft = $this->catalogBook(['title' => 'Draft Book', 'slug' => 'draft-book', 'status' => 'draft']);
        $this->fakeTelegram();

        $response = $this->actingAs($this->adminUser())
            ->post(route('admin.books.telegram.send', $draft));

        $this->assertTelegramError($response, 'published');

        Http::assertNothingSent();
    }

    public function test_send_order_is_cover_then_documents_then_details_message(): void
    {
        $bookId = $this->publishedBookWithAssets(
            ['title' => 'Ordered Book', 'slug' => 'ordered-book', 'description' => 'Ordered description'],
            [['pdf', 'first.pdf'], ['epub', 'second.epub']]
        );

        $this->fakeTelegram();

        $this->actingAs($this->adminUser())
            ->post(route('admin.books.telegram.send', $bookId))
            ->assertRedirect();

        Http::assertSentInOrder([
            fn (Request $request): bool => str_ends_with($request->url(), '/sendPhoto')
                && $request->hasFile('photo'),
            fn (Request $request): bool => str_ends_with($request->url(), '/sendDocument')
                && $request->hasFile('document', null, 'first.pdf'),
            fn (Request $request): bool => str_ends_with($request->url(), '/sendDocument')
                && $request->hasFile('document', null, 'second.epub'),
            fn (Request $request): bool => str_ends_with($request->url(), '/sendMessage'),
        ]);

        Http::assertSent(function (Request $request): bool {
            if (! str_ends_with($request->url(), '/sendMessage')) {
                return false;
            }

            $text = (string) ($request->data()['text'] ?? '');

            return str_contains($text, 'Ordered Book')
                && str_contains($text, 'Author One')
                && str_contains($text, 'Ordered description')
                && str_contains($text, '@kitablar_test');
        });

        foreach (Http::recorded() as [$request]) {
            $this->assertSame('@kitablar_test', $this->requestValue($request, 'chat_id'));
        }
    }

    public function test_missing_cover_prevents_any_telegram_request(): void
    {
        $bookId = $this->catalogBook(['title' => 'No Cover', 'slug' => 'no-cover', 'status' => 'published']);
        $this->fakeTelegram();

        $response = $this->actingAs($this->adminUser())
            ->post(route('admin.books.telegram.send', $bookId));

        $this->assertTelegramError($response, 'no real cover');

        Http::assertNothingSent();
    }

    public function test_missing_registered_file_prevents_any_telegram_request(): void
    {
        $bookId = $this->catalogBook(['title' => 'Missing File', 'slug' => 'missing-file', 'status' => 'published']);

        $this->catalogCover($bookId);
        $this->storeAsset('books/legacy/'.$bookId.'/cover.png', $this->pngBytes());

        // The row exists but the file was never written to private storage.
        $this->catalogFile($bookId, 'pdf', null, 'gone.pdf');

        $this->fakeTelegram();

        $response = $this->actingAs($this->adminUser())
            ->post(route('admin.books.telegram.send', $bookId));

        $this->assertTelegramError($response, 'gone.pdf');

        Http::assertNothingSent();
    }

    public function test_invalid_configuration_is_reported_before_any_request(): void
    {
        config([
            'telegram.bot_token' => null,
            'telegram.channel' => null,
            'telegram.test_channel' => null,
        ]);

        $bookId = $this->publishedBookWithAssets();
        $this->fakeTelegram();

        $response = $this->actingAs($this->adminUser())
            ->post(route('admin.books.telegram.send', $bookId));

        $this->assertTelegramError($response, 'must both be configured');

        Http::assertNothingSent();
    }

    public function test_partial_failure_reports_succeeded_steps_and_stops_the_sequence(): void
    {
        $bookId = $this->publishedBookWithAssets(
            ['title' => 'Partial Book', 'slug' => 'partial-book'],
            [['pdf', 'first.pdf'], ['epub', 'second.epub']]
        );

        $documents = 0;

        Http::fake(function (Request $request) use (&$documents) {
            if (str_ends_with($request->url(), '/sendPhoto')) {
                return Http::response(['ok' => true], 200);
            }

            if (str_ends_with($request->url(), '/sendDocument')) {
                $documents++;

                return $documents === 1
                    ? Http::response(['ok' => true], 200)
                    : Http::response(['ok' => false, 'description' => 'Bad Request: file is too big'], 400);
            }

            return Http::response(['ok' => true], 200);
        });

        $response = $this->actingAs($this->adminUser())
            ->post(route('admin.books.telegram.send', $bookId));

        $this->assertTelegramError($response, 'first.pdf');
        $this->assertTelegramError($response, 'second.epub');
        $this->assertTelegramError($response, 'Bad Request: file is too big');
        $this->assertTelegramError($response, 'Earlier posts may already be visible');

        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/sendMessage'));
        Http::assertSentCount(3);
    }

    public function test_concurrent_sends_for_the_same_book_are_prevented(): void
    {
        $bookId = $this->publishedBookWithAssets();
        $this->fakeTelegram();

        $lock = Cache::lock(TelegramBookSender::lockKey($bookId), 300);
        $this->assertTrue($lock->get());

        try {
            $response = $this->actingAs($this->adminUser())
                ->post(route('admin.books.telegram.send', $bookId));

            $this->assertTelegramError($response, 'already in progress');

            Http::assertNothingSent();
        } finally {
            $lock->release();
        }
    }

    public function test_a_configured_test_channel_overrides_the_live_channel(): void
    {
        config(['telegram.test_channel' => '@kitablar_staging']);

        $bookId = $this->publishedBookWithAssets(['title' => 'Staged Book', 'slug' => 'staged-book']);
        $this->fakeTelegram();

        $this->actingAs($this->adminUser())
            ->get(route('admin.books.show', $bookId))
            ->assertOk()
            ->assertSee('@kitablar_staging');

        $this->actingAs($this->adminUser())
            ->post(route('admin.books.telegram.send', $bookId))
            ->assertRedirect();

        foreach (Http::recorded() as [$request]) {
            $this->assertSame('@kitablar_staging', $this->requestValue($request, 'chat_id'));
        }
    }

    /**
     * Assert that the Telegram error bag contains a message with the given
     * substring. Laravel's assertSessionHasErrors matches messages exactly, so
     * this keeps the assertions readable.
     */
    private function assertTelegramError(TestResponse $response, string $needle): void
    {
        $response->assertSessionHasErrors('telegram');

        $messages = session('errors')?->get('telegram') ?? [];

        $this->assertTrue(
            collect($messages)->contains(fn (string $message): bool => str_contains($message, $needle)),
            'Expected a Telegram error containing "'.$needle.'".'
        );
    }

    /**
     * Create a published book with a real cover and the requested registered
     * files, writing every referenced file into private storage.
     *
     * @param  array<string, mixed>  $overrides
     * @param  list<array{0: string, 1: string}>  $files
     */
    private function publishedBookWithAssets(array $overrides = [], array $files = [['pdf', 'first.pdf'], ['epub', 'second.epub']]): int
    {
        $bookId = $this->catalogBook(array_merge([
            'title' => 'Telegram Book',
            'slug' => 'telegram-book',
            'status' => 'published',
            'description' => 'A book description.',
        ], $overrides));

        $this->attachAuthor($bookId, $this->catalogPerson('Author One'));

        $this->catalogCover($bookId);
        $this->storeAsset('books/legacy/'.$bookId.'/cover.png', $this->pngBytes());

        foreach ($files as [$format, $originalName]) {
            $fileId = $this->catalogFile($bookId, $format, null, $originalName);
            $path = (string) DB::table('book_files')->where('id', $fileId)->value('path');
            $this->storeAsset($path, 'bytes-'.$format);
        }

        return $bookId;
    }

    private function fakeTelegram(): void
    {
        Http::fake([
            'api.telegram.org/*/sendPhoto' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
            'api.telegram.org/*/sendDocument' => Http::response(['ok' => true, 'result' => ['message_id' => 2]], 200),
            'api.telegram.org/*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 3]], 200),
        ]);
    }

    /**
     * Read a single value out of either a multipart or a JSON request.
     */
    private function requestValue(Request $request, string $name): ?string
    {
        if ($request->isMultipart()) {
            foreach ($request->data() as $part) {
                if (is_array($part) && ($part['name'] ?? null) === $name && is_string($part['contents'] ?? null)) {
                    return $part['contents'];
                }
            }

            return null;
        }

        $value = $request->data()[$name] ?? null;

        return is_string($value) ? $value : null;
    }
}
