<script>
    (function () {
        if (window.Adment) {
            window.Adment.scan();
            return;
        }

        var supportsIO = 'IntersectionObserver' in window;

        // --- Impression beacons -------------------------------------------------
        // Fire once per creative when ~50% of it is visible. The endpoint needs no
        // CSRF token or session, so this works on fully cached pages.
        function track(el) {
            var url = el.getAttribute('data-adment-impression');
            if (!url || el.getAttribute('data-adment-tracked') === '1') {
                return;
            }
            el.setAttribute('data-adment-tracked', '1');

            if (navigator.sendBeacon) {
                try {
                    if (navigator.sendBeacon(url)) {
                        return;
                    }
                } catch (e) {}
            }

            fetch(url, { method: 'POST', credentials: 'omit', keepalive: true }).catch(function () {});
        }

        var impressionObserver = supportsIO
            ? new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting && entry.intersectionRatio >= 0.5) {
                        track(entry.target);
                        impressionObserver.unobserve(entry.target);
                    }
                });
            }, { threshold: [0.5] })
            : null;

        function observeImpressions(root) {
            var nodes = (root || document).querySelectorAll('[data-adment-impression]:not([data-adment-observed])');
            nodes.forEach(function (node) {
                node.setAttribute('data-adment-observed', '1');
                impressionObserver ? impressionObserver.observe(node) : track(node);
            });
        }

        // --- AdSense units --------------------------------------------------------
        // Each AdSense ins element needs its own push. Server-rendered units
        // push inline; units inserted by the lazy loader are pushed here.
        function pushAdsense(root) {
            root.querySelectorAll('ins.adsbygoogle:not([data-adsbygoogle-status]):not([data-adment-pushed])').forEach(function (ins) {
                ins.setAttribute('data-adment-pushed', '1');
                try {
                    (window.adsbygoogle = window.adsbygoogle || []).push({});
                } catch (e) {}
            });
        }

        // --- Lazy placeholders ----------------------------------------------------
        // A lazy display component renders an empty [data-adment-lazy] placeholder
        // that is filled per visitor from the render endpoint as it nears the viewport.
        function hydrate(el) {
            if (el.getAttribute('data-adment-hydrated')) {
                return;
            }
            el.setAttribute('data-adment-hydrated', 'loading');

            fetch(el.getAttribute('data-adment-lazy'), {
                credentials: 'omit',
                headers: { 'Accept': 'text/html' }
            })
                .then(function (response) {
                    if (!response.ok || response.headers.get('X-Adment-Fragment') !== '1') {
                        throw new Error('Not an Adment fragment');
                    }
                    return response.text();
                })
                .then(function (html) {
                    if (!html || !html.trim()) {
                        el.setAttribute('data-adment-hydrated', 'empty');
                        el.dispatchEvent(new CustomEvent('adment:empty', { bubbles: true }));
                        return;
                    }
                    el.innerHTML = html;
                    el.setAttribute('data-adment-hydrated', 'loaded');
                    pushAdsense(el);
                    observeImpressions(el);
                    el.dispatchEvent(new CustomEvent('adment:loaded', { bubbles: true }));
                })
                .catch(function () {
                    el.setAttribute('data-adment-hydrated', 'error');
                    el.dispatchEvent(new CustomEvent('adment:empty', { bubbles: true, detail: { error: true } }));
                });
        }

        var lazyObserver = supportsIO
            ? new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        lazyObserver.unobserve(entry.target);
                        hydrate(entry.target);
                    }
                });
            }, { rootMargin: '200px 0px' })
            : null;

        function observeLazy(root) {
            (root || document).querySelectorAll('[data-adment-lazy]:not([data-adment-hydrated]):not([data-adment-observed])').forEach(function (node) {
                node.setAttribute('data-adment-observed', '1');
                lazyObserver ? lazyObserver.observe(node) : hydrate(node);
            });
        }

        function scan(root) {
            observeLazy(root);
            observeImpressions(root);
        }

        window.Adment = { scan: scan, hydrate: hydrate, track: track };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', function () { scan(); });
        } else {
            scan();
        }

        // Livewire / Turbo / SPA navigations: re-scan for new placeholders and creatives.
        ['livewire:navigated', 'turbo:load', 'turbo:frame-load'].forEach(function (name) {
            document.addEventListener(name, function () { scan(); });
        });
    })();
</script>
