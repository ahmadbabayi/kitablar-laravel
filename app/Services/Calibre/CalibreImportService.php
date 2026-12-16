<?php

declare(strict_types=1);

namespace App\Services\Calibre;

use App\Models\Book;
use App\Models\Language;
use App\Models\Person;
use App\Models\Tag;
use App\Services\Admin\AuditLogger;
use App\Services\Admin\ManagedFileService;
use DOMDocument;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Discovers a Calibre "Save to disk" export as OPF files under
 * storage/app/private/calibre-import/, previews the books read-only and
 * imports the previewed entries into the catalogue as published books.
 *
 * The source tree is never modified. A `metadata.db` is not required: each
 * `.opf` file describes exactly one book and is paired with same-basename
 * PDF/EPUB files from the same directory.
 *
 * Confirmation does not read the live source files for ingestion. Every OPF
 * and asset listed in the signed preview is streamed into a private,
 * per-attempt staging area, the staged bytes are verified against the preview
 * fingerprint, and metadata is parsed and assets are validated only from the
 * verified snapshots. A source that changed between inspection and staging is
 * skipped and requires a fresh preview.
 *
 * Identity notes:
 * - When an OPF declares a UUID it is used, normalized, as the identity.
 * - Otherwise the identity is derived from the OPF's path under the import
 *   root (`local:` + sha256). Moving or renaming a UUID-less OPF therefore
 *   changes its identity and re-imports it as a new book.
 * - Soft-deleted books keep their `import_identity`, and the unique index
 *   covers them, so a trashed book permanently blocks re-importing the same
 *   identity until it is restored or hard-deleted.
 */
class CalibreImportService
{
    private const SOURCE_RELATIVE = 'calibre-import';

    private const STAGING_RELATIVE = 'calibre-import-staging';

    private const DC_NS = 'http://purl.org/dc/elements/1.1/';

    private const OPF_NS = 'http://www.idpf.org/2007/opf';

    private const MAX_FILE_BYTES = 50 * 1024 * 1024;

    private const MAX_IMAGE_BYTES = 10 * 1024 * 1024;

    private const MAX_DEPTH = 12;

    private const MAX_BOOKS = 2000;

    private const TOKEN_VERSION = 1;

    private const FALLBACK_PREFIX = 'local:';

    private const DUPLICATE_MESSAGE = 'Already imported: a catalogue book with this identifier exists.';

    /** Generic, non-leaking failure message shown for unexpected errors. */
    private const GENERIC_FAILURE = 'The book could not be imported; the error was logged.';

    /**
     * Language aliases resolved against existing catalogue rows. Each OPF
     * code is expanded to the candidate catalogue codes it may match; the
     * resolver still requires the candidate rows to exist, maps to exactly
     * one language, and never creates a row, guesses a script, or falls back
     * to a sibling language.
     *
     * The Azerbaijani and Turkish entries are a site-specific convention for
     * these Calibre exports: Calibre emits the bare `az`/`aze` for
     * Azerbaijani in Latin script and `azb` for Arabic script, while the
     * catalogue stores the scripted BCP-47 codes (`az-Latn`, `az-Arab`).
     * Mapping `az`/`aze` to `az-Latn` is therefore deliberate for this site
     * rather than a general script guess; when the mapped row is absent the
     * book is skipped instead of being mapped onto the other Azerbaijani
     * record. `tur` maps to the existing `tr` row. en/eng, fa/fas and direct
     * canonical codes keep resolving as before.
     *
     * @var array<string, list<string>>
     */
    private const LANGUAGE_ALIASES = [
        'en' => ['en', 'eng'],
        'eng' => ['en', 'eng'],
        'fa' => ['fa', 'fas'],
        'fas' => ['fa', 'fas'],
        'az' => ['az-Latn'],
        'aze' => ['az-Latn'],
        'azb' => ['az-Arab'],
        'tur' => ['tr'],
    ];

    /** Image extensions preferred for a same-basename cover fallback. */
    private const COVER_IMAGE_EXTENSIONS = ['jpg', 'jpeg'];

    public function __construct(
        protected readonly ManagedFileService $files,
        protected readonly AuditLogger $audit,
    ) {
    }

    /**
     * @return array{available: bool, error: ?string, items: list<array<string, mixed>>, total: int, ready: int, skipped: int, token: ?string, truncated: bool}
     */
    public function preview(): array
    {
        $inspection = $this->inspect();

        if (! $inspection['available']) {
            return [
                'available' => false,
                'error' => $inspection['error'],
                'items' => [],
                'total' => 0,
                'ready' => 0,
                'skipped' => 0,
                'token' => null,
                'truncated' => false,
            ];
        }

        $token = $this->signToken([
            'v' => self::TOKEN_VERSION,
            'entries' => array_map(
                static fn (array $item): array => [
                    'key' => $item['key'],
                    'fingerprint' => $item['fingerprint'],
                    'ready' => $item['status'] === 'ready',
                    'title' => $item['title'],
                ],
                $inspection['items']
            ),
        ]);

        $items = array_map(fn (array $item): array => $this->publicItem($item), $inspection['items']);
        $ready = count(array_filter($items, static fn (array $item): bool => $item['status'] === 'ready'));

        return [
            'available' => true,
            'error' => null,
            'items' => $items,
            'total' => count($items),
            'ready' => $ready,
            'skipped' => count($items) - $ready,
            'token' => $token,
            'truncated' => $inspection['truncated'],
        ];
    }

