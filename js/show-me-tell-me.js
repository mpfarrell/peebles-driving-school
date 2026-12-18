// ==========================================================================
// js/show-me-tell-me.js 
// 1. Confidence measure for determining which service to offer based on results
//    Confidence threshold (`70%` out of 21 questions = `15` or more marked confident)
//      Confidence `>= 70%` (`>= 15 / 21`):** Show a **Mock Driving Test** CTA linking 
//      to `contact-us.html?type=mock&source=smtm&choice=mock_70_plus#enquiry-form` 
//      (and logging `smtm_funnel` / `cta_click` with `choice: 'mock_70_plus'`).
//
//      Confidence `< 70%` (`< 15 / 21`):** Show a **Driving Lessons / Coaching** 
//        CTA linking to `contact-us.html?type=assessment&source=smtm&choice=lessons_under_70#enquiry-form` 
//        (and logging `smtm_funnel` / `cta_click` with `choice: 'lessons_under_70'`).
// 
// 2. Official DVSA "Show Me, Tell Me" Question Bank
//    STRUCTURE:
//      - 14 "Tell Me" questions (asked at the start of the practical test)
//      - 7 "Show Me" questions (asked while driving on the practical test)
//      - Each entry includes a DVSA-compliant model answer + modern car tip
// ==========================================================================


// 1. Confidence measurement
(function () {
  const THRESHOLD = 0.70;
  const STORAGE_KEY = 'pds_smtm_confident';

  function getConfidentCount(totalQuestions) {
    try {
      const raw = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '[]');
      if (!Array.isArray(raw)) return 0;
      const validIds = new Set(
        Array.isArray(window.PDS_SMTM_QUESTIONS)
          ? window.PDS_SMTM_QUESTIONS.map((q) => q.id)
          : []
      );
      const filtered = validIds.size > 0 ? raw.filter((id) => validIds.has(id)) : raw;
      return Math.min(filtered.length, totalQuestions);
    } catch (e) {
      return 0;
    }
  }

  function buildCtaConfig(confidentCount, totalQuestions) {
    const ratio = totalQuestions > 0 ? confidentCount / totalQuestions : 0;
    const pct = Math.round(ratio * 100);

    if (ratio >= THRESHOLD) {
      return {
        tierKey: 'mock_70_plus',
        eyebrow: `Confidence: ${pct}% (${confidentCount}/${totalQuestions}) — Ready to Test Under Pressure`,
        title: 'Book a Mock Driving Test Around Peebles or Galashiels',
        copy: 'You are scoring 70% or higher on your Show Me, Tell Me checks. Put your knowledge and local road skills together in a realistic mock test.',
        href: 'contact-us.html?type=mock&source=smtm&choice=mock_70_plus#enquiry-form',
        label: 'Book a Mock Test',
        btnClass: 'btn-primary'
      };
    }

    return {
      tierKey: 'lessons_under_70',
      eyebrow: `Confidence: ${pct}% (${confidentCount}/${totalQuestions}) — Build Steady Foundations`,
      title: 'Book Driving Lessons or a Targeted Coaching Session',
      copy: 'Under 70% marked confident so far—pick off the remaining checks a few at a time and book lessons tailored to build calm, consistent habits.',
      href: 'contact-us.html?type=assessment&source=smtm&choice=lessons_under_70#enquiry-form',
      label: 'Enquire About Driving Lessons',
      btnClass: 'btn-sage'
    };
  }

  function renderSmtmConfidenceCta() {
    const mount = document.getElementById('smtmConfidenceCta');
    const questions = window.PDS_SMTM_QUESTIONS;
    if (!mount || !Array.isArray(questions) || questions.length === 0) return;

    const total = questions.length;
    const confidentCount = getConfidentCount(total);
    const cfg = buildCtaConfig(confidentCount, total);

    mount.innerHTML = `
      <div class="card card-accent-top smtm-confidence-cta-card">
        <div class="mock-pitch-body">
          <div class="mock-pitch-copy">
            <span class="eyebrow">${cfg.eyebrow}</span>
            <h3>${cfg.title}</h3>
            <p>${cfg.copy}</p>
          </div>
          <div class="mock-pitch-cta">
            <a href="${cfg.href}"
               class="btn ${cfg.btnClass}"
               data-smtm-cta="${cfg.tierKey}">${cfg.label} &rarr;</a>
          </div>
        </div>
      </div>
    `;
  }

  document.addEventListener('DOMContentLoaded', () => {
    renderSmtmConfidenceCta();

    document.addEventListener('click', (e) => {
      const link = e.target.closest('#smtmConfidenceCta [data-smtm-cta]');
      if (!link) return;
      const choiceVal = link.getAttribute('data-smtm-cta') || 'general';
      if (typeof window.PDS_TRACK_METRIC === 'function') {
        window.PDS_TRACK_METRIC({
          category: 'smtm_funnel',
          event: 'cta_click',
          choice: choiceVal,
          instructor: 'general',
          page: 'show-me-tell-me.html',
          skip_page: true
        });
      }
    });

    window.addEventListener('click', (e) => {
      if (e.target.closest('[data-smtm-master], #smtmResetBtn')) {
        window.setTimeout(renderSmtmConfidenceCta, 0);
      }
    });
  });
})();

