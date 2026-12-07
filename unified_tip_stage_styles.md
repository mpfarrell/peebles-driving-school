/* ==========================================================================
   24. Practical Driving Test Day Guide (test-day.html) & Unified Tip Panels
   ========================================================================== */
.tdg-view-switcher {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-top: 1.25rem;
  padding: 0.35rem;
  background-color: var(--bg-surface);
  border: 1px solid var(--border-subtle);
  border-radius: var(--radius-md);
}

.tdg-stepper-bar {
  background-color: var(--bg-surface);
  border-bottom: 1px solid var(--border-subtle);
  padding: 0.85rem 0;
  position: sticky;
  top: 77px;
  z-index: 900;
}

.tdg-stepper {
  display: flex;
  align-items: center;
  gap: 0.45rem;
  overflow-x: auto;
  scrollbar-width: none;
  -ms-overflow-style: none;
  padding-bottom: 0.15rem;
}

.tdg-stepper::-webkit-scrollbar {
  display: none;
}

.tdg-step-pill {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  flex-shrink: 0;
  min-height: 40px;
  padding: 0.45rem 0.85rem;
  font-family: var(--font-sans);
  font-size: 0.9rem;
  font-weight: 700;
  color: var(--brand-brown);
  background-color: var(--bg-tint);
  border: 1.5px solid var(--border-subtle);
  border-radius: 999px;
  cursor: pointer;
  transition: background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease;
}

.tdg-step-pill:hover {
  background-color: var(--brand-sage-light);
  border-color: var(--brand-sage);
}

.tdg-step-pill.is-active {
  background-color: var(--brand-sage);
  border-color: var(--brand-sage);
  color: #FFFFFF;
  font-weight: 800;
}

.tdg-step-num {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 22px;
  height: 22px;
  border-radius: 50%;
  background-color: var(--bg-surface);
  color: var(--brand-brown);
  font-size: 0.78rem;
  font-weight: 800;
}

.tdg-step-pill.is-active .tdg-step-num {
  background-color: rgba(255, 255, 255, 0.22);
  color: #FFFFFF;
}

.tdg-step-arrow {
  color: var(--text-muted);
  font-weight: 800;
  flex-shrink: 0;
  user-select: none;
}

.tdg-section {
  padding-top: 2.25rem;
}

.tdg-layout {
  display: grid;
  grid-template-columns: 1fr;
  gap: 1.75rem;
  align-items: start;
}

@media (min-width: 960px) {
  .tdg-layout {
    grid-template-columns: minmax(0, 1.65fr) minmax(0, 1fr);
    gap: 2.25rem;
    align-items: start;
  }
}

.tdg-stages-col {
  display: flex;
  flex-direction: column;
  gap: 1.5rem;
  margin-top: 0;
  min-width: 0;
}

.tdg-stage-card {
  width: 100%;
  margin-top: 0;
  scroll-margin-top: 155px;
}

.tdg-stage-card.is-hidden {
  display: none;
}

.tdg-stage-meta {
  width: 100%;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem 1rem;
  margin-bottom: 0.5rem;
}

.tdg-stage-meta .eyebrow {
  margin-bottom: 0;
}

.tdg-stage-timing {
  font-size: 0.88rem;
  font-weight: 700;
  color: var(--text-muted);
}

.tdg-subblock {
  width: 100%;
  background-color: var(--bg-page);
  border: 1px solid var(--border-subtle);
  border-radius: var(--radius-md);
  padding: 1.1rem 1.25rem;
  margin-top: 1rem;
}

.tdg-subblock h3 {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  margin-bottom: 0.45rem;
  font-size: 1.12rem;
}

.tdg-subblock p {
  margin: 0;
}

.tdg-subnum {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  border-radius: 6px;
  background-color: var(--brand-brown);
  color: #FFFFFF;
  font-size: 0.8rem;
  font-weight: 800;
  flex-shrink: 0;
}

.tdg-bullet-list {
  margin: 0.75rem 0 0;
  padding-left: 1.2rem;
  display: grid;
  gap: 0.45rem;
}

.tdg-manoeuvre-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 0.65rem;
  margin-top: 0.75rem;
}

