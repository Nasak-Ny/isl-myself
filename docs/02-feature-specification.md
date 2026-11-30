# ISL MYself — Feature Specification

Version: 0.1 | Status: proposed Phase 1 baseline; later domain specifications pending

Parent: `docs/01-product-requirements.md`. Follow the existing engineering guidelines, Laravel TALL stack, and repository instructions. Phase 0 CI passed on commit `9255c3e`. This specification does not authorize implementation of all features at once.

## 1. Scope and release boundaries

ISL MYself (I Sror Lanh Myself, meaning I Love Myself) is a public-registration, multi-user personal life management platform. The first domain is Health & Fitness; other domains are candidates for later releases. Support English and Khmer, light and dark appearance, and private records with optional sharing in a later phase. Do not introduce React, replace the starter kit, change dependencies without approval, or upgrade the existing MariaDB instance as part of Phase 1. Keep the default test suite isolated in SQLite memory.

The following task order is proposed. Only the first task is ready for a focused implementation request; subsequent tasks require detailed design and approval. The initial release also needs account export/deletion, goals, journals, analytics and minimal administration as described in the PRD; these are not all Phase 1 deliverables.

## 2. P1-001 — Branding and localization (PL-03)

### User stories

- As a visitor, I can recognize ISL MYself on public and authentication pages.
- As a visitor or signed-in user, I can switch between English and Khmer and retain the chosen language across navigation and reloads.
- As a user, I can read the existing interface in my selected language without losing functionality or accessibility in light or dark mode.

### Functional requirements

| ID | Requirement |
|---|---|
| PF-001 | Replace visible Laravel starter-kit branding with ISL MYself on existing public, authentication and authenticated surfaces, including document titles. Use a simple text wordmark; final logo, palette and visual identity are deferred. |
| PF-002 | Support locale identifiers `en` and `km`; English is the proposed fallback. Reject unsupported locale values. |
| PF-003 | Provide an accessible language switcher on public/authenticated surfaces, using existing Blade/Livewire/Flux conventions. Keep route names and existing authentication behavior intact. |
| PF-004 | Persist guest language in the session and authenticated preference on the user account. Use a minimal nullable locale field on the existing user record if no suitable preference mechanism exists. Account preference takes precedence when explicitly set; otherwise keep the current valid guest choice. Establish the locale on initial HTTP requests and Livewire updates, with an English fallback. |
| PF-005 | Localize existing app-owned navigation, settings, public/auth views, labels, buttons, validation messages and user-facing authentication notifications where supported. Use Laravel translation resources. Do not translate names or user-entered content. Document upstream strings that cannot be localized without a dependency change. |
| PF-006 | Preserve existing light/dark/system theme behavior. Check Khmer rendering, wrapping, contrast, accessible labels and mobile layouts. Do not add a font package or external dependency without approval. |

### Acceptance criteria

- English and Khmer selectors work on public and signed-in screens; locale persists through reloads, Livewire requests and subsequent sessions for signed-in users.
- Unsupported locale input cannot modify account preference; each account can update only its own preference.
- Existing registration, login, recovery, verification, settings, 2FA and passkey functionality remains intact.
- Existing named routes continue to work and a fresh migration works in the isolated test suite.
- Add regression tests for locale switching, fallback, persistence and account isolation, and report actual test results and manual UI checks. `composer ci:check` and `npm run build` pass.
- Khmer copy requires native-speaker review before release; automated tests alone do not prove translation quality.

## 3. P1-002 — Account management and security (PL-01, PL-08)

Reuse Fortify. For localhost development with `APP_ENV=local`, users can register, sign in, and access the dashboard and other authenticated pages before verifying their email. This does not set `email_verified_at`. Fortify's verification links and resend flow remain available. In production and all other environments, routes marked `verified` still require verification, including their Livewire updates. Password confirmation and other authentication controls continue to apply.

Defer production email delivery and SMTP setup, end-to-end verification testing on the deployed origin, and further authentication hardening to deployment preparation. Review direct passkey enrollment and registration rate limiting at that point. Before public launch, define and test account export, deletion, and permissions. Recovery, password confirmation, two-factor authentication, and passkeys continue to use Fortify. Detailed production policy and acceptance criteria remain pending.

## 4. P1-003 — Profile and personal preferences (PL-02, PL-03)

Separate authentication identity from optional personal and fitness-specific information. Support name, locale, theme, timezone and measurement units. Use canonical stored units and user-local dates. Do not require sex, date of birth, weight or height merely to use the platform; request them only when relevant, with clear purpose and eligibility rules. Proposed defaults: metric units, browser timezone when valid with configurable fallback. Define exact storage, validation and lifecycle in the detailed task specification.

## 5. P1-004 — Onboarding (PL-02)

After verification, introduce a resumable setup with optional profile preferences and choice of relevant domains/modules. Allow users to skip nonessential fields and revisit settings. Fitness goal and baseline data should be optional and handled by the fitness domain when implemented. Never invent measurements or default everyone to a weight-loss goal. Decide eligibility and onboarding completion rules before implementation.

## 6. P1-005 — Life domains and module management (PL-04)

Expose only implemented capabilities. Health & Fitness is the initial domain; future domains must not be represented as working features. Users can hide supported modules without deleting historical data. Prefer a code-defined registry of available modules plus user preferences over speculative generic schemas. Feature visibility is not authorization. Exact module preferences and navigation behavior pending.

## 7. P1-006 — Navigation and dashboard (PL-05)

Create a responsive platform shell and useful empty state with routes to implemented features. Reuse existing layout and components. Show only actual user data; no fictional statistics in production. Keep mobile logging access convenient, and maintain language/theme behavior. Domain-specific widgets will be added when their data sources exist. Final visual design pending.

## 8. P1-007 — Review and exit criteria

Review registration and verification access, locale persistence, user isolation, mobile and desktop layouts, English/Khmer and light/dark combinations, and migration compatibility with the existing development database. Run automated checks, verify hosted CI after push, document residual risks and update the roadmap. Public deployment remains separately gated by maintained database infrastructure, HTTPS, real email delivery, data lifecycle and privacy controls.

## 9. Open decisions and later specifications

Adult eligibility and privacy/retention policy remain pending. English fallback, guest session locale, account locale storage, metric defaults, and proposed task order are recommendations, not owner-approved decisions. Final wordmark/logo and Khmer copy are subject to owner review. Fitness goals, body measurements, workouts, nutrition, journals, analytics, administration and social sharing require subsequent specifications. Do not implement those features from this foundation draft.
