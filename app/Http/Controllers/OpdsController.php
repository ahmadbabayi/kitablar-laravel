<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookFile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OpdsController extends Controller
{
    private const PER_PAGE = 50;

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

    public function index(Request $request): Response
    {
        $books = Book::query()
            ->published()
            ->whereHas('files', function ($files): void {
                $files->whereIn('format', BookFile::DOWNLOADABLE_FORMATS);
            })
            ->with(['language', 'authors', 'files'])
            ->orderBy('title')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->appends($request->query());

        $updated = $books->getCollection()
            ->max(fn (Book $book) => $book->updated_at)
            ?? now();

        $response = response()
            ->view('opds.feed', [
                'books' => $books,
                'updated' => $updated,
                'selfUrl' => $request->fullUrl(),
            ], 200)
            ->header('Content-Type', 'application/atom+xml;profile=opds-catalog;kind=acquisition; charset=UTF-8');

        return $response;
    }
}