@media (min-width: 600px) {
  .tdg-manoeuvre-grid {
    grid-template-columns: repeat(2, 1fr);
  }
}

.tdg-manoeuvre-pill {
  background-color: var(--bg-surface);
  border: 1px solid var(--border-subtle);
  border-left: 3px solid var(--brand-sage);
  border-radius: var(--radius-sm);
  padding: 0.65rem 0.85rem;
  font-size: 0.92rem;
  font-weight: 700;
  color: var(--brand-brown);
}

.tdg-emergency-box {
  width: 100%;
  margin-top: 1rem;
  background-color: #FDF4F1;
  border: 1.5px solid rgba(200, 75, 39, 0.4);
  border-left: 5px solid var(--brand-terracotta);
  border-radius: var(--radius-md);
  padding: 1.2rem 1.3rem;
}

.tdg-emergency-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  margin-bottom: 0.65rem;
}

.tdg-emergency-header h3 {
  margin: 0;
  color: var(--brand-terracotta-dark);
}

.tdg-emergency-badge {
  background-color: var(--brand-terracotta);
  color: #FFFFFF;
  font-size: 0.78rem;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  padding: 0.22rem 0.65rem;
  border-radius: 999px;
}

.tdg-quote {
  margin: 0.75rem 0;
  padding: 0.65rem 0.95rem;
  background-color: var(--bg-surface);
  border-left: 3px solid var(--brand-terracotta);
  border-radius: 0 var(--radius-sm) var(--radius-sm) 0;
  font-style: italic;
  color: var(--text-main);
}

/* Stage 3 Custom Trainer Card with PDS Emblem */
.tdg-trainer-link {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  width: 100%;
  margin-top: 1rem;
  padding: 1.05rem 1.2rem;
  background-color: var(--brand-sage-light);
  border: 1.5px solid var(--brand-sage);
  border-radius: var(--radius-md);
  color: var(--brand-brown);
  transition: background-color 0.2s ease, transform 0.15s ease;
}

.tdg-trainer-link:hover {
  background-color: #E0EAD6;
  color: var(--brand-brown-dark);
  transform: translateY(-1px);
}

.tdg-trainer-main {
  display: flex;
  align-items: center;
  gap: 0.9rem;
}

.tdg-crest-badge {
  width: 48px;
  height: 48px;
  border-radius: 50%;
  background-color: var(--bg-surface);
  border: 1.5px solid var(--brand-sage);
  padding: 0.2rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  box-shadow: var(--shadow-sm);
}

.tdg-crest-badge img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  border-radius: 50%;
}

.tdg-trainer-kicker {
  display: block;
  font-size: 0.78rem;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: var(--brand-sage-dark);
}

.tdg-trainer-title {
  display: block;
  font-size: 1rem;
  font-weight: 800;
  color: var(--brand-brown);
}

/* Shared Tip Panels (Test Day Stage Tips & Site-Wide layout.js Tip Panel) */
.tdg-stage-tips {
  width: 100%;
  margin-top: 1.25rem;
  display: grid;
  gap: 0.85rem;
}

.tdg-tip-panel,
.instructor-tip-card {
  background-color: var(--bg-surface);
  border: 1px solid var(--border-subtle);
  border-left: 4px solid var(--brand-sage);
  border-radius: var(--radius-md);
  box-shadow: var(--shadow-sm);
  overflow: hidden;
}

.tdg-tip-header-btn,
.instructor-tip-header-btn {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 0.85rem 1.1rem;
  background-color: var(--bg-tint);
  border: 0;
  text-align: left;
  cursor: pointer;
  transition: background-color 0.15s ease;
}

.tdg-tip-header-btn:hover,
.instructor-tip-header-btn:hover {
  background-color: var(--brand-sage-light);
}

.tdg-tip-header-left,
.instructor-tip-title-group {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.45rem 0.65rem;
  min-width: 0;
}

.tdg-tip-emblem,
.instructor-tip-emblem {
  width: 28px;
  height: 28px;
  object-fit: contain;
  border-radius: 50%;
  flex-shrink: 0;
}

