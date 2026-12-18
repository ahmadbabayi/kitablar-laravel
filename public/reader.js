/*
 * Kitablar EPUB reader bridge.
 *
 * This file runs inside a sandboxed (opaque-origin) iframe. The outer frame
 * must never reach into a nested document, so epub.js is used only to open
 * the archive and load chapters. Each chapter is sanitised here, before it is
 * inserted into a separate sandboxed chapter iframe via srcdoc. Navigation is
 * managed by this reader, and relative resources are resolved to controlled
 * data: URLs from the EPUB archive.
 */
(function () {
    'use strict';

    var configElement = document.getElementById('reader-config');
    var viewer = document.getElementById('viewer');
    var chapterFrame = document.getElementById('reader-chapter');
    var statusElement = document.getElementById('reader-status');
    var errorElement = document.getElementById('reader-error');

    if (!configElement || !viewer || !chapterFrame || typeof window.ePub !== 'function') {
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
    var language = document.documentElement.lang || 'en';
    var book;
    var sections = [];
    var requestedIndex = 0;
    var currentIndex = -1;
    var renderToken = 0;
    var pendingLocation = false;
    var ready = false;
    var timeoutId = window.setTimeout(function () {
        if (!ready && statusElement) {
            statusElement.textContent = 'Still loading…';
        }
    }, 20000);

    var chapterCsp = "default-src 'none'; img-src data:; style-src 'unsafe-inline'; "
        + "font-src data:; media-src data:; script-src 'none'; connect-src 'none'; "
        + "form-action 'none'; base-uri 'none'; frame-src 'none'";

    // The bundled, self-hosted Vazirmatn is handed to the reader as a data: URL
    // because the opaque-origin chapter iframe cannot load the site's font
    // endpoint. Its Arabic-script unicode-range matches the UI copy, so Latin
    // text, ASCII digits, punctuation and emoji fall through to the serif stack
    // below. The font-src data: directive in chapterCsp already permits this.
    var fontDataUrl = typeof config.fontDataUrl === 'string' ? config.fontDataUrl : '';
    var fontFace = fontDataUrl === '' ? '' : '@font-face{font-family:"Vazirmatn";'
        + 'src:url("' + fontDataUrl + '") format("woff2");'
        + 'font-weight:100 900;font-style:normal;font-display:swap;'
        + 'unicode-range:U+0600-06FF,U+0750-077F,U+08A0-08FF,U+FB50-FDFF,U+FE70-FEFF,U+200C-200D;}';
    var readerCss = fontFace
        + 'html{color-scheme:light dark;}'
        + 'body{margin:0;padding:1.5rem;font-size:20px;line-height:1.8;background:transparent;color:#1c1917;'
        + 'font-family:"Vazirmatn",ui-serif,Georgia,serif;overflow-wrap:break-word;}'
        + 'img,svg{max-width:100%;height:auto;}'
        + '@media (prefers-color-scheme:dark){body{color:#f5f5f4;}}';

    // Keep the reader chrome's own document consistent with the chapter typography.
    if (fontDataUrl !== '') {
        var chromeStyle = document.createElement('style');
        chromeStyle.textContent = fontFace + 'body{font-family:"Vazirmatn",ui-sans-serif,system-ui,sans-serif;}';
        document.head.appendChild(chromeStyle);
    }

    try {
        book = window.ePub(config.epubUrl, {
            openAs: 'epub',
            replacements: 'base64',
            allowScriptedContent: false,
            allowPopups: false
        });

        book.on('openFailed', showError);

        book.opened.then(function () {
            book.spine.each(function (section) {
                if (section.linear) {
                    sections.push(section);
                }
            });

            if (!sections.length) {
                book.spine.each(function (section) {
                    sections.push(section);
                });
            }

            if (!sections.length) {
                showError();
                return;
            }

            chapterFrame.addEventListener('load', onChapterLoad);
            display(0);
        }).catch(showError);
    } catch (error) {
        showError();
    }

    window.addEventListener('message', function (event) {
        if (event.source !== window.parent || !event.data || typeof event.data !== 'object') {
            return;
        }

        if (event.data.type === 'reader:prev') {
            go(-1);
        } else if (event.data.type === 'reader:next') {
            go(1);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.altKey || event.ctrlKey || event.metaKey) {
            return;
        }

        if (event.key === 'ArrowLeft') {
            event.preventDefault();
            go(direction === 'rtl' ? 1 : -1);
        } else if (event.key === 'ArrowRight') {
            event.preventDefault();
            go(direction === 'rtl' ? -1 : 1);
        }
    });

    function go(delta) {
        var next = requestedIndex + delta;

        if (next < 0 || next >= sections.length) {
            return;
        }

        display(next);
    }

    function display(index) {
        if (!sections.length || index < 0 || index >= sections.length) {
            return;
        }

        requestedIndex = index;

        var section = sections[index];
        var token = ++renderToken;

        loadChapterMarkup(section).then(function (markup) {
            if (token !== renderToken) {
                return;
            }

            currentIndex = index;
            pendingLocation = true;
            chapterFrame.srcdoc = buildChapterDocument(markup);
        }).catch(function () {
            if (token === renderToken) {
                showError();
            }
        });
    }

    function loadChapterMarkup(section) {
        if (book.archived && book.archive && typeof book.archive.getText === 'function') {
            return Promise.resolve(book.archive.getText(section.url)).then(function (markup) {
                if (typeof markup !== 'string' || markup === '') {
                    throw new Error('Empty chapter');
                }

                return book.resources.substitute(markup, section.url);
            });
        }

        return section.render(book.load.bind(book));
    }

    function onChapterLoad() {
        if (!pendingLocation) {
            return;
        }

        pendingLocation = false;

        if (!ready) {
            ready = true;
            window.clearTimeout(timeoutId);
            postToParent({ type: 'reader:ready' });
            statusElement.textContent = 'Book loaded';
        }

        postToParent({
            type: 'reader:location',
            page: currentIndex + 1,
            total: sections.length,
            atStart: currentIndex <= 0,
            atEnd: currentIndex >= sections.length - 1
        });
    }

    function buildChapterDocument(markup) {
        var parsed;

        try {
            parsed = new DOMParser().parseFromString(String(markup || ''), 'text/html');
        } catch (error) {
            parsed = null;
        }

        var styles = [];

        if (parsed) {
            parsed.querySelectorAll('link').forEach(function (link) {
                var rel = (link.getAttribute('rel') || '').toLowerCase();

                if (rel.split(/\s+/).indexOf('stylesheet') !== -1) {
                    var css = decodeCssDataUrl(link.getAttribute('href') || '');

                    if (css) {
                        styles.push(sanitizeCss(css));
                    }
                }

                link.remove();
            });

            parsed.querySelectorAll('style').forEach(function (style) {
                var css = sanitizeCss(style.textContent || '');

                if (css.trim()) {
                    styles.push(css);
                }

                style.remove();
            });

            parsed.querySelectorAll('script, iframe, frame, frameset, object, embed, applet, form, input, button, select, textarea, base, meta, link, audio, video, source, track, noscript, template').forEach(function (node) {
                node.remove();
            });

            parsed.querySelectorAll('*').forEach(sanitizeElement);
        }

        var body = parsed && parsed.body ? parsed.body.innerHTML : '';
        // Reader defaults come last so the 20px body size and Vazirmatn stack win
        // at equal specificity, while the EPUB's own element rules (higher
        // specificity) still apply. @font-face is order-independent.
        var head = '<meta charset="utf-8">'
            + '<meta name="viewport" content="width=device-width, initial-scale=1">'
            + '<meta http-equiv="Content-Security-Policy" content="' + chapterCsp + '">'
            + styles.map(function (css) {
                return '<style>' + css.replace(/<\/style/gi, '<\\/style') + '</style>';
            }).join('')
            + '<style>' + readerCss + '</style>';

        return '<!DOCTYPE html><html lang="' + escapeAttribute(language) + '" dir="' + direction + '">'
            + '<head>' + head + '</head><body>' + body + '</body></html>';
    }

    function sanitizeElement(element) {
        var tag = (element.tagName || '').toLowerCase();

        if (tag === 'foreignobject' || tag === 'animate' || tag === 'set' || tag === 'handler') {
            element.remove();
            return;
        }

        Array.prototype.slice.call(element.attributes).forEach(function (attribute) {
            var name = attribute.name.toLowerCase();
            var value = String(attribute.value || '');

            if (name.indexOf('on') === 0 || name === 'srcdoc' || name === 'xml:base') {
                element.removeAttribute(attribute.name);
                return;
            }

            if (name === 'style') {
                var css = sanitizeCss(value);

                if (css.trim()) {
                    element.setAttribute(attribute.name, css);
                } else {
                    element.removeAttribute(attribute.name);
                }

                return;
            }

            if (name !== 'src' && name !== 'href' && name !== 'xlink:href' && name !== 'poster' && name !== 'action' && name !== 'formaction' && name !== 'background' && name !== 'srcset') {
                return;
            }

            if (name === 'srcset') {
                element.removeAttribute(attribute.name);
                return;
            }

            if ((name === 'href' || name === 'xlink:href') && value.charAt(0) === '#') {
                return;
            }

            if (tag === 'a' || !isSafeResourceUrl(value)) {
                element.removeAttribute(attribute.name);
            }
        });
    }

    function sanitizeCss(css) {
        return String(css || '')
            .replace(/@import[\s\S]*?(;|$)/gi, '')
            .replace(/expression\s*\([^)]*\)/gi, '')
            .replace(/behavior\s*:[^;}]*/gi, '')
            .replace(/-moz-binding\s*:[^;}]*/gi, '')
            .replace(/url\(\s*(['"]?)(.*?)\1\s*\)/gi, function (match, quote, url) {
                url = String(url || '').trim();

                if (url.charAt(0) === '#' || /^data:(image|font|audio|video)\//i.test(url)
                    || /^data:application\/(font|vnd\.ms-fontobject|x-font)/i.test(url)) {
                    return match;
                }

                return 'none';
            });
    }

    function isSafeResourceUrl(value) {
        var url = String(value || '').trim();

        if (url.charAt(0) === '#') {
            return true;
        }

        if (/^data:image\/[a-z0-9.+-]+[;,]/.test(url)) {
            return true;
        }

        if (/^data:(font|audio|video)\/[a-z0-9.+-]+[;,]/.test(url)) {
            return true;
        }

        return /^data:application\/(font|vnd\.ms-fontobject|x-font)[a-z0-9.+-]*[;,]/.test(url);
    }

    function decodeCssDataUrl(href) {
        var match = /^data:text\/css(?:;charset=[^;,]+)?;base64,(.*)$/i.exec(href);

        if (match) {
            try {
                return decodeBase64Utf8(match[1]);
            } catch (error) {
                return '';
            }
        }

        match = /^data:text\/css(?:;charset=[^;,]+)?,(.*)$/i.exec(href);

        if (match) {
            try {
                return decodeURIComponent(match[1]);
            } catch (error) {
                return '';
            }
        }

        return '';
    }

    function decodeBase64Utf8(value) {
        var binary = window.atob(value);
        var bytes = new Uint8Array(binary.length);

        for (var index = 0; index < binary.length; index += 1) {
            bytes[index] = binary.charCodeAt(index);
        }

        return new TextDecoder('utf-8').decode(bytes);
    }

    function escapeAttribute(value) {
        return String(value || '').replace(/[&<>"']/g, function (character) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            }[character];
        });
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
