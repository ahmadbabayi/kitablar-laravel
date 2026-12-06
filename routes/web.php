<?php

use App\Http\Controllers\BookMediaController;
use App\Http\Controllers\CatalogController;
use Illuminate\Support\Facades\Route;

Route::get('/', [CatalogController::class, 'index'])->name('books.index');

Route::get('/books/{slug}/cover', [BookMediaController::class, 'cover'])
    ->name('books.cover');

Route::get('/books/{slug}/cover/thumbnail', [BookMediaController::class, 'coverThumbnail'])
    ->name('books.cover.thumbnail');

Route::get('/books/{slug}/files/{file}', [BookMediaController::class, 'download'])
    ->whereNumber('file')
    ->name('books.files.download');

Route::get('/books/{slug}', [CatalogController::class, 'show'])
    ->name('books.show');
