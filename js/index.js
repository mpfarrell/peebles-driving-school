/**
 * js/index.js
 * Home page funnel telemetry for book CTA and navigation to reviews.html.
 */

(function () {
    const container = document.getElementById('home-coverage-areas');
    if (container && Array.isArray(window.PDS_AREAS) && window.PDS_AREAS.length > 0) {
        container.innerHTML = '';
        window.PDS_AREAS.forEach(function (area) {
            const span = document.createElement('span');
            span.className = 'area-tag';
            span.textContent = area;
            container.appendChild(span);
        });
    }

    function trackHomeNav(eventName, dimension, originCard, href) {
        const metrics = window.PDSMetrics;
        if (!metrics) return;
        if (typeof metrics.setContext === 'function') {
            metrics.setContext({
                origin_funnel: 'home_funnel',
                origin_page: 'index.html',
                origin_card: originCard,
                destination: href || ''
            });
        }
        if (typeof metrics.track === 'function') {
            metrics.track({
                category: 'home_funnel',
                event: eventName,
                page: 'index.html',
                instructor: originCard === 'meet_ian' ? 'ian' : 'general',
                dimension: dimension,
                meta: {
                    origin_funnel: 'home_funnel',
                    origin_page: 'index.html',
                    origin_card: originCard,
                    destination: href || ''
                }
            });
        }
    }

    document.addEventListener('click', function (e) {
        const target = e.target && e.target.closest ? e.target.closest('a') : null;
        if (!target) return;
        const href = target.getAttribute('href') || '';

        if (href.indexOf('ian.html') !== -1) {
            trackHomeNav('cta_click', 'meet_ian', 'meet_ian', href);
        } else if (href.indexOf('resources.html') !== -1 || target.getAttribute('data-book-track') === 'more_resources') {
            trackHomeNav('nav_resources', 'resources', 'more_resources', href);
        } else if (href.indexOf('reviews.html') !== -1 || target.closest('#hero-rating-badge')) {
            trackHomeNav('nav_reviews', 'reviews', 'reviews_link', href);
        } else if (target.getAttribute('data-book-track') === 'amazon_uk') {
            trackHomeNav('outbound_book_click', 'amazon_uk', 'book_spotlight', href);
        }
    });
})();