.tdg-tip-label,
.instructor-tip-kicker {
  font-size: 0.76rem;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: var(--brand-sage-dark);
  flex-shrink: 0;
}

.tdg-tip-inline-title,
.instructor-tip-heading {
  font-family: var(--font-sans);
  font-size: 0.98rem;
  font-weight: 800;
  line-height: 1.3;
  color: var(--brand-brown);
}

.tdg-tip-toggle-pill,
.instructor-tip-toggle-pill {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  flex-shrink: 0;
  min-height: 32px;
  padding: 0.2rem 0.7rem;
  font-family: var(--font-sans);
  font-size: 0.82rem;
  font-weight: 800;
  color: var(--brand-brown);
  background-color: var(--bg-surface);
  border: 1px solid var(--border-subtle);
  border-radius: 999px;
  transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.tdg-tip-header-btn[aria-expanded="true"] .tdg-tip-toggle-pill,
.instructor-tip-header-btn[aria-expanded="true"] .instructor-tip-toggle-pill {
  background-color: var(--brand-sage);
  border-color: var(--brand-sage);
  color: #FFFFFF;
}

.tdg-tip-sign,
.instructor-tip-sign {
  font-size: 0.95rem;
  font-weight: 900;
  line-height: 1;
}

.tdg-tip-body,
.instructor-tip-body {
  padding: 0.9rem 1.15rem 1.05rem;
  background-color: var(--bg-surface);
  border-top: 1px solid var(--border-subtle);
  font-size: 0.95rem;
  color: var(--text-main);
}

.tdg-tip-body[hidden],
.instructor-tip-body[hidden] {
  display: none;
}

.tdg-tip-body p,
.instructor-tip-copy p:last-child {
  margin-bottom: 0;
}

.instructor-tip-feedback {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.6rem 0.85rem;
  margin-top: 0.85rem;
  padding-top: 0.7rem;
  border-top: 1px dashed var(--border-subtle);
}

.instructor-tip-prompt {
  font-size: 0.86rem;
  font-weight: 700;
  color: var(--text-muted);
}

.instructor-tip-vote-btns {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 0.45rem;
}

.tip-vote-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  min-height: 34px;
  padding: 0.25rem 0.7rem;
  font-family: var(--font-sans);
  font-size: 0.82rem;
  font-weight: 700;
  color: var(--brand-brown);
  background-color: var(--bg-tint);
  border: 1px solid var(--border-subtle);
  border-radius: var(--radius-sm);
  cursor: pointer;
  transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.tip-vote-btn:hover {
  border-color: var(--brand-brown);
  background-color: var(--bg-surface);
}

.tip-vote-btn[aria-pressed="true"][data-tip-vote="good"] {
  background-color: var(--brand-sage);
  border-color: var(--brand-sage);
  color: #FFFFFF;
}

.tip-vote-btn[aria-pressed="true"][data-tip-vote="bad"] {
  background-color: var(--brand-terracotta);
  border-color: var(--brand-terracotta);
  color: #FFFFFF;
}

.instructor-tip-thanks {
  font-size: 0.84rem;
  font-weight: 800;
  color: var(--brand-sage-dark);
}

.instructor-tip-thanks[hidden] {
  display: none;
}

/* Prev / Next Step Bar */
.tdg-step-nav {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  margin-top: 0.5rem;
  padding-top: 0.5rem;
}

.tdg-step-nav.is-hidden {
  display: none;
}

.tdg-step-counter {
  font-size: 0.92rem;
  font-weight: 800;
  color: var(--text-muted);
}

/* Right Column Checklist */
.tdg-checklist-aside {
  display: flex;
  flex-direction: column;
  gap: 1.5rem;
  margin-top: 0;
  min-width: 0;
}

@media (min-width: 960px) {
  .tdg-checklist-aside {
    position: sticky;
    top: 8.5rem;
  }
}

.tdg-checklist-card {
  width: 100%;
  margin-top: 0;
  scroll-margin-top: 155px;
}

.tdg-checklist-top {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  margin-bottom: 0.35rem;
}

.tdg-checklist-top h2 {
  margin: 0;
  font-size: 1.25rem;
}

.tdg-progress-track {
  width: 100%;
  height: 10px;
  background-color: var(--bg-tint);
  border: 1px solid var(--border-subtle);
  border-radius: 999px;
  overflow: hidden;
  margin: 0.85rem 0 1rem;
}

.tdg-progress-fill {
  height: 100%;
  width: 0%;
  background-color: var(--brand-sage);
  transition: width 0.25s ease;
}

.tdg-checklist-list {
  list-style: none;
  margin: 0;
  padding: 0;
  width: 100%;
  display: grid;
  gap: 0.45rem;
}

.tdg-check-label {
  display: flex;
  align-items: flex-start;
  gap: 0.65rem;
  padding: 0.5rem 0.6rem;
  border-radius: var(--radius-sm);
  cursor: pointer;
  font-size: 0.94rem;
  font-weight: 600;
  color: var(--text-main);
  transition: background-color 0.15s ease;
}

.tdg-check-label:hover {
  background-color: var(--bg-tint);
}

.tdg-check-input {
  margin-top: 0.2rem;
  width: 18px;
  height: 18px;
  accent-color: var(--brand-sage);
  cursor: pointer;
  flex-shrink: 0;
}

.tdg-check-label.is-checked span {
  text-decoration: line-through;
  color: var(--text-muted);
}

.tdg-checklist-complete {
  width: 100%;
  margin-top: 0.9rem;
  padding: 0.7rem 0.9rem;
  background-color: var(--brand-sage-light);
  border: 1px solid var(--brand-sage);
  border-radius: var(--radius-sm);
  color: var(--brand-brown);
  font-size: 0.88rem;
  font-weight: 800;
  text-align: center;
}

.tdg-checklist-complete[hidden] {
  display: none;
}

.tdg-reset-btn {
  margin-top: 0.75rem;
  width: 100%;
  background: none;
  border: none;
  padding: 0.4rem;
  font-family: var(--font-sans);
  font-size: 0.85rem;
  font-weight: 700;
  color: var(--text-muted);
  cursor: pointer;
}

.tdg-reset-btn:hover {
  color: var(--brand-brown);
  text-decoration: underline;
}

.tdg-centre-card {
  width: 100%;
  background-color: var(--brand-brown-dark);
  color: #EFECE4;
  border-color: var(--brand-brown);
}

.tdg-centre-card h3 {
  color: #FFFFFF;
  margin-bottom: 0.4rem;
}

.tdg-centre-card p {
  color: #DFD8C8;
  font-size: 0.94rem;
  margin: 0 0 1rem;
}

.tdg-centre-card a {
  color: #CFE0BE;
  font-weight: 800;
}

.tdg-pitch-panel {
  background-color: var(--bg-surface);
  border: 1px solid var(--border-subtle);
  border-left: 5px solid var(--brand-terracotta);
  border-radius: var(--radius-md);
  padding: 1.75rem;
  box-shadow: var(--shadow-md);
  display: grid;
  grid-template-columns: 1fr;
  gap: 1.75rem;
  align-items: center;
}

@media (min-width: 860px) {
  .tdg-pitch-panel {
    grid-template-columns: 1.35fr 1fr;
    padding: 2.25rem;
  }
}

.tdg-pitch-features {
  list-style: none;
  margin: 1rem 0 0;
  padding: 0;
  display: grid;
  grid-template-columns: 1fr;
  gap: 0.55rem;
  font-size: 0.95rem;
  font-weight: 700;
  color: var(--brand-brown);
}

@media (min-width: 560px) {
  .tdg-pitch-features {
    grid-template-columns: repeat(2, 1fr);
  }
}

.tdg-pitch-features li::before {
  content: "✓ ";
  color: var(--brand-sage);
  font-weight: 900;
}

.tdg-pitch-cta-box {
  background-color: var(--bg-tint);
  border: 1px solid var(--border-subtle);
  border-radius: var(--radius-md);
  padding: 1.35rem;
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.tdg-pitch-cta-box h3 {
  margin: 0;
}

.tdg-pitch-cta-box p {
  margin: 0;
  font-size: 0.94rem;
  color: var(--text-muted);
}

.tdg-pitch-cta-box .btn {
  width: 100%;
}