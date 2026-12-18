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
    <link rel="self" type="application/atom+xml;profile=opds-catalog;kind=navigation" href="{{ $selfUrl }}"/>
    <link rel="start" type="application/atom+xml;profile=opds-catalog;kind=navigation" href="{{ route('opds.index') }}"/>
    <link rel="search" type="application/opensearchdescription+xml" href="{{ route('opds.opensearch') }}"/>
    @foreach ($menu as $item)
        <entry>
            <id>{{ $item['href'] }}</id>
            <title>{{ $item['title'] }}</title>
            <updated>{{ $updated->toAtomString() }}</updated>
            <content type="text">{{ $item['description'] }}</content>
            <link
                rel="subsection"
                type="{{ $item['kind'] === 'acquisition' ? 'application/atom+xml;profile=opds-catalog;kind=acquisition' : 'application/atom+xml;profile=opds-catalog;kind=navigation' }}"
                href="{{ $item['href'] }}"
            />
        </entry>
    @endforeach
</feed>
