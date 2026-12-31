<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Language;
use App\Models\Person;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class HomeController extends Controller
{
    /**
     * Query parameters that belonged to the legacy root catalogue. When any
     * are present on the root URL, the request is sent to the canonical
     * catalogue instead of showing the homepage.
     */
    private const LEGACY_CATALOGUE_PARAMETERS = ['q', 'lang', 'format', 'page'];

    public function index(Request $request): View|RedirectResponse
    {
        $legacy = array_intersect(self::LEGACY_CATALOGUE_PARAMETERS, array_keys($request->query()));

        if ($legacy !== []) {
            $parameters = [];

            foreach ($legacy as $key) {
                $parameters[$key] = $request->query($key);
            }

            $url = route('books.index');

            if ($parameters !== []) {
                $parameters = array_map(
                    fn ($value) => $value === null ? '' : $value,
                    $parameters
                );

                $url .= '?'.http_build_query($parameters);
            }

            return redirect()->to($url);
        }

        $recent = Book::query()
            ->published()
            ->with(['language', 'authors', 'cover', 'files'])
            ->recentlyUpdated()
            ->limit(6)
            ->get();

        $featured = Book::query()
            ->published()
            ->featured()
            ->with(['language', 'authors', 'cover', 'files'])
            ->recentlyUpdated()
            ->limit(6)
            ->get();

        // Reuse the same language list and order the catalogue filter offers,
        // so the homepage links open the existing language filter.
        $languages = Language::query()
            ->orderBy('label')
            ->orderBy('code')
            ->get();

        // The aggregate counts and the suggestion terms are the only heavier
        // homepage queries. Cache them briefly so visitors do not pay for
        // them on every request.
        $statistics = Cache::remember('home.statistics', now()->addHours(6), function (): array {
            return [
                'books' => Book::query()->published()->count(),
                'authors' => Person::query()
                    ->whereHas('books', fn (Builder $books) => $books->published()->where('book_person.role', 'author'))
                    ->count(),
            ];
        });

        $suggestions = Cache::remember('home.search-suggestions', now()->addHours(6), function () {
            $authors = Person::query()
                ->whereHas('books', fn (Builder $books) => $books->published()->where('book_person.role', 'author'))
                ->withCount(['books as published_author_books_count' => function (Builder $books): void {
                    $books->published()->where('book_person.role', 'author');
                }])
                ->orderByDesc('published_author_books_count')
                ->orderBy('name')
                ->limit(4)
                ->pluck('name');

            $titles = Book::query()
                ->published()
                ->orderByDesc('view_count')
                ->orderByDesc('id')
                ->limit(3)
                ->pluck('title');

            return $authors->merge($titles)->unique()->values();
        });

        // Short, de-duplicated language names for the hero statistics line
        // (the two Azerbaijani script variants collapse to "Azerbaijani").
        $languageNames = $languages
            ->map(fn (Language $language) => trim(preg_split('/\s*\(/', $language->label)[0]))
            ->unique()
            ->values();

        return view('home', [
            'recent' => $recent,
            'featured' => $featured,
            'languages' => $languages,
            'languageNames' => $languageNames,
            'statistics' => $statistics,
            'suggestions' => $suggestions,
        ]);
    }
}
