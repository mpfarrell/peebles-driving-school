/**
 * js/theme-loader.js — Synchronous Modular CSS & Active Theme Stitcher
 * Loaded blocking in <head> before body paint to prevent FOUC.
 *
 * Cascade order injected into <head>:
 *   1. css/core.css
 *   2. Active theme stylesheet from data/themes-manifest.json (fallback: base.css)
 *   3. Shared UI module stylesheets (offers, tips, mobile-bar)
 *   4. Page-specific modules & page stylesheet (including pages/resources/*)
 */
(function () {
  'use strict';

  // Resolve site root relative to js/theme-loader.js so root & /resources/ pages both work
  var scriptEl = document.currentScript;
  var rootPrefix = '';
  if (scriptEl && scriptEl.getAttribute('src')) {
    var rawSrc = scriptEl.getAttribute('src');
    var idx = rawSrc.indexOf('js/theme-loader.js');
    if (idx !== -1) {
      rootPrefix = rawSrc.slice(0, idx);
    }
  }

  // Determine current page slug (supports both /test-day.html and /resources/test-day.html)
  var path = (window.location.pathname || '').toLowerCase();
  var fileName = path.split('/').pop() || 'index.html';
  if (!fileName || fileName.indexOf('.') === -1) {
    fileName = 'index.html';
  }
  var slug = fileName.replace(/\.html?$/, '');

  // Read active theme pointer synchronously from data/themes-manifest.json
  var activeThemeHref = 'css/themes/presets/base.css';
  var cacheBust = '';

  try {
    var xhr = new XMLHttpRequest();
    xhr.open('GET', rootPrefix + 'data/themes-manifest.json', false);
    xhr.send(null);
    if ((xhr.status === 200 || xhr.status === 0) && xhr.responseText) {
      var manifest = JSON.parse(xhr.responseText);
      if (manifest && typeof manifest.activeHref === 'string' && manifest.activeHref) {
        activeThemeHref = manifest.activeHref.replace(/^\/+/, '');
      }
      if (manifest && manifest.version) {
        cacheBust = '?v=' + encodeURIComponent(String(manifest.version));
      }
    }
  } catch (e) {
    // Fallback cleanly to css/themes/presets/base.css
  }

  // Build ordered stylesheet queue
  var queue = [
    'css/core.css',
    activeThemeHref,
    'css/modules/offers.css',
    'css/modules/tips.css',
    'css/modules/mobile-bar.css'
  ];

  // Page-specific module & page stylesheet mapping
  var pageMap = {
    'index': {
      modules: ['css/modules/reviews.css'],
      page: 'css/pages/home.css'
    },
    'reviews': {
      modules: ['css/modules/reviews.css'],
      page: null
    },
    'contact-us': {
      modules: ['css/modules/forms.css'],
      page: null
    },
    'martin': {
      modules: [],
      page: 'css/pages/instructors.css'
    },
    'ian': {
      modules: [],
      page: 'css/pages/instructors.css'
    },
    'instructor-coaching': {
      modules: [],
      page: 'css/pages/instructor-coaching.css'
    },
    'show-me-tell-me': {
      modules: [],
      page: 'css/pages/resources/show-me-tell-me.css'
    },
    'test-day': {
      modules: [],
      page: 'css/pages/resources/test-day.css'
    },
    'test-readiness': {
      modules: [],
      page: 'css/pages/resources/test-readiness.css'
    },
    'test-routes': {
      modules: [],
      page: 'css/pages/resources/test-routes.css'
    }
  };

  var entry = pageMap[slug];
  if (entry) {
    for (var i = 0; i < entry.modules.length; i++) {
      queue.push(entry.modules[i]);
    }
    if (entry.page) {
      queue.push(entry.page);
    }
  }

  // Inject <link rel="stylesheet"> tags synchronously in cascade order
  var head = document.head || document.getElementsByTagName('head')[0];
  for (var j = 0; j < queue.length; j++) {
    var href = rootPrefix + queue[j] + (queue[j] === activeThemeHref ? cacheBust : '');
    var link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = href;
    if (queue[j] === activeThemeHref) {
      link.id = 'pds-active-theme-css';
    }
    head.appendChild(link);
  }
})();