    /**
     * Confirm a preview. Confirmation is bound to the exact entries and source
     * files shown in preview: entries added afterwards are never imported and
     * entries whose source files changed are skipped with a reason.
     *
     * @return array{error: ?string, imported: list<array<string, mixed>>, skipped: list<array<string, mixed>>, failed: list<array<string, mixed>>}
     */
    public function import(int $actorId, string $token): array
    {
        $payload = $this->verifyToken($token);

        if (
            $payload === null
            || ($payload['v'] ?? null) !== self::TOKEN_VERSION
            || ! isset($payload['entries'])
            || ! is_array($payload['entries'])
        ) {
            return [
                'error' => 'The import preview is invalid. Refresh the page and review the export again.',
                'imported' => [],
                'skipped' => [],
                'failed' => [],
            ];
        }

        $inspection = $this->inspect();

        if (! $inspection['available']) {
            return [
                'error' => $inspection['error'],
                'imported' => [],
                'skipped' => [],
                'failed' => [],
            ];
        }

        $current = [];

        foreach ($inspection['items'] as $item) {
            $current[$item['key']] = $item;
        }

        $confirmed = [];

        foreach ($payload['entries'] as $entry) {
            if (is_array($entry) && isset($entry['key']) && is_string($entry['key'])) {
                $confirmed[$entry['key']] = $entry;
            }
        }

        $imported = [];
        $skipped = [];
        $failed = [];
        $staging = null;

        try {
            $staging = $this->makeStagingRoot();

            foreach ($confirmed as $key => $entry) {
                $item = $current[$key] ?? null;
                $title = is_array($item) ? $item['title'] : (string) ($entry['title'] ?? '(unknown)');

                if ($item === null) {
                    $skipped[] = ['title' => $title, 'reason' => 'Removed since the preview; not imported.'];

                    continue;
                }

                if (($entry['fingerprint'] ?? null) !== $item['fingerprint']) {
                    $skipped[] = ['title' => $title, 'reason' => 'Source files changed since the preview; not imported.'];

                    continue;
                }

                if (($entry['ready'] ?? false) !== true || $item['status'] !== 'ready') {
                    $skipped[] = ['title' => $title, 'reason' => $item['reason'] ?? 'Not ready to import.'];

                    continue;
                }

                try {
                    $book = $this->importEntry(
                        $item,
                        (string) ($entry['fingerprint'] ?? ''),
                        $actorId,
                        $staging['absolute'],
                        (string) $inspection['root']
                    );

                    $imported[] = [
                        'title' => $item['title'],
                        'book_id' => $book->id,
                        'slug' => $book->slug,
                    ];
                } catch (EntryChangedException $exception) {
                    $skipped[] = ['title' => $title, 'reason' => 'Source files changed since the preview; not imported.'];
                } catch (DuplicateImportException $exception) {
                    $skipped[] = ['title' => $title, 'reason' => $exception->getMessage()];
                } catch (Throwable $exception) {
                    report($exception);
                    $failed[] = ['title' => $title, 'reason' => self::GENERIC_FAILURE];
                }
            }

            foreach ($current as $key => $item) {
                if (! isset($confirmed[$key])) {
                    $skipped[] = [
                        'title' => $item['title'],
                        'reason' => 'Added after the preview; not imported.',
                    ];
                }
            }
        } catch (Throwable $exception) {
            report($exception);

            return [
                'error' => 'The import could not be completed. Please try again.',
                'imported' => $imported,
                'skipped' => $skipped,
                'failed' => $failed,
            ];
        } finally {
            if ($staging !== null) {
                $this->removeStagingRoot($staging['relative']);
            }
        }

        return [
            'error' => null,
            'imported' => $imported,
            'skipped' => $skipped,
            'failed' => $failed,
        ];
    }

    /**
     * @return array{available: bool, error: ?string, items: list<array<string, mixed>>, truncated: bool, root: ?string}
     */
    private function inspect(): array
    {
        $root = Storage::disk('local')->path(self::SOURCE_RELATIVE);

        if (! is_dir($root) || is_link($root)) {
            return [
                'available' => false,
                'error' => 'Calibre import source was not found at storage/app/private/calibre-import/.',
                'items' => [],
                'truncated' => false,
                'root' => null,
            ];
        }

        $rootReal = realpath($root);

        if ($rootReal === false) {
            return [
                'available' => false,
                'error' => 'Calibre import source could not be resolved.',
                'items' => [],
                'truncated' => false,
                'root' => null,
            ];
        }

        $languages = Language::query()->get();
        $discovery = $this->discoverOpfFiles($rootReal);
        $items = [];

        foreach ($discovery['files'] as $absolute) {
            $items[] = $this->inspectOpf($absolute, $rootReal, $languages);
        }

        return [
            'available' => true,
            'error' => null,
            'items' => $items,
            'truncated' => $discovery['truncated'],
            'root' => $rootReal,
        ];
    }

