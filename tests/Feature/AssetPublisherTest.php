<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\LegacyMigration\AssetPublisher;
use App\Services\LegacyMigration\RenameNoReplace;
use RuntimeException;
use Tests\Feature\Concerns\CreatesLegacyFixtures;
use Tests\TestCase;

class AssetPublisherTest extends TestCase
{
    use CreatesLegacyFixtures;

    protected function tearDown(): void
    {
        $this->removeTempDirectories();
        parent::tearDown();
    }

    public function test_publishes_the_exact_inventory_with_private_permissions(): void
    {
        $root = $this->makeTempDirectory();
        $assets = $this->assets($root);

        $result = (new AssetPublisher($root))->publish($assets);

        $this->assertSame(2, $result['files']);
        $this->assertSame(strlen('first-bytes') + strlen('second-bytes'), $result['bytes']);
        $this->assertFileExists($root.'/books/legacy/10/files/100.pdf');
        $this->assertFileExists($root.'/books/legacy/10/cover.jpg');
        $this->assertSame(0600, fileperms($root.'/books/legacy/10/files/100.pdf') & 0777);
        $this->assertSame([], glob($root.'/.legacy-staging-*') ?: []);
    }

    public function test_refuses_to_clobber_an_existing_destination(): void
    {
        $root = $this->makeTempDirectory();
        $assets = $this->assets($root);
        $this->writeFile($root.'/books/legacy/sentinel.txt', 'keep-me');

        try {
            (new AssetPublisher($root))->publish($assets);
            $this->fail('Expected publication to be refused.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Destination already exists', $exception->getMessage());
        }

        $this->assertSame('keep-me', file_get_contents($root.'/books/legacy/sentinel.txt'));
        $this->assertSame([], glob($root.'/.legacy-staging-*') ?: []);
    }

    public function test_failed_verification_cleans_staging_and_leaves_no_destination(): void
    {
        $root = $this->makeTempDirectory();
        $assets = $this->assets($root);
        $assets[0]['sha256'] = str_repeat('0', 64);

        try {
            (new AssetPublisher($root))->publish($assets);
            $this->fail('Expected verification to fail.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('failed verification', $exception->getMessage());
        }

        $this->assertDirectoryDoesNotExist($root.'/books/legacy');
        $this->assertSame([], glob($root.'/.legacy-staging-*') ?: []);
    }

    public function test_retry_after_success_is_refused_without_touching_the_tree(): void
    {
        $root = $this->makeTempDirectory();
        $assets = $this->assets($root);
        $publisher = new AssetPublisher($root);

        $publisher->publish($assets);
        $before = hash_file('sha256', $root.'/books/legacy/10/cover.jpg');

        try {
            $publisher->publish($assets);
            $this->fail('Expected the retry to be refused.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Destination already exists', $exception->getMessage());
        }

        $this->assertSame($before, hash_file('sha256', $root.'/books/legacy/10/cover.jpg'));
    }

    public function test_atomic_no_replace_moves_a_tree_when_the_destination_is_absent(): void
    {
        $root = $this->makeTempDirectory();
        $this->writeFile($root.'/from/file.txt', 'content');

        RenameNoReplace::rename($root.'/from', $root.'/to');

        $this->assertFileExists($root.'/to/file.txt');
        $this->assertDirectoryDoesNotExist($root.'/from');
    }

    public function test_atomic_no_replace_refuses_an_existing_destination(): void
    {
        $root = $this->makeTempDirectory();
        $this->writeFile($root.'/from/file.txt', 'new');
        $this->writeFile($root.'/to/keep.txt', 'old');

        try {
            RenameNoReplace::rename($root.'/from', $root.'/to');
            $this->fail('Expected the atomic rename to be refused.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Destination already exists', $exception->getMessage());
        }

        $this->assertSame('old', file_get_contents($root.'/to/keep.txt'));
        $this->assertSame('new', file_get_contents($root.'/from/file.txt'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function assets(string $root): array
    {
        $first = $root.'/source/first.pdf';
        $second = $root.'/source/cover.jpg';
        $this->writeFile($first, 'first-bytes');
        $this->writeFile($second, 'second-bytes');

        return [
            [
                'kind' => 'book_file',
                'book_id' => 10,
                'file_id' => 100,
                'source' => $first,
                'relative' => 'books/legacy/10/files/100.pdf',
                'size' => strlen('first-bytes'),
                'sha256' => hash('sha256', 'first-bytes'),
            ],
            [
                'kind' => 'cover',
                'book_id' => 10,
                'source' => $second,
                'relative' => 'books/legacy/10/cover.jpg',
                'size' => strlen('second-bytes'),
                'sha256' => hash('sha256', 'second-bytes'),
            ],
        ];
    }
}
