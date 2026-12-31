<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookFavorite;
use App\Models\BookFile;
use App\Models\Language;
use App\Models\Person;
use App\Models\Tag;
use App\Services\Catalog\PrivateAssetLocator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class CatalogController extends Controller
{
    private const MAX_SEARCH_LENGTH = 100;

    public function __construct(private readonly PrivateAssetLocator $locator)
    {
    }

    public function index(Request $request): View
    {
        $rawQuery = $request->query('q');
        $query = '';
        $searchError = null;

        if (is_string($rawQuery)) {
            $query = trim($rawQuery);

            if (! mb_check_encoding($query, 'UTF-8')) {
                $searchError = 'Search query must be valid UTF-8 text.';
                $query = '';
            } elseif (mb_strlen($query) > self::MAX_SEARCH_LENGTH) {
                $searchError = 'Search query must be '.self::MAX_SEARCH_LENGTH.' characters or fewer.';
                $query = '';
            }
        } elseif ($rawQuery !== null) {
            $searchError = 'Search query must be plain text.';
        }

        $rawLanguage = $request->query('lang');
        $selectedLanguage = null;
        $languageError = null;

        if (is_string($rawLanguage)) {
            $languageCode = trim($rawLanguage);

            if ($languageCode !== '') {
                if (! mb_check_encoding($languageCode, 'UTF-8')) {
                    $languageError = 'Language filter must be valid UTF-8 text.';
                } else {
                    $selectedLanguage = Language::query()
                        ->where('code', $languageCode)
                        ->first();

                    if ($selectedLanguage === null) {
                        $languageError = 'Unknown language filter. Showing all languages.';
                    }
                }
            }
        } elseif ($rawLanguage !== null) {
            $languageError = 'Language filter must be a single language code.';
        }

        $rawFormat = $request->query('format');
        $selectedFormat = null;
        $formatError = null;

        if (is_string($rawFormat)) {
            $format = strtolower(trim($rawFormat));

            if ($format !== '') {
                if (! mb_check_encoding($format, 'UTF-8')) {
                    $formatError = 'Format filter must be valid UTF-8 text.';
                } elseif (! in_array($format, BookFile::DOWNLOADABLE_FORMATS, true)) {
                    $formatError = 'Unknown format filter. Showing all formats.';
                } else {
                    $selectedFormat = $format;
                }
            }
        } elseif ($rawFormat !== null) {
            $formatError = 'Format filter must be a single format.';
        }

        $rawTag = $request->query('tag');
        $selectedTag = null;
        $tagError = null;

        if (is_string($rawTag)) {
            $tagValue = trim($rawTag);

            if ($tagValue !== '') {
                $tagId = filter_var($tagValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

                if ($tagId === false) {
                    $tagError = 'Unknown tag filter. Showing all tags.';
                } else {
                    $selectedTag = Tag::query()->find($tagId);

                    if ($selectedTag === null) {
                        $tagError = 'Unknown tag filter. Showing all tags.';
                    }
                }
            }
        } elseif ($rawTag !== null) {
            $tagError = 'Tag filter must be a single tag ID.';
        }

        $rawAuthor = $request->query('author');
        $selectedAuthor = null;
        $authorError = null;

        if (is_string($rawAuthor)) {
            $authorValue = trim($rawAuthor);

            if ($authorValue !== '') {
                $authorId = filter_var($authorValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

                if ($authorId === false) {
                    $authorError = 'Unknown author filter. Showing all authors.';
                } else {
                    $selectedAuthor = Person::query()->find($authorId);

                    if ($selectedAuthor === null) {
                        $authorError = 'Unknown author filter. Showing all authors.';
                    }
                }
            }
        } elseif ($rawAuthor !== null) {
            $authorError = 'Author filter must be a single person ID.';
        }

        $languages = Language::query()
            ->orderBy('label')
            ->orderBy('code')
            ->get();

        $selectedLanguageCode = $selectedLanguage?->code;

        $booksQuery = Book::query()
            ->published()
            ->with(['language', 'authors', 'cover', 'files']);

        if ($query !== '') {
            $booksQuery->search($query);
        }

        if ($selectedLanguage !== null) {
            $booksQuery->where('language_id', $selectedLanguage->id);
        }

        if ($selectedFormat !== null) {
            $booksQuery->withDownloadableFormat($selectedFormat);
        }

        if ($selectedTag !== null) {
            $booksQuery->whereHas('tags', fn ($tags) => $tags->where('tags.id', $selectedTag->id));
        }

        if ($selectedAuthor !== null) {
            $booksQuery->whereHas('authors', function ($authors) use ($selectedAuthor): void {
                $authors->where('people.id', $selectedAuthor->id)
                    ->where('book_person.role', 'author');
            });
        }

        $paginationQuery = [];

        if ($query !== '') {
            $paginationQuery['q'] = $query;
        }

        if ($selectedLanguageCode !== null) {
            $paginationQuery['lang'] = $selectedLanguageCode;
        }

        if ($selectedFormat !== null) {
            $paginationQuery['format'] = $selectedFormat;
        }

        if ($selectedTag !== null) {
            $paginationQuery['tag'] = (string) $selectedTag->id;
        }

        if ($selectedAuthor !== null) {
            $paginationQuery['author'] = (string) $selectedAuthor->id;
        }

        $books = $booksQuery
            ->orderBy('title')
            ->orderBy('id')
            ->paginate(24)
            ->appends($paginationQuery);

        return view('books.index', [
            'books' => $books,
            'query' => $query,
            'searchActive' => $query !== '',
            'searchError' => $searchError,
            'languages' => $languages,
            'selectedLanguage' => $selectedLanguage,
            'selectedLanguageCode' => $selectedLanguageCode,
            'languageError' => $languageError,
            'formats' => BookFile::DOWNLOADABLE_FORMATS,
            'selectedFormat' => $selectedFormat,
            'formatError' => $formatError,
            'selectedTag' => $selectedTag,
            'tagError' => $tagError,
            'selectedAuthor' => $selectedAuthor,
            'authorError' => $authorError,
            'maxSearchLength' => self::MAX_SEARCH_LENGTH,
        ]);
    }

    public function show(string $slug): View
    {
        $book = Book::query()
            ->published()
            ->where('slug', $slug)
            ->firstOrFail();

        $book->load(['language', 'authors', 'translators', 'tags', 'files', 'cover']);

        $readableEpub = $book->files->first(function (BookFile $file) use ($book): bool {
            if (strtolower($file->format) !== 'epub') {
                return false;
            }

            return $this->locator->locate($file->path, 'books/legacy/'.$book->id.'/files') !== null;
        });

        return view('books.show', [
            'book' => $book,
            'readableEpub' => $readableEpub,
            'relatedBooks' => $this->relatedBooks($book),
            'isFavorited' => auth()->check() && BookFavorite::query()
                ->where('user_id', auth()->id())
                ->where('book_id', $book->id)
                ->exists(),
        ]);
    }

    /**
     * Up to six other published books, preferring the same author, then the
     * same language, and finally the most recent additions as a fallback.
     * The current book and any earlier picks are excluded so there are no
     * duplicates and no placeholder section when nothing else exists.
     */
    private function relatedBooks(Book $book): Collection
    {
        $relations = ['language', 'authors', 'cover', 'files'];
        $related = collect();

        $authorIds = $book->authors->pluck('id');

        if ($authorIds->isNotEmpty()) {
            $related = Book::query()
                ->published()
                ->where('id', '!=', $book->getKey())
                ->whereHas('authors', fn (Builder $authors) => $authors->whereIn('people.id', $authorIds))
                ->with($relations)
                ->recentlyUpdated()
                ->limit(6)
                ->get();
        }

        if ($related->count() < 6 && $book->language_id !== null) {
            $related = $related->concat(
                Book::query()
                    ->published()
                    ->where('language_id', $book->language_id)
                    ->whereNotIn('id', $related->pluck('id')->push($book->getKey()))
                    ->with($relations)
                    ->recentlyUpdated()
                    ->limit(6 - $related->count())
                    ->get()
            );
        }

        if ($related->count() < 6) {
            $related = $related->concat(
                Book::query()
                    ->published()
                    ->whereNotIn('id', $related->pluck('id')->push($book->getKey()))
                    ->with($relations)
                    ->recentlyUpdated()
                    ->limit(6 - $related->count())
                    ->get()
            );
        }

        return $related->unique('id')->take(6)->values();
    }
}
