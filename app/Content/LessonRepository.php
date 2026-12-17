<?php

declare(strict_types=1);

namespace App\Content;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reads the version-controlled lesson series from disk.
 *
 * The ordered manifest in the content directory is the single source of
 * truth for reading order and metadata. Each entry points at one Markdown
 * file; the Markdown is rendered to a safe HTML subset at request time.
 *
 * No network access and no database access happen here: everything is read
 * from files committed alongside the application.
 */
class LessonRepository
{
    /**
     * CommonMark options that keep imported content safe: raw source HTML is
     * stripped rather than rendered, and unsafe link targets are refused.
     */
    private const RENDER_OPTIONS = [
        'html_input' => 'strip',
        'allow_unsafe_links' => false,
    ];

    /**
     * Blocks that hold examples rather than prose. When a block contains only
     * Latin-script text it is marked as Azerbaijani Latin so it stays
     * left-to-right inside the right-to-left Persian article.
     *
     * @var list<string>
     */
    private const EXAMPLE_BLOCKS = ['p', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

    /** @var list<array<string, mixed>>|null */
    private ?array $lessons = null;

    public function __construct(private readonly string $contentPath) {}

    /**
     * Every lesson in manifest order.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        if ($this->lessons !== null) {
            return $this->lessons;
        }

        $this->lessons = [];

        foreach ($this->manifest() as $entry) {
            $this->lessons[] = $this->hydrate($entry);
        }

        return $this->lessons;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $slug): ?array
    {
        foreach ($this->all() as $lesson) {
            if ($lesson['slug'] === $slug) {
                return $lesson;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function hydrate(array $entry): array
    {
        foreach (['slug', 'title', 'source_url', 'published_at'] as $key) {
            if (! isset($entry[$key]) || ! is_string($entry[$key]) || $entry[$key] === '') {
                throw new RuntimeException('Lesson manifest entry is missing a string "'.$key.'" value.');
            }
        }

        $slug = $entry['slug'];

        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) {
            throw new RuntimeException('Lesson manifest slug "'.$slug.'" is not a safe URL segment.');
        }

        $markdownPath = $this->contentPath.'/'.$slug.'.md';

        $markdown = is_file($markdownPath) ? file_get_contents($markdownPath) : false;

        if ($markdown === false) {
            throw new RuntimeException(
                'Lesson "'.$slug.'" has no readable Markdown file at '.$markdownPath.'.'
            );
        }

        return [
            'slug' => $slug,
            'title' => $entry['title'],
            'source_url' => $entry['source_url'],
            'published_at' => $entry['published_at'],
            'html' => $this->render($markdown),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function manifest(): array
    {
        $manifestPath = $this->contentPath.'/manifest.php';

        if (! is_file($manifestPath)) {
            return [];
        }

        $manifest = require $manifestPath;

        if (! is_array($manifest)) {
            throw new RuntimeException('Lesson manifest must return an array of entries.');
        }

        return array_values($manifest);
    }

    private function render(string $markdown): string
    {
        $html = Str::markdown($markdown, self::RENDER_OPTIONS);

        return $this->markLatinBlocks($html);
    }

    /**
     * Mark pure-Latin example blocks and code samples so the Unicode
     * bidirectional algorithm keeps them left-to-right inside the
     * right-to-left Persian article.
     */
    private function markLatinBlocks(string $html): string
    {
        $blocks = implode('|', self::EXAMPLE_BLOCKS);

        $html = (string) preg_replace_callback(
            '/<('.$blocks.')(?:\s+[^>]*)?>(.*?)<\/\1>/is',
            function (array $match): string {
                $inner = $match[2];

                // A list item holding a nested list would be truncated by the
                // non-greedy match; leave those untouched.
                if (str_contains($inner, '<ul') || str_contains($inner, '<ol')) {
                    return $match[0];
                }

                $text = html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8');

                if (! $this->isLatinOnly($text)) {
                    return $match[0];
                }

                // These block tags carry no attributes from the converter,
                // so replacing the open tag is safe.
                return '<'.$match[1].' lang="az-Latn" dir="ltr" data-lesson-example>'.$inner.'</'.$match[1].'>';
            },
            $html
        );

        // Fenced code blocks always hold Azerbaijani examples or data samples.
        return (string) preg_replace(
            '/<pre(?:\s+[^>]*)?><code(?:\s+[^>]*)?>/i',
            '<pre dir="ltr" lang="az-Latn" data-lesson-example><code>',
            $html
        );
    }

    private function isLatinOnly(string $text): bool
    {
        $text = trim($text);

        if ($text === '') {
            return false;
        }

        // Arabic script covers the Persian prose; Latin letters make a block
        // an Azerbaijani example.
        if (preg_match('/\p{Arabic}/u', $text) === 1) {
            return false;
        }

        return preg_match('/\p{Latin}/u', $text) === 1;
    }
}
