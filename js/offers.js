// ==========================================================================
// js/offers.js — Single Source of Truth for Special Offers (index.html & contact-us.html)
// ==========================================================================

/*   {
    active: true,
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
  } */

window.PDS_OFFERS = [
  {
    active: true,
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
    expiryDate: '2027-02-28',
    id: 'automatic_block_offer',
    name: 'Automatic Lesson Block Offer',
    offerPrice: '£50 off a 10-hour lesson block for automatic tuition',
    badge: '£50 OFF',
    headline: 'Purchase a 10 hour lesson block and get £50 off',
    text: 'Lessons must be used in before 31st March 2027',
    moreText: `Whether you are starting from scratch or switching from manual to automatic, a 10-hour block keeps your weekly progress moving steadily while saving £50.

You'll get calm, structured tuition in our electric Renault Zoe covering everything from local town driving in Peebles and Innerleithen to full mock tests on Galashiels test routes.`,
    buttons: [
      // { label: 'Claim Offer (Manual Lessons)', instructor: 'ian', style: 'sage' },
      { label: 'Claim Offer (Automatic Lessons)', instructor: 'martin', style: 'sage' }
    ],
    rulesLabel: 'Offer Terms & Rules',
    rules: [
      'Valid for new and existing pupils with Peebles Driving School.',
      'Existing pupils with a credit balance must use those hours before the discounted hours are used',
      'Subject to instructor availability.',
      'Standard 24-hour cancellation policy applies.'
    ]
  }

  // Add a comma above and paste additional concurrent offer objects here
];

// Shared helpers & tracking (Do not edit below this line)
window.PDS_OFFER_HELPERS = {
  trackingEndpoint: 'api/track.php',

  isLive(offer) {
    if (!offer || !offer.active) return false;
    if (!offer.expiryDate) return true;
    const expiryEnd = new Date(`${offer.expiryDate}T23:59:59`);
    return !isNaN(expiryEnd.getTime()) && new Date() <= expiryEnd;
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
    const base = `contact-us.html?offer=${encodeURIComponent(offer.id)}`;
    return instructorKey ? `${base}&instructor=${encodeURIComponent(instructorKey)}` : base;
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