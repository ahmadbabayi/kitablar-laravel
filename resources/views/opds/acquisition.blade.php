<?php echo '<?xml version="1.0" encoding="UTF-8"?>'."\n"; ?>
<feed xmlns="http://www.w3.org/2005/Atom"
      xmlns:opds="http://opds-spec.org/2010/catalog"
      xmlns:dc="http://purl.org/dc/terms/"
      xmlns:os="http://a9.com/-/spec/opensearch/1.1/">
    <id>{{ $feedId }}</id>
    <title>{{ $title }}</title>
    <updated>{{ $updated->toAtomString() }}</updated>
    <author>
        <name>Kitablar</name>
    </author>
    <link rel="self" type="application/atom+xml;profile=opds-catalog;kind=acquisition" href="{{ $selfUrl }}"/>
    <link rel="start" type="application/atom+xml;profile=opds-catalog;kind=navigation" href="{{ route('opds.index') }}"/>
    <link rel="search" type="application/opensearchdescription+xml" href="{{ route('opds.opensearch') }}"/>
    <link rel="first" type="application/atom+xml;profile=opds-catalog;kind=acquisition" href="{{ $books->url(1) }}"/>
    <link rel="last" type="application/atom+xml;profile=opds-catalog;kind=acquisition" href="{{ $books->url($books->lastPage()) }}"/>
    @if ($books->previousPageUrl())
        <link rel="previous" type="application/atom+xml;profile=opds-catalog;kind=acquisition" href="{{ $books->previousPageUrl() }}"/>
    @endif
    @if ($books->nextPageUrl())
        <link rel="next" type="application/atom+xml;profile=opds-catalog;kind=acquisition" href="{{ $books->nextPageUrl() }}"/>
    @endif
    <os:totalResults>{{ $books->total() }}</os:totalResults>
    <os:itemsPerPage>{{ $books->perPage() }}</os:itemsPerPage>
    <os:startIndex>{{ $books->firstItem() ?? 0 }}</os:startIndex>
    @foreach ($books as $book)
        @php
            $updatedAt = $book->updated_at ?? $book->created_at ?? now();
            $cover = $artwork[$book->id] ?? ['image' => null, 'thumbnail' => null];
        @endphp
        <entry>
            <id>{{ route('books.show', $book->slug) }}</id>
            <title>{{ $book->title }}</title>
            <updated>{{ $updatedAt->toAtomString() }}</updated>
            @foreach ($book->authors as $author)
                <author>
                    <name>{{ $author->name }}</name>
                </author>
            @endforeach
            @if ($book->language)
                <dc:language>{{ $book->language->code }}</dc:language>
            @endif
            @if ($book->description)
                <summary type="text">{{ $book->description }}</summary>
            @endif
            <link rel="alternate" type="text/html" href="{{ route('books.show', $book->slug) }}"/>
            @if ($cover['image'])
                <link
                    rel="http://opds-spec.org/image"
                    type="{{ $cover['image'] }}"
                    href="{{ route('books.cover', $book->slug) }}"
                />
            @endif
            @if ($cover['thumbnail'])
                <link
                    rel="http://opds-spec.org/image/thumbnail"
                    type="{{ $cover['thumbnail'] }}"
                    href="{{ route('books.cover.thumbnail', $book->slug) }}"
                />
            @endif
            @foreach ($book->files as $file)
                @if ($file->isDownloadable() && ($formatFilter === null || strtolower($file->format) === $formatFilter))
                    <link
                        rel="http://opds-spec.org/acquisition"
                        type="{{ \App\Models\BookFile::DOWNLOAD_MIME_TYPES[strtolower($file->format)] ?? 'application/octet-stream' }}"
                        href="{{ route('books.files.download', [$book->slug, $file->id]) }}"
                    />
                @endif
            @endforeach
        </entry>
    @endforeach
</feed>
