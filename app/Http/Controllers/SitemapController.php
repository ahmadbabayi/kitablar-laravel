<?php

namespace App\Http\Controllers;

use App\Services\Sitemap\SitemapGenerator;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __construct(private readonly SitemapGenerator $sitemap)
    {
    }

    /**
     * Dynamic fallback for GET /sitemap.xml. It reuses the exact same URL
     * builder as the static file, so both always agree. When the static
     * public/sitemap.xml exists the web server serves it directly and this
     * route is never reached.
     */
    public function index(): Response
    {
        return response($this->sitemap->xml(), 200, ['Content-Type' => 'application/xml']);
    }
}
