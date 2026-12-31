<?php

namespace App\Http\Controllers;

use App\Models\Book;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /**
     * Canonical public origin. The site is always served from this host, so the
     * sitemap stays on production URLs even when APP_URL points at a local
     * development address.
     */
    private const BASE_URL = 'https://kitablar.com';

    public function index(): Response
    {
        $generatedAt = now()->toAtomString();

        $urls = [
            ['loc' => self::BASE_URL.'/', 'lastmod' => $generatedAt],
            ['loc' => self::BASE_URL.'/books', 'lastmod' => $generatedAt],
            ['loc' => self::BASE_URL.'/contact', 'lastmod' => $generatedAt],
            ['loc' => self::BASE_URL.'/opds-guide', 'lastmod' => $generatedAt],
        ];

        foreach (Book::query()->published()->select(['id', 'slug', 'updated_at'])->orderBy('id')->cursor() as $book) {
            $urls[] = [
                'loc' => self::BASE_URL.'/books/'.rawurlencode($book->slug),
                'lastmod' => ($book->updated_at ?? now())->toAtomString(),
            ];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($urls as $url) {
            $xml .= '  <url>'."\n";
            $xml .= '    <loc>'.htmlspecialchars($url['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>'."\n";
            $xml .= '    <lastmod>'.htmlspecialchars($url['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</lastmod>'."\n";
            $xml .= '  </url>'."\n";
        }

        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}
