// ==========================================================================
// js/offers.js — Single Source of Truth for Special Offers (index.html & contact-us.html)
// ==========================================================================

window.PDS_OFFERS = [
  {
    active: true,
    startDate: '2026-12-01',
    expiryDate: '2027-01-31',
    id: 'jan-2027-anniversary-offer',
    name: '25 Year Anniversary Offer',
    offerPrice: '25% off a 5-hour January lesson block',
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
    startDate: '2027-01-01',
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

// Shared helpers & tracking (Do not edit below this line)
window.PDS_OFFER_HELPERS = {
  trackingEndpoint: 'api/track.php',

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
  trackEvent(offerId, eventName, meta) {
    if (!this.trackingEndpoint || !offerId) return;
    const sessionKey = `pds_tracked_${offerId}_${eventName}_${meta || ''}`;
    try {
      if (sessionStorage.getItem(sessionKey)) return;
      sessionStorage.setItem(sessionKey, '1');
    } catch (e) {}

    const payload = JSON.stringify({ offer_id: offerId, event: eventName, meta: meta || '' });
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