/**
 * js/martin.js
 * Calendly booking telemetry, duration slider sync & direct contact attribution for martin.html.
 */
(function () {
    'use strict';

    var STEPS = [
        { step: 0, minutes: 60, price: 45, label: '1 hour'},
        { step: 1, minutes: 90, price: 67.5, label: '1 hr 30m'},
        { step: 2, minutes: 120, price: 90, label: '2 hours'},
        { step: 3, minutes: 180, price: 135, label: '3 hours'}
    ];

    var slider = document.getElementById('lessonDurationSlider');
    var pricePreview = document.getElementById('durationPricePreview');
    var bookBtn = document.getElementById('bookMartinOnlineBtn');
    var tickButtons = Array.prototype.slice.call(document.querySelectorAll('.duration-tick[data-step]'));
    var scheduledSeen = {};

    var currentStep = STEPS[0];

    function getHourlyRate() {
        var cfgRate = window.PDS_SITE_CONFIG && Number(window.PDS_SITE_CONFIG.hourlyRate);
        var priceRate = window.PDS_PRICES && Number(window.PDS_PRICES.hourly);
        var rate = cfgRate || priceRate || 45;
        return Number.isFinite(rate) && rate > 0 ? rate : 45;
    }

    function formatPriceForMinutes(minutes) {
        var hourly = getHourlyRate();
        var raw = (hourly * minutes) / 60;
        return Number.isInteger(raw) ? String(raw) : raw.toFixed(2);
    }

    function buildCalendlyUrl(baseHref, minutes) {
        var fallbackBase = 'https://calendly.com/tweedvalleycarservices/automatic_lessons/';
        try {
            var url = new URL(baseHref || fallbackBase);
            url.searchParams.set('duration', String(minutes));
            return url.toString();
        } catch (e) {
            return fallbackBase + '?duration=' + encodeURIComponent(String(minutes));
        }
    }

    function trackOnlineBookingEvent(eventName, stepObj, mode) {
        if (!window.PDSMetrics || typeof window.PDSMetrics.track !== 'function') return;
        window.PDSMetrics.track({
            category: 'online_booking',
            event: eventName,
            instructor: 'martin',
            page: 'martin.html',
            dimension: String(stepObj.minutes),
            value: stepObj.minutes,
            meta: {
                duration: stepObj.minutes,
                duration_label: stepObj.label,
                invocation_mode: mode || 'popup'
            }
        });
    }

    function setDurationStep(stepIndex) {
        var idx = Math.max(0, Math.min(STEPS.length - 1, parseInt(stepIndex, 10) || 0));
        var stepObj = STEPS[idx];
        currentStep = stepObj;

        if (slider) {
            slider.value = String(idx);
            slider.setAttribute('aria-valuetext', stepObj.label);
        }

        tickButtons.forEach(function (btn) {
            var isActive = parseInt(btn.getAttribute('data-step'), 10) === idx;
            btn.classList.toggle('is-active', isActive);
            btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        });

        if (pricePreview) {
            var price = formatPriceForMinutes(stepObj.minutes);
            pricePreview.innerHTML = stepObj.label + ' &bull; <span>&pound;' + price + '</span>';
        }

        if (bookBtn) {
            bookBtn.setAttribute('data-duration', String(stepObj.minutes));
            bookBtn.href = buildCalendlyUrl(bookBtn.getAttribute('href'), stepObj.minutes);
        }
    }

    if (slider) {
        slider.addEventListener('input', function () {
            setDurationStep(slider.value);
        });
        slider.addEventListener('change', function () {
            setDurationStep(slider.value);
        });
    }

    tickButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            setDurationStep(btn.getAttribute('data-step'));
        });
    });

    setDurationStep(0);

    if (bookBtn) {
        bookBtn.addEventListener('click', function (e) {
            var targetUrl = buildCalendlyUrl(bookBtn.href, currentStep.minutes);
            bookBtn.href = targetUrl;

            if (window.Calendly && typeof window.Calendly.initPopupWidget === 'function') {
                trackOnlineBookingEvent('calendly_invoked', currentStep, 'popup');
                e.preventDefault();
                window.Calendly.initPopupWidget({ url: targetUrl });
            } else {
                trackOnlineBookingEvent('calendly_invoked', currentStep, 'fallback_link');
            }
        });
    }

    window.addEventListener('message', function (e) {
        if (!e || !e.data || e.data.event !== 'calendly.event_scheduled') return;
        var eventKey = (e.data.payload && e.data.payload.event && e.data.payload.event.uri) || String(currentStep.minutes);
        if (scheduledSeen[eventKey]) return;
        scheduledSeen[eventKey] = true;
        trackOnlineBookingEvent('calendly_scheduled', currentStep, 'popup');
    });

    document.addEventListener('click', function (e) {
        if (!window.PDSMetrics) return;

        var waLink = e.target.closest('a[href*="wa.me"]');
        if (waLink) {
            window.PDSMetrics.trackContact({
                method: 'whatsapp',
                instructor: 'martin',
                event: 'contact_whatsapp',
                dimension: 'martin_page_whatsapp',
                meta: {
                    origin_funnel: 'instructor_page',
                    origin_page: 'martin.html',
                    origin_card: 'direct_box_whatsapp'
                }
            });
            return;
        }

        var telLink = e.target.closest('a[href^="tel:"]');
        if (telLink) {
            window.PDSMetrics.trackContact({
                method: 'tel',
                instructor: 'martin',
                event: 'contact_tel',
                dimension: 'martin_page_tel',
                meta: {
                    origin_funnel: 'instructor_page',
                    origin_page: 'martin.html',
                    origin_card: 'direct_box_tel'
                }
            });
            return;
        }

        var formLink = e.target.closest('a[href*="contact-us.html"]');
        if (formLink) {
            window.PDSMetrics.setContext({
                origin_funnel: 'instructor_page',
                origin_page: 'martin.html',
                origin_card: 'direct_box_cta'
            });
            window.PDSMetrics.track({
                category: 'instructor_page',
                event: 'funnel_step',
                instructor: 'martin',
                page: 'martin.html',
                dimension: 'contact_us_cta',
                meta: {
                    origin_funnel: 'instructor_page',
                    origin_page: 'martin.html',
                    origin_card: 'direct_box_cta'
                }
            });
        }
    });
})();