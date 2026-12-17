<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Language;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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

        return view('home', [
            'recent' => $recent,
            'featured' => $featured,
            'languages' => $languages,
        ]);
    }
}
