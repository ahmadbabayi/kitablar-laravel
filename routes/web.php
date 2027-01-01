<?php

use App\Http\Controllers\Account\FavoriteController as AccountFavoriteController;
use App\Http\Controllers\Account\SubmissionController as AccountSubmissionController;
use App\Http\Controllers\Admin\AuthorController;
use App\Http\Controllers\Admin\BookController as AdminBookController;
use App\Http\Controllers\Admin\CalibreImportController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FileController as AdminFileController;
use App\Http\Controllers\Admin\MessageController as AdminMessageController;
use App\Http\Controllers\AboutController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\SubmissionController as AdminSubmissionController;
use App\Http\Controllers\Admin\ToolsController as AdminToolsController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BookMediaController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\OpdsController;
use App\Http\Controllers\ReaderController;
use App\Http\Controllers\SitemapController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');

Route::get('/about', [AboutController::class, 'show'])->name('about');

Route::get('/books', [CatalogController::class, 'index'])->name('books.index');

Route::get('/contact', [ContactController::class, 'show'])->name('contact.show');

Route::get('/contact/captcha', [ContactController::class, 'captcha'])->name('contact.captcha');

Route::post('/contact/captcha/reload', [ContactController::class, 'reloadCaptcha'])
    ->middleware('throttle:contact-captcha')
    ->name('contact.captcha.reload');

Route::post('/contact', [ContactController::class, 'store'])
    ->middleware('throttle:contact')
    ->name('contact.store');

Route::get('/opds', [OpdsController::class, 'index'])->name('opds.index');

Route::get('/opds/books', [OpdsController::class, 'books'])->name('opds.books');

Route::get('/opds/formats', [OpdsController::class, 'formats'])->name('opds.formats');

Route::get('/opds/formats/{format}', [OpdsController::class, 'format'])
    ->where('format', 'pdf|epub|doc|txt|html')
    ->name('opds.format');

Route::get('/opds/languages/{language}', [OpdsController::class, 'language'])
    ->where('language', '[A-Za-z0-9_-]+')
    ->name('opds.language');

Route::get('/opds/search', [OpdsController::class, 'search'])->name('opds.search');

Route::get('/opds/opensearch', [OpdsController::class, 'opensearch'])->name('opds.opensearch');

Route::get('/opds-guide', [OpdsController::class, 'guide'])->name('opds.guide');

Route::get('/learn/azerbaijani', [LessonController::class, 'index'])->name('lessons.index');

Route::get('/learn/azerbaijani/{lesson}', [LessonController::class, 'show'])
    ->where('lesson', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->name('lessons.show');

Route::get('/books/{slug}/cover', [BookMediaController::class, 'cover'])
    ->name('books.cover');

Route::get('/books/{slug}/cover/thumbnail', [BookMediaController::class, 'coverThumbnail'])
    ->name('books.cover.thumbnail');

Route::get('/books/{slug}/files/{file}', [BookMediaController::class, 'download'])
    ->whereNumber('file')
    ->name('books.files.download');

Route::get('/books/{slug}/read/{file}', [ReaderController::class, 'show'])
    ->whereNumber('file')
    ->name('books.reader.show');

Route::get('/books/{slug}/read/{file}/frame', [ReaderController::class, 'frame'])
    ->whereNumber('file')
    ->name('books.reader.frame');

Route::get('/books/{slug}/read/{file}/content', [ReaderController::class, 'content'])
    ->whereNumber('file')
    ->middleware('signed')
    ->name('books.reader.content');

Route::get('/books/{slug}', [CatalogController::class, 'show'])
    ->name('books.show');

Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'store'])
    ->middleware('throttle:login')
    ->name('login.store');

Route::get('/register', [RegisterController::class, 'show'])
    ->middleware('guest')
    ->name('register');
Route::post('/register', [RegisterController::class, 'store'])
    ->middleware(['guest', 'throttle:register'])
    ->name('register.store');
Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::get('/account', [AccountController::class, 'show'])
    ->middleware('auth')
    ->name('account');
Route::post('/account/password', [AccountController::class, 'updatePassword'])
    ->middleware('auth')
    ->name('account.password');

Route::get('/account/submissions', [AccountSubmissionController::class, 'index'])
    ->middleware('auth')
    ->name('account.submissions.index');
Route::get('/account/submissions/create', [AccountSubmissionController::class, 'create'])
    ->middleware('auth')
    ->name('account.submissions.create');
Route::post('/account/submissions', [AccountSubmissionController::class, 'store'])
    ->middleware('auth')
    ->name('account.submissions.store');
Route::get('/account/submissions/{book}/edit', [AccountSubmissionController::class, 'edit'])
    ->whereNumber('book')
    ->middleware('auth')
    ->name('account.submissions.edit');
Route::put('/account/submissions/{book}', [AccountSubmissionController::class, 'update'])
    ->whereNumber('book')
    ->middleware('auth')
    ->name('account.submissions.update');
