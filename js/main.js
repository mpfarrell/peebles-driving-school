document.addEventListener('DOMContentLoaded', () => {
  // 1. Mobile Navigation Drawer Toggle
  const navToggle = document.querySelector('.nav-toggle');
  const siteNav = document.querySelector('.site-nav');

  if (navToggle && siteNav) {
    navToggle.addEventListener('click', () => {
      const isOpen = navToggle.getAttribute('aria-expanded') === 'true';
      navToggle.setAttribute('aria-expanded', String(!isOpen));
      siteNav.classList.toggle('is-open', !isOpen);
    });
  }

  // 2. Mobile Dropdown Accordion (Instructors menu)
  const dropdownToggles = document.querySelectorAll('.dropdown-toggle');
  dropdownToggles.forEach((btn) => {
    btn.addEventListener('click', (e) => {
      e.stopPropagation();
      const parent = btn.closest('.dropdown');
      const isOpen = parent.classList.contains('is-open');
      parent.classList.toggle('is-open', !isOpen);
      btn.setAttribute('aria-expanded', String(!isOpen));
    });
  });

  // Close menus when tapping outside
  document.addEventListener('click', (e) => {
    if (siteNav && !e.target.closest('.site-header')) {
      siteNav.classList.remove('is-open');
      if (navToggle) navToggle.setAttribute('aria-expanded', 'false');
    }
    document.querySelectorAll('.dropdown.is-open').forEach((dd) => {
      if (!e.target.closest('.dropdown')) {
        dd.classList.remove('is-open');
      }
    });
  });

  // 3. Pre-select Instructor in Contact Form via URL Query (?instructor=ian or ?instructor=martin)
  const instructorSelect = document.getElementById('instructor');
  if (instructorSelect) {
    const params = new URLSearchParams(window.location.search);
    const preselected = params.get('instructor');
    if (preselected === 'ian' || preselected === 'martin') {
      instructorSelect.value = preselected;
    }
  }

  // 4. Local Preview Feedback on Contact Form (when running without PHP server)
  const contactForm = document.getElementById('contactForm');
  const formStatus = document.getElementById('formStatus');
  if (contactForm && formStatus) {
    contactForm.addEventListener('submit', (e) => {
      const isLocal = ['localhost', '127.0.0.1', ''].includes(window.location.hostname);
      if (isLocal) {
        e.preventDefault();
        const name = document.getElementById('name').value.trim();
        const instructor = instructorSelect.options[instructorSelect.selectedIndex].text;
        formStatus.textContent = `Local Preview Mode: Thank you, ${name}. Your message for ${instructor} validated cleanly and is ready to post to send-message.php once uploaded to GoDaddy.`;
        formStatus.classList.add('is-visible');
      }
    });
  }
  // 5. Auto-update Footer Copyright Year
  const yearSpan = document.getElementById('copyrightYear');
  if (yearSpan) {
    yearSpan.textContent = new Date().getFullYear();
  }
});

// Pre-fill Contact Form ONLY when an active, unexpired Special Offer matches ?offer=...
  const urlParams = new URLSearchParams(window.location.search);
  const offerParam = urlParams.get('offer');
  const messageField = document.getElementById('message');
  const currentOffer = window.PDS_OFFER;

  if (
    offerParam &&
    messageField &&
    currentOffer &&
    currentOffer.isLive &&
    currentOffer.id === offerParam
  ) {
    messageField.value = currentOffer.formMessage || '';

    const form = messageField.closest('form');
    if (form) {
      const banner = document.createElement('div');
      banner.className = 'lesson-note-box';
      banner.innerHTML = `<strong>Special Offer Applied:</strong> ${currentOffer.title} &mdash; just add your details below and hit send.`;
      form.insertBefore(banner, form.firstChild);
    }
  }