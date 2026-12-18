<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookFile;
use App\Models\Language;
use App\Services\Opds\ArtworkResolver;
use DateTimeInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class OpdsController extends Controller
{
    private const PER_PAGE = 50;

    private const MAX_SEARCH_LENGTH = 100;

    private const ACQUISITION_TYPE = 'application/atom+xml;profile=opds-catalog;kind=acquisition';

    private const NAVIGATION_TYPE = 'application/atom+xml;profile=opds-catalog;kind=navigation';

    public function __construct(private readonly ArtworkResolver $artwork)
    {
    }

    /**
     * Human-readable guide for readers who want to add the feed to a
     * compatible reading app. Kept separate from the machine-readable feed.
     */
    public function guide(): View
    {
        return view('opds.guide', [
            'feedUrl' => route('opds.index'),
        ]);
    }

    /**
     * OPDS 1.2 Navigation Feed: the catalogue root. Languages are listed
     * directly so a client can pick one without an extra submenu.
     */
    public function index(Request $request): Response
    {
        $updated = now();

        $menu = [
            [
                'title' => 'All Books',
                'description' => 'Every published book with a downloadable file.',
                'href' => route('opds.books'),
                'kind' => 'acquisition',
            ],
        ];

        foreach ($this->languagesWithEligibleBooks() as $language) {
            $menu[] = [
                'title' => $language->label,
                'description' => 'Books available in '.$language->label.'.',
                'href' => route('opds.language', $language->code),
                'kind' => 'acquisition',
            ];
        }

        $menu[] = [
            'title' => 'File Formats',
            'description' => 'Browse the catalogue by download format.',
            'href' => route('opds.formats'),
            'kind' => 'navigation',
        ];

        return $this->navigationResponse($request, url('/opds'), 'Kitablar catalogue', $menu, $updated);
    }

    /**
     * Navigation Feed listing one entry per downloadable format that is
     * actually present in the public catalogue.
     */
    public function formats(Request $request): Response
    {
        $updated = now();
        $menu = [];

        foreach ($this->availableFormats() as $format) {
            $menu[] = [
                'title' => strtoupper($format),
                'description' => strtoupper($format).' books with a downloadable file.',
                'href' => route('opds.format', $format),
                'kind' => 'acquisition',
            ];
        }

        return $this->navigationResponse($request, route('opds.formats'), 'File formats', $menu, $updated);
    }

    /**
     * Acquisition Feed for the whole public catalogue.
     */
    public function books(Request $request): Response
    {
        $books = $this->eligibleBooks()
            ->with(['language', 'authors', 'files', 'cover'])
            ->orderBy('title')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->appends($request->query());

        return $this->acquisitionResponse($request, $books, route('opds.books'), 'All Books');
    }

    /**
     * Acquisition Feed for a single language.
     */
    public function language(Request $request, string $language): Response
    {
        $record = Language::query()->where('code', $language)->firstOrFail();

        $books = $this->eligibleBooks()
            ->where('language_id', $record->id)
            ->with(['language', 'authors', 'files', 'cover'])
            ->orderBy('title')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->appends($request->query());

        return $this->acquisitionResponse(
            $request,
            $books,
            route('opds.language', $record->code),
            'Books in '.$record->label
        );
    }

    /**
     * Acquisition Feed for a single download format. Each matching book is
     * listed once and only links for the requested format are advertised.
     */
    public function format(Request $request, string $format): Response
    {
        $format = strtolower($format);

        $books = $this->eligibleBooks()
            ->withDownloadableFormat($format)
            ->with(['language', 'authors', 'files', 'cover'])
            ->orderBy('title')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->appends($request->query());

        return $this->acquisitionResponse(
            $request,
            $books,
            route('opds.format', $format),
            strtoupper($format).' books',
            $format
        );
    }

    /**
     * Acquisition Feed for a catalogue search driven by OpenSearch.
     */
    public function search(Request $request): Response
    {
        $rawQuery = $request->query('q');
        $query = '';

        if (is_string($rawQuery)) {
            $candidate = trim($rawQuery);

            if (mb_check_encoding($candidate, 'UTF-8') && mb_strlen($candidate) <= self::MAX_SEARCH_LENGTH) {
                $query = $candidate;
            }
        }

        $books = $this->eligibleBooks()
            ->with(['language', 'authors', 'files', 'cover'])
            ->when($query !== '', fn (Builder $builder) => $builder->search($query))
            ->orderBy('title')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->appends($query !== '' ? ['q' => $rawQuery] : []);

        return $this->acquisitionResponse(
            $request,
            $books,
            route('opds.search'),
            $query !== '' ? 'Search: '.$query : 'All Books'
        );
    }

    /**
     * OpenSearch 1.1 description document advertising the catalog search.
     */
    public function opensearch(): Response
    {
        $template = route('opds.search').'?q={searchTerms}';

        return response()
            ->view('opds.opensearch', ['searchTemplate' => $template], 200)
            ->header('Content-Type', 'application/opensearchdescription+xml; charset=UTF-8');
    }

    /**
     * Public catalogue records that have at least one downloadable file.
     */
    private function eligibleBooks(): Builder
    {
        return Book::query()
            ->published()
            ->whereHas('files', fn (Builder $files) => $this->withDownloadableFormatConstraint($files));
    }

    /**
     * Languages that have at least one eligible public book, in a stable
     * label-then-code order that matches the web catalogue.
     */
    private function languagesWithEligibleBooks(): Collection
    {
        return Language::query()
            ->whereHas('books', function (Builder $books): void {
                $books->published()
                    ->whereHas('files', fn (Builder $files) => $this->withDownloadableFormatConstraint($files));
            })
            ->orderBy('label')
            ->orderBy('code')
            ->get();
    }

    /**
     * Downloadable formats present in the public catalogue, in the canonical
     * order declared by BookFile.
     *
     * @return list<string>
     */
    private function availableFormats(): array
    {
        $available = BookFile::query()
            ->select('format')
            ->whereHas('book', fn (Builder $books) => $books->published())
            ->whereIn(DB::raw('lower(format)'), BookFile::DOWNLOADABLE_FORMATS)
            ->distinct()
            ->pluck('format')
            ->map(fn (string $format): string => strtolower($format))
            ->unique()
            ->values()
            ->all();

        return array_values(array_intersect(BookFile::DOWNLOADABLE_FORMATS, $available));
    }

    private function withDownloadableFormatConstraint(Builder $files): void
    {
        $files->whereIn(DB::raw('lower(format)'), BookFile::DOWNLOADABLE_FORMATS);
    }

    /**
     * @param  list<array{title: string, description: string, href: string, kind: string}>  $menu
     */
    private function navigationResponse(Request $request, string $feedId, string $title, array $menu, DateTimeInterface $updated): Response
    {
        return response()
            ->view('opds.navigation', [
                'feedId' => $feedId,
                'title' => $title,
                'menu' => $menu,
                'updated' => $updated,
                'selfUrl' => $request->fullUrl(),
            ], 200)
            ->header('Content-Type', self::NAVIGATION_TYPE.'; charset=UTF-8');
    }

    private function acquisitionResponse(
        Request $request,
        LengthAwarePaginator $books,
        string $feedId,
        string $title,
        ?string $formatFilter = null
    ): Response {
        $updated = $books->getCollection()->max(fn (Book $book) => $book->updated_at) ?? now();

        $artwork = [];

        foreach ($books->getCollection() as $book) {
            $artwork[$book->id] = $this->artwork->forBook($book);
        }

        return response()
            ->view('opds.acquisition', [
                'books' => $books,
                'feedId' => $feedId,
                'title' => $title,
                'updated' => $updated,
                'artwork' => $artwork,
                'formatFilter' => $formatFilter,
                'selfUrl' => $request->fullUrl(),
            ], 200)
            ->header('Content-Type', self::ACQUISITION_TYPE.'; charset=UTF-8');
    }
}