Route::delete('/account/submissions/{book}', [AccountSubmissionController::class, 'remove'])
    ->whereNumber('book')
    ->middleware('auth')
    ->name('account.submissions.remove');
Route::post('/account/submissions/{book}/files', [AccountSubmissionController::class, 'uploadFile'])
    ->whereNumber('book')
    ->middleware('auth')
    ->name('account.submissions.files.store');
Route::delete('/account/submissions/{book}/files/{file}', [AccountSubmissionController::class, 'deleteFile'])
    ->whereNumber('book')
    ->whereNumber('file')
    ->middleware('auth')
    ->name('account.submissions.files.destroy');

Route::get('/account/favorites', [AccountFavoriteController::class, 'index'])
    ->middleware('auth')
    ->name('account.favorites.index');
Route::post('/account/favorites/{book}', [AccountFavoriteController::class, 'store'])
    ->whereNumber('book')
    ->middleware('auth')
    ->name('account.favorites.store');
Route::delete('/account/favorites/{book}', [AccountFavoriteController::class, 'destroy'])
    ->whereNumber('book')
    ->middleware('auth')
    ->name('account.favorites.destroy');

Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])
    ->middleware('guest')
    ->name('password.request');
Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])
    ->middleware(['guest', 'throttle:password-email'])
    ->name('password.email');

