<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Calibre\CalibreImportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CalibreImportController extends Controller
{
    public function __construct(private readonly CalibreImportService $importer)
    {
    }

    public function index(): View
    {
        return view('admin.calibre-import.index', [
            'preview' => $this->importer->preview(),
            'result' => session('calibre_import_result'),
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'preview_token' => ['required', 'string'],
        ]);

        $result = $this->importer->import(
            (int) $request->user()->id,
            (string) $request->input('preview_token')
        );

        if ($result['error'] !== null) {
            return redirect()
                ->route('admin.calibre-import.index')
                ->withErrors(['calibre' => $result['error']]);
        }

        $imported = count($result['imported']);
        $skipped = count($result['skipped']);
        $failed = count($result['failed']);

        $message = "Calibre import finished: {$imported} published, {$skipped} skipped, {$failed} failed.";

        return redirect()
            ->route('admin.calibre-import.index')
            ->with('status', $message)
            ->with('calibre_import_result', $result);
    }
}
