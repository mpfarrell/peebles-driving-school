// ==========================================================================
// js/instructors.js — Central Instructor Registry & Skill Matrix
//
// HOW TO USE:
//   - Add a new instructor: Copy an object block, set active: true, and create [id].html.
//   - Remove a leaver: Set active: false (keeps historical stats intact while hiding from live UI).
//   - Change skills: Update the skills array (e.g. ['manual', 'automatic', 'adi']).
// ==========================================================================

window.PDS_INSTRUCTORS = [
  {
    id: 'ian',
    name: 'Ian',
    fullName: 'Ian Cross',
    active: true,
    skills: ['manual', 'adi'], // Options: 'manual', 'automatic', 'adi'
    roleLabel: 'Manual Tuition & ADI Training',
    shortTag: 'Manual & ADI',
    car: 'Seat Ibiza (Manual)',
    phoneDisplay: '07957 158 379',
    phoneIntl: '447957158379',
    profileUrl: 'ian.html',
    defaultWhatsAppText: "Hi Ian, I'd like to enquire about manual driving lessons.",
    showInMobileBar: true,
    mobileBarStyle: 'mqb-ian' // Uses --brand-brown
  },
  {
    id: 'martin',
    name: 'Martin',
    fullName: 'Martin',
    active: true,
    skills: ['automatic'],
    roleLabel: 'Automatic Tuition',
    shortTag: 'Automatic EV',
    car: 'Renault Zoe (Electric Automatic)',
    phoneDisplay: '07450 461 191',
    phoneIntl: '447450461191',
    profileUrl: 'martin.html',
    defaultWhatsAppText: "Hi Martin, I'd like to enquire about automatic driving lessons.",
    showInMobileBar: true,
    mobileBarStyle: 'mqb-martin' // Uses --brand-sage
  }
];

window.PDS_INSTRUCTOR_HELPERS = {
  getActive() {
    return (window.PDS_INSTRUCTORS || []).filter(i => i.active);
  },
  findById(id) {
    return (window.PDS_INSTRUCTORS || []).find(i => i.id === id) || null;
  },
  findByPhone(href) {
    return (window.PDS_INSTRUCTORS || []).find(i =>
      href.includes(i.phoneIntl) || href.includes(i.phoneDisplay.replace(/\s+/g, ''))
    ) || null;
  },
  getBySkill(skill) {
    return this.getActive().filter(i => Array.isArray(i.skills) && i.skills.includes(skill));
  },
  getWhatsAppUrl(inst, customText) {
    const text = encodeURIComponent(customText || inst.defaultWhatsAppText);
    return `https://wa.me/${inst.phoneIntl}?text=${text}`;
  },
  getTelUrl(inst) {
    return `tel:+${inst.phoneIntl}`;
  }
};