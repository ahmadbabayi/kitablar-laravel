<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Sitemap\SitemapGenerationException;
use App\Services\Sitemap\SitemapGenerator;
use App\Services\Sitemap\SitemapLockException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Operator-only maintenance utilities. Every tool is an explicit POST: none of
 * them runs automatically as a side effect of normal catalogue editing.
 */
class ToolsController extends Controller
{
    public function __construct(private readonly SitemapGenerator $sitemap)
    {
    }

    public function index(): View
    {
        return view('admin.tools.index', [
            'tools' => $this->tools(),
        ]);
    }

    /**
     * Write the static public/sitemap.xml from the current catalogue.
     */
    public function generateSitemap(): RedirectResponse
    {
        try {
            $result = $this->sitemap->generate();
        } catch (SitemapLockException $exception) {
            return redirect()
                ->route('admin.tools.index')
                ->withErrors(['tools' => $exception->getMessage()]);
        } catch (SitemapGenerationException $exception) {
            return redirect()
                ->route('admin.tools.index')
                ->withErrors([
                    'tools' => 'The sitemap could not be generated, so the previous public/sitemap.xml was left unchanged. '.$exception->getMessage(),
                ]);
        }

        return redirect()
            ->route('admin.tools.index')
            ->with('status', sprintf(
                'Sitemap generated: %d URLs written to public/sitemap.xml in %d ms.',
                $result->urlCount,
                $result->durationMs,
            ));
    }

    /**
     * Tool cards shown on the page. Adding a new tool means adding one entry
     * here; the view renders them generically.
     *
     * @return list<array{
     *     key: string,
     *     title: string,
     *     description: string,
     *     action: string,
     *     button: string,
     *     status: list<array{label: string, value: string}>,
     *     empty_status: ?string
     * }>
     */
    private function tools(): array
    {
        $status = $this->sitemap->status();

        return [
            [
                'key' => 'sitemap',
                'title' => 'Generate sitemap',
                'description' => 'Rebuilds public/sitemap.xml with the home, books, contact and OPDS guide pages plus every currently published book. It does not run automatically when books are created, edited or deleted.',
                'action' => route('admin.tools.sitemap.generate'),
                'button' => 'Generate sitemap',
                'status' => $status['exists'] ? [
                    ['label' => 'Last generated', 'value' => $status['generated_at']->format('Y-m-d H:i:s')],
                    ['label' => 'File size', 'value' => number_format($status['bytes']).' bytes'],
                ] : [],
                'empty_status' => 'Not generated yet',
            ],
        ];
    }
}
