<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookFile;
use App\Models\BookImage;
use App\Models\ContactMessage;
use App\Models\Person;
use App\Models\User;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        return view('admin.dashboard', [
            'bookCount' => Book::query()->count(),
            'publishedCount' => Book::query()->published()->count(),
            'featuredCount' => Book::query()->published()->featured()->count(),
            'draftCount' => Book::query()->where('status', 'draft')->count(),
            'deletedBookCount' => Book::onlyTrashed()->count(),
            'userCount' => User::query()->count(),
            'activeAdminCount' => User::query()->active()->admins()->count(),
            'authorCount' => Person::query()->count(),
            'fileCount' => BookFile::query()->count(),
            'imageCount' => BookImage::query()->count(),
            'unreadMessages' => ContactMessage::query()->unread()->count(),
            'archivedMessages' => ContactMessage::query()->archived()->count(),
        ]);
    }
}
