<?php

declare(strict_types=1);

/*
 * Ordered manifest for the Azerbaijani Turkish lesson series.
 *
 * The array order is the original blog reading order: oldest first, preserving
 * the blog's own order for posts published on the same day. The lesson index
 * and the previous/next navigation follow this order, so keep it.
 *
 * Each entry pairs one Markdown file in this directory with its metadata:
 *   slug         stable, ASCII URL segment used by /learn/azerbaijani/{slug}
 *   title        original Persian post title
 *   published_at original publication timestamp from the source blog (ISO 8601)
 *   source_url   canonical URL of the original full post
 *
 * To edit a lesson, change its Markdown file. To add a lesson, drop a new
 * Markdown file in this directory and add an entry here in the right position.
 */
return [
    [
        'slug' => 'mugaddime',
        'title' => 'مقدمه یادگیری ترکی آذربایجانی',
        'published_at' => '2024-11-20T22:28+03:30',
        'source_url' => 'https://torkiaz.blogix.ir/post/2/مقدمه-یادگیری-ترکی-آذربایجانی',
    ],
    [
        'slug' => 'istilahlar',
        'title' => 'یادگیری بعضی اصطلاحها',
        'published_at' => '2024-11-20T23:09+03:30',
        'source_url' => 'https://torkiaz.blogix.ir/post/3/یادگیری-بعضی-اصطلاحها',
    ],
    [
        'slug' => 'vahidler',
        'title' => 'واحدهای زبانی',
        'published_at' => '2024-11-20T23:27+03:30',
        'source_url' => 'https://torkiaz.blogix.ir/post/4/واحدهای-زبانی',
    ],
    [
        'slug' => 'fonetika',
        'title' => 'آواشناسی (Fonetika)',
        'published_at' => '2024-11-21T00:03+03:30',
        'source_url' => 'https://torkiaz.blogix.ir/post/5/آواشناسی-Fonetika',
    ],
    [
        'slug' => 'leksika',
        'title' => 'واژگان (Leksika)',
        'published_at' => '2024-11-21T20:41+03:30',
        'source_url' => 'https://torkiaz.blogix.ir/post/6/واژگان-Leksika',
    ],
    [
        'slug' => 'morfologiya-1',
        'title' => 'صرف (Morfologiya)',
        'published_at' => '2024-11-21T23:40+03:30',
        'source_url' => 'https://torkiaz.blogix.ir/post/7/صرف-Morfologiya',
    ],
    [
        'slug' => 'morfologiya-2',
        'title' => 'صرف (Morfologiya)',
        'published_at' => '2024-11-22T00:59+03:30',
        'source_url' => 'https://torkiaz.blogix.ir/post/8/صرف-Morfologiya',
    ],
    [
        'slug' => 'sintaksis',
        'title' => 'نحو(Sintaksis)',
        'published_at' => '2024-11-23T23:53+03:30',
        'source_url' => 'https://torkiaz.blogix.ir/post/9/نحو-Sintaksis',
    ],
    [
        'slug' => 'menbeler',
        'title' => 'مراجع و منابع زبان ترکی آذربایجانی',
        'published_at' => '2024-11-24T23:35+03:30',
        'source_url' => 'https://torkiaz.blogix.ir/post/10/مراجع-و-منابع-زبان-ترکی-آذربایجانی',
    ],
];
