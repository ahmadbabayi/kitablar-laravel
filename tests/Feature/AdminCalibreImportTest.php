<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookFile;
use App\Models\BookImage;
use App\Services\Admin\AuditLogger;
use App\Services\Admin\ManagedFileService;
use App\Services\Calibre\CalibreImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class AdminCalibreImportTest extends TestCase
{
    use CreatesAdminFixtures;
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    private const UUID = '11111111-2222-3333-4444-555555555555';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_a_save_to_disk_export_without_metadata_db_publishes_a_complete_book(): void
    {
        $admin = $this->adminUser();
        $englishId = $this->catalogLanguage('en', 'English', 'ltr');

        $this->writeExport($this->opfBook([
            'dir' => 'Smith, John/Comma, Book (1)',
            'stem' => 'Comma, Book - Smith, John',
            'title' => 'Comma, Book',
            'creators' => ['Smith, John'],
            'contributors' => [['role' => 'bkp', 'value' => 'calibre (5.0.0) [https://calibre-ebook.com]']],
            'language' => 'en',
            'uuid' => self::UUID,
            'isbn' => '978-1-234567-89-0',
            'description' => '<p>Hello <strong>world</strong></p>',
            'subjects' => ['Tag One', 'Tag Two'],
            'cover' => 'guide',
            'cover_file' => 'cover.jpg',
            'pdf' => true,
            'epub' => true,
        ]));

        $token = $this->previewToken($admin, function ($response): void {
            $response->assertSee('Comma, Book')->assertSee('Smith, John')->assertSee('Ready');
        });

        $this->assertSame([], Storage::disk('local')->allFiles('books/legacy'));

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', ['preview_token' => $token])
            ->assertRedirect(route('admin.calibre-import.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Calibre import finished: 1 published, 0 skipped, 0 failed.');

        $book = Book::query()->with(['language', 'authors', 'tags', 'files', 'cover'])->sole();

        $this->assertSame('Comma, Book', $book->title);
        $this->assertSame('comma-book', $book->slug);
        $this->assertSame('published', $book->status);
        $this->assertSame($englishId, $book->language_id);
        $this->assertSame(self::UUID, $book->import_identity);
        $this->assertSame('9781234567890', $book->isbn);
        $this->assertSame('Hello world', $book->description);
        $this->assertSame($admin->id, $book->created_by_user_id);
        $this->assertFalse($book->is_member_submission);
        $this->assertSame(Book::REVIEW_NONE, $book->review_status);
        $this->assertNull($book->removed_at);

        // A comma-containing creator stays one author, and the Calibre backup
        // contributor is ignored.
        $this->assertSame(['Smith, John'], $book->authors->pluck('name')->all());
        $this->assertSame(['Tag One', 'Tag Two'], $book->tags->pluck('name')->all());
        $this->assertSame(['pdf', 'epub'], $book->files->pluck('format')->all());
        $this->assertNotNull($book->cover);

        foreach ($book->files as $file) {
            $this->assertTrue(Storage::disk('local')->exists($file->path));
        }

        $this->assertTrue(Storage::disk('local')->exists($book->cover->path));

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'book.created',
            'auditable_id' => $book->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'book.published',
            'auditable_id' => $book->id,
        ]);

        // Publishing happens in the same request: the book is public at once.
        $this->get('/books')->assertOk()->assertSee('Comma, Book');
        $this->get('/books/comma-book')->assertOk()->assertSee('Comma, Book')->assertSee('Smith, John');
        $this->get('/books/comma-book/cover')->assertOk();
        $this->get('/books/comma-book/files/'.BookFile::query()->where('format', 'pdf')->sole()->id)->assertOk();
    }

    public function test_preview_is_read_only_and_does_not_require_metadata_db(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $this->writeExport($this->opfBook([
            'dir' => 'Author/Preview Book',
            'stem' => 'Preview Book - Author',
            'title' => 'Preview Book',
            'creators' => ['Author'],
            'language' => 'en',
            'uuid' => self::UUID,
            'pdf' => true,
            'cover' => 'guide',
        ]));

        $this->assertTrue(Storage::disk('local')->missing('calibre-import/metadata.db'));

        $this->actingAs($admin)
            ->get('/admin/calibre-import')
            ->assertOk()
            ->assertSee('Calibre import')
            ->assertSee('Preview Book')
            ->assertSee('Ready');

        $this->assertDatabaseCount('books', 0);
        $this->assertDatabaseCount('book_files', 0);
        $this->assertDatabaseCount('book_images', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('books/legacy'));
    }

    public function test_language_aliases_resolve_against_existing_rows(): void
    {
        $admin = $this->adminUser();
        $englishEngId = $this->catalogLanguage('eng', 'English', 'ltr');
        $persianFasId = $this->catalogLanguage('fas', 'Persian', 'rtl');

        $this->writeExport(array_merge(
            $this->opfBook([
                'dir' => 'A/English Book',
                'stem' => 'English Book',
                'title' => 'English Book',
                'creators' => ['A'],
                'language' => 'en',
                'uuid' => 'aaaaaaaa-0000-0000-0000-000000000001',
                'pdf' => true,
            ]),
            $this->opfBook([
                'dir' => 'B/Persian Book',
                'stem' => 'Persian Book',
                'title' => 'Persian Book',
                'creators' => ['B'],
                'language' => 'fa',
                'uuid' => 'aaaaaaaa-0000-0000-0000-000000000002',
                'pdf' => true,
            ]),
        ));

        $token = $this->previewToken($admin);

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', ['preview_token' => $token])
            ->assertSessionHas('status', 'Calibre import finished: 2 published, 0 skipped, 0 failed.');

        $this->assertSame($englishEngId, Book::query()->where('title', 'English Book')->sole()->language_id);
        $this->assertSame($persianFasId, Book::query()->where('title', 'Persian Book')->sole()->language_id);
        $this->assertDatabaseCount('languages', 2);
    }

    public function test_aze_and_azb_are_preserved_and_never_cross_mapped(): void
    {
        $admin = $this->adminUser();
        $azLatnId = $this->catalogLanguage('az-Latn', 'Azerbaijani (Latin script)', 'ltr');
        $azArabId = $this->catalogLanguage('az-Arab', 'Azerbaijani (Arabic script)', 'rtl');

        $this->writeExport(array_merge(
            $this->opfBook([
                'dir' => 'A/Aze Book',
                'stem' => 'Aze Book',
                'title' => 'Aze Book',
                'creators' => ['A'],
                'language' => 'aze',
                'uuid' => 'bbbbbbbb-0000-0000-0000-000000000001',
                'pdf' => true,
            ]),
            $this->opfBook([
                'dir' => 'B/Azb Book',
                'stem' => 'Azb Book',
                'title' => 'Azb Book',
                'creators' => ['B'],
                'language' => 'azb',
                'uuid' => 'bbbbbbbb-0000-0000-0000-000000000002',
                'pdf' => true,
            ]),
        ));

        $token = $this->previewToken($admin);
        $this->actingAs($admin)->post('/admin/calibre-import/import', ['preview_token' => $token]);

        // Calibre's aze/azb resolve to the scripted catalogue rows, each to its
        // own language and never onto the other.
        $this->assertSame($azLatnId, Book::query()->where('title', 'Aze Book')->sole()->language_id);
        $this->assertSame($azArabId, Book::query()->where('title', 'Azb Book')->sole()->language_id);

        // With only the az-Arab row present, an aze source is unmapped rather
        // than silently mapped onto az-Arab.
        DB::table('books')->delete();
        DB::table('languages')->where('id', $azLatnId)->delete();

        Storage::disk('local')->deleteDirectory('calibre-import');
        $this->writeExport($this->opfBook([
            'dir' => 'C/Only Aze',
            'stem' => 'Only Aze',
            'title' => 'Only Aze',
            'creators' => ['C'],
            'language' => 'aze',
            'uuid' => 'bbbbbbbb-0000-0000-0000-000000000003',
            'pdf' => true,
        ]));

        $this->actingAs($admin)
            ->get('/admin/calibre-import')
            ->assertOk()
            ->assertSee('Unmapped language: aze');
    }

    public function test_unmapped_and_ambiguous_languages_are_skipped_without_adding_rows(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');
        $this->catalogLanguage('fa', 'Persian', 'rtl');
        $this->catalogLanguage('fas', 'Persian (alt)', 'rtl');

        $this->writeExport(array_merge(
            $this->opfBook([
                'dir' => 'A/Unknown',
                'stem' => 'Unknown',
                'title' => 'Unknown Language',
                'creators' => ['A'],
                'language' => 'de',
                'uuid' => 'cccccccc-0000-0000-0000-000000000001',
                'pdf' => true,
            ]),
            $this->opfBook([
                'dir' => 'B/Ambiguous',
                'stem' => 'Ambiguous',
                'title' => 'Ambiguous Language',
                'creators' => ['B'],
                'language' => 'fa',
                'uuid' => 'cccccccc-0000-0000-0000-000000000002',
                'pdf' => true,
            ]),
        ));

        $token = $this->previewToken($admin, function ($response): void {
            $response->assertSee('Unmapped language: de');
            $response->assertSee('Multiple languages are not supported');
        });

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', ['preview_token' => $token])
            ->assertSessionHas('status', 'Calibre import finished: 0 published, 2 skipped, 0 failed.');

        $this->assertDatabaseCount('books', 0);
        $this->assertDatabaseCount('languages', 3);
        $this->assertDatabaseMissing('languages', ['code' => 'de']);
    }

    public function test_unsafe_xml_paths_and_symlinks_are_rejected(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $xxe = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<!DOCTYPE package [ <!ENTITY xxe SYSTEM "file:///etc/passwd"> ]>
<package xmlns="http://www.idpf.org/2007/opf" version="2.0">
  <metadata xmlns:dc="http://purl.org/dc/elements/1.1/">
    <dc:title>&xxe;</dc:title>
    <dc:language>en</dc:language>
  </metadata>
  <manifest/>
  <spine/>
</package>
XML;

        $files = array_merge(
            $this->opfBook([
                'dir' => 'A/Xxe',
                'stem' => 'Xxe',
                'raw_opf' => $xxe,
                'pdf' => true,
            ]),
            $this->opfBook([
                'dir' => 'B/Remote',
                'stem' => 'Remote',
                'title' => 'Remote Cover',
                'creators' => ['B'],
                'language' => 'en',
                'uuid' => 'dddddddd-0000-0000-0000-000000000001',
                'cover_href' => 'http://example.com/cover.jpg',
                'pdf' => true,
            ]),
            $this->opfBook([
                'dir' => 'C/Escape',
                'stem' => 'Escape',
                'title' => 'Escaping Cover',
                'creators' => ['C'],
                'language' => 'en',
                'uuid' => 'dddddddd-0000-0000-0000-000000000002',
                'cover_href' => '../../secret.jpg',
                'pdf' => true,
            ]),
            $this->opfBook([
                'dir' => 'D/Safe',
                'stem' => 'Safe',
                'title' => 'Safe Book',
                'creators' => ['D'],
                'language' => 'en',
                'uuid' => 'dddddddd-0000-0000-0000-000000000003',
                'pdf' => true,
            ]),
            $this->opfBook([
                'dir' => 'E/Symlink',
                'stem' => 'Symlink',
                'title' => 'Symlinked File',
                'creators' => ['E'],
                'language' => 'en',
                'uuid' => 'dddddddd-0000-0000-0000-000000000004',
                'pdf' => true,
            ]),
        );

        $root = $this->writeExport($files);

        // A symlinked OPF must never be discovered, and a symlinked book file
        // must never be paired in place of a real one.
        $outside = Storage::disk('local')->path('outside');
        if (! is_dir($outside)) {
            mkdir($outside, 0700, true);
        }
        file_put_contents($outside.'/linked.opf', $this->opfXml([
            'title' => 'Linked Book',
            'creators' => ['L'],
            'language' => 'en',
            'uuid' => 'dddddddd-0000-0000-0000-0000000000ff',
        ]));
        symlink($outside.'/linked.opf', $root.'/Linked.opf');
        Storage::disk('local')->delete('calibre-import/E/Symlink/Symlink.pdf');
        symlink($outside.'/linked.opf', $root.'/E/Symlink/Symlink.pdf');

        $token = $this->previewToken($admin, function ($response): void {
            $response->assertSee('Unsafe or unreadable OPF file');
            $response->assertSee('outside the import directory');
            $response->assertSee('No supported book files');
            $response->assertSee('Safe Book');
            $response->assertDontSee('Linked Book');
        });

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', ['preview_token' => $token])
            ->assertSessionHas('status', 'Calibre import finished: 1 published, 4 skipped, 0 failed.');

        $this->assertSame(1, Book::query()->count());
        $this->assertDatabaseHas('books', ['title' => 'Safe Book']);
        $this->assertDatabaseMissing('books', ['title' => 'Linked Book']);
        $this->assertFalse(Book::query()->where('title', 'Safe Book')->sole()->cover()->exists());
    }

    public function test_guide_cover_is_preferred_with_a_same_basename_fallback(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $this->writeExport(array_merge(
            $this->opfBook([
                'dir' => 'A/Guide',
                'stem' => 'Guide',
                'title' => 'Guide Cover',
                'creators' => ['A'],
                'language' => 'en',
                'uuid' => 'eeeeeeee-0000-0000-0000-000000000001',
                'pdf' => true,
                'cover' => 'guide',
                'cover_file' => 'cover.jpg',
            ]),
            $this->opfBook([
                'dir' => 'B/Fallback',
                'stem' => 'Fallback',
                'title' => 'Same Basename Cover',
                'creators' => ['B'],
                'language' => 'en',
                'uuid' => 'eeeeeeee-0000-0000-0000-000000000002',
                'pdf' => true,
                'cover' => 'samebasename',
            ]),
            $this->opfBook([
                'dir' => 'C/InvalidGuide',
                'stem' => 'InvalidGuide',
                'title' => 'Invalid Guide Cover',
                'creators' => ['C'],
                'language' => 'en',
                'uuid' => 'eeeeeeee-0000-0000-0000-000000000003',
                'pdf' => true,
                'cover' => 'guide',
                'cover_file' => 'cover.jpg',
                'cover_bytes' => 'not an image',
            ]),
            $this->opfBook([
                'dir' => 'D/NoCover',
                'stem' => 'NoCover',
                'title' => 'No Cover',
                'creators' => ['D'],
                'language' => 'en',
                'uuid' => 'eeeeeeee-0000-0000-0000-000000000004',
                'pdf' => true,
            ]),
        ));

        // Book C's guide points at an invalid image while a valid same-basename
        // JPG exists, so the fallback must supply the cover.
        $root = Storage::disk('local')->path('calibre-import');
        file_put_contents($root.'/C/InvalidGuide/InvalidGuide.jpg', $this->jpegBytes());
        file_put_contents($root.'/D/NoCover/cover.jpg', $this->jpegBytes());

        $token = $this->previewToken($admin, function ($response): void {
            $response->assertSee('Guide Cover');
            $response->assertSee('Same Basename Cover');
            $response->assertSee('Invalid Guide Cover');
            $response->assertSee('No Cover');
        });

        $this->actingAs($admin)->post('/admin/calibre-import/import', ['preview_token' => $token]);

        $this->assertNotNull(Book::query()->where('title', 'Guide Cover')->sole()->cover);
        $this->assertNotNull(Book::query()->where('title', 'Same Basename Cover')->sole()->cover);
        $this->assertNotNull(Book::query()->where('title', 'Invalid Guide Cover')->sole()->cover);
        $this->assertNull(Book::query()->where('title', 'No Cover')->sole()->cover);
    }

    public function test_stale_preview_skips_a_changed_entry(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $root = $this->writeExport($this->opfBook([
            'dir' => 'A/Changing',
            'stem' => 'Changing',
            'title' => 'Changing Book',
            'creators' => ['A'],
            'language' => 'en',
            'uuid' => 'ffffffff-0000-0000-0000-000000000001',
            'pdf' => true,
        ]));

        $token = $this->previewToken($admin);

        // The source file changes after preview but before confirmation.
        file_put_contents($root.'/A/Changing/Changing.pdf', $this->pdfBytes('changed'));

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', ['preview_token' => $token])
            ->assertSessionHas('status', 'Calibre import finished: 0 published, 1 skipped, 0 failed.')
            ->assertSessionHas('calibre_import_result', function (array $result): bool {
                return collect($result['skipped'])->contains(
                    static fn (array $entry): bool => str_contains($entry['reason'], 'changed since the preview')
                );
            });

        $this->assertDatabaseCount('books', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('books/legacy'));
    }

    public function test_entries_added_after_preview_are_never_imported(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $this->writeExport($this->opfBook([
            'dir' => 'A/First',
            'stem' => 'First',
            'title' => 'First Book',
            'creators' => ['A'],
            'language' => 'en',
            'uuid' => '12121212-0000-0000-0000-000000000001',
            'pdf' => true,
        ]));

        $token = $this->previewToken($admin);

        $this->writeExport($this->opfBook([
            'dir' => 'B/Second',
            'stem' => 'Second',
            'title' => 'Second Book',
            'creators' => ['B'],
            'language' => 'en',
            'uuid' => '12121212-0000-0000-0000-000000000002',
            'pdf' => true,
        ]));

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', ['preview_token' => $token])
            ->assertSessionHas('status', 'Calibre import finished: 1 published, 1 skipped, 0 failed.')
            ->assertSessionHas('calibre_import_result', function (array $result): bool {
                return collect($result['skipped'])->contains(
                    static fn (array $entry): bool => $entry['title'] === 'Second Book'
                        && str_contains($entry['reason'], 'Added after the preview')
                );
            });

        $this->assertDatabaseHas('books', ['title' => 'First Book']);
        $this->assertDatabaseMissing('books', ['title' => 'Second Book']);
    }

    public function test_uuid_reimport_is_idempotent(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $this->writeExport($this->opfBook([
            'dir' => 'A/Repeat',
            'stem' => 'Repeat',
            'title' => 'Repeat Book',
            'creators' => ['A'],
            'language' => 'en',
            'uuid' => self::UUID,
            'pdf' => true,
            'cover' => 'guide',
        ]));

        $first = $this->previewToken($admin);
        $this->actingAs($admin)->post('/admin/calibre-import/import', ['preview_token' => $first])
            ->assertSessionHas('status', 'Calibre import finished: 1 published, 0 skipped, 0 failed.');

        // The same token replayed, then a fresh preview, must both do nothing.
        $this->actingAs($admin)->post('/admin/calibre-import/import', ['preview_token' => $first])
            ->assertSessionHas('status', 'Calibre import finished: 0 published, 1 skipped, 0 failed.');

        $second = $this->previewToken($admin, function ($response): void {
            $response->assertSee('Already imported');
        });
        $this->actingAs($admin)->post('/admin/calibre-import/import', ['preview_token' => $second])
            ->assertSessionHas('status', 'Calibre import finished: 0 published, 1 skipped, 0 failed.');

        $this->assertSame(1, Book::query()->count());
        $this->assertSame(1, BookFile::query()->count());
        $this->assertSame(1, BookImage::query()->count());
    }

    public function test_missing_uuid_uses_a_safe_repeatable_fallback(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $this->writeExport($this->opfBook([
            'dir' => 'A/NoUuid',
            'stem' => 'NoUuid',
            'title' => 'No UUID Book',
            'creators' => ['A'],
            'language' => 'en',
            'pdf' => true,
        ]));

        $first = $this->previewToken($admin);
        $this->actingAs($admin)->post('/admin/calibre-import/import', ['preview_token' => $first])
            ->assertSessionHas('status', 'Calibre import finished: 1 published, 0 skipped, 0 failed.');

        $book = Book::query()->sole();
        $this->assertNotNull($book->import_identity);
        $this->assertStringStartsWith('local:', $book->import_identity);

        $second = $this->previewToken($admin, function ($response): void {
            $response->assertSee('Already imported');
        });
        $this->actingAs($admin)->post('/admin/calibre-import/import', ['preview_token' => $second]);

        $this->assertSame(1, Book::query()->count());
    }

    public function test_a_legacy_title_and_author_match_is_a_warning_only(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $legacyId = $this->catalogBook(['title' => 'Shared Title']);
        $this->attachAuthor($legacyId, $this->catalogPerson('Same Author'));

        $this->writeExport($this->opfBook([
            'dir' => 'A/Shared',
            'stem' => 'Shared',
            'title' => 'Shared Title',
            'creators' => ['Same Author'],
            'language' => 'en',
            'uuid' => '34343434-0000-0000-0000-000000000001',
            'pdf' => true,
        ]));

        $token = $this->previewToken($admin, function ($response): void {
            $response->assertSee('same title and author');
            $response->assertSee('Ready');
        });

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', ['preview_token' => $token])
            ->assertSessionHas('status', 'Calibre import finished: 1 published, 0 skipped, 0 failed.');

        $this->assertSame(2, Book::query()->where('title', 'Shared Title')->count());
        $this->assertDatabaseHas('books', ['title' => 'Shared Title', 'status' => 'published']);
    }

    public function test_invalid_asset_skips_the_book_and_leaves_no_partial_record(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $this->writeExport($this->opfBook([
            'dir' => 'A/Broken',
            'stem' => 'Broken',
            'title' => 'Broken Asset',
            'creators' => ['A'],
            'language' => 'en',
            'uuid' => '56565656-0000-0000-0000-000000000001',
            'pdf' => 'not a real pdf',
            'cover' => 'guide',
        ]));

        $token = $this->previewToken($admin, function ($response): void {
            $response->assertSee('Broken Asset');
            $response->assertSee('Invalid book file');
        });

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', ['preview_token' => $token])
            ->assertSessionHas('status', 'Calibre import finished: 0 published, 1 skipped, 0 failed.');

        $this->assertDatabaseCount('books', 0);
        $this->assertDatabaseCount('book_files', 0);
        $this->assertDatabaseCount('book_images', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('books/legacy'));
    }

    public function test_guest_and_non_admin_users_cannot_preview_or_import(): void
    {
        $member = $this->memberUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $this->writeExport($this->opfBook([
            'dir' => 'A/Protected',
            'stem' => 'Protected',
            'title' => 'Protected Book',
            'creators' => ['A'],
            'language' => 'en',
            'uuid' => '78787878-0000-0000-0000-000000000001',
            'pdf' => true,
        ]));

        $this->get('/admin/calibre-import')->assertRedirect(route('login'));
        $this->post('/admin/calibre-import/import', ['preview_token' => 'whatever'])->assertRedirect(route('login'));

        $this->actingAs($member)->get('/admin/calibre-import')->assertForbidden();
        $this->actingAs($member)->post('/admin/calibre-import/import', ['preview_token' => 'whatever'])->assertForbidden();

        $this->assertDatabaseCount('books', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_import_identity_is_unique_at_the_database_level(): void
    {
        $this->catalogLanguage('en', 'English', 'ltr');

        $this->catalogBook(['title' => 'Identity One', 'slug' => 'identity-one', 'import_identity' => self::UUID]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        $this->catalogBook(['title' => 'Identity Two', 'slug' => 'identity-two', 'import_identity' => self::UUID]);
    }

    public function test_import_requires_a_preview_token(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $this->writeExport($this->opfBook([
            'dir' => 'A/MissingToken',
            'stem' => 'MissingToken',
            'title' => 'Missing Token',
            'creators' => ['A'],
            'language' => 'en',
            'uuid' => '90909090-0000-0000-0000-000000000001',
            'pdf' => true,
        ]));

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', [])
            ->assertSessionHasErrors('preview_token');

        $this->assertDatabaseCount('books', 0);
    }

    public function test_guide_cover_resolves_when_the_opf_sits_directly_under_the_root(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        // The OPF sits at the import root and its guide cover has a different
        // basename, so a same-basename fallback cannot hide a resolution bug.
        $this->writeExport($this->opfBook([
            'dir' => '',
            'stem' => 'Root Book',
            'title' => 'Root Book',
            'creators' => ['Root Author'],
            'language' => 'en',
            'uuid' => 'abababab-0000-0000-0000-000000000001',
            'pdf' => true,
            'cover' => 'guide',
            'cover_file' => 'artwork.jpg',
            'cover_href' => 'artwork.jpg',
        ]));

        $token = $this->previewToken($admin, function ($response): void {
            $response->assertSee('Root Book');
        });

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', ['preview_token' => $token])
            ->assertSessionHas('status', 'Calibre import finished: 1 published, 0 skipped, 0 failed.');

        $book = Book::query()->sole();
        $this->assertNotNull($book->cover);
        $this->assertTrue(Storage::disk('local')->exists($book->cover->path));
    }

    public function test_a_source_changed_after_reinspection_is_never_ingested(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $this->writeExport($this->opfBook([
            'dir' => 'A/Tamper',
            'stem' => 'Tamper',
            'title' => 'Tamper Book',
            'creators' => ['A'],
            'language' => 'en',
            'uuid' => 'cdcdcdcd-0000-0000-0000-000000000001',
            'pdf' => true,
        ]));

        $token = $this->previewToken($admin);

        // Both the approved file and the tampered replacement are valid PDFs,
        // so only the byte fingerprint can reject the swap.
        $service = new TamperingCalibreImportService(
            $this->app->make(ManagedFileService::class),
            $this->app->make(AuditLogger::class)
        );
        $this->app->instance(CalibreImportService::class, $service);

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', ['preview_token' => $token])
            ->assertSessionHas('status', 'Calibre import finished: 0 published, 1 skipped, 0 failed.')
            ->assertSessionHas('calibre_import_result', function (array $result): bool {
                return collect($result['skipped'])->contains(
                    static fn (array $entry): bool => str_contains($entry['reason'], 'changed since the preview')
                );
            });

        $this->assertTrue($service->tampered);
        $this->assertDatabaseCount('books', 0);
        $this->assertDatabaseCount('book_files', 0);
        $this->assertDatabaseCount('book_images', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('books/legacy'));
        $this->assertSame([], Storage::disk('local')->allFiles('calibre-import-staging'));
    }

    public function test_a_failure_after_the_first_asset_rolls_back_and_cleans_up_only_this_attempt(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $unrelated = 'books/legacy/4242/files/keep.pdf';
        Storage::disk('local')->put($unrelated, $this->pdfBytes('unrelated'));

        $this->writeExport($this->opfBook([
            'dir' => 'A/Partial',
            'stem' => 'Partial',
            'title' => 'Partial Book',
            'creators' => ['A'],
            'language' => 'en',
            'uuid' => 'efefefef-0000-0000-0000-000000000001',
            'pdf' => true,
            'epub' => true,
        ]));

        $token = $this->previewToken($admin);

        $fake = new FailingAfterFirstAssetManagedFileService();
        $this->app->instance(ManagedFileService::class, $fake);

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', ['preview_token' => $token])
            ->assertSessionHas('status', 'Calibre import finished: 0 published, 0 skipped, 1 failed.')
            ->assertSessionHas('calibre_import_result', function (array $result): bool {
                return count($result['failed']) === 1
                    && $result['failed'][0]['reason'] === 'The book could not be imported; the error was logged.';
            });

        $this->assertSame(2, $fake->storeCalls);
        $this->assertDatabaseCount('books', 0);
        $this->assertDatabaseCount('book_files', 0);
        $this->assertDatabaseCount('book_images', 0);
        $this->assertDatabaseCount('audit_logs', 0);

        // Only this attempt's freshly stored asset was removed; the unrelated
        // asset of a different book is untouched.
        $this->assertSame([$unrelated], Storage::disk('local')->allFiles('books/legacy'));
        $this->assertTrue(Storage::disk('local')->exists($unrelated));
        $this->assertSame([], Storage::disk('local')->allFiles('calibre-import-staging'));
    }

    public function test_a_tampered_preview_token_is_rejected(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $this->writeExport($this->opfBook([
            'dir' => 'A/Tampered',
            'stem' => 'Tampered',
            'title' => 'Tampered Token',
            'creators' => ['A'],
            'language' => 'en',
            'uuid' => '01010101-0000-0000-0000-000000000001',
            'pdf' => true,
        ]));

        $token = $this->previewToken($admin);

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', ['preview_token' => 'x'.$token])
            ->assertSessionHasErrors([
                'calibre' => 'The import preview is invalid. Refresh the page and review the export again.',
            ]);

        $this->assertDatabaseCount('books', 0);
        $this->assertDatabaseCount('book_files', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('books/legacy'));
    }

    public function test_a_concurrent_identity_duplicate_is_reported_as_skipped(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $this->writeExport($this->opfBook([
            'dir' => 'A/Race',
            'stem' => 'Race',
            'title' => 'Race Book',
            'creators' => ['A'],
            'language' => 'en',
            'uuid' => self::UUID,
            'pdf' => true,
        ]));

        $token = $this->previewToken($admin);

        // Claim the identity inside the import transaction, after the
        // pre-check but before the row is written, to force the database to
        // arbitrate a concurrent duplicate.
        $inserted = false;
        Book::creating(function (Book $book) use (&$inserted): void {
            if ($inserted) {
                return;
            }

            $inserted = true;

            DB::table('books')->insert([
                'title' => 'Concurrent Claim',
                'slug' => 'concurrent-claim',
                'status' => 'published',
                'import_identity' => $book->import_identity,
            ]);
        });

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', ['preview_token' => $token])
            ->assertSessionHas('status', 'Calibre import finished: 0 published, 1 skipped, 0 failed.')
            ->assertSessionHas('calibre_import_result', function (array $result): bool {
                return collect($result['skipped'])->contains(
                    static fn (array $entry): bool => str_contains($entry['reason'], 'Already imported')
                );
            });

        $this->assertTrue($inserted);
        $this->assertDatabaseCount('books', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('books/legacy'));
    }

    public function test_a_non_identity_unique_failure_is_reported_as_failed(): void
    {
        $admin = $this->adminUser();
        $this->catalogLanguage('en', 'English', 'ltr');

        $this->writeExport($this->opfBook([
            'dir' => 'A/SlugRace',
            'stem' => 'SlugRace',
            'title' => 'Slug Race',
            'creators' => ['A'],
            'language' => 'en',
            'uuid' => '02020202-0000-0000-0000-000000000001',
            'pdf' => true,
        ]));

        $token = $this->previewToken($admin);

        // Force a unique failure on a different column (slug). It must not be
        // mistaken for an identity duplicate, and its raw message must not be
        // exposed to the admin.
        $inserted = false;
        Book::creating(function (Book $book) use (&$inserted): void {
            if ($inserted) {
                return;
            }

            $inserted = true;

            DB::table('books')->insert([
                'title' => 'Slug Claim',
                'slug' => $book->slug,
                'status' => 'published',
            ]);
        });

        $this->actingAs($admin)
            ->post('/admin/calibre-import/import', ['preview_token' => $token])
            ->assertSessionHas('status', 'Calibre import finished: 0 published, 0 skipped, 1 failed.')
            ->assertSessionHas('calibre_import_result', function (array $result): bool {
                return count($result['failed']) === 1
                    && $result['failed'][0]['reason'] === 'The book could not be imported; the error was logged.';
            });

        $this->assertTrue($inserted);
        $this->assertDatabaseCount('books', 0);
    }

    /**
     * @param  callable(\Illuminate\Testing\TestResponse): void|null  $assert
     */
    private function previewToken(\App\Models\User $admin, ?callable $assert = null): string
    {
        $response = $this->actingAs($admin)->get('/admin/calibre-import');
        $response->assertOk();

        if ($assert !== null) {
            $assert($response);
        }

        if (preg_match('/name="preview_token" value="([^"]+)"/', (string) $response->getContent(), $matches) !== 1) {
            $this->fail('The preview did not render an import token.');
        }

        return $matches[1];
    }

    /**
     * @param  array<string, string>  $files
     */
    private function writeExport(array $files): string
    {
        $root = Storage::disk('local')->path('calibre-import');

        if (! is_dir($root)) {
            mkdir($root, 0700, true);
        }

        foreach ($files as $relative => $contents) {
            $full = $root.'/'.$relative;
            $directory = dirname($full);

            if (! is_dir($directory)) {
                mkdir($directory, 0700, true);
            }

            file_put_contents($full, $contents);
        }

        return $root;
    }

    /**
     * @param  array<string, mixed>  $book
     * @return array<string, string>
     */
    private function opfBook(array $book): array
    {
        $dir = (string) ($book['dir'] ?? '');
        $prefix = $dir === '' ? '' : rtrim($dir, '/').'/';
        $stem = (string) ($book['stem'] ?? 'Book - Author');

        if (($book['cover'] ?? null) === 'guide' && empty($book['cover_href'])) {
            $book['cover_href'] = (string) ($book['cover_file'] ?? 'cover.jpg');
        }

        $files = [
            $prefix.$stem.'.opf' => $book['raw_opf'] ?? $this->opfXml($book),
        ];

        if (($book['pdf'] ?? false) !== false) {
            $files[$prefix.$stem.'.pdf'] = $book['pdf'] === true ? $this->pdfBytes() : (string) $book['pdf'];
        }

        if (($book['epub'] ?? false) !== false) {
            $files[$prefix.$stem.'.epub'] = $book['epub'] === true
                ? $this->epubBytes((string) ($book['title'] ?? 'Book'))
                : (string) $book['epub'];
        }

        $cover = $book['cover'] ?? null;

        if ($cover === 'guide') {
            $files[$prefix.(string) ($book['cover_file'] ?? 'cover.jpg')] = (string) ($book['cover_bytes'] ?? $this->jpegBytes());
        }

        if ($cover === 'samebasename') {
            $files[$prefix.$stem.'.jpg'] = (string) ($book['cover_bytes'] ?? $this->jpegBytes());
        }

        return $files;
    }

    /**
     * @param  array<string, mixed>  $book
     */
    private function opfXml(array $book): string
    {
        $uuidId = 'uuid_id';
        $title = $this->xml((string) ($book['title'] ?? 'Untitled'));
        $language = $this->xml((string) ($book['language'] ?? 'en'));

        $creators = '';

        foreach ($book['creators'] ?? [] as $creator) {
            $creators .= '<dc:creator opf:role="aut">'.$this->xml((string) $creator).'</dc:creator>';
        }

        $contributors = '';

        foreach ($book['contributors'] ?? [] as $contributor) {
            $contributors .= '<dc:contributor opf:role="'.$this->xml((string) ($contributor['role'] ?? 'bkp')).'">'
                .$this->xml((string) ($contributor['value'] ?? '')).'</dc:contributor>';
        }

        $identifiers = '';

        if (isset($book['uuid'])) {
            $identifiers .= '<dc:identifier id="'.$uuidId.'" opf:scheme="uuid">urn:uuid:'
                .$this->xml((string) $book['uuid']).'</dc:identifier>';
        }

        if (isset($book['isbn'])) {
            $identifiers .= '<dc:identifier opf:scheme="ISBN">'.$this->xml((string) $book['isbn']).'</dc:identifier>';
        }

        $subjects = '';

        foreach ($book['subjects'] ?? [] as $subject) {
            $subjects .= '<dc:subject>'.$this->xml((string) $subject).'</dc:subject>';
        }

        $description = isset($book['description'])
            ? '<dc:description>'.$this->xml((string) $book['description']).'</dc:description>'
            : '';

        $guide = '';

        if (! empty($book['cover_href'])) {
            $guide = '<guide><reference type="cover" title="Cover" href="'
                .$this->xml((string) $book['cover_href']).'"/></guide>';
        }

        $unique = isset($book['uuid']) ? ' unique-identifier="'.$uuidId.'"' : '';

        return <<<XML
<?xml version="1.0" encoding="utf-8"?>
<package xmlns="http://www.idpf.org/2007/opf" version="2.0"{$unique}>
  <metadata xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:opf="http://www.idpf.org/2007/opf">
    <dc:title>{$title}</dc:title>
    {$creators}
    {$contributors}
    {$identifiers}
    <dc:language>{$language}</dc:language>
    {$description}
    {$subjects}
  </metadata>
  <manifest/>
  <spine/>
  {$guide}
</package>
XML;
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function pdfBytes(string $marker = 'synthetic'): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n".$marker;
    }

    private function jpegBytes(): string
    {
        return (string) base64_decode(
            '/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AKp//2Q==',
            true
        );
    }
}

/**
 * Simulates a source file being swapped for different (but still valid)
 * content between re-inspection and the staging copy.
 */
final class TamperingCalibreImportService extends CalibreImportService
{
    public bool $tampered = false;

    protected function copySourceToStaging(string $source, string $destination): int
    {
        if (! $this->tampered && strtolower(pathinfo($source, PATHINFO_EXTENSION)) === 'pdf') {
            $this->tampered = true;
            $bytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\ntampered-after-inspection";
            file_put_contents($destination, $bytes);

            return strlen($bytes);
        }

        return parent::copySourceToStaging($source, $destination);
    }
}

/**
 * Fails on the second book file, after the first asset has already been
 * written to disk, to exercise the partial-failure cleanup branch.
 */
final class FailingAfterFirstAssetManagedFileService extends ManagedFileService
{
    public int $storeCalls = 0;

    public function storeBookFile(Book $book, UploadedFile $upload, ?string $originalName = null, ?callable $withinTransaction = null): BookFile
    {
        $this->storeCalls++;

        if ($this->storeCalls === 2) {
            throw new \RuntimeException('Synthetic failure after the first asset was stored.');
        }

        return parent::storeBookFile($book, $upload, $originalName, $withinTransaction);
    }
}
