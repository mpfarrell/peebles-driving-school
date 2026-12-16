// ==========================================================================
// js/offers.js — Special Offers Loader & Helpers (index.html & contact-us.html)
// Live data is managed in data/public-offers.json via admin/admin.php; array below is fallback.
// ==========================================================================

window.PDS_OFFERS = [
  {
    active: true,
    startDate: '2026-12-01',
    expiryDate: '2027-01-31',
    id: 'jan-2027-anniversary-offer',
    name: '25 Year Anniversary Offer',
    offerPrice: '🎉 25% off a 5-hour January lesson block 🎉',
    badge: '25 Year Anniversary Offer',
    headline: 'Purchase a 5 hour lesson block for January and get 25% off',
    text: 'Lessons must be used in January 2027',
    moreText: `Starting the new year with a structured 5-hour block helps build momentum quickly—giving you consistent weekly practice across local Peebles routes and Galashiels test roads while saving 25% off our standard hourly rate.

Whether you are completely new behind the wheel or brushing up ahead of your practical test, we tailor every hour around your pace.`,
    buttons: [
      { label: 'Claim Offer (Manual Lessons)', instructor: 'ian', style: 'sage' },
      { label: 'Claim Offer (Automatic Lessons)', instructor: 'martin', style: 'sage' }
    ],
    rulesLabel: 'Offer Terms & Rules',
    rules: [
      'Valid for new pupils booking their first lesson with Peebles Driving School.',
      'Available for both manual and electric automatic tuition (subject to instructor availability).',
      'One introductory offer per pupil; standard 24-hour cancellation policy applies.'
    ]
  },
  {
    active: true,
    startDate: '2026-12-01',
    expiryDate: '2027-02-28',
    id: 'automatic_block_offer',
    name: 'Automatic Lesson Block Offer',
    offerPrice: '£50 off a 10-hour lesson block for automatic tuition',
    badge: '£50 OFF',
    headline: 'Purchase a 10 hour lesson block and get £50 off',
    text: 'Lessons must be used before 31st March 2027',
    moreText: `Booking a 10-hour block gives you structured, consistent weekly driving in our Renault Zoe electric automatic—without gears or clutch control to worry about, you can focus 100% on hazard perception, road positioning, and junctions right from the start.

Ideal for beginners building solid foundations or learners working towards test readiness across Peebles and the Galashiels test routes, while saving £50 compared to single-hour bookings.`,
    buttons: [
      { label: 'Claim Offer (Automatic Lessons)', instructor: 'martin', style: 'sage' }
    ],
    rulesLabel: 'Offer Terms & Rules',
    rules: [
      'Valid for new and existing pupils with Peebles Driving School.',
      'Existing pupils with a credit balance must use those hours before the discounted hours are used.',
      'Subject to instructor availability.',
      'Standard 24-hour cancellation policy applies.'
    ]
  }
];

// Hydrate from localStorage cache immediately if available
try {
  const cachedOffers = JSON.parse(localStorage.getItem('pds_offers_cache_v1') || 'null');
  if (Array.isArray(cachedOffers) && cachedOffers.length > 0) {
    window.PDS_OFFERS = cachedOffers;
  }
} catch (e) {}

// Shared helpers & tracking
window.PDS_OFFER_HELPERS = {
  trackingEndpoint: 'api/track.php',
  offersJsonUrl: 'data/public-offers.json',
  cacheKey: 'pds_offers_cache_v1',

  isLive(offer) {
    if (!offer || !offer.active) return false;
    const now = new Date();

    if (offer.startDate) {
      const startBegin = new Date(`${offer.startDate}T00:00:00`);
      if (isNaN(startBegin.getTime()) || now < startBegin) return false;
    }

    if (offer.expiryDate) {
      const expiryEnd = new Date(`${offer.expiryDate}T23:59:59`);
      if (isNaN(expiryEnd.getTime()) || now > expiryEnd) return false;
    }

    return true;
  },

  // tracks if a visitor has claimed an offer so we can disregard the offer being dismissed from the screen later within the session - avoid false-negative in enagement tracking. 
  hasClaimed(offerId) {
    if (!offerId) return false;
    try {
      return sessionStorage.getItem(`pds_offer_claimed_${offerId}`) === '1';
    } catch (e) {
      return false;
    }
  },
  
  getLiveOffers() {
    return (window.PDS_OFFERS || []).filter(o => this.isLive(o));
  },
  findById(id) {
    return (window.PDS_OFFERS || []).find(o => o.id === id) || null;
  },
  getTitle(offer) {
    return offer.offerPrice ? `${offer.name} (${offer.offerPrice})` : offer.name;
  },
  getButtonLink(offer, instructorKey) {
    const query = `contact-us.html?offer=${encodeURIComponent(offer.id)}`
      + (instructorKey ? `&instructor=${encodeURIComponent(instructorKey)}` : '');
    return `${query}#enquiry-form`;
  },
  getFormMessage(offer, instructorKey) {
    const gearboxNote = instructorKey === 'ian'
      ? 'Preferred gearbox: Manual (Ian)'
      : instructorKey === 'martin'
      ? 'Preferred gearbox: Automatic (Martin)'
      : 'Preferred gearbox (Manual / Automatic): ';
    return `Hi, I would like to claim the ${this.getTitle(offer)}.\n\n${gearboxNote}\nPostcode: `;
  },
  syncFromServer() {
    return fetch(`${this.offersJsonUrl}?t=${Date.now()}`, {
      method: 'GET',
      headers: { 'Accept': 'application/json' },
      cache: 'no-store'
    })
      .then(res => {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
      })
      .then(list => {
        if (!Array.isArray(list)) return window.PDS_OFFERS;
        window.PDS_OFFERS = list;
        try {
          localStorage.setItem(this.cacheKey, JSON.stringify(list));
        } catch (e) {}
        window.dispatchEvent(new CustomEvent('pds:offers-updated', {
          detail: { offers: list }
        }));
        return list;
      })
      .catch(() => window.PDS_OFFERS);
  },
  // tracks engagement with the offer (expand > claim > contact-form. 
  // if the offer has been previously claimed, dismissing the offer from the screen does not record an event
  trackEvent(offerId, eventName, meta) {
    if (!this.trackingEndpoint || !offerId) return;

    if (eventName === 'claim' || eventName === 'form_submit') {
      try {
        sessionStorage.setItem(`pds_offer_claimed_${offerId}`, '1');
      } catch (e) {}
    }

    if (eventName === 'dismiss' && this.hasClaimed(offerId)) {
      return;
    }

    const metaStr = meta ? String(meta) : '';
    const sessionKey = `pds_tracked_${offerId}_${eventName}_${metaStr}`;
    try {
      if (sessionStorage.getItem(sessionKey)) return;
      sessionStorage.setItem(sessionKey, '1');
    } catch (e) {}

    const currentPage = window.location.pathname.split('/').pop() || 'index.html';
    const payload = JSON.stringify({
      category: 'offer',
      offer_id: offerId,
      event: eventName,
      instructor: metaStr || 'general',
      meta: metaStr,
      page: currentPage
    });

    if (navigator.sendBeacon) {
      navigator.sendBeacon(this.trackingEndpoint, new Blob([payload], { type: 'application/json' }));
    } else {
      fetch(this.trackingEndpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: payload,
        keepalive: true
      }).catch(function () {});
    }
  }
};