// 2. Question bank rendered into show-me-tell-me.html
window.PDS_SMTM_QUESTIONS = [
  // ========================================================================
  // TELL ME QUESTIONS (14) — Asked before you start driving
  // ========================================================================
  {
    id: 'tm-01',
    type: 'tell',
    number: 1,
    question: 'Tell me how you’d check that the brakes are working before starting a journey.',
    answer: 'Brakes should not feel spongy or slack. Brakes should be tested as you set off. Vehicle should not pull to one side.',
    tip: 'On test day, simply explain the check verbally—you do not need to drive forward to demonstrate it unless asked.'
  },
  {
    id: 'tm-02',
    type: 'tell',
    number: 2,
    question: 'Tell me where you’d find the information for the recommended tyre pressures for this car and how tyre pressures should be checked.',
    answer: 'Manufacturer’s guide (or the sticker inside the driver/passenger door sill or fuel filler flap). Use a reliable pressure gauge, check and adjust pressures when tyres are cold, don’t forget the spare tyre (if fitted), and remember to refit valve caps.',
    tip: 'Electric vehicles like the Renault Zoe often carry slightly higher front/rear pressures due to battery weight—always check the door-pillar plate.'
  },
  {
    id: 'tm-03',
    type: 'tell',
    number: 3,
    question: 'Tell me how you make sure your head restraint is correctly adjusted so it provides the best protection in the event of a crash.',
    answer: 'The head restraint should be adjusted so the rigid part of the head restraint is at least as high as the eye or top of the ears, and as close to the back of the head as is comfortable. Note: Some restraints might not be adjustable.',
    tip: 'Adjust yours during your cockpit drill before starting—the examiner may ask this right after you get settled.'
  },
  {
    id: 'tm-04',
    type: 'tell',
    number: 4,
    question: 'Tell me how you’d check the tyres to ensure that they have sufficient tread depth and that their general condition is safe to use on the road.',
    answer: 'No cuts and bulges, 1.6mm of tread depth across the central three-quarters of the breadth of the tyre, and around the entire outer circumference of the tyre.',
    tip: 'You can mention checking the built-in tread wear indicator bars inside the main grooves.'
  },
  {
    id: 'tm-05',
    type: 'tell',
    number: 5,
    question: 'Tell me how you’d check that the headlights and tail lights are working. You don’t need to exit the vehicle.',
    answer: 'Explain you’d operate the switch (turn on ignition if necessary), then walk round vehicle to check them (or check reflection in a garage door/window).',
    tip: 'Because this is a "Tell Me" question, say what you would do—you do not need to leave your seat.'
  },
  {
    id: 'tm-06',
    type: 'tell',
    number: 6,
    question: 'Tell me how you’d know if there was a problem with your anti-lock braking system.',
    answer: 'Warning light should illuminate on the dashboard instrument panel if there is a fault with the anti-lock braking system (ABS).',
    tip: 'The amber ABS light briefly illuminates during ignition start-up as a bulb check and should go out within a couple of seconds.'
  },
  {
    id: 'tm-07',
    type: 'tell',
    number: 7,
    question: 'Tell me how you’d check the direction indicators are working. You don’t need to exit the vehicle.',
    answer: 'Explain you’d operate the switch (turn on ignition if necessary), or press the hazard warning lights switch, and then walk round vehicle to check all indicators are flashing.',
    tip: 'Using the hazard switch lets you check all four corners in a single walk-around.'
  },
  {
    id: 'tm-08',
    type: 'tell',
    number: 8,
    question: 'Tell me how you’d check the brake lights are working on this car.',
    answer: 'Explain you’d operate the brake pedal, make use of reflections in windows or doors, or ask someone to help.',
    tip: 'Remember the ignition must be switched on for brake lights to illuminate on most modern cars.'
  },
  {
    id: 'tm-09',
    type: 'tell',
    number: 9,
    question: 'Tell me how you’d check the power-assisted steering is working before starting a journey.',
    answer: 'If the steering becomes heavy, the system may not be working properly. Before starting a journey, 2 simple checks can be made: gentle pressure on the steering wheel, maintained while the engine/motor is started, should result in a slight but noticeable movement as the system begins to operate. Alternatively, turning the steering wheel just after moving off will give an immediate indication that the power assistance is functioning.',
    tip: 'Both methods are equally valid—pick whichever explanation feels easiest for you to remember.'
  },
  {
    id: 'tm-10',
    type: 'tell',
    number: 10,
    question: 'Tell me how you’d switch on the rear fog light(s) and explain when you’d use it/them. You don’t need to exit the vehicle.',
    answer: 'Operate switch (turn on dipped headlights and ignition if necessary). Check warning light is on. Explain use: when visibility is seriously reduced (generally less than 100 metres), and switch off when visibility improves so you don’t dazzle drivers behind.',
    tip: 'Mentioning the 100-metre visibility rule and switching them off afterwards shows full understanding.'
  },
  {
    id: 'tm-11',
    type: 'tell',
    number: 11,
    question: 'Tell me how you switch your headlight from dipped to main beam and explain how you’d know the main beam is on.',
    answer: 'Operate switch (with ignition or engine on), check with main beam warning light (the blue headlamp symbol on the dashboard).',
    tip: 'Be ready to demonstrate pushing or pulling the indicator stalk if asked, then return it to dipped beam immediately.'
  },
  {
    id: 'tm-12',
    type: 'tell',
    number: 12,
    question: 'Open the bonnet and tell me how you’d check that the engine has sufficient oil.',
    answer: 'Identify dipstick/oil level indicator, describe check of oil level against the high and low markers (wipe clean, re-insert fully, withdraw and check level is between min and max on level ground with a cold/settled engine).',
    tip: 'If taking your test in an electric vehicle (like the Renault Zoe), this question won’t be selected as EVs have no engine oil dipstick.'
  },
  {
    id: 'tm-13',
    type: 'tell',
    number: 13,
    question: 'Open the bonnet and tell me how you’d check that you have a safe level of hydraulic brake fluid.',
    answer: 'Identify brake fluid reservoir and check the fluid level against the high and low (MAX / MIN) markings on the translucent tank.',
    tip: 'Never unscrew the brake fluid cap during the check—point to the MAX/MIN markings on the side of the reservoir.'
  },
  {
    id: 'tm-14',
    type: 'tell',
    number: 14,
    question: 'Open the bonnet and tell me how you’d check that you have a safe level of engine coolant.',
    answer: 'Identify high and low (MAX / MIN) level markings on the header tank where fitted or radiator filler cap, and describe how to top up to correct level (only when the engine/system is completely cold).',
    tip: 'Always emphasise waiting until cold before removing a pressurised coolant cap.'
  },

  // ========================================================================
  // SHOW ME QUESTIONS (7) — Asked while driving
  // ========================================================================
  {
    id: 'sm-01',
    type: 'show',
    number: 1,
    question: 'When it’s safe to do so, can you show me how you wash and clean the rear windscreen?',
    answer: 'Operate the rear wiper/washer control stalk to spray washer fluid and wipe the rear glass, then switch off once clear.',
    tip: 'Wait for a straight, clear stretch of road—never rush a Show Me action while approaching a roundabout, junction, or bend.'
  },
  {
    id: 'sm-02',
    type: 'show',
    number: 2,
    question: 'When it’s safe to do so, can you show me how you wash and clean the front windscreen?',
    answer: 'Pull/operate the windscreen washer stalk towards you (or press the end button, depending on the car) to spray fluid and wipe the front screen clean.',
    tip: 'Keep your eyes on the road ahead—use peripheral vision and muscle memory rather than looking down at the stalk.'
  },
  {
    id: 'sm-03',
    type: 'show',
    number: 3,
    question: 'When it’s safe to do so, can you show me how you’d switch on your dipped headlights?',
    answer: 'Turn the rotary headlight switch (on the stalk or dashboard dial) to the dipped beam symbol and check the green dashboard indicator.',
    tip: 'If the car is set to AUTO lights, rotate the switch manually to the dipped-beam position so you clearly demonstrate control.'
  },
  {
    id: 'sm-04',
    type: 'show',
    number: 4,
    question: 'When it’s safe to do so, can you show me how you’d set the rear demister?',
    answer: 'Press the rear heated windscreen button (rectangular symbol with three wavy upward arrows) on the climate control panel, then switch off once demonstrated.',
    tip: 'Familiarise yourself with its exact position before test day so you only need a split-second glance when the road ahead is clear.'
  },
  {
    id: 'sm-05',
    type: 'show',
    number: 5,
    question: 'When it’s safe to do so, can you show me how you’d operate the horn?',
    answer: 'Press the centre pad (or horn symbol area) of the steering wheel firmly for a brief tap when safe and legal to do so.',
    tip: 'Avoid sounding the horn near horses, cyclists, pedestrians, or in stationary queues where it could startle someone.'
  },
  {
    id: 'sm-06',
    type: 'show',
    number: 6,
    question: 'When it’s safe to do so, can you show me how you’d demist the front windscreen?',
    answer: 'Set the air-direction dial/button to the front windscreen symbol (fan-shaped icon with three wavy arrows), turn fan speed up, and set temperature/A/C to clear mist quickly.',
    tip: 'On cars with a dedicated MAX front demist button, pressing that single button sets fan, heat, and airflow automatically.'
  },
  {
    id: 'sm-07',
    type: 'show',
    number: 7,
    question: 'When it’s safe to do so, can you show me how you’d open and close the side window?',
    answer: 'Press down briefly on the driver’s electric window switch on the door armrest to lower the glass, then pull up to close it smoothly.',
    tip: 'You only need to open it a couple of inches before closing it again.'
  }
];