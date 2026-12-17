<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Models\Book;
use App\Models\BookFile;
use App\Models\BookImage;
use App\Services\Catalog\PrivateAssetLocator;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Publishes one existing book to a Telegram channel using the same single-book
 * sequence as the legacy site: the real cover first, then every registered PDF
 * or EPUB in the book's file order, then one plain-text details message.
 *
 * The whole preflight runs before the first Telegram request, so a missing
 * cover or file can never cause a partial post. Files are uploaded from
 * private storage; no signed URL, private path or credential is sent, shown or
 * logged, and a request is never blindly retried.
 */
class TelegramBookSender
{
    private const API_BASE = 'https://api.telegram.org';

    /**
     * Only these registered formats are published as documents.
     */
    private const ELIGIBLE_FORMATS = ['pdf', 'epub'];

    public function __construct(private readonly PrivateAssetLocator $locator)
    {
    }

    /**
     * Cache lock name used to stop two sends for the same book at once.
     */
    public static function lockKey(int $bookId): string
    {
        return 'telegram-book-send:'.$bookId;
    }

    /**
     * The channel the action would post to, or null when it is not configured.
     * A configured test channel takes precedence so verification never posts
     * to the live channel.
     */
    public function destination(): ?string
    {
        $test = trim((string) config('telegram.test_channel'));

        if ($test !== '') {
            return $test;
        }

        $channel = trim((string) config('telegram.channel'));

        return $channel !== '' ? $channel : null;
    }

    public function isConfigured(): bool
    {
        return $this->botToken() !== null && $this->destination() !== null;
    }

    public function send(Book $book): TelegramSendResult
    {
        $token = $this->botToken();
        $channel = $this->destination();

        if ($token === null || $channel === null) {
            return TelegramSendResult::blocked(
                'The Telegram bot token and destination channel must both be configured before a book can be sent.'
            );
        }

        $preflight = $this->preflight($book);

        if (! $preflight['ok']) {
            return TelegramSendResult::blocked($preflight['error'], $preflight['missing']);
        }

        $succeeded = [];

        $cover = $preflight['cover'];
        $result = $this->sendFile($token, $channel, 'sendPhoto', 'photo', $cover['path'], $cover['name']);

        if (! $result['ok']) {
            return TelegramSendResult::stopped([], 'the cover', $result['error']);
        }

        $succeeded[] = 'cover';

        foreach ($preflight['documents'] as $document) {
            $label = 'document “'.$document['label'].'”';
            $result = $this->sendFile($token, $channel, 'sendDocument', 'document', $document['path'], $document['name']);

            if (! $result['ok']) {
                return TelegramSendResult::stopped($succeeded, $label, $result['error']);
            }

            $succeeded[] = $label;
        }

        $result = $this->sendMessage($token, $channel, $this->detailsMessage($book, $channel));

        if (! $result['ok']) {
            return TelegramSendResult::stopped($succeeded, 'the details message', $result['error']);
        }

        $succeeded[] = 'details message';

        return TelegramSendResult::sent($succeeded);
    }

    /**
     * Resolve every file the sequence needs before the first Telegram request.
     *
     * @return array{ok: bool, error: string, missing: list<string>, cover: array{path: string, name: string}, documents: list<array{path: string, name: string, label: string}>}
     */
    private function preflight(Book $book): array
    {
        $cover = $book->cover;

        if (! $cover instanceof BookImage) {
            return [
                'ok' => false,
                'error' => 'This book has no real cover image, so nothing was sent. The cover is required before the file and details steps.',
                'missing' => [],
                'cover' => ['path' => '', 'name' => ''],
                'documents' => [],
            ];
        }

        $coverPath = $this->locator->locate($cover->path, 'books/legacy/'.$book->id);

        if ($coverPath === null) {
            return [
                'ok' => false,
                'error' => 'The cover image is registered but its file is missing from private storage, so nothing was sent.',
                'missing' => [],
                'cover' => ['path' => '', 'name' => ''],
                'documents' => [],
            ];
        }

        $cover = ['path' => $coverPath, 'name' => 'cover-'.$book->id.'.'.$this->extension($coverPath)];

        $documents = [];
        $missing = [];

        foreach ($book->files as $file) {
            if (! $file instanceof BookFile) {
                continue;
            }

            if (! in_array(strtolower((string) $file->format), self::ELIGIBLE_FORMATS, true)) {
                continue;
            }

            $label = $file->original_name !== '' ? $file->original_name : 'file #'.$file->id;
            $path = $this->locator->locate($file->path, 'books/legacy/'.$book->id.'/files');

            if ($path === null) {
                $missing[] = $label;

                continue;
            }

            $documents[] = ['path' => $path, 'name' => $label, 'label' => $label];
        }

        if ($missing !== []) {
            return [
                'ok' => false,
                'error' => 'These registered files are missing from private storage: '.implode(', ', $missing).'. Nothing was sent.',
                'missing' => $missing,
                'cover' => $cover,
                'documents' => [],
            ];
        }

        return [
            'ok' => true,
            'error' => '',
            'missing' => [],
            'cover' => $cover,
            'documents' => $documents,
        ];
    }

    /**
     * @return array{ok: bool, error: string}
     */
    private function sendFile(string $token, string $channel, string $method, string $field, string $path, string $filename): array
    {
        $contents = @file_get_contents($path);

        if ($contents === false) {
            return ['ok' => false, 'error' => 'The file could not be read from private storage.'];
        }

        $response = Http::attach($field, $contents, $filename)
            ->post($this->endpoint($token, $method), ['chat_id' => $channel]);

        return $this->interpret($response);
    }

    /**
     * @return array{ok: bool, error: string}
     */
    private function sendMessage(string $token, string $channel, string $text): array
    {
        $response = Http::post($this->endpoint($token, 'sendMessage'), [
            'chat_id' => $channel,
            'text' => $text,
        ]);

        return $this->interpret($response);
    }

    /**
     * @return array{ok: bool, error: string}
     */
    private function interpret(Response $response): array
    {
        if ($response->ok() && $response->json('ok') === true) {
            return ['ok' => true, 'error' => ''];
        }

        return ['ok' => false, 'error' => $this->describeFailure($response)];
    }

    private function describeFailure(Response $response): string
    {
        $description = $response->json('description');

        if (is_string($description) && $description !== '') {
            return $description;
        }

        return 'Telegram responded with HTTP status '.$response->status().'.';
    }

    private function detailsMessage(Book $book, string $channel): string
    {
        $lines = [$book->title];

        foreach ($book->authors as $author) {
            $lines[] = $author->name;
        }

        $lines[] = (string) $book->description;
        $lines[] = $channel;

        return implode("\n", $lines);
    }

    private function extension(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return $extension !== '' ? $extension : 'jpg';
    }

    private function botToken(): ?string
    {
        $token = trim((string) config('telegram.bot_token'));

        return $token !== '' ? $token : null;
    }

    private function endpoint(string $token, string $method): string
    {
        return self::API_BASE.'/bot'.$token.'/'.$method;
    }
}