Route::get('/reset-password/{token}', [PasswordResetController::class, 'show'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'store'])->name('password.store');

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function (): void {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

    Route::get('submissions', [AdminSubmissionController::class, 'index'])->name('submissions.index');
    Route::post('submissions/{book}/approve', [AdminSubmissionController::class, 'approve'])->whereNumber('book')->name('submissions.approve');
    Route::post('submissions/{book}/reject', [AdminSubmissionController::class, 'reject'])->whereNumber('book')->name('submissions.reject');
    Route::post('submissions/{book}/restore', [AdminSubmissionController::class, 'restore'])->whereNumber('book')->name('submissions.restore');

    Route::get('books', [AdminBookController::class, 'index'])->name('books.index');
    Route::get('books/create', [AdminBookController::class, 'create'])->name('books.create');
    Route::post('books', [AdminBookController::class, 'store'])->name('books.store');
    Route::get('books/{book:id}', [AdminBookController::class, 'show'])->whereNumber('book')->name('books.show');
    Route::get('books/{book:id}/edit', [AdminBookController::class, 'edit'])->whereNumber('book')->name('books.edit');
    Route::put('books/{book:id}', [AdminBookController::class, 'update'])->whereNumber('book')->name('books.update');
    Route::get('books/{book:id}/delete', [AdminBookController::class, 'confirmDelete'])->whereNumber('book')->name('books.delete');
    Route::delete('books/{book:id}', [AdminBookController::class, 'destroy'])->whereNumber('book')->name('books.destroy');
    Route::post('books/{book:id}/restore', [AdminBookController::class, 'restore'])->whereNumber('book')->name('books.restore');
    Route::post('books/{book:id}/publish', [AdminBookController::class, 'publish'])->whereNumber('book')->name('books.publish');
    Route::post('books/{book:id}/unpublish', [AdminBookController::class, 'unpublish'])->whereNumber('book')->name('books.unpublish');
    Route::post('books/{book:id}/feature', [AdminBookController::class, 'feature'])->whereNumber('book')->name('books.feature');
    Route::post('books/{book:id}/unfeature', [AdminBookController::class, 'unfeature'])->whereNumber('book')->name('books.unfeature');
    Route::post('books/{book:id}/telegram', [AdminBookController::class, 'sendToTelegram'])->whereNumber('book')->name('books.telegram.send');
    Route::get('books/{book:id}/files', [AdminBookController::class, 'files'])->whereNumber('book')->name('books.files.index');
    Route::get('books/{book:id}/files/create', [AdminBookController::class, 'createFile'])->whereNumber('book')->name('books.files.create');
    Route::post('books/{book:id}/files', [AdminBookController::class, 'storeFile'])->whereNumber('book')->name('books.files.store');
    Route::get('books/{book:id}/images/create', [AdminBookController::class, 'createImage'])->whereNumber('book')->name('books.images.create');
    Route::post('books/{book:id}/images', [AdminBookController::class, 'storeImage'])->whereNumber('book')->name('books.images.store');

    Route::get('authors', [AuthorController::class, 'index'])->name('authors.index');
    Route::get('authors/create', [AuthorController::class, 'create'])->name('authors.create');
    Route::post('authors', [AuthorController::class, 'store'])->name('authors.store');
    Route::get('authors/{author}/edit', [AuthorController::class, 'edit'])->whereNumber('author')->name('authors.edit');
    Route::get('authors/{author}/books', [AuthorController::class, 'books'])->whereNumber('author')->name('authors.books');
    Route::put('authors/{author}', [AuthorController::class, 'update'])->whereNumber('author')->name('authors.update');
    Route::get('authors/{author}/delete', [AuthorController::class, 'confirmDelete'])->whereNumber('author')->name('authors.delete');
    Route::delete('authors/{author}', [AuthorController::class, 'destroy'])->whereNumber('author')->name('authors.destroy');

    Route::get('calibre-import', [CalibreImportController::class, 'index'])->name('calibre-import.index');
    Route::get('calibre-import/preview', [CalibreImportController::class, 'index'])->name('calibre-import.preview');
    Route::post('calibre-import', [CalibreImportController::class, 'import'])->name('calibre-import.import');
    Route::post('calibre-import/import', [CalibreImportController::class, 'import'])->name('calibre-import.store');

    Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
    Route::get('users/create', [AdminUserController::class, 'create'])->name('users.create');
    Route::post('users', [AdminUserController::class, 'store'])->name('users.store');
    Route::get('users/{user}', [AdminUserController::class, 'show'])->whereNumber('user')->name('users.show');
    Route::get('users/{user}/edit', [AdminUserController::class, 'edit'])->whereNumber('user')->name('users.edit');
    Route::put('users/{user}', [AdminUserController::class, 'update'])->whereNumber('user')->name('users.update');
    Route::get('users/{user}/delete', [AdminUserController::class, 'confirmDelete'])->whereNumber('user')->name('users.delete');
    Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->whereNumber('user')->name('users.destroy');
    Route::post('users/{user}/restore', [AdminUserController::class, 'restore'])->whereNumber('user')->name('users.restore');
    Route::post('users/{user}/deactivate', [AdminUserController::class, 'deactivate'])->whereNumber('user')->name('users.deactivate');
    Route::post('users/{user}/reactivate', [AdminUserController::class, 'reactivate'])->whereNumber('user')->name('users.reactivate');
    Route::post('users/{user}/password', [AdminUserController::class, 'sendPasswordReset'])->whereNumber('user')->name('users.password');

    Route::get('files', [AdminFileController::class, 'index'])->name('files.index');
    Route::get('files/create', [AdminFileController::class, 'create'])->name('files.create');
    Route::post('files', [AdminFileController::class, 'store'])->name('files.store');
    Route::get('files/{kind}/{id}', [AdminFileController::class, 'show'])->where('kind', 'file|cover|gallery|thumbnail')->whereNumber('id')->name('files.show');
    Route::get('files/{kind}/{id}/edit', [AdminFileController::class, 'edit'])->where('kind', 'file|cover|gallery|thumbnail')->whereNumber('id')->name('files.edit');
    Route::put('files/{kind}/{id}', [AdminFileController::class, 'update'])->where('kind', 'file|cover|gallery|thumbnail')->whereNumber('id')->name('files.update');
    Route::get('files/{kind}/{id}/delete', [AdminFileController::class, 'confirmDelete'])->where('kind', 'file|cover|gallery|thumbnail')->whereNumber('id')->name('files.delete');
    Route::delete('files/{kind}/{id}', [AdminFileController::class, 'destroy'])->where('kind', 'file|cover|gallery|thumbnail')->whereNumber('id')->name('files.destroy');
    Route::post('files/{kind}/{id}/replace', [AdminFileController::class, 'replace'])->where('kind', 'file|cover|gallery|thumbnail')->whereNumber('id')->name('files.replace');
    Route::get('files/{kind}/{id}/preview', [AdminFileController::class, 'preview'])->where('kind', 'file|cover|gallery|thumbnail')->whereNumber('id')->name('files.preview');
    Route::get('files/{kind}/{id}/download', [AdminFileController::class, 'download'])->where('kind', 'file|cover|gallery|thumbnail')->whereNumber('id')->name('files.download');

    Route::get('tools', [AdminToolsController::class, 'index'])->name('tools.index');
    Route::post('tools/sitemap', [AdminToolsController::class, 'generateSitemap'])
        ->middleware('throttle:sitemap')
        ->name('tools.sitemap.generate');

    Route::get('messages', [AdminMessageController::class, 'index'])->name('messages.index');
    Route::get('messages/{message}', [AdminMessageController::class, 'show'])->whereNumber('message')->name('messages.show');
    Route::post('messages/{message}/read', [AdminMessageController::class, 'markRead'])->whereNumber('message')->name('messages.read');
    Route::post('messages/{message}/unread', [AdminMessageController::class, 'markUnread'])->whereNumber('message')->name('messages.unread');
    Route::post('messages/{message}/note', [AdminMessageController::class, 'note'])->whereNumber('message')->name('messages.note');
    Route::post('messages/{message}/archive', [AdminMessageController::class, 'archive'])->whereNumber('message')->name('messages.archive');
    Route::post('messages/{message}/restore', [AdminMessageController::class, 'restore'])->whereNumber('message')->name('messages.restore');
    Route::get('messages/{message}/delete', [AdminMessageController::class, 'confirmDelete'])->whereNumber('message')->name('messages.delete');
    Route::delete('messages/{message}', [AdminMessageController::class, 'destroy'])->whereNumber('message')->name('messages.destroy');
});
