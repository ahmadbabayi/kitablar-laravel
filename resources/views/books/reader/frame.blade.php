<!DOCTYPE html>
<html lang="{{ $book->htmlLang() }}" dir="{{ $book->direction() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="color-scheme" content="light dark">
    <title>{{ $book->title }}</title>
    <style>
        :root { color-scheme: light dark; }
        html, body { margin: 0; height: 100%; background: #fafaf9; color: #1c1917; font-family: ui-sans-serif, system-ui, sans-serif; }
        #viewer { height: 100%; }
        #reader-status { position: absolute; inset-inline-start: -9999px; }
        #reader-error { display: none; padding: 1.5rem; font-size: 0.95rem; }
        #reader-error.visible { display: block; }
        @media (prefers-color-scheme: dark) {
            html, body { background: #0c0a09; color: #f5f5f4; }
        }
    </style>
</head>
<body>
    <div id="viewer" aria-label="Book content">
        <iframe
            id="reader-chapter"
            title="Book chapter"
            sandbox=""
            referrerpolicy="no-referrer"
            style="width: 100%; height: 100%; border: 0; background: transparent;"
        ></iframe>
    </div>
    <p id="reader-status" aria-live="polite"></p>
    <div id="reader-error" role="alert">
        <p>This EPUB could not be opened in the browser.</p>
        <p><a href="{{ $downloadUrl }}">Download the EPUB instead</a>.</p>
    </div>

    <script type="application/json" id="reader-config">{!! json_encode([
        'epubUrl' => $epubUrl,
        'direction' => $book->direction(),
        'title' => $book->title,
        'downloadUrl' => $downloadUrl,
        'fontDataUrl' => $fontDataUrl ?? null,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

    <script src="{{ asset('vendor/jszip.min.js') }}"></script>
    <script src="{{ asset('vendor/epub.min.js') }}"></script>
    <script src="{{ asset('reader.js') }}"></script>
</body>
</html>
