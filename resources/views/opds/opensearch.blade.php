<?php echo '<?xml version="1.0" encoding="UTF-8"?>'."\n"; ?>
<OpenSearchDescription xmlns="http://a9.com/-/spec/opensearch/1.1/">
    <ShortName>Kitablar search</ShortName>
    <Description>Search the Kitablar catalogue by title, author or translator name.</Description>
    <InputEncoding>UTF-8</InputEncoding>
    <OutputEncoding>UTF-8</OutputEncoding>
    <Url type="application/atom+xml;profile=opds-catalog;kind=acquisition" template="{{ $searchTemplate }}"/>
</OpenSearchDescription>
