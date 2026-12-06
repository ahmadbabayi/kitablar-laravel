<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\LegacyMigration\PlanBuilder;
use PDO;
use Tests\Feature\Concerns\CreatesLegacyFixtures;
use Tests\TestCase;

class LegacyPlanBuilderTest extends TestCase
{
    use CreatesLegacyFixtures;

    protected function tearDown(): void
    {
        $this->removeTempDirectories();
        parent::tearDown();
    }

    public function test_valid_fixture_produces_the_expected_plan_and_never_reads_passwords(): void
    {
        $fixture = $this->fixture();
        $plan = $fixture['builder']->build();

        $this->assertSame(5, $plan->counts['languages']);
        $this->assertSame(1, $plan->counts['users']);
        $this->assertSame(2, $plan->counts['people']);
        $this->assertSame(2, $plan->counts['books']);
        $this->assertSame(2, $plan->counts['book_person']);
        $this->assertSame(2, $plan->counts['tags']);
        $this->assertSame(2, $plan->counts['book_tag']);
        $this->assertSame(2, $plan->counts['book_files']);
        $this->assertSame(1, $plan->counts['book_images']);
        $this->assertSame(4, $plan->counts['assets']);

        $this->assertSame([], $plan->blockers);
        $this->assertSame('2021-01-01 00:00:00', $plan->bookImages[0]['created_at']);
        $this->assertSame('2021-01-01 00:00:00', $plan->bookImages[0]['updated_at']);

        $this->assertNull($plan->users[0]['password']);
        $this->assertStringNotContainsString('secret-hash', (string) json_encode($plan->users));

        $alpha = $plan->books[0];
        $beta = $plan->books[1];

        $this->assertSame(10, $alpha['id']);
        $this->assertSame(1, $alpha['language_id']);
        $this->assertNull($alpha['isbn']);
        $this->assertSame('published', $alpha['status']);
        $this->assertSame(5, $alpha['view_count']);
        $this->assertSame('2021-01-01 00:00:00', $alpha['created_at']);
        $this->assertStringEndsWith('-10', $alpha['slug']);

        $this->assertSame(11, $beta['id']);
        $this->assertNull($beta['language_id']);
        $this->assertSame('978-1', $beta['isbn']);
        $this->assertSame('draft', $beta['status']);

        $translator = array_values(array_filter(
            $plan->bookPerson,
            static fn (array $row): bool => $row['role'] === 'translator'
        ));

        $this->assertCount(1, $translator);
        $this->assertSame(2, $translator[0]['person_id']);
    }

    public function test_covered_book_without_a_valid_date_is_blocked(): void
    {
        $fixture = $this->fixture();
        $fixture['pdo']->exec('UPDATE books SET date = 0 WHERE id = 10');

        $plan = $fixture['builder']->build();

        $this->assertStringContainsString('Covered book 10 has no valid legacy books.date', implode("\n", $plan->blockers));
    }

    public function test_unsafe_file_name_is_rejected(): void
    {
        $fixture = $this->fixture();
        $fixture['pdo']->exec("UPDATE book_files SET file_name = '../evil.pdf' WHERE id = 100");

        $plan = $fixture['builder']->build();

        $this->assertStringContainsString('Unsafe file_name', implode("\n", $plan->blockers));
    }

    public function test_missing_asset_is_rejected(): void
    {
        $fixture = $this->fixture();
        unlink($fixture['assets'].'/bk10/alpha.pdf');

        $plan = $fixture['builder']->build();

        $this->assertStringContainsString('Missing book_file source', implode("\n", $plan->blockers));
    }

    public function test_symlinked_asset_is_rejected(): void
    {
        $fixture = $this->fixture();
        unlink($fixture['assets'].'/bk10/alpha.pdf');
        symlink($fixture['assets'].'/bk11/beta.exe', $fixture['assets'].'/bk10/alpha.pdf');

        $plan = $fixture['builder']->build();

        $this->assertStringContainsString('Symlink encountered', implode("\n", $plan->blockers));
    }

    public function test_count_mismatch_is_rejected(): void
    {
        $fixture = $this->fixture(['counts' => $this->counts(['books' => 3])]);

        $plan = $fixture['builder']->build();

        $this->assertStringContainsString('Count mismatch for books', implode("\n", $plan->blockers));
    }

    public function test_format_mismatch_is_rejected(): void
    {
        $fixture = $this->fixture(['formats' => ['pdf' => 2, 'exe' => 1]]);

        $plan = $fixture['builder']->build();

        $this->assertStringContainsString('Format count mismatch for pdf', implode("\n", $plan->blockers));
    }

    public function test_partial_cover_pair_is_rejected(): void
    {
        $fixture = $this->fixture();
        unlink($fixture['assets'].'/bk10/coverthumb.jpg');

        $plan = $fixture['builder']->build();

        $this->assertStringContainsString('without coverthumb.jpg', implode("\n", $plan->blockers));
    }

    public function test_cover_folder_without_book_is_reported_as_an_exception(): void
    {
        $fixture = $this->fixture();
        $this->writeFile($fixture['assets'].'/bk999/cover.jpg', 'orphan-cover');
        $this->writeFile($fixture['assets'].'/bk999/coverthumb.jpg', 'orphan-thumb');

        $plan = $fixture['builder']->build();

        $kinds = array_column($plan->exceptions, 'kind');
        $this->assertContains('cover_folder_without_book', $kinds);
    }

    public function test_duplicate_book_tag_rows_are_collapsed_and_reported(): void
    {
        $fixture = $this->fixture(['counts' => $this->counts(['book_tag' => 3])]);
        $fixture['pdo']->exec('INSERT INTO book_tag (book_id, tag_id) VALUES (10, 1)');

        $plan = $fixture['builder']->build();

        $this->assertSame(2, $plan->counts['book_tag']);

        $collapsed = array_values(array_filter(
            $plan->exceptions,
            static fn (array $exception): bool => $exception['kind'] === 'collapsed_book_tag_duplicates'
        ));

        $this->assertCount(1, $collapsed);
        $this->assertSame(1, $collapsed[0]['count']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{builder: PlanBuilder, pdo: PDO, assets: string}
     */
    private function fixture(array $overrides = []): array
    {
        $root = $this->makeTempDirectory();
        $reference = $root.'/old.sqlite';
        $assets = $root.'/assets';
        $local = $root.'/local';

        mkdir($assets, 0700, true);
        mkdir($local, 0700, true);

        $pdo = $this->createLegacyReference($reference);
        $this->createLegacyAssets($assets);

        $builder = new PlanBuilder(
            referencePath: $reference,
            assetSourceRoot: $assets,
            localDiskRoot: $local,
            expectedCounts: $overrides['counts'] ?? $this->counts(),
            expectedFormats: $overrides['formats'] ?? ['pdf' => 1, 'exe' => 1],
            expectedCoverPairs: 1,
            expectedBooksWithoutCover: 1,
            expectedLocalDiskRoot: $local,
        );

        return ['builder' => $builder, 'pdo' => $pdo, 'assets' => $assets];
    }

    /**
     * @param  array<string, int>  $overrides
     * @return array<string, int>
     */
    private function counts(array $overrides = []): array
    {
        return array_merge([
            'authors' => 1,
            'book_author' => 1,
            'book_files' => 2,
            'book_tag' => 2,
            'books' => 2,
            'tags' => 2,
            'users' => 1,
        ], $overrides);
    }
}
