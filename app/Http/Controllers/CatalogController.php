<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Language;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    private const MAX_SEARCH_LENGTH = 100;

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

        $paginationQuery = [];

        if ($query !== '') {
            $paginationQuery['q'] = $query;
        }

        if ($selectedLanguageCode !== null) {
            $paginationQuery['lang'] = $selectedLanguageCode;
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

        return view('books.show', [
            'book' => $book,
        ]);
    }
}
