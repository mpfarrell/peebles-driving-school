/**
 * js/ian.js
 * Direct contact attribution, contact-us handoff slots & book CTA telemetry for ian.html.
 */
(function () {
  'use strict';

  document.addEventListener('click', function (e) {
    if (!window.PDSMetrics) return;

    var bookLink = e.target.closest('[data-book-track]');
    if (bookLink) {
      window.PDSMetrics.track({
        category: 'book',
        event: 'book_cta_click',
        instructor: 'ian',
        page: 'ian.html',
        dimension: bookLink.getAttribute('data-book-track') || 'amazon_uk'
      });
      return;
    }

    var waLink = e.target.closest('a[href*="wa.me"]');
    if (waLink) {
      window.PDSMetrics.trackContact({
        method: 'whatsapp',
        instructor: 'ian',
        event: 'contact_whatsapp',
        dimension: 'ian_page_whatsapp',
        meta: { origin_funnel: 'instructor_page' }
      });
      return;
    }

    var telLink = e.target.closest('a[href^="tel:"]');
    if (telLink) {
      window.PDSMetrics.trackContact({
        method: 'tel',
        instructor: 'ian',
        event: 'contact_tel',
        dimension: 'ian_page_tel',
        meta: { origin_funnel: 'instructor_page' }
      });
      return;
    }

    var formLink = e.target.closest('a[href*="contact-us.html"]');
    if (formLink) {
      var isDirectBox = Boolean(formLink.closest('.direct-contact-box'));
      var ctaSlot = isDirectBox ? 'direct_box_cta' : 'hero_or_bio_cta';

      window.PDSMetrics.setContext({
        origin_funnel: 'instructor_page',
        origin_page: 'ian.html',
        origin_card: ctaSlot
      });
      window.PDSMetrics.track({
        category: 'instructor_page',
        event: 'funnel_step',
        instructor: 'ian',
        page: 'ian.html',
        dimension: ctaSlot
      });
    }
  });
})();