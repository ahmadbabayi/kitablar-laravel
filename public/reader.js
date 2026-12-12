/*
 * Kitablar EPUB reader bridge.
 *
 * This file runs inside a sandboxed (opaque-origin) iframe. It uses epub.js
 * to render the book into its own nested iframe and never inserts imported
 * book HTML into the application document. Book scripts are disabled and
 * each rendered document is sanitised and given a restrictive CSP.
 */
(function () {
    'use strict';

    var configElement = document.getElementById('reader-config');
    var viewer = document.getElementById('viewer');
    var statusElement = document.getElementById('reader-status');
    var errorElement = document.getElementById('reader-error');

    if (!configElement || !viewer || typeof window.ePub !== 'function') {
        showError();
        return;
    }

    var config;

    try {
        config = JSON.parse(configElement.textContent || '{}');
    } catch (error) {
        showError();
        return;
    }

    var direction = config.direction === 'rtl' ? 'rtl' : 'ltr';
    var rendition;
    var ready = false;
    var timeoutId = window.setTimeout(function () {
        if (!ready) {
            showError();
        }
    }, 20000);

    try {
        var book = window.ePub(config.epubUrl, {
            openAs: 'epub',
            allowScriptedContent: false,
            allowPopups: false
        });

        book.on('openFailed', showError);

        rendition = book.renderTo(viewer, {
            width: '100%',
            height: '100%',
            flow: 'paginated',
            manager: 'default',
            allowScriptedContent: false,
            allowPopups: false,
            defaultDirection: direction
        });

        rendition.on('displayError', showError);
        rendition.hooks.content.register(sanitizeContents);

        rendition.on('relocated', function (location) {
            var displayed = location && location.start && location.start.displayed;
            var page = displayed && displayed.page ? displayed.page : ((location && location.start && location.start.index) || 0) + 1;
            var total = displayed && displayed.total ? displayed.total : 0;

            postToParent({
                type: 'reader:location',
                page: page,
                total: total,
                atStart: !!(location && location.atStart),
                atEnd: !!(location && location.atEnd)
            });
        });

        rendition.display().then(function () {
            ready = true;
            window.clearTimeout(timeoutId);
            postToParent({ type: 'reader:ready' });
            statusElement.textContent = 'Book loaded';
        }).catch(showError);
    } catch (error) {
        showError();
    }

    window.addEventListener('message', function (event) {
        if (event.source !== window.parent || !event.data || typeof event.data !== 'object') {
            return;
        }

        if (!rendition) {
            return;
        }

        if (event.data.type === 'reader:prev') {
            rendition.prev().catch(function () {});
        } else if (event.data.type === 'reader:next') {
            rendition.next().catch(function () {});
        }
    });

    document.addEventListener('keydown', function (event) {
        if (!rendition || event.altKey || event.ctrlKey || event.metaKey) {
            return;
        }

        if (event.key === 'ArrowLeft') {
            event.preventDefault();
            (direction === 'rtl' ? rendition.next() : rendition.prev()).catch(function () {});
        } else if (event.key === 'ArrowRight') {
            event.preventDefault();
            (direction === 'rtl' ? rendition.prev() : rendition.next()).catch(function () {});
        }
    });

    function sanitizeContents(contents) {
        var doc = contents && contents.document;

        if (!doc) {
            return;
        }

        // Remove active content and anything that could load remote resources.
        doc.querySelectorAll('script, iframe, frame, object, embed, applet, form, base, link, audio, video, source, track').forEach(function (node) {
            node.remove();
        });

        doc.querySelectorAll('*').forEach(function (element) {
            Array.prototype.slice.call(element.attributes).forEach(function (attribute) {
                var name = attribute.name.toLowerCase();
                var value = String(attribute.value || '');

                if (name.indexOf('on') === 0) {
                    element.removeAttribute(attribute.name);
                    return;
                }

                if (name === 'src' || name === 'href' || name === 'xlink:href' || name === 'poster' || name === 'action') {
                    if (/^\s*(javascript|vbscript|data:text\/html)/i.test(value) || /^\s*(https?:)?\/\//i.test(value)) {
                        element.removeAttribute(attribute.name);
                    }
                }

                if (name === 'style' && /url\s*\(\s*['"]?\s*(https?:)?\/\//i.test(value)) {
                    element.removeAttribute(attribute.name);
                }
            });

            if (element.tagName && element.tagName.toLowerCase() === 'style' && /@import|url\s*\(\s*['"]?\s*(https?:)?\/\//i.test(element.textContent || '')) {
                element.remove();
            }
        });

        // Intercept links so the sandbox cannot navigate to a remote document.
        var contentWindow = contents.window;

        if (contentWindow) {
            contentWindow.addEventListener('click', function (event) {
                var link = event.target && event.target.closest ? event.target.closest('a') : null;

                if (link) {
                    var href = link.getAttribute('href') || '';

                    if (href.charAt(0) !== '#') {
                        event.preventDefault();
                    }
                }
            }, true);
        }

        var head = doc.head || doc.documentElement;

        if (head) {
            var meta = doc.createElement('meta');
            meta.setAttribute('http-equiv', 'Content-Security-Policy');
            meta.setAttribute('content', "default-src 'none'; img-src data: blob:; style-src 'unsafe-inline'; font-src data: blob:; media-src data: blob:; script-src 'none'; connect-src 'none'; form-action 'none'; base-uri 'none'");
            head.insertBefore(meta, head.firstChild);
        }
    }

    function postToParent(message) {
        if (window.parent && window.parent !== window) {
            window.parent.postMessage(message, '*');
        }
    }

    function showError() {
        ready = true;
        window.clearTimeout(timeoutId);

        if (errorElement) {
            errorElement.classList.add('visible');
        }

        if (viewer) {
            viewer.style.display = 'none';
        }

        if (statusElement) {
            statusElement.textContent = 'Reader unavailable';
        }

        postToParent({ type: 'reader:error' });
    }
})();