    /**
     * Recursively find `.opf` files, rejecting symlinks and anything that
     * resolves outside the import root. The result reports whether the scan
     * stopped early because the book cap was reached.
     *
     * @return array{files: list<string>, truncated: bool}
     */
    private function discoverOpfFiles(string $rootReal): array
    {
        $found = [];
        $truncated = false;
        $stack = [['path' => $rootReal, 'depth' => 0]];

        while ($stack !== []) {
            if (count($found) >= self::MAX_BOOKS) {
                $truncated = true;

                break;
            }

            $current = array_pop($stack);
            $depth = $current['depth'];

            if ($depth > self::MAX_DEPTH) {
                continue;
            }

            $entries = @scandir($current['path']);

            if ($entries === false) {
                continue;
            }

            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $full = $current['path'].DIRECTORY_SEPARATOR.$entry;

                if (is_link($full)) {
                    continue;
                }

                if (is_dir($full)) {
                    $real = realpath($full);

                    if ($real !== false && $this->isWithinRoot($rootReal, $real)) {
                        $stack[] = ['path' => $real, 'depth' => $depth + 1];
                    }

                    continue;
                }

                if (! is_file($full)) {
                    continue;
                }

                if (strtolower(pathinfo($entry, PATHINFO_EXTENSION)) !== 'opf') {
                    continue;
                }

                $real = realpath($full);

                if ($real === false || ! $this->isWithinRoot($rootReal, $real)) {
                    continue;
                }

                $found[] = $real;
            }
        }

        sort($found);

