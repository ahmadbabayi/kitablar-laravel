<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookFavorite;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    public function index(Request $request): View
    {
        $favorites = BookFavorite::query()
            ->where('user_id', $request->user()->id)
            ->with('book')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return view('account.favorites.index', ['favorites' => $favorites]);
    }

    public function store(Request $request, int $book): RedirectResponse
    {
        // Only public catalogue books may be favorited. Draft, pending,
        // rejected and removed submissions are not discoverable here.
        $record = Book::query()->published()->whereKey($book)->firstOrFail();

        BookFavorite::query()->firstOrCreate(
            [
                'user_id' => $request->user()->id,
                'book_id' => $record->id,
            ],
            ['created_at' => now()]
        );

        return back()->with('status', 'Book added to your favorites.');
    }

    public function destroy(Request $request, int $book): RedirectResponse
    {
        // Removal does not require the book to still be public, so members can
        // always clean up their own list after a book is unpublished.
        BookFavorite::query()
            ->where('user_id', $request->user()->id)
            ->where('book_id', $book)
            ->delete();

        return back()->with('status', 'Book removed from your favorites.');
    }
}
