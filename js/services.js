// ==========================================================================
// js/services.js — Services page hydration, selector, JSON-LD & PDSMetrics
// Consumes auto-generated window.PDS_SITE_CONFIG & window.PDS_SERVICES from
// js/services-config.js (published from admin/data/config/services-config.json).
// ==========================================================================
(function () {
  'use strict';

  var SELECTOR_COPY = {
    manual: {
      transmission: 'manual',
      title: 'Manual Gearbox Route',
      body: 'Best if you want full licence flexibility for manual and automatic cars. Enquire with Ian for manual tuition in Peebles and Galashiels.',
      href: 'contact-us.html?instructor=ian&transmission=manual&source_page=services.html#enquiry-form',
      cta: 'Enquire About Manual Lessons →'
    },
    automatic: {
      transmission: 'automatic',
      title: 'Electric Automatic Route',
      body: 'Ideal for a calmer pace, hill starts, or EV tuition without clutch control. Enquire with Martin for automatic lessons.',
      href: 'contact-us.html?instructor=martin&transmission=automatic&source_page=services.html#enquiry-form',
      cta: 'Enquire About Automatic Lessons →'
    },
    unsure: {
      transmission: 'switch',
      title: 'Switching From Manual to Automatic',
      body: 'Great if you want to rebuild confidence without stalling or gear changes. We can match you with the right instructor.',
      href: 'contact-us.html?transmission=switch&source_page=services.html#enquiry-form',
      cta: 'Discuss Switching Options →'
    }
  };

  function bindTransmissionSelector(hourlyRate) {
    var selectorSection = document.getElementById('transmission-selector');
    if (!selectorSection) return;

    var resultEl = document.getElementById('selector-result');
    var buttons = selectorSection.querySelectorAll('.selector-choice[data-choice]');
    if (!buttons || buttons.length === 0) return;

    if (selectorSection.dataset && selectorSection.dataset.pdsSelectorBound === '1') {
      return;
    }
    if (selectorSection.dataset) {
      selectorSection.dataset.pdsSelectorBound = '1';
    }

    selectorSection.addEventListener('click', function (e) {
      var target = e && e.target;
      var btn = target && typeof target.closest === 'function'
        ? target.closest('.selector-choice[data-choice]')
        : null;
      if (!btn || (typeof selectorSection.contains === 'function' && !selectorSection.contains(btn))) {
        return;
      }

      var choice = String(btn.getAttribute('data-choice') || '').toLowerCase();
      var spec = SELECTOR_COPY[choice];
      if (!spec) return;

      buttons.forEach(function (b) {
        var active = b === btn;
        b.classList.toggle('is-active', active);
        b.setAttribute('aria-pressed', active ? 'true' : 'false');
      });

      if (resultEl) {
        var rateNote = (hourlyRate !== undefined && hourlyRate !== null && hourlyRate !== '')
          ? ' Standard rate: £' + hourlyRate + '/hr.'
          : '';
        resultEl.hidden = false;
        resultEl.innerHTML =
          '<strong>' + spec.title + '</strong>' +
          '<p>' + spec.body + rateNote + '</p>' +
          '<a class="btn btn-secondary" href="' + spec.href + '">' + spec.cta + '</a>';
      }

      var metrics = window.PDSMetrics;
      if (!metrics) return;

      if (typeof metrics.setContext === 'function') {
        metrics.setContext({
          origin_funnel: 'services_funnel',
          origin_page: 'services.html',
          origin_card: 'selector_' + spec.transmission,
          transmission: spec.transmission
        });
      }

      if (typeof metrics.track === 'function') {
        metrics.track({
          category: 'services_funnel',
          event: 'transmission_select',
          page: 'services.html',
          dimension: spec.transmission,
          meta: {
            step: 'transmission_selector',
            choice: choice,
            transmission: spec.transmission,
            source_page: 'services.html'
          }
        });
      }
    });
  }

  function hydrateServicesPage() {
    var cfg = window.PDS_SITE_CONFIG || {};
    var introEl = document.getElementById('services-banner-intro');
    if (introEl && typeof cfg.servicesIntro === 'string' && cfg.servicesIntro.trim() !== '') {
      introEl.textContent = cfg.servicesIntro;
    }

    if (typeof cfg.hourlyRate === 'number' || typeof cfg.hourlyRate === 'string') {
      document.querySelectorAll('[data-price="hourly"]').forEach(function (el) {
        el.textContent = '\u00A3' + cfg.hourlyRate + '/hr';
      });
    }

    bindTransmissionSelector(cfg.hourlyRate);

    var grid = document.getElementById('services-grid');
    if (!grid || !Array.isArray(window.PDS_SERVICES) || window.PDS_SERVICES.length === 0) {
      return;
    }

    grid.innerHTML = '';
    var schemaItems = [];

    window.PDS_SERVICES.forEach(function (srv, idx) {
      var article = document.createElement('article');
      article.className = 'card card-accent-top';
      if (srv.id) article.id = srv.id;

      var priceUnit = srv.perHour
        ? ' / hr'
        : (srv.priceSuffix ? ' ' + srv.priceSuffix : '');

      var params = new URLSearchParams();
      if (srv.id) params.set('service', srv.id);
      if (srv.instructorId) params.set('instructor', srv.instructorId);
      if (srv.whatsappText) params.set('message', srv.whatsappText);
      params.set('source_page', 'services.html');
      var ctaHref = 'contact-us.html?' + params.toString() + '#enquiry-form';

      var btnClass = idx < 2 ? 'btn btn-primary' : 'btn btn-secondary';

      article.innerHTML =
        '<div class="service-card-header">' +
          '<span class="eyebrow"></span>' +
          '<span class="price-badge"><span>&pound;' + srv.price + '</span>' + priceUnit + '</span>' +
        '</div>' +
        '<h2></h2>' +
        '<p></p>' +
        '<div class="hero-actions" style="margin-top: 1.25rem;">' +
          '<a class="' + btnClass + '"></a>' +
        '</div>';

      var pillEl = article.querySelector('.eyebrow');
      if (pillEl) {
        if (srv.pill) {
          pillEl.textContent = srv.pill;
        } else if (typeof pillEl.remove === 'function') {
          pillEl.remove();
        }
      }

      var h2El = article.querySelector('h2');
      if (h2El) h2El.textContent = (idx + 1) + '. ' + (srv.heading || '');

      var pEl = article.querySelector('p');
      if (pEl) pEl.textContent = srv.description || '';

      var linkEl = article.querySelector('a');
      if (linkEl) {
        linkEl.href = ctaHref;
        linkEl.textContent = srv.ctaText || 'Enquire Now \u2192';
        linkEl.setAttribute('data-service-cta', '1');
        linkEl.setAttribute('data-service-id', srv.id || 'general');
        linkEl.setAttribute('data-instructor-id', srv.instructorId || 'general');
      }

      grid.appendChild(article);

      var origin = (window.location && window.location.origin) ? window.location.origin : '';
      var offerNode = {
        '@type': 'Offer',
        'itemOffered': {
          '@type': 'Service',
          'name': srv.heading || '',
          'description': srv.description || ''
        },
        'priceCurrency': 'GBP',
        'price': String(srv.price != null ? srv.price : ''),
        'url': origin + '/services.html#' + encodeURIComponent(srv.id || '')
      };
      if (srv.perHour) {
        offerNode.priceSpecification = {
          '@type': 'UnitPriceSpecification',
          'price': String(srv.price != null ? srv.price : ''),
          'priceCurrency': 'GBP',
          'unitCode': 'HUR',
          'unitText': 'hour'
        };
      }
      schemaItems.push(offerNode);
    });

    var schemaEl = document.getElementById('pds-services-schema');
    if (schemaEl && schemaItems.length > 0) {
      try {
        var schemaObj = JSON.parse(schemaEl.textContent);
        schemaObj.hasOfferCatalog = schemaObj.hasOfferCatalog || {};
        schemaObj.hasOfferCatalog.itemListElement = schemaItems;
        schemaEl.textContent = JSON.stringify(schemaObj, null, 2);
      } catch (e) {}
    }

    if (grid.dataset && grid.dataset.pdsServicesBound === '1') {
      return;
    }
    if (grid.dataset) {
      grid.dataset.pdsServicesBound = '1';
    }

    grid.addEventListener('click', function (e) {
      var target = e && e.target;
      var cta = target && typeof target.closest === 'function'
        ? target.closest('[data-service-cta]')
        : null;
      if (!cta || (typeof grid.contains === 'function' && !grid.contains(cta))) {
        return;
      }

      var serviceId = cta.getAttribute('data-service-id') || 'general';
      var instructorId = cta.getAttribute('data-instructor-id') || 'general';
      var href = cta.getAttribute('href') || '';
      var metrics = window.PDSMetrics;
      if (!metrics) return;

      if (typeof metrics.trackServiceCta === 'function') {
        metrics.trackServiceCta({
          serviceId: serviceId,
          instructorId: instructorId,
          href: href
        });
        return;
      }

      if (typeof metrics.setContext === 'function') {
        metrics.setContext({
          origin_funnel: 'services_funnel',
          origin_page: 'services.html',
          origin_card: serviceId
        });
      }
      if (typeof metrics.track === 'function') {
        metrics.track({
          category: 'services_funnel',
          event: 'cta_click',
          page: 'services.html',
          instructor: instructorId,
          dimension: serviceId,
          meta: {
            step: 'service_cta',
            service: serviceId,
            source_page: 'services.html',
            href: href
          }
        });
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', hydrateServicesPage);
  } else {
    hydrateServicesPage();
  }
})();