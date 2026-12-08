// ==========================================================================
// js/site-config.js — Centralised Lesson Pricing & Coverage Areas
// Managed via api/pricing-areas-admin.php (or edited directly)
// ==========================================================================

window.PDS_PRICES = {
  hourly: 45,          // Standard 60-minute lesson rate (referenced in Terms of Business)
  manual: 45,          // Manual Driving Lessons (per hour)
  automatic: 45,       // Automatic Driving Lessons (per hour)
  mockTest: 45,        // Mock Driving Tests (per hour)
  refresher: 45,       // Refresher Sessions (per hour)
  motorway: 45,        // Motorway & Dual Carriageway Lessons (per hour)
  passPlus: 300,       // Complete Pass Plus Course (fixed course price)
  get testHire() {     // Practical Test Day Car Hire — automatically 2x standard hourly rate
    return this.hourly * 2;
  }
};

window.PDS_AREAS = [
  'Peebles',
  'Cardrona',
  'Innerleithen',
  'Walkerburn',
  'Eddleston',
  'West Linton',
  'Skirling',
  'Galashiels Test Area'
];