        return [
            'files' => array_values(array_unique($found)),
            'truncated' => $truncated,
        ];
    }

    /**
     * @param  Collection<int, Language>  $languages
     * @return array<string, mixed>
     */
    private function inspectOpf(string $absolute, string $rootReal, Collection $languages): array
    {
        $relative = $this->relativePath($rootReal, $absolute);

        $item = [
            'key' => $relative,
            'source' => $relative,
            'title' => '(untitled)',
            'authors' => [],
            'language' => null,
            'language_code' => null,
            'formats' => [],
            'has_cover' => false,
            'identifier' => null,
            'status' => 'skipped',
            'reason' => null,
            'warning' => null,
            'fingerprint' => $this->fingerprintSources([['key' => $relative, 'path' => $absolute]]),
            '_payload' => null,
        ];

        try {
            $opf = $this->readOpf($absolute);

            if ($opf === null) {
                $item['reason'] = 'Unsafe or unreadable OPF file.';

                return $item;
            }

            $title = $this->cleanSingleLine($opf['title'], 255);
            $item['title'] = $title !== '' ? $title : '(untitled)';
            $item['authors'] = $this->uniqueNames($opf['creators']);

            if ($title === '') {
                $item['reason'] = 'Missing title.';

                return $item;
            }

            $resolved = $this->resolveLanguage($opf['languages'], $languages);

            if ($resolved['language'] === null) {
                $item['reason'] = $resolved['reason'];

                return $item;
            }

            $language = $resolved['language'];
            $item['language'] = $language->label;
            $item['language_code'] = $language->code;

            $uuid = $opf['uuid'];
            $identity = $uuid ?? $this->fallbackIdentity($relative);
            $item['identifier'] = $uuid;

            try {
                $files = $this->pairFiles($absolute, $rootReal);
            } catch (ValidationException $exception) {
                $item['reason'] = 'Invalid book file: '.$this->validationMessage($exception);

                return $item;
            }

            if ($files === []) {
                $item['reason'] = 'No supported book files.';

                return $item;
            }

            $item['formats'] = array_map(static fn (array $file): string => $file['format'], $files);

            $cover = null;

            if ($opf['cover_href'] !== null && $opf['cover_href'] !== '') {
                try {
                    $cover = $this->resolveCover($absolute, $rootReal, $opf['cover_href']);
                } catch (UnsafeReferenceException $exception) {
                    $item['reason'] = $exception->getMessage();

                    return $item;
                }
            }

            if ($cover === null) {
                $cover = $this->sameBasenameCover($absolute, $rootReal);
            }

            $item['has_cover'] = $cover !== null;

            $sources = [['key' => $relative, 'path' => $absolute]];

            foreach ($files as $file) {
                $sources[] = ['key' => $file['key'], 'path' => $file['path']];
            }

            if ($cover !== null) {
                $sources[] = ['key' => $cover['key'], 'path' => $cover['path']];
            }

            $item['fingerprint'] = $this->fingerprintSources($sources);

            if (Book::withTrashed()->where('import_identity', $identity)->exists()) {
                $item['reason'] = self::DUPLICATE_MESSAGE;

                return $item;
            }

            $item['warning'] = $this->legacyWarning($title, $item['authors']);

            $item['status'] = 'ready';
            $item['_payload'] = [
                'identity' => $identity,
                'opf' => ['key' => $relative, 'path' => $absolute],
                'files' => $files,
                'cover' => $cover,
            ];
        } catch (Throwable $exception) {
            $item['status'] = 'skipped';
            $item['reason'] = 'Could not inspect book metadata or assets.';
        }

        return $item;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function publicItem(array $item): array
    {
        unset($item['_payload'], $item['fingerprint']);

        return $item;
    }

    /**
     * Stage one previewed entry into the private per-attempt area, verify the
     * staged bytes against the signed preview fingerprint, then parse and
     * ingest from those snapshots only.
     *
     * @param  array<string, mixed>  $item
     */
    private function importEntry(array $item, string $fingerprint, int $actorId, string $stagingRoot, string $rootReal): Book
    {
        $payload = $item['_payload'];

        if (Book::withTrashed()->where('import_identity', $payload['identity'])->exists()) {
            throw new DuplicateImportException(self::DUPLICATE_MESSAGE);
        }

        $entryDir = $stagingRoot.DIRECTORY_SEPARATOR.hash('sha256', (string) $item['key']);

        $sources = [[
            'role' => 'opf',
            'key' => $payload['opf']['key'],
            'path' => $payload['opf']['path'],
            'name' => basename($payload['opf']['path']),
            'format' => 'opf',
        ]];

        foreach ($payload['files'] as $file) {
            $sources[] = [
                'role' => 'file',
                'key' => $file['key'],
                'path' => $file['path'],
                'name' => $file['original_name'],
                'format' => $file['format'],
            ];
        }

        if ($payload['cover'] !== null) {
            $sources[] = [
                'role' => 'cover',
                'key' => $payload['cover']['key'],
                'path' => $payload['cover']['path'],
                'name' => $payload['cover']['original_name'],
                'format' => strtolower(pathinfo($payload['cover']['original_name'], PATHINFO_EXTENSION)),
            ];
        }

        $staged = [];
        $verify = [];

        foreach ($sources as $index => $source) {
            $destination = $entryDir.DIRECTORY_SEPARATOR.$index.'-'.$this->stagingName((string) $source['name']);

            $this->stageSource($rootReal, (string) $source['path'], $destination);

            $staged[] = $source + ['staged' => $destination];
            $verify[] = ['key' => $source['key'], 'path' => $destination];
        }

        // The staged bytes must hash to exactly what the preview approved; a
        // source swapped between inspection and copying fails here.
        if ($this->fingerprintSources($verify) !== $fingerprint) {
            throw new EntryChangedException('The staged source files do not match the preview.');
        }

        $metadata = $this->metadataFromOpf($staged[0]['staged'], (string) $item['key']);

        if ($metadata === null) {
            throw new EntryChangedException('The verified OPF could not be parsed.');
        }

        $files = [];
        $cover = null;

        foreach ($staged as $entry) {
            if ($entry['role'] === 'file') {
                $files[] = [
                    'path' => $entry['staged'],
                    'original_name' => $entry['name'],
                    'format' => $entry['format'],
                ];
            } elseif ($entry['role'] === 'cover') {
                $cover = ['path' => $entry['staged'], 'original_name' => $entry['name']];
            }
        }

        return $this->persistBook($metadata, $files, $cover, $actorId);
    }

    /**
     * Re-derive book metadata from a verified OPF snapshot. Returns null when
     * the snapshot is unreadable or cannot be resolved, which the caller
     * treats as a changed entry.
     *
     * @return array{title: string, authors: list<string>, language_id: int, identity: string, isbn: ?string, description: ?string, tags: list<string>}|null
     */
    private function metadataFromOpf(string $opfPath, string $relativeKey): ?array
    {
        $opf = $this->readOpf($opfPath);

        if ($opf === null) {
            return null;
        }

        $title = $this->cleanSingleLine($opf['title'], 255);

        if ($title === '') {
            return null;
        }

        $resolved = $this->resolveLanguage($opf['languages'], Language::query()->get());

        if ($resolved['language'] === null) {
            return null;
        }

        return [
            'title' => $title,
            'authors' => $this->uniqueNames($opf['creators']),
            'language_id' => (int) $resolved['language']->id,
            'identity' => $opf['uuid'] ?? $this->fallbackIdentity($relativeKey),
            'isbn' => $opf['isbn'],
            'description' => $this->normalizeDescription($opf['description']),
            'tags' => $this->uniqueNames($opf['subjects']),
        ];
    }

    /**
     * Persist one verified entry as a published book. The database work runs
     * in a single transaction; any stored asset is deleted again if the
     * transaction fails, and a concurrent identity duplicate is reported as a
     * skip rather than a failure.
     *
     * @param  array{title: string, authors: list<string>, language_id: int, identity: string, isbn: ?string, description: ?string, tags: list<string>}  $metadata
     * @param  list<array{path: string, original_name: string, format: string}>  $files
     * @param  array{path: string, original_name: string}|null  $cover
     */
    private function persistBook(array $metadata, array $files, ?array $cover, int $actorId): Book
    {
        if (Book::withTrashed()->where('import_identity', $metadata['identity'])->exists()) {
            throw new DuplicateImportException(self::DUPLICATE_MESSAGE);
        }

        $storedPaths = [];

        try {
            return DB::transaction(function () use ($metadata, $files, $cover, $actorId, &$storedPaths): Book {
                $book = Book::query()->create([
                    'title' => $metadata['title'],
                    'slug' => $this->uniqueSlug($metadata['title']),
                    'language_id' => $metadata['language_id'],
                    'created_by_user_id' => $actorId,
                    'import_identity' => $metadata['identity'],
                    'isbn' => $metadata['isbn'],
                    'description' => $metadata['description'],
                    'keywords' => null,
                    'status' => 'draft',
                    'allow_comments' => false,
                    'featured' => false,
                    'view_count' => 0,
                    'is_member_submission' => false,
                    'review_status' => Book::REVIEW_NONE,
                ]);

                foreach ($metadata['authors'] as $index => $name) {
                    $person = Person::query()->firstOrCreate(['name' => $name]);
                    $book->authors()->attach($person->id, [
                        'role' => 'author',
                        'sort_order' => $index,
                    ]);
                }

                foreach ($metadata['tags'] as $name) {
                    $tag = Tag::query()->where('name', $name)->first();

                    if ($tag === null) {
                        $tag = Tag::query()->create([
                            'name' => $name,
                            'language_id' => $metadata['language_id'],
                        ]);
                    }

                    $book->tags()->syncWithoutDetaching([$tag->id]);
                }

                foreach ($files as $fileData) {
                    $upload = new UploadedFile($fileData['path'], $fileData['original_name'], null, null, true);
                    $file = $this->files->storeBookFile($book, $upload, $fileData['original_name']);
                    $storedPaths[] = $file->path;
                }

                if ($cover !== null) {
                    $upload = new UploadedFile($cover['path'], $cover['original_name'], null, null, true);
                    $image = $this->files->storeImage($book, $upload, 'cover', $metadata['title']);
                    $storedPaths[] = $image->path;
                }

                $book->update(['status' => 'published']);

                $this->audit->record('book.created', $book, [
                    'status' => 'draft',
                    'source' => 'calibre',
                    'import_identity' => $metadata['identity'],
                ]);
                $this->audit->record('book.published', $book, [
                    'source' => 'calibre',
                    'import_identity' => $metadata['identity'],
                ]);

                $book->refresh()->load(['language', 'authors', 'translators', 'tags', 'files', 'cover']);

                if ($book->status !== 'published' || $book->removed_at !== null || $book->deleted_at !== null) {
                    throw new RuntimeException('Imported book did not reach the published state.');
                }

                if ($book->language_id !== $metadata['language_id']) {
                    throw new RuntimeException('Imported book language did not persist.');
                }

                if ($book->authors->count() !== count($metadata['authors'])) {
                    throw new RuntimeException('Imported book authors did not persist.');
                }

                if ($book->tags->count() !== count($metadata['tags'])) {
                    throw new RuntimeException('Imported book tags did not persist.');
                }

                if ($book->files->count() !== count($files)) {
                    throw new RuntimeException('Imported book files did not persist.');
                }

                if ($cover !== null && $book->cover === null) {
                    throw new RuntimeException('Imported book cover did not persist.');
                }

                if (! Book::query()->published()->whereKey($book->id)->exists()) {
                    throw new RuntimeException('Imported book is not visible in the public catalog.');
                }

                foreach ($storedPaths as $path) {
                    if (! Storage::disk('local')->exists($path)) {
                        throw new RuntimeException('Stored book asset verification failed.');
                    }
                }

                return $book;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->cleanupStored($storedPaths);

            if ($this->isImportIdentityViolation($exception)) {
                throw new DuplicateImportException(self::DUPLICATE_MESSAGE);
            }

            throw $exception;
        } catch (Throwable $exception) {
            $this->cleanupStored($storedPaths);

            throw $exception;
        }
    }

    /**
     * Tell a duplicate import identity apart from any other unique failure by
     * inspecting the driver's constraint detail, which names the violated
     * index or columns. The composed exception message is not used because it
     * also embeds the full SQL statement (every column of the insert).
     */
    private function isImportIdentityViolation(UniqueConstraintViolationException $exception): bool
    {
        $detail = null;

        if (is_array($exception->errorInfo) && isset($exception->errorInfo[2]) && is_string($exception->errorInfo[2])) {
            $detail = $exception->errorInfo[2];
        }

        if ($detail === null) {
            $previous = $exception->getPrevious();
            $detail = $previous instanceof Throwable ? $previous->getMessage() : $exception->getMessage();
        }

        return str_contains(strtolower($detail), 'import_identity');
    }

    /**
     * @param  list<string>  $paths
     */
    private function cleanupStored(array $paths): void
    {
        foreach ($paths as $path) {
            Storage::disk('local')->delete($path);
        }
    }

    /**
     * @return array{relative: string, absolute: string}
     */
    private function makeStagingRoot(): array
    {
        $relative = self::STAGING_RELATIVE.'/'.Str::uuid()->toString();
        $absolute = Storage::disk('local')->path($relative);

        if (! is_dir($absolute) && ! @mkdir($absolute, 0700, true) && ! is_dir($absolute)) {
            throw new RuntimeException('Could not create the import staging directory.');
        }

        return ['relative' => $relative, 'absolute' => $absolute];
    }

    private function removeStagingRoot(string $relative): void
    {
        Storage::disk('local')->deleteDirectory($relative);
    }

    /**
     * Copy one source file into the staging area, preserving the import-root
     * and no-symlink rules when opening it. The copied bytes are verified
     * against the signed fingerprint by the caller, so a swap here can never
     * lead to unapproved bytes being ingested.
     */
    private function stageSource(string $rootReal, string $source, string $destination): void
    {
        if (is_link($source)) {
            throw new EntryChangedException('A source file is a symbolic link.');
        }

        $real = realpath($source);

        if ($real === false || ! $this->isWithinRoot($rootReal, $real) || ! is_file($real)) {
            throw new EntryChangedException('A source file is missing or outside the import directory.');
        }

        $directory = dirname($destination);

        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Could not create the staging directory.');
        }

        if ($this->copySourceToStaging($real, $destination) <= 0) {
            throw new EntryChangedException('A source file could not be staged.');
        }
    }

    /**
     * Stream a source into a staging file. Overridable so tests can simulate a
     * source changing between inspection and copying.
     *
     * @return int bytes copied
     */
    protected function copySourceToStaging(string $source, string $destination): int
    {
        $in = @fopen($source, 'rb');

        if ($in === false) {
            throw new EntryChangedException('A source file could not be read.');
        }

        $out = @fopen($destination, 'wb');

        if ($out === false) {
            fclose($in);

            throw new RuntimeException('Could not open a staging file for writing.');
        }

        $copied = @stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        return is_int($copied) ? $copied : 0;
    }

    private function stagingName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[^\w.\- ]+/u', '_', $name) ?? '';

        return $name !== '' ? mb_substr($name, 0, 120) : 'file';
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title);
        $slug = $base !== '' ? $base : 'book-'.Str::lower(Str::random(10));
        $suffix = 2;

        while (Book::withTrashed()->where('slug', $slug)->exists()) {
            $slug = ($base !== '' ? $base : 'book').'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    /**
     * Parse one OPF file. Returns null when the document is unsafe or not a
     * usable package. Rejects DTDs and entity declarations before parsing so
     * external entities and entity expansion are never resolved.
     *
     * @return array{title: string, creators: list<string>, description: ?string, subjects: list<string>, languages: list<string>, uuid: ?string, isbn: ?string, cover_href: ?string}|null
     */
    private function readOpf(string $path): ?array
    {
        $contents = @file_get_contents($path);

        if (! is_string($contents) || trim($contents) === '') {
            return null;
        }

        if (preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $contents) === 1) {
            return null;
        }

        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($contents, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($loaded === false || $dom->documentElement === null || $dom->documentElement->localName !== 'package') {
            return null;
        }

        $package = $dom->documentElement;

        $identifiers = [];

        foreach ($dom->getElementsByTagNameNS(self::DC_NS, 'identifier') as $node) {
            $value = trim($node->textContent);

            if ($value === '') {
                continue;
            }

            $identifiers[] = [
                'id' => $node->getAttribute('id'),
                'value' => $value,
                'scheme' => strtolower($node->getAttributeNS(self::OPF_NS, 'scheme')),
            ];
        }

        $uniqueId = $package->getAttribute('unique-identifier');
        $uuid = null;

        if ($uniqueId !== '') {
            foreach ($identifiers as $identifier) {
                if ($identifier['id'] === $uniqueId) {
                    $uuid = $this->normalizeUuid($identifier['value']);

                    if ($uuid !== null) {
                        break;
                    }
                }
            }
        }

        if ($uuid === null) {
            foreach ($identifiers as $identifier) {
                $uuid = $this->normalizeUuid($identifier['value']);

                if ($uuid !== null) {
                    break;
                }
            }
        }

        $isbn = null;

        foreach ($identifiers as $identifier) {
            if ($identifier['scheme'] === 'isbn') {
                $isbn = $this->cleanIsbn($identifier['value']);

                if ($isbn !== null) {
                    break;
                }
            }
        }

        if ($isbn === null) {
            foreach ($identifiers as $identifier) {
                $isbn = $this->cleanIsbn($identifier['value']);

                if ($isbn !== null) {
                    break;
                }
            }
        }

        $coverHref = null;

        foreach ($dom->getElementsByTagNameNS(self::OPF_NS, 'reference') as $reference) {
            if (strtolower($reference->getAttribute('type')) === 'cover') {
                $href = trim($reference->getAttribute('href'));

                if ($href !== '') {
                    $coverHref = $href;

                    break;
                }
            }
        }

        return [
            'title' => $this->firstText($dom, 'title'),
            'creators' => $this->allText($dom, 'creator'),
            'description' => $this->firstText($dom, 'description'),
            'subjects' => $this->allText($dom, 'subject'),
            'languages' => $this->allText($dom, 'language'),
            'uuid' => $uuid,
            'isbn' => $isbn,
            'cover_href' => $coverHref,
        ];
    }

    private function firstText(DOMDocument $dom, string $localName): string
    {
        foreach ($dom->getElementsByTagNameNS(self::DC_NS, $localName) as $node) {
            $value = trim($node->textContent);

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * @return list<string>
     */
    private function allText(DOMDocument $dom, string $localName): array
    {
        $values = [];

        foreach ($dom->getElementsByTagNameNS(self::DC_NS, $localName) as $node) {
            $value = trim($node->textContent);

            if ($value !== '') {
                $values[] = $value;
            }
        }

        return $values;
    }

    private function normalizeUuid(string $value): ?string
    {
        $value = preg_replace('/^urn:uuid:/i', '', trim($value)) ?? trim($value);
        $value = strtolower(trim($value, "{} \t\n\r\0\x0B"));

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value) === 1) {
            return $value;
        }

        return null;
    }

    private function cleanIsbn(string $value): ?string
    {
        $digits = preg_replace('/[^0-9Xx]/', '', $value) ?? '';

        if (preg_match('/^[0-9]{9}[0-9Xx]$/', $digits) === 1 || preg_match('/^[0-9]{13}$/', $digits) === 1) {
            return strtoupper($digits);
        }

        return null;
    }

    /**
     * Deterministic identity for an OPF that declares no UUID. It is derived
     * from the source-relative path only: re-importing the same export is a
     * duplicate, distinct books never collide, and a title/author match is
     * never treated as identity.
     *
     * Moving or renaming the OPF changes its relative path and therefore its
     * identity, so a UUID-less export re-imported from a new path becomes a
     * new book rather than a duplicate.
     */
    private function fallbackIdentity(string $relative): string
    {
        return self::FALLBACK_PREFIX.hash('sha256', 'calibre-opf:'.$relative);
    }

    /**
     * @return list<array{path: string, original_name: string, format: string, key: string}>
     */
    private function pairFiles(string $opfAbsolute, string $rootReal): array
    {
        $directory = dirname($opfAbsolute);
        $stem = pathinfo($opfAbsolute, PATHINFO_FILENAME);
        $entries = @scandir($directory);

        if ($entries === false) {
            return [];
        }

        $candidates = [];

        foreach ($entries as $entry) {
            $full = $directory.DIRECTORY_SEPARATOR.$entry;

            if (is_link($full) || ! is_file($full)) {
                continue;
            }

            $format = strtolower(pathinfo($entry, PATHINFO_EXTENSION));

            if (! in_array($format, ManagedFileService::FILE_FORMATS, true)) {
                continue;
            }

            if (mb_strtolower(pathinfo($entry, PATHINFO_FILENAME)) !== mb_strtolower($stem)) {
                continue;
            }

            $candidates[$format] = ['entry' => $entry, 'full' => $full];
        }

        $files = [];

        foreach (ManagedFileService::FILE_FORMATS as $format) {
            if (! isset($candidates[$format])) {
                continue;
            }

            $candidate = $candidates[$format];
            $safe = $this->safeRelativePath($rootReal, $this->relativePath($rootReal, $candidate['full']), true);

            if ($safe === null) {
                continue;
            }

            $this->validateSourceUpload($safe, $candidate['entry'], ManagedFileService::FILE_FORMATS, self::MAX_FILE_BYTES);

            $files[] = [
                'path' => $safe,
                'original_name' => $candidate['entry'],
                'format' => $format,
                'key' => $this->relativePath($rootReal, $safe),
            ];
        }

        return $files;
    }

    /**
     * Resolve the guide cover href relative to the OPF directory. Throws when
     * the reference is remote, absolute or escapes the import root; returns
     * null when the reference is local but missing or not a valid image.
     *
     * @return array{path: string, original_name: string, key: string}|null
     */
    private function resolveCover(string $opfAbsolute, string $rootReal, string $href): ?array
    {
        $decoded = rawurldecode($href);
        $decoded = explode('#', $decoded, 2)[0];
        $decoded = explode('?', $decoded, 2)[0];

        if ($this->isUnsafeReference($decoded)) {
            throw new UnsafeReferenceException('The OPF references a cover outside the import directory.');
        }

        $directory = $this->relativePath($rootReal, dirname($opfAbsolute));
        $relative = ltrim($directory === '' ? $decoded : $directory.'/'.$decoded, '/');
        $safe = $this->safeRelativePath($rootReal, $relative, true);

        if ($safe === null) {
            return null;
        }

        try {
            $this->validateSourceUpload($safe, basename($safe), ManagedFileService::IMAGE_FORMATS, self::MAX_IMAGE_BYTES);
        } catch (ValidationException $exception) {
            return null;
        }

        return [
            'path' => $safe,
            'original_name' => basename($safe),
            'key' => $this->relativePath($rootReal, $safe),
        ];
    }

    private function isUnsafeReference(string $reference): bool
    {
        if ($reference === '' || str_contains($reference, "\0") || str_contains($reference, '\\')) {
            return true;
        }

        if (str_starts_with($reference, '/') || str_starts_with($reference, '~') || str_starts_with($reference, '//')) {
            return true;
        }

        if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $reference) === 1) {
            return true;
        }

        foreach (explode('/', $reference) as $segment) {
            if ($segment === '..') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{path: string, original_name: string, key: string}|null
     */
    private function sameBasenameCover(string $opfAbsolute, string $rootReal): ?array
    {
        $directory = dirname($opfAbsolute);
        $stem = pathinfo($opfAbsolute, PATHINFO_FILENAME);
        $entries = @scandir($directory);

        if ($entries === false) {
            return null;
        }

        foreach (self::COVER_IMAGE_EXTENSIONS as $extension) {
            foreach ($entries as $entry) {
                if (strtolower($entry) !== mb_strtolower($stem).'.'.$extension) {
                    continue;
                }

                $full = $directory.DIRECTORY_SEPARATOR.$entry;
                $safe = $this->safeRelativePath($rootReal, $this->relativePath($rootReal, $full), true);

                if ($safe === null) {
                    continue;
                }

                try {
                    $this->validateSourceUpload($safe, $entry, ManagedFileService::IMAGE_FORMATS, self::MAX_IMAGE_BYTES);
                } catch (ValidationException $exception) {
                    continue;
                }

                return [
                    'path' => $safe,
                    'original_name' => $entry,
                    'key' => $this->relativePath($rootReal, $safe),
                ];
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $codes
     * @param  Collection<int, Language>  $languages
     * @return array{language: ?Language, reason: ?string}
     */
    private function resolveLanguage(array $codes, Collection $languages): array
    {
        if ($codes === []) {
            return ['language' => null, 'reason' => 'No language metadata.'];
        }

        $byCode = [];

        foreach ($languages as $language) {
            $byCode[mb_strtolower($language->code)] = $language;
        }

        $resolved = [];
        $unmapped = [];

        foreach ($codes as $code) {
            $normalized = mb_strtolower(trim($code));

            if ($normalized === '') {
                continue;
            }

            $candidates = self::LANGUAGE_ALIASES[$normalized] ?? [$normalized];
            $matched = false;

            foreach ($candidates as $candidate) {
                $candidate = mb_strtolower((string) $candidate);

                if (isset($byCode[$candidate])) {
                    $resolved[$byCode[$candidate]->id] = $byCode[$candidate];
                    $matched = true;
                }
            }

            if (! $matched) {
                $unmapped[] = $code;
            }
        }

        if ($unmapped !== []) {
            return [
                'language' => null,
                'reason' => 'Unmapped language: '.implode(', ', array_values(array_unique($unmapped))).'.',
            ];
        }

        if ($resolved === []) {
            return ['language' => null, 'reason' => 'No language metadata.'];
        }

        if (count($resolved) > 1) {
            return [
                'language' => null,
                'reason' => 'Multiple languages are not supported: '.implode(', ', array_map(
                    static fn (Language $language): string => $language->code,
                    array_values($resolved)
                )).'.',
            ];
        }

        return ['language' => reset($resolved), 'reason' => null];
    }

    private function legacyWarning(string $title, array $authors): ?string
    {
        if ($authors === []) {
            return null;
        }

        $authorKey = $this->nameKey($authors);
        $candidates = Book::query()->with('authors')->where('title', $title)->get();

        foreach ($candidates as $book) {
            if ($this->nameKey($book->authors->pluck('name')->all()) === $authorKey) {
                return 'A catalogue book with the same title and author already exists; this is imported as a separate book.';
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $names
     */
    private function nameKey(array $names): string
    {
        $normalized = array_map(
            static fn (string $name): string => mb_strtolower(trim($name)),
            $names
        );

        $normalized = array_values(array_unique(array_filter($normalized, static fn (string $name): bool => $name !== '')));
        sort($normalized);

        return implode("\0", $normalized);
    }

    private function normalizeDescription(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $text = str_ireplace(['<br>', '<br/>', '<br />', '</p>', '</div>', '</li>'], "\n", $html);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/ *\n */u', "\n", $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;
        $text = trim($text);

        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, 20000);
    }

    /**
     * @param  list<mixed>  $names
     * @return list<string>
     */
    private function uniqueNames(array $names): array
    {
        $unique = [];

        foreach ($names as $name) {
            $clean = $this->cleanSingleLine((string) $name, 255);

            if ($clean === '') {
                continue;
            }

            $key = mb_strtolower($clean);

            if (! isset($unique[$key])) {
                $unique[$key] = $clean;
            }
        }

        return array_values($unique);
    }

    private function validateSourceUpload(string $path, string $originalName, array $allowedFormats, int $maxBytes): void
    {
        $upload = new UploadedFile($path, $originalName, null, null, true);
        $this->files->validateUpload($upload, $allowedFormats, $maxBytes);
    }

    private function validationMessage(ValidationException $exception): string
    {
        foreach ($exception->errors() as $messages) {
            if (is_array($messages) && isset($messages[0])) {
                return (string) $messages[0];
            }
        }

        return $exception->getMessage();
    }

    /**
     * Byte-level fingerprint over the approved sources. Keys are the
     * source-relative paths, so the same computation over staged copies with
     * the original keys proves the ingested bytes are the approved bytes.
     *
     * @param  list<array{key: string, path: string}>  $sources
     */
    private function fingerprintSources(array $sources): string
    {
        $parts = [];

        foreach ($sources as $source) {
            $size = @filesize($source['path']);
            $hash = @hash_file('sha256', $source['path']);

            $parts[] = [
                'key' => $source['key'],
                'size' => $size === false ? null : $size,
                'hash' => $hash === false ? null : $hash,
            ];
        }

        return hash('sha256', json_encode($parts, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '');
    }

    private function safeRelativePath(string $rootReal, string $relative, bool $expectFile): ?string
    {
        if ($relative === '' || str_contains($relative, "\0")) {
            return null;
        }

        $relative = str_replace('\\', '/', $relative);

        if (str_starts_with($relative, '/')) {
            return null;
        }

        $segments = explode('/', $relative);

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
        }

        $current = $rootReal;

        foreach ($segments as $segment) {
            $current .= DIRECTORY_SEPARATOR.$segment;

            if (is_link($current) || ! file_exists($current)) {
                return null;
            }
        }

        $real = realpath($current);

        if ($real === false || ($real !== $rootReal && ! str_starts_with($real, $rootReal.DIRECTORY_SEPARATOR))) {
            return null;
        }

        if ($expectFile && ! is_file($real)) {
            return null;
        }

        if (! $expectFile && ! is_dir($real)) {
            return null;
        }

        return $real;
    }

    private function isWithinRoot(string $rootReal, string $path): bool
    {
        return $path === $rootReal || str_starts_with($path, $rootReal.DIRECTORY_SEPARATOR);
    }

    private function relativePath(string $rootReal, string $absolute): string
    {
        if ($absolute === $rootReal) {
            return '';
        }

        $relative = $absolute;

        if (str_starts_with($absolute, $rootReal.DIRECTORY_SEPARATOR)) {
            $relative = substr($absolute, strlen($rootReal) + 1);
        }

        return str_replace(DIRECTORY_SEPARATOR, '/', $relative);
    }

    private function cleanSingleLine(string $value, int $maxLength): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? $value;
        $value = trim($value);

        return mb_substr($value, 0, $maxLength);
    }

    private function tokenKey(): string
    {
        return (string) config('app.key');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function signToken(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
        $body = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
        $signature = hash_hmac('sha256', $body, $this->tokenKey());

        return $body.'.'.$signature;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function verifyToken(string $token): ?array
    {
        if (! str_contains($token, '.')) {
            return null;
        }

        [$body, $signature] = explode('.', $token, 2);

        if ($body === '' || $signature === '') {
            return null;
        }

        $expected = hash_hmac('sha256', $body, $this->tokenKey());

        if (! hash_equals($expected, $signature)) {
            return null;
        }

        $json = base64_decode(strtr($body, '-_', '+/'), true);

        if ($json === false) {
            return null;
        }

        $payload = json_decode($json, true);

        return is_array($payload) ? $payload : null;
    }
}
