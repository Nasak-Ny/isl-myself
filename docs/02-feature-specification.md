# ISL MYself — Feature Specification

Version: 0.17 | Status: Phases 1 through 4 are complete for local development. Phase 5 includes the Daily Journal.

Parent: `docs/01-product-requirements.md`. Follow the existing engineering guidelines, Laravel TALL stack, and repository instructions. Phase 0 CI passed on commit `9255c3e`. This specification does not authorize implementation of all features at once.

## 1. Scope and release boundaries

ISL MYself (I Sror Lanh Myself, meaning I Love Myself) is a public-registration, multi-user personal life management platform. The first domain is Health & Fitness; other domains are candidates for later releases. Support English and Khmer, light and dark appearance, and private records with optional sharing in a later phase. Do not introduce React, replace the starter kit, change dependencies without approval, or upgrade the existing MariaDB instance as part of Phase 1. Keep the default test suite isolated in SQLite memory.

Each remaining task requires its own implementation approval. The initial release also needs the account lifecycle, goals, journals, analytics, and minimal administration described in the PRD.

The [release roadmap](01-product-requirements.md#11-release-roadmap) schedules Phase 6 — Fitness Extensions, Phase 7 — Additional Life Domains, and Phase 8 — Social Sharing. The additional domains establish the broader platform before social sharing is introduced. Specific domains and sharing capabilities require separate planning and approval.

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

Account settings remain at `/settings/profile` and keep the existing name, email, and account management flows. Personal Profile (`/settings/personal-profile`) and Preferences (`/settings/preferences`) are private. They require authentication and verified email outside local development. Livewire saves check the same access conditions and only update the signed-in account. Appearance and Security retain their existing behavior.

| Storage | Fields and behavior |
| --- | --- |
| `user_profiles` | Optional display name (100 characters), birth date, gender, and biography (500 characters). Gender is `male` or `female` when set. A missing or cleared display name falls back to the account name. All fields can be cleared. |
| `user_preferences` | Valid IANA timezone, `metric` or `imperial` measurement system, and `12h` or `24h` time format. A missing row resolves to Phnom Penh (`Asia/Phnom_Penh`), metric, and 12-hour time. A valid browser timezone can be selected explicitly and only persists on save. |

Both models use a unique `user_id` foreign key with cascade deletion and belong to one user. Users can have one profile and one preference record. Existing users get effective defaults without a backfill. Language still uses `users.locale` through the existing switcher, and appearance stays in the existing Flux mechanism. These are separate from the new preference row.

Birth dates are validated as real, nonfuture dates within the database-supported range and stored and serialized as date-only `Y-m-d` values. Show saved birth dates as `d M, Y` in English and use a translated month name in Khmer. General dates use `d/m/Y` (DD/MM/YYYY). `DateDisplay` formats dates at the point of display. Use effective preferences to resolve the user's local day before formatting. No age or date format preference is stored.

### Timezones and timestamps

Laravel, PHP, Carbon, and Eloquent use `Asia/Phnom_Penh`. Laravel sets `+07:00` for each MySQL or MariaDB connection, including reconnections. A local write at `09:24:10` is read as `09:24:10` in that session. MariaDB converts `TIMESTAMP` values between the session timezone and internal UTC. `DATETIME` stores its literal clock value, and `DATE` keeps its calendar date across sessions. An Eloquent datetime cast serializes the instant as UTC ISO 8601, such as `02:24:10.000000Z` for `09:24:10+07:00`. The user's preference controls display and local-day boundaries.

Creation, update, verification, two-factor confirmation, passkey use, onboarding completion, and password reset creation use the application clock. Updates preserve the original `created_at`. New reset tokens expire after the configured duration. Signed link and password confirmation expiry use Unix epoch time. Clear cached configuration and restart any long-running Laravel processes when switching clocks so old and new writers do not overlap. An outstanding reset token minted under the old UTC PHP clock may appear expired at cutover. The user can request a fresh reset link.

Existing values are left as written. A legacy application write that sent a UTC string to a `+07:00` session stored an instant seven hours early. A database-generated timestamp or a UTC string written in a UTC session can already represent the correct instant. The column retains no evidence of the writer's timezone. Before correcting historical values, back up the database and rehearse on a restored copy. Use independent event times and the cutover time to identify affected values by table, column, and record. Review a before-and-after report, obtain approval, and only update confirmed values with a guard against repeat or concurrent changes. Check the resulting instants in both `+07:00` and UTC sessions. Leave date-only and ambiguous values as recorded.

**Acceptance criteria.** Owners can update or clear personal fields and save valid preferences in English or Khmer. Invalid values, guest access, non-local unverified access, and cross-account Livewire saves are rejected. Deleting an account removes both dependent records. Existing authentication, locale switching, and appearance settings continue to work. The new migrations are tested on isolated SQLite.

**Limitations.** Date picker navigation and timezone suggestions use native browser controls and can vary by browser. Khmer copy needs native-speaker review. Age will be calculated when a feature needs it. Fitness measurements and unit conversion belong to later module specifications.

## 5. P1-004 — Onboarding (PL-02)

`/onboarding` (`onboarding.index`) guides eligible users through Welcome, Personal Profile, Preferences, and a final summary. Incomplete accounts entering the dashboard are sent to their saved step. Completed accounts go directly to the dashboard. Both routes use the existing authentication and email verification policy, including the local-only bypass. The onboarding redirect is applied to the dashboard entry point and can be reused for future protected modules. Logout, locale switching, verification, and settings retain their existing access rules.

The migration adds `users.onboarding_step` (steps 1–4, default 1) and nullable `users.onboarding_completed_at`. Existing accounts start incomplete without fabricated personal data. Profile and preference edits use the existing records and the same validation as Settings. Display name, birth date, and gender are optional and prefilled when saved. Biography remains in Settings. Birth dates use localized month names for display and DATE storage, while general dates retain DD/MM/YYYY.

Continue validates and saves the current step with its progress update. Back and Skip this step discard unsaved edits and preserve database values. The wizard resumes at the last persisted step after a new session. Language uses the existing account switcher and saves immediately, separately from the rest of the form. Changing language reloads the current step. A valid browser timezone is offered as an explicit suggestion. Without saved preferences, onboarding starts with Phnom Penh (`Asia/Phnom_Penh`), metric, and 12-hour time.

The summary uses the effective display name and saved preferences. Get started on the final step and Skip setup record completion and send the user to the dashboard. Repeated completion leaves the original timestamp intact. Livewire verifies the signed-in account and the persisted step before saving, including stale requests.

**Acceptance criteria.** Incomplete eligible accounts can resume, backtrack, skip optional steps, or finish. Invalid input and cross-account requests cannot change saved information. Guests are sent to sign-in, and unverified users outside local development must verify before onboarding. Completed accounts can open the dashboard and do not return to the wizard. The interface and validation are available in English and Khmer.

**Limitations.** Unsaved edits are kept on the open page and are discarded on reload, including a language switch. Native date and timezone controls can vary by browser. Khmer copy still needs native-speaker review. Choosing modules belongs to P1-005.

## 6. P1-005 — Life domains and module management (PL-04)

**Registry.** `config/workspace.php` defines features by stable, lowercase `snake_case` keys of up to 64 characters. Each entry specifies a translatable name and description, an icon, availability, and default visibility. A module specifies its parent domain key. Add a named route only when the supported feature has a working destination. Keep keys stable across changes to names and routes because saved preferences reference the keys.

**Availability.** Health & Fitness (`health_fitness`) and its implemented children, Fitness profile, Fitness goals, Fitness phases, and Body Progress, are visible by default. Body Progress includes Measurement History and Progress Analytics. Workouts, Nutrition, Fitness Journal, Progress Photos, Cardio, Sleep & Recovery, Supplements, and Habits remain roadmap items. Register each when its approved implementation is ready. No other life domain is registered.

**Storage and resolution.** `user_feature_preferences` stores a boolean visibility override per `(user_id, feature_key)` with a unique constraint and timestamps. The foreign key cascades on account deletion. Missing rows use the registry defaults, including for existing accounts and newly released features. Saving the default removes that feature's override. `FeatureRegistry::visibleTo()` returns available features that are visible by preference or default. A module also requires a visible parent domain. Hiding a domain leaves child overrides intact so they apply again when the domain is shown. Retired keys are ignored during resolution. Visibility updates reject unknown and unavailable keys.

**Settings and authorization.** My Modules (`/settings/modules`, `modules.edit`) uses the existing settings layout. The Health & Fitness switch is labeled in English and Khmer, explains that hiding keeps data, and shows a confirmation after Save. Route and Livewire access follow the existing authentication and verification policy, including the local-only bypass. Saves use the current user's relationship and reject stale requests from another account. Visibility controls presentation. Each domain route and action still enforces its own policies and scopes queries to authorized records.

**Integration.** Navigation and the dashboard use `FeatureRegistry::visibleTo()` through `WorkspaceNavigation` as documented in P1-006. Data and individual preferences are retained when a feature is hidden. Onboarding remains a separate four-step flow.

**Acceptance criteria.** The default applies without inserting records. Eligible users can hide and restore the workspace and see the choice after reopening settings. Parent visibility and availability override display of child modules while preserving their individual choices. Invalid keys, duplicate overrides, and unauthorized or stale writes are rejected. Deleting an account removes its overrides. Both locales render the settings page and confirmation, and existing onboarding and personal settings tests pass on isolated SQLite.

**Limitations.** The workspace preference is managed in Settings. Tracking modules remain pending. Review Khmer wording with a native speaker. Module timestamps follow the application and database session rules in P1-003.

## 7. P1-006 — Navigation and dashboard (PL-05)

**Application shell.** The authenticated layout uses the ISL MYself wordmark, a desktop sidebar, and a mobile drawer with a compact header. The shared account menu provides account settings, appearance access for eligible users, and logout. The existing language switcher and Flux light, dark, and system modes remain available. Navigation has a skip link, current-page indicators, and room for wrapped labels in English and Khmer.

**Navigation.** Workspace links to Overview. Life domains shows effective domains and their authorized destinations. Personal links to Settings and My Modules for eligible accounts. `WorkspaceNavigation` consumes `FeatureRegistry::visibleTo()`. It ignores unavailable entries and includes a domain or module link only when the user can use the declared ability and its named GET route resolves without supplied parameters. Unlinked domains can appear as non-interactive labels. The controller passes the same resolved domains to the dashboard and its shell, so both surfaces use one preference lookup. Visibility controls presentation. Routes and actions still enforce verification, onboarding, and feature-specific authorization as appropriate.

**Overview.** The dashboard greets the user by their effective display name and shows their current local date as DD/MM/YYYY. Domain cards use registry names, icons, and descriptions. The Health & Fitness card opens the workspace, and P2-008 adds summaries and shortcuts for visible fitness modules. Quick access links lead to Personal Profile, Preferences, and My Modules. When all domains are hidden, the empty state links to My Modules and leaves saved choices intact. Cards and shortcuts stack at smaller widths.

**Future integration.** Register a working named GET route and its authorization `ability` alongside localized metadata to surface a destination. Keep its own route and action authorization in place. Supported child modules can appear in both the sidebar and domain card through the same registry entry.

**Acceptance criteria.** Guests, incomplete accounts, and unverified accounts outside local development follow the existing access rules. Eligible users see the right greeting, local date, and translated shell. Hiding or restoring a domain updates both surfaces for that account. Missing routes, unavailable modules, and denied destinations are omitted. Settings remain accessible when no domains are visible.

**Limitations.** Dashboard content reflects implemented features. Domain-specific metrics and activity summaries depend on future modules. Khmer copy requires native-speaker review.

## 8. P1-007 — Review and exit criteria

**Development acceptance passed.** P1-001 through P1-006 are complete for local development. The Phase 1 implementation baseline is `02901fc`. The PRD describes the full public release. The scope delivered here is the foundation for Goals and Body Progress.

- Fortify registration, sign-in, password recovery, verification, and account security remain in use. The email verification bypass applies only in `local`. Protected routes and Livewire updates enforce verification elsewhere. Personal settings writes and onboarding updates are scoped to the signed-in account.
- English and Khmer locale selection, light/dark/system appearance, private profiles, timezone and unit preferences, and the resumable four-step onboarding flow work with the authenticated shell. The overview uses the effective display name and local date. The sidebar and overview agree when a user hides or restores a domain.
- Account deletion is password-confirmed in the existing flow. SQLite covers deletion of the user's profile and preference records. Read-only inspection of the development MariaDB schema confirmed cascading foreign keys for profiles, personal preferences, feature preferences, and passkeys.
- All 11 existing migrations are applied on development MariaDB 10.4.32. The regression suite builds a fresh schema in isolated SQLite memory. The application timezone is `Asia/Phnom_Penh` and the Laravel MariaDB session reports `+07:00`. Reported verification did not rerun migrations or write records on the development database.

**Verification.** The asset build passed on Windows with `npm.cmd run build`. `composer ci:check` passed Pint, PHPStan, and 134 tests with 657 assertions. `git diff --check` passed. GitHub Actions was reported green for `02901fc`. This review reused P1-006 browser checks for English and Khmer, desktop and mobile navigation, theme changes, keyboard access, and workspace hiding and restoration.

**Phase 2 readiness.** No blocker was found for detailed planning. Fitness modules can register under `health_fitness` with a named GET route that resolves without parameters and a matching authorization ability. Protected entry points can reuse the authentication, verification, and completed-onboarding middleware. Scope records to the owning user and enforce record policies on reads and writes. Use `UserPreference::localDate()` for personal calendar dates and `DateDisplay` for DD/MM/YYYY presentation. The metric and imperial preferences are available. The engineering guidelines specify canonical metric storage and display conversion for future measurements. Use migrations and ownership tests with the existing isolated Pest setup. Phase 2 implementation requires separate approval.

**Deferred public deployment requirements.**

- Configure production SMTP and test delivery, verification, and recovery on the deployed HTTPS origin. Complete registration abuse protection and further authentication hardening. Configure and verify production passkeys on that origin.
- Select maintained hosting and database infrastructure and define backup and recovery policies. Rehearse migrations and restoration on the deployment target.
- Define personal data export and the full account lifecycle, including retention, session and reset-token cleanup, and treatment of future domain records and files.
- Finalize the adult eligibility policy and have a native speaker review Khmer translations.
- Investigate any historical timestamp correction using the process in P1-003. Changes to confirmed affected records require approval.

## 9. Open decisions and later specifications

Adult eligibility and privacy/retention policy remain pending. The implemented locale, preference, and onboarding defaults are documented in the corresponding sections. Final wordmark/logo and Khmer copy are subject to owner review. Workouts, nutrition, journals, analytics, administration and social sharing require subsequent specifications.

## 10. Phase 2 — Goals and Body Progress

P2-001 through P2-008 are implemented. P2-009 verified the Phase 2 exit criteria.

| Task | Scope |
| --- | --- |
| P2-001 | Fitness workspace |
| P2-002 | Fitness profile |
| P2-003 | Fitness goals |
| P2-004 | Fitness phases |
| P2-005 | Body measurements |
| P2-006 | Measurement history |
| P2-007 | Progress analytics |
| P2-008 | Dashboard integration |
| P2-009 | Phase 2 closeout |

### P2-001 — Fitness workspace

**Route and authorization.** `GET /fitness` (`fitness.index`) requires authentication, email verification under the existing local-only bypass policy, completed onboarding, and the `access-fitness` ability. The ability checks onboarding completion and reuses the existing account eligibility rule. Users with incomplete onboarding are redirected to setup. Visibility preferences control links on the dashboard and navigation. An eligible user can still open the URL after hiding the domain.

**Registry and navigation.** The existing `health_fitness` entry adds `fitness.index`, `access-fitness`, and a translated description of planned tracking. `WorkspaceNavigation` resolves the link for eligible users. The sidebar and dashboard reuse the same entry and continue to honor existing per-user overrides, including the all-domains-hidden empty state. Unavailable trackers remain unregistered.

**Workspace.** The Health & Fitness page uses the shared shell and an Overview breadcrumb. P2-002 through P2-005 add working Fitness profile, Fitness goals, Fitness phases, and Body Progress destinations when visible. The workspace supports English and Khmer, the existing appearance modes, and mobile and desktop layouts. Khmer copy requires native-speaker review. P2-001 required no migration.

**Acceptance criteria.** Eligible users can open the workspace from the dashboard and sidebar, see the active navigation item, and return via the Overview breadcrumb. Guests, unverified accounts outside local development, users with incomplete onboarding, and denied users follow their existing access rules. Hiding and restoring the domain changes navigation and dashboard visibility for that account while preserving direct access for eligible users. Both locales render the overview without fictional data or placeholder links.

### P2-002 — Fitness profile

**Purpose.** The private, optional profile stores a current reference height and self-selected fitness details. The responsive form prefills saved information, supports clearing each field, links to Preferences for units, and confirms successful saves. The available options and validation feedback support English and Khmer.

| Field | Storage and validation |
| --- | --- |
| `height_cm` | Nullable `DECIMAL(5,2)`, canonical centimeters. Height must be equivalent to 50–300 cm inclusive. These bounds are data-entry limits. |
| `training_experience` | Nullable string up to 32 characters. `beginner`, `intermediate`, or `advanced`. The user chooses using the descriptions on the form. |
| `activity_level` | Nullable string up to 32 characters. `sedentary`, `lightly_active`, `moderately_active`, `very_active`, or `extremely_active`. It describes overall daily activity. |
| `training_environment` | Nullable string up to 32 characters. `gym`, `home`, `outdoor`, or `mixed`. |

**Height conversion.** The form uses the account's saved metric or imperial preference. Metric entry accepts centimeters with up to two decimal places. Imperial entry uses whole feet from 0 to 9 and inches from 0 to 11.999 with up to three decimal places. A blank imperial part counts as zero when the other is filled. Both blank parts clear height. Conversion uses exactly 2.54 cm per inch, validates the combined height before rounding, and rounds once to two decimal places for storage. Imperial prefill uses up to three decimal places, rounded inward at the storage bounds so resaving the displayed number preserves the stored height. An open form must be reloaded if its units change elsewhere.

**Storage and ownership.** `fitness_profiles` has its own ID, timestamps, and a unique foreign key to `users` with cascade deletion. `User::fitnessProfile()` and `FitnessProfile::user()` are one-to-one. Existing accounts start without a record. Opening or saving an entirely blank new form leaves it that way. Clearing an existing profile sets its fields to null. Repeated saves update the same row. General profile information and dated fitness records remain in their respective models.

**Access and visibility.** `GET /fitness/profile` (`fitness.profile`) uses sign-in, the existing email verification policy and local-only bypass, completed onboarding, and `access-fitness`. The Livewire page rechecks that ability and the mounted account on later requests and writes through the signed-in user's relationship. The default-visible `fitness_profile` child of `health_fitness` uses the same ability and route in the registry. My Modules saves the child choice independently of its parent. The sidebar, dashboard, and fitness workspace show the link when both are visible. The fitness workspace distinguishes a blank profile from saved details without displaying the values. Eligible users can open their profile directly while its link is hidden.

**Acceptance criteria.** Owners can create, edit, and clear optional details in either unit system. Invalid values and unauthorized or stale writes leave saved data intact. A profile is unique to its owner and is deleted with that account. Module and domain visibility remove and restore links while preserving the data. The isolated SQLite suite covers validation, conversion, ownership, and integration.

**Limitations.** Height represents a current reference value. Historical measurements, fitness goals, phases, nutrition calculations, and recommendations follow their own specifications. Khmer wording requires native-speaker review. Apply the profile migration on the intended development database before opening the profile.

### P2-003 — Fitness goals (PL-06)

**Purpose and interface.** Eligible users can manage multiple private goals of any supported type. `GET /fitness/goals` (`fitness.goals`) uses the shared shell, breadcrumbs and paginated Active, Paused, Completed and Archived lists. Goal cards show title, type, status, start date, optional deadline and notes. Numeric goals show the current target in the account's units and provide paginated target history. Dates in lists and history use DD/MM/YYYY. The form uses native date controls. The interface supports English and Khmer, mobile and desktop layouts, and light, dark and system appearance.

| Type | Stable key | Target |
| --- | --- | --- |
| Body weight | `body_weight` | 20–500 kg inclusive in storage. |
| Waist circumference | `waist_circumference` | 30–300 cm inclusive in storage. |
| Custom goal | `custom` | User-defined title and optional notes. Completion is manual and there are no numeric versions. |

**Details and target validation.** Titles are required and limited to 120 characters. Notes are optional and limited to 2,000. Start date defaults to the user's local date and can be set from 01/01/1000 through that date. The optional target date must be on or after the start date. The start date, kind, and domain stay fixed after creation, preserving the initial target's effective date. Numeric goals require one value for `at_least` or `at_most` and two for `range`. A range must remain ordered at saved precision. Canonical bounds are technical data-entry limits. Server validation rejects nonfinite, zero, negative, malformed and out-of-range amounts.

**Units and precision.** Metric forms accept up to two decimal places. Imperial forms accept up to three and convert with exactly 0.45359237 kg per pound or 2.54 cm per inch. Validation checks converted values before rounding once to two decimal places for storage. Imperial prefill rounds inward at the bounds so an unchanged displayed value round-trips. Forms must be reopened or reloaded if the saved units change before submission.

**Schema and history.** `goals` belongs to `users` with cascade deletion. It stores the server-assigned `domain_key` (`health_fitness`), kind, details, status, civil `DATE` fields, completion and archive timestamps, and audit timestamps. The list index covers user, domain, status and ID. `fitness_goal_targets` belongs to `goals` with cascade deletion and stores the comparison, `DECIMAL(5,2)` lower or single value, nullable upper value, `effective_from` DATE and creation timestamp. Numeric goals create an initial version on the start date. Edits append a version on the user's current local date only when the canonical target or comparison changes. Historical lookups use the last version whose stored effective date is on or before the requested day, breaking same-day ties by highest ID. Timezone and unit preference changes leave historical dates and values intact. A later-dated version applies again when the user's local calendar reaches its effective date. Transactions keep details and target versions consistent on failed or concurrent saves.

**Lifecycle.** Goals start active. Active goals can pause, paused goals can resume, and either can be edited, completed or archived. Completed goals can be archived. Archived goals are terminal. Completed and archived goals retain read access and target history. Completion and archive require confirmation and record their first timestamp. Repeated requests for the same status preserve timestamps, and archiving preserves any completion time. Deadlines and target values never cause automatic status changes. Individual goal deletion is unavailable.

**Authorization and visibility.** The route uses sign-in, the existing email verification policy with its local-only bypass, completed onboarding, and `access-fitness`. A goal policy and user-scoped queries protect reads, drafts, edits, transitions and history. Livewire checks the mounted account on each request and returns 404 for inaccessible goals. `fitness_goals` is a default-visible child of `health_fitness` and appears in navigation and on the fitness overview. The overview shows the signed-in user's active goal count or an empty state. My Modules preserves the user's independent Goals choice when the parent is hidden. Direct access for eligible users and saved records are independent of visibility.

**Acceptance criteria.** Owners can create and edit goals in the supported types and units, use lifecycle actions and filters, and view their own history. Invalid and denied changes leave stored records intact. Atomic writes, date boundaries, conversion round-trips, status timestamps, visibility and account deletion are covered by isolated database tests. No goal is required during onboarding.

**Progress and deferred requirements.** P2-007 evaluates numeric goals against saved weight and waist readings and shows summaries on active and paused cards while Body Progress is visible. Goals may be linked to fitness phases using the optional association in P2-004. Recurring goals remain pending under PL-06, and exercise-specific, nutrition and other specialized goals remain pending until their data sources exist. Khmer wording requires native-speaker review. Apply both migrations to the intended development database before using the Goals page.

### P2-004 — Fitness phases (FT-09)

**Purpose.** A phase records a user's chosen fitness focus for a period of time. Phases are optional and private. Selecting a type does not create goals, prescribe training, or assign nutrition targets.

| Stable key | Type |
| --- | --- |
| `muscle_gain` | Muscle gain (Bulking) |
| `fat_loss` | Fat loss (Cutting) |
| `recomposition` | Body recomposition |
| `maintenance` | Maintenance |
| `strength` | Strength development |
| `general_fitness` | General fitness |
| `custom` | Custom |

**Records and lifecycle.** `fitness_phases` belongs to `users` with cascading deletion and an index on account, end date, and start date. It stores a supported type, required title up to 120 characters, optional notes up to 2,000 characters, start and nullable end `DATE` fields, a nullable `ended_at` timestamp, and audit timestamps. An active phase has both end fields null. An ended phase has both populated. Each user may have one active phase and multiple ended phases. Users explicitly end the active phase before starting another. They may edit its type, title, and notes. Its start date stays fixed. Ended phases are read-only. Repeated end submissions preserve the first saved end date and timestamp.

**Dates and overlap.** Start and end default to the owner's current local day. Start dates range from 01/01/1000 through that day. End dates may equal or follow the start but cannot be after the local day. Periods use `[start_date, end_date)`. The phase includes its start date, and its end date is the first day outside it. Users can end and start consecutive phases on the same day. A phase starting and ending on the same day contributes zero full days and overlaps no other interval. A new active period is open-ended, so backdating into or before a nonempty later historical period is rejected. Changing timezone leaves stored civil dates intact. Calendar duration counts the difference between date values and uses the user's local day for an active phase. Lists and details use DD/MM/YYYY. Native date inputs follow the browser's regional format.

**Goal links.** `fitness_phase_goal` uses cascading foreign keys and a composite primary key on phase and goal. Users may link their own active or paused `health_fitness` goals and remove existing links while the phase is active. Goals stay independent and may belong to several historical phases. Ending a phase preserves its links, and completion or archive of a linked goal preserves those links. Phase and link operations preserve goal targets, target versions, and lifecycle timestamps. History details label displayed goal statuses as current. A link records the user's organization choice and carries no claim about goal activity throughout the phase.

**Authorization and concurrency.** The `fitness.phases` route requires authentication, existing email verification with the local-only bypass, completed onboarding, and `access-fitness`. The multi-file Livewire page locks the mounted account and modal record IDs, validates inputs, and scopes reads to the signed-in account. `FitnessPhasePolicy` authorizes reads and writes, hides inaccessible records, and denies edits or link changes on ended phases. `ManageFitnessPhase` acquires a pessimistic lock on the account row before checking for an active phase, validating periods, or updating records and links in the transaction. Goal linking also locks the selected, owned goal before checking its status.

**Interface and visibility.** Users can switch between Current phase and paginated History, start or edit a phase, manage links, and confirm an end date from the overflow menu. History offers read-only details and linked goals. The default-visible `fitness_phases` child of `health_fitness` appears in desktop and mobile navigation and on the fitness overview, with the current phase or an empty state. My Modules supports an independent visibility choice. Hiding the module or its parent preserves all data and authorized direct access. The page supports English and Khmer and light, dark, and system appearance.

**Acceptance criteria.** Eligible users can optionally create, edit, and end a phase with valid civil dates. Same-day transitions, non-overlap rules, transactional rollback, read-only history, account isolation, and cascade deletion are covered by isolated tests. Goal links are unique, account-scoped, and preserved after ending. The existing Goals lifecycle and target history continue to pass their regression tests.

**Limitations.** Scheduled phases, reopening or deleting individual phases, and historical goal status tracking are deferred. P2-007 supports read-only phase statistics and comparison. Khmer wording needs native-speaker review. Apply both migrations to the intended development database before using Fitness phases.

### P2-005 — Body measurement logging

**Daily records.** An eligible user may log one private record per civil date. The form opens on the user's current local date and accepts backdates through 01/01/1000. The date picker loads the saved record for a day when one exists. A new record cannot be dated in the future. Normal edits keep the saved date fixed, including after a timezone change places it beyond the user's current local day. Date corrections use the explicit P2-006 workflow. Notes are optional and limited to 2,000 characters. At least one measurement is required, and clearing an individual reading is supported while another remains.

| Group | Canonical fields | Inclusive entry bounds |
| --- | --- | --- |
| Primary | `weight_kg`, `waist_cm` | 20–500 kg and 30–300 cm |
| Composition | `body_fat_percentage` | 0.01–100% |
| Upper body | `neck_cm`, `chest_cm`, `left_upper_arm_cm`, `right_upper_arm_cm` | 1–300 cm each |
| Lower body | `hip_cm`, `left_thigh_cm`, `right_thigh_cm`, `left_calf_cm`, `right_calf_cm` | 1–300 cm each |

**Storage and conversion.** `body_measurements` stores a primary key, an owner foreign key with cascade deletion, a `DATE` stored and serialized as `Y-m-d`, twelve nullable `DECIMAL(5,2)` readings, optional notes, and audit timestamps. A unique index covers owner and date. Weight and circumferences use canonical kg and cm. Forms accept up to two decimal places in metric or up to three in imperial through the exact shared factors of 0.45359237 kg per pound and 2.54 cm per inch. The server rejects malformed, nonfinite, nonpositive, and out-of-range readings. The converted value is checked against the inclusive technical bounds before storage rounds half up to two places. Imperial prefill rounds inward at the bounds so unchanged values round-trip. Body fat is self-reported, accepts two decimal places in either system, and uses percentage units.

**Updates and privacy.** Saves lock the owner and check the persisted measurement preference in a transaction before recording changes. A duplicate form cannot overwrite a newly created record. Edits compare a content snapshot so changes made within the same second are also detected. If an entry or its units have changed, the form offers to reload the saved entry. The route and Livewire actions enforce the authenticated owner's access, completed onboarding, the existing local-only verification bypass, and `access-fitness`. Inaccessible records return 404, and a form mounted under a different account cannot save.

**Interface.** `GET /fitness/body-progress` (`fitness.body-progress`) shows the latest non-null weight, waist and reported body fat independently, each with its own date, and the five latest daily records with an edit action. The reusable latest-value lookup is account-scoped and supports each measurement field. When saved, Fitness Profile height is a separate read-only reference. The form shows the owner's phase for the selected date using the inclusive start and exclusive end. This context has no stored phase link and leaves goals and phases independent. Secondary form sections expand for saved readings and validation errors. Lists use DD/MM/YYYY, and date inputs use the browser's regional display.

**Visibility and acceptance.** The default-visible `body_progress` child of `health_fitness` appears in navigation, My Modules, and the fitness workspace. The workspace shows the signed-in user's latest measurement date or an empty state. Hiding the module or its parent preserves records and direct access for eligible users. The page uses English and Khmer and light, dark, and system appearance. Isolated tests cover validation, conversion, past and future dates, stale saves, privacy, latest readings, phase dates, and visibility.

**Limitations.** Progress photos are deferred. Khmer wording needs native-speaker review. Apply the body measurements migration to the intended development database before using Body Progress.

### P2-006 — Measurement History (FT-08)

**Route and layout.** Body Progress links to `GET /fitness/body-progress/history` (`fitness.body-progress.history`). History uses the existing `body_progress` visibility preference and includes a link back to Body Progress. Results show a matching record count, with a desktop table, mobile cards, and contextual actions. Dates display as DD/MM/YYYY. The table shows date, weight, waist, and reported body fat, with a column for the selected secondary measurement when applicable. Missing readings show a dash with accessible text.

**Filters and pagination.** Changes to dates, measurement type, phase, or sort order refresh results automatically. Optional start and end dates are inclusive. A reversed range or invalid date shows localized feedback and identifies the displayed results as belonging to the last valid filters. Correcting the range refreshes the results. The measurement picker uses the supported fields and filters for non-null values. Users can select one of their own phases or dates outside all of their phases. Phase start dates are inclusive, end dates exclusive, active phases open-ended, and zero-day phases contain no dates. Filters combine and sort by measurement date, newest first by default or oldest first on request. Results paginate 15 at a time. A changed valid filter or a reset returns to page one.

**Details and edits.** The detail dialog shows saved readings in the user's units, grouped as primary, composition, upper body, and lower body. It also shows notes and the phase covering the measurement date when present. Body fat is user-reported. Both pages share the same Livewire measurement editor, exact conversion, numeric validation, and save action. Editing readings or notes preserves the civil date and requires at least one reading.

**Date correction.** A separate confirmation shows the original date and accepts a valid, unoccupied civil date through the user's current local day. An unchanged submission leaves timestamps intact. A correction preserves the record ID, creation timestamp, readings, and notes. Changing the date updates `updated_at`, chronological order, and derived phase membership. Destination collisions leave both records intact and return localized feedback.

**Deletion and ownership.** The confirmation identifies the date and explains that the entire record and notes will be permanently removed. Deleting the final result on a page selects the last available page. The existing authentication, local-only verification bypass, onboarding, and `access-fitness` ability apply. Reads and mutations are owner-scoped. Correction and deletion lock the account before rechecking ownership, permission, and the record snapshot. Stale confirmations cannot overwrite or discard newer data. The existing owner/date unique constraint remains the final integrity check. These operations leave goals, targets, profiles, and phases independent.

**Acceptance and limitations.** History, Body Progress, the workspace, and Progress Analytics read the same records. Removing the latest value reveals the previous non-null value for that field, or an empty state if none remains. The interface supports English and Khmer and light, dark, and system appearance. Tests cover combined filters, phase boundaries, pagination, edits, date correction, deletion, and private access. The task requires no new migration. Exports, bulk deletion, and public deployment retention policies remain deferred. Khmer copy needs native-speaker review.

### P2-007 — Fitness Progress Analytics (FT-08, FT-09, FT-10)

**Route and navigation.** `GET /fitness/body-progress/analytics` (`fitness.body-progress.analytics`) provides Measurement Trends, Goal Progress, and Fitness Phase Analysis. Body Progress links to analytics, which links back to Body Progress and Measurement History. Goal cards and the Fitness Phases page link to the relevant section when Body Progress is visible. There is no separate visibility setting.

**Reactive filters.** Selection changes refresh the relevant charts and statistics. Choosing a custom range reveals both date inputs. The previous valid results and period labels remain visible while the user completes or corrects the range. Choosing a preset applies it immediately. Selecting a different phase clears its prior dates, and removing a comparison clears that slot's dates. Both dates are needed when a user supplies an optional phase range. The existing 366-day limit still requires a bounded range for long phases.

**Trends and query limits.** The twelve existing measurement fields support presets for 7, 14, 30, 90, and 365 days, with 30 days selected by default. Presets end on the user's current local day. Custom ranges are inclusive and allow up to 366 civil days. An optional phase filter intersects those dates with an owned phase. Each query selects the requested measurement and date, filters out null readings, and orders by measurement date. The read-only view recalculates after saved values or dates change, or a record is deleted.

**Statistics and charts.** A period shows the reading count, first and latest recorded values with their actual dates, minimum, maximum, arithmetic mean, and latest minus first. Weight and circumferences can also show relative change as the difference divided by the first reading times 100. Reported body fat differences use percentage points. A single reading permits a value and count but has no measured change. Empty periods show an empty state. SVG dots use actual calendar spacing, and straight lines only connect observed readings. The chart has a textual data table, finite axes for constant readings, and localized labels. Arithmetic uses canonical values and exact conversion to metric or imperial at display time.

**Current numeric goals.** Weight goals use weight, and waist goals use waist circumference. The current version is the last target effective on or before the user's local day, with greatest ID winning ties. The earliest and latest non-null readings from that version's effective date through today determine the baseline and current value. Earlier measurements remain historical. The card shows current satisfaction independently of lifecycle. Custom goals are evaluated manually.

| Condition | Satisfaction and distance | Progress when the baseline is outside the target and there are at least two readings |
| --- | --- | --- |
| At least | Current ≥ target. Distance is `max(0, target − current)`. | `(current − baseline) / (target − baseline) × 100` |
| At most | Current ≤ target. Distance is `max(0, current − target)`. | `(baseline − current) / (baseline − target) × 100` |
| Range | Both boundaries are inclusive. Outside readings report distance to the nearer boundary. | Range evaluation uses below, within, or above. |

Progress percentages are clamped to 0–100%. A missing effective target, missing readings, one reading, or a baseline that already satisfies a threshold gets its own state. The latest reading can move out of a formerly satisfied target. Analytics leaves lifecycle states, deadlines, and all target versions untouched.

**Historical targets.** Each reading is evaluated using the version effective on its measurement date. Thresholds and range bands terminate at the next revision boundary, including comparison changes. The highest-ID same-day version applies for that entire date. The initial chart segment uses the effective version at the visible start when applicable. Targets begin at or after the goal's start date. Completed and archived goals remain available for historical review. The displayed lifecycle badge is the goal's current stored status.

**Phase comparison.** One or two distinct owned phases use the same selected field and separate analysis periods. Phase start is inclusive, end is exclusive, and active phases cap the analysis at the local day. Zero-day phases have no readings. A phase of more than 366 days requires an explicit bounded period inside its dates. Each side shows its own dates, first and latest actual readings, change, count, minimum, maximum, and average. Phase comparisons are descriptive. Goal links identify organization choices.

**Privacy, acceptance, and limitations.** Routes and Livewire requests enforce sign-in, the existing local-only verification bypass, completed onboarding, and fitness policies. Goal and phase IDs are owner-scoped and reauthorized. Hidden modules retain authorized direct access. Goal cards batch indexed first and latest reading lookups for each paginated group of goals. Historical target queries fetch at most one revision per date and the version effective at the range start. There are no new tables, derived records, or dependencies. Tests cover calculation boundaries, date and ownership restrictions, target revisions, phase comparisons, and measurement changes. P2-008 reuses these calculations for overview summaries. Khmer copy needs native-speaker review.

### P2-008 — Fitness Dashboard Integration (PL-05)

**Main dashboard.** `/dashboard` keeps the personalized greeting, local calendar date, domain navigation, and settings shortcuts. A separate Health & Fitness section appears when the authorized domain is visible. Its cards show latest weight and waist, active goals, the current phase, and the optional fitness profile's saved-details state. Recent measurements show the three latest daily records by measurement date, with available weight and waist and a count of additional readings. The section links to full history.

**Health & Fitness workspace.** `/fitness` uses the same profile, goal, phase, and Body Progress cards. The phase card shows localized type, start date, and elapsed calendar days. Body Progress adds the latest reported body fat when available and a 30-day summary for each field. The workspace retains its dedicated module destinations and links to Measurement History and Progress Analytics.

**Quick actions.** Dashboard links request `action=log` on Body Progress, `action=create` on Goals, or `action=start` on Fitness Phases. Each destination recognizes its exact action, checks authorization and visibility, and uses Livewire initialization to open its existing form. GET requests prepare the destination without saving anything. The phase shortcut opens the current phase when one exists, and a stale start request leaves that phase in view. The analytics shortcut opens the existing trends page.

**Measurements and goals.** Latest readings resolve independently, show their saved civil dates, and retain those dates after a preference change even if a reading is now ahead of the local day. The trend window lasts 30 inclusive days ending on the user's local day. Only saved readings contribute. An empty series has an empty state, a single reading shows its value, and multiple readings show first-to-latest change without a positive or negative judgment. The active count includes every active goal, and each overview shows at most three in descending goal ID order. With Body Progress visible, numeric goals reuse the P2-007 effective-target, eligible-reading, satisfaction, distance, and progress rules. Custom goals show their saved title and status.

**Visibility and query boundaries.** Both controllers pass one `WorkspaceNavigation` result to the overview and sidebar. `FitnessDashboard` loads only visible, authorized module summaries from the current owner's records. Hidden Body Progress also suppresses measurement-derived goal progress. If all children are hidden, the overview links to My Modules. Hiding the parent removes the dashboard section and preserves eligible direct access. Goal readings and workspace trends are batched. No analytics results are persisted.

**Acceptance and limitations.** Both overviews use English and Khmer and the existing appearance settings. Tests cover navigation, local dates, measurement and target updates, limits, and hidden data. Full history, detailed analytics, and record management remain on their dedicated pages. Workouts, nutrition, activity feeds, dashboard customization, and native-speaker Khmer review remain future work. The approved FT-01 exercise demonstration requirement remains Phase 3 planning.

### P2-009 — Review and exit criteria

**Development acceptance passed.** P2-001 through P2-008 satisfy the approved Phase 2 scope on implementation baseline `58fc01f`. Phase 2 is complete for local development. Public launch has separate exit criteria.

| PRD requirement | Verified Phase 2 scope |
| --- | --- |
| PL-05 — Dashboard | Personalized local date, authorized module navigation, fitness summaries, recent measurement records, and form-opening shortcuts. |
| PL-06 — Goals | Private one-time weight, waist, and custom goals with manual lifecycle controls, numeric target revisions, and historical progress. Recurring and specialized goals remain deferred. |
| FT-08 — Body measurements | Optional private logging, independent latest values, filtered history, date correction and deletion, trends, and consistent metric and imperial units. |
| FT-09 — Fitness phases | A current phase, non-overlapping historical periods, preserved goal links, and comparisons based on measurement dates. |
| FT-10 — Basic analytics | Body measurement trends, effective-target evaluation, and phase comparisons. Nutrition averages and workout consistency remain deferred. |

**Functional acceptance.** A disposable Chrome account skipped onboarding, saved timezone and unit preferences and a fitness profile, created numeric and custom goals, started a phase, and linked both goals. It logged three measurement days, edited a reading, revised the numeric target, and reviewed both target versions and the chart. Date correction and deletion updated chronological order, independent latest readings, goal progress, and both overview pages. Ending a phase and starting another on its exclusive end date reassigned the boundary reading to the new phase while preserving the prior phase's links. Regression tests also verified that profiles, goals, phases, and measurements can be used independently.

**Security and data integrity.** Routes enforce sign-in, completed onboarding, and fitness access. Email verification bypasses apply only in `local`. Policy and regression checks cover owner-scoped reads and writes, stale Livewire accounts, association ownership, corrections and deletion, private analytics, and account deletion cascades. Both overviews resolve visibility on the server before loading summaries. Hidden modules preserve authorized direct access. Goal edits retain target versions and resolve same-day revisions by highest ID. Account-row locks serialize phase changes and measurement writes. Measurement snapshots reject stale edits, corrections, and deletions. Unit and timezone preference changes preserve canonical readings and stored civil dates. No closeout defect required a code change.

**Database inspection.** Read-only inspection of development MariaDB `10.4.32-MariaDB` found all 17 migrations applied. `fitness_profiles`, `goals`, `fitness_goal_targets`, `fitness_phases`, `fitness_phase_goal`, and `body_measurements` use InnoDB. The schema enforces unique profiles per owner, unique owner/date measurements, and a composite phase/goal primary key. It also has the expected cascading foreign keys and an index on goal, effective date, and ID for target versions. Aggregate checks returned zero duplicate active phases, overlapping nonempty phase pairs, inconsistent phase dates, and invalid phase-to-goal links. The application uses `Asia/Phnom_Penh`, and the database session uses `+07:00`. Server timezone follows `SYSTEM`, which reported `Asia/Bangkok`. The review used only read queries and migration status on the development connection.

**Verification.** `npm.cmd run build` passed with the existing advisory for optional `fontaine` font fallbacks. `composer ci:check` passed Pint, PHPStan, and 417 Pest tests with 2,614 assertions. `git diff --check` passed. The test guard remains enabled and rejected a file-backed SQLite configuration before any database file was created. The GitHub Actions push run for the exact implementation baseline completed successfully. [GitHub Actions run](https://github.com/Nasak-Ny/isl-myself/actions/runs/46808574614)

**Browser and performance review.** The disposable run checked English desktop, Khmer at 360 px, light, dark and system appearance, goal date alignment, long text wrapping, overflow actions, modal confirmations, dashboard shortcuts, and keyboard access to the chart's table. Previous Phase 2 browser checks cover mobile history and module hiding and restoration. Both overviews use one resolved navigation result and share batched summaries. Recent lists, history pages, and trend periods are bounded, and charts use allowlisted measurement fields. History and analytics selectors still load all owned goal or phase labels where applicable. Large option lists remain a scaling consideration.

**Deferred product requirements.** Phase 3 covers the exercise catalog, workout programs, session logging, and workout history. Recurring and specialized goals, nutrition and workout analytics, progress photos, the broader activity feed, and the remaining public release scope are deferred.

**Deferred public deployment requirements.** Configure production SMTP and verify registration, email verification, and recovery on the deployed HTTPS origin. Complete abuse protection and authentication hardening, including production passkey configuration. Select maintained hosting and database infrastructure and rehearse backups and restoration. Define export, retention, and the full account lifecycle, including session and reset-token cleanup. Finalize adult eligibility and complete native-speaker Khmer review. The historical timestamp investigation remains open under P1-003. Correcting confirmed records requires separate approval.

**Phase 3 readiness.** No blocker was found for detailed Workout Management planning under FT-01 through FT-04. The existing navigation, ownership rules, local-date conventions, isolated tests, and canonical measurement helpers provide the foundation. FT-01 retains optional animated GIF, animated WebP, and short video demonstrations accessible from the catalog and workout logger. Guidance can cover equipment, muscles, instructions, and common mistakes. Demonstrations require anatomical and movement accuracy review, including generated assets. Exercises remain usable without media.

Phase 3 planning must define equipment-specific load recording. Cover total barbell weight including the bar, plate-loaded weight per side, weight per dumbbell, machine-indicated resistance, bodyweight exercises, and added or assisted weight. Historical sessions must preserve the original load-recording convention when an exercise or program changes. Phase 3 requires separate approval.

## 11. Phase 3 — Workout Management

| Task | Scope |
| --- | --- |
| P3-001 | Exercise Catalog |
| P3-002 | Workout Programs |
| P3-003 | Workout Session Logging |
| P3-004 | Workout History |
| P3-005 | Progressive Overload Tracking |
| P3-006 | Personal Records |
| P3-007 | Workout Analytics |
| P3-008 | Dashboard Integration |
| P3-009 | Phase 3 Review and Closeout |

P3-001 implements the exercise catalog for FT-01 and establishes catalog metadata for FT-02 through FT-04 and FT-17. P3-002 implements private workout templates for FT-02. P3-003 implements session logging for FT-03. P3-004 implements private workout history for FT-04. P3-005 implements exercise-specific progression, P3-006 implements lifetime personal records, and P3-007 implements activity and comparable load-volume for FT-17. P3-008 integrates workout summaries into the overviews for PL-05. P3-009 records the development exit review.

### P3-001 — Exercise Catalog

**Data and ownership.** `exercises` has a nullable `user_id`. Shared exercises have no owner and have a unique stable `catalog_key`. Personal exercises have an owner and no catalog key. The server assigns ownership. Names allow up to 120 characters, including the optional Khmer name for shared exercises. Instructions and common mistakes each allow up to 4,000 characters in the personal editor. Nullable Khmer text columns provide optional translations for shared names and written guidance. English shared content provides a fallback. Personal names and guidance display as entered.

`exercise_muscles` stores an exercise ID, a stable muscle key, and a primary or secondary role. A unique exercise and muscle pair prevents duplicate roles. Every personal exercise requires a primary muscle. Details and assignments save together in a transaction. Deleting an account cascades through its personal exercises and muscle associations. Shared records are unaffected.

**Classifications.** Muscle keys are `chest`, `shoulders`, `triceps`, `biceps`, `forearms`, `lats`, `upper_back`, `traps`, `lower_back`, `abdominals`, `obliques`, `glutes`, `quadriceps`, `hamstrings`, `calves`, `adductors`, and `abductors`. Equipment keys are `barbell`, `dumbbell`, `kettlebell`, `cable`, `smith_machine`, `plate_loaded_machine`, `selectorized_machine`, `resistance_band`, `bodyweight`, and `other`. Equipment and muscle labels are localized.

| Tracking mode | Compatible load convention |
| --- | --- |
| `weight_reps` | Requires a numeric-load convention below |
| `reps` | Bodyweight or no convention |
| `duration` | No load convention |

| Load convention | Meaning |
| --- | --- |
| `total_weight` | Total external load, including a known bar weight where applicable |
| `per_side` | Load recorded on one side |
| `per_dumbbell` | Load of one dumbbell |
| `machine_indicated` | Resistance indicated by the equipment |
| `bodyweight` | Repetitions without external load or assistance |
| `added_weight` | Additional external load above bodyweight |
| `assisted_weight` | Assistance supplied by the equipment |

The editor suggests total external weight for barbells and kettlebells, per-dumbbell weight for dumbbells, per-side weight for plate-loaded machines, machine-indicated resistance for selectorized, Smith, and cable machines, and repetitions for bodyweight, bands, or other equipment. Users can select a compatible convention for the actual equipment. Catalog entries can override these suggestions. Added and assisted weight require future numeric inputs. The catalog stores no set values and infers no bodyweight, bar weight, starting resistance, or pulley ratio. Future sets must retain the original metadata needed to interpret and compare a load, including its convention, tracking mode, and comparable equipment context. Record numeric loads in canonical metric units and retain the meaning of historical sets when catalog or program definitions change.

**Shared catalog and lifecycle.** Run `php artisan db:seed --class=ExerciseCatalogSeeder --no-interaction` explicitly after migrating the intended database. The seed provides 62 exercises across all 16 muscle groups, including separate equipment variants. It updates maintained shared fields and muscle roles by stable key while preserving IDs, retirement state, independently reviewed media, and any localized written instructions maintained apart from the seed. Remove a shared entry from active browsing by setting its archive timestamp through a reviewed application-maintenance change. Omitting a key from the seeder leaves its existing row intact. Retain stable keys and archived rows for future historical references.

Personal owners can create, edit, archive with confirmation, browse archives, and restore. Archive and edit detect stale metadata and muscle assignments. There is no individual permanent deletion, shared administration interface, or exercise-copy action in this release.

**Navigation, search, and permissions.** `/fitness/exercises` (`fitness.exercises`) uses authentication, the existing email verification policy and local bypass, completed onboarding, and the `access-fitness` ability. Initial and Livewire requests enforce access. Policies scope lookups to active shared exercises and owned exercises, reject shared mutations and cross-account reads or mutations, and reject stale mounted requests after account changes. Exercise Library is visible by default under Health & Fitness. My Modules controls visibility, and eligible direct access and saved records are preserved.

The localized catalog searches both shared name fields and the personal name, combines source, equipment, and muscle filters, and can match either muscle role or a selected one. Search updates after 400 ms of inactivity and selections update on change. Active exercises are the default. Archived results show only the signed-in user's records. Results are counted and ordered by the active locale's displayed name with ID as a tiebreaker. Each page contains up to 15 rows. Changing valid filters or clearing all filters returns to page one. The exercise detail component shows equipment, roles, recording guidance, and optional instructional content.

**Instructional media.** Shared metadata can reference an animated GIF or WebP or an MP4 or WebM video, plus an optional static PNG or JPEG poster. To publish, document original authorship or the applicable license and review movement and anatomical accuracy. Place the approved files in `public/exercise-media`, using simple basename-only filenames. In a trusted application update, set `demonstration_file`, optional `demonstration_poster`, and `demonstration_reviewed_at` on the shared exercise after review. Keep the review timestamp empty while evaluation is pending. The presentation checks paths, supported types, and file availability. It displays native video controls, requires a deliberate action to play animation, and leaves text available if an approved file is missing. Media loads only in details and animation starts only on request, including when reduced motion is enabled. The seed ships with no approved demonstration assets. User uploads and external embeds are outside this scope.

**Acceptance and limitations.** The catalog is responsive and supports English, Khmer, and the existing light, dark, and system settings. Automated checks cover classifications, filtering and pagination, archive and restore, transaction rollback, seed idempotence, account isolation and deletion, module visibility, localized content, and safe optional media presentation. Khmer catalog names are available for common seeded exercises, with English fallback for the rest. Khmer copy still requires native-speaker review. Distance tracking and actual workout records are deferred.

### P3-002 — Workout Programs and Routines

**Data and lifecycle.** An account may own multiple private `workout_programs`. A program has a name of up to 120 characters, an optional description of up to 2,000 characters, archive and audit timestamps, and a revision for optimistic concurrency. Creation and duplication use per-owner unique submission tokens. Empty programs and days can be saved while building a template. Archive requires confirmation and keeps the full template read-only until restoration. Duplication creates an independent, active copy of the details, ordered children, weekdays, recording configurations, prescriptions, and notes, including retired references. Individual days and entries can be removed from active templates.

`workout_program_days` belongs to a program. Each day has a name of up to 120 characters, optional notes of up to 2,000 characters, position, and optional ISO weekday from Monday (1) to Sunday (7). Weekdays and names may repeat. A weekday is an organizational hint. There is no rest-day record or automatic schedule. A program can contain up to 14 days. `workout_program_exercises` belongs to a day and references an exercise. Adding or replacing an entry requires a catalog exercise ID unique within that day. The picker marks unavailable choices as Already added. A catalog exercise can appear on several days, and separate catalog entries with matching names are allowed. Existing duplicate prescriptions remain editable and are preserved until the owner removes or replaces them. A day can contain up to 30 entries. Positions are unique and contiguous per parent. Reordering and removal preserve other record IDs.

**Prescriptions.** Every entry requires 1–20 planned sets. Repetition modes require ordered minimum and maximum repetitions, each between 1 and 1,000. Equal values specify an exact target. Duration mode requires 1–3,600 seconds per set. Optional rest is 0–3,600 seconds, and per-exercise notes allow up to 2,000 characters. Numeric loads are optional for `weight_reps` and prohibited for `reps` and `duration`. The editor exposes the applicable controls and requires an explicit save. These bounds are technical limits. Users supply their own targets.

**Units and load semantics.** Store planned load in `DECIMAL(6,2)` kilograms from 0 to 1,000. Zero and unspecified load are distinct. Metric input allows two decimal places and imperial input three. Conversion uses the exact 0.45359237 kg per pound factor and checks canonical bounds before a single rounding step. An unchanged imperial prefill preserves its saved value. Stale numeric submissions are rejected if the measurement system changed. The card and editor show the saved load convention. The application does not double per-side or per-dumbbell loads or infer bodyweight, bar weight, machine starting resistance, or pulley ratio.

**Catalog integrity.** Every entry saves tracking mode, load convention, and equipment type from a verified catalog reference. Owners can add active shared exercises and their own active exercises. A later change to any saved recording field is flagged for review. Existing prescriptions retain their saved meaning. Reviewing or replacing an exercise requires confirmation and explicit save. The editor clears loads when changing the reference or configuration, and clears repetition and duration fields when the mode changes. Retired references remain visible in authorized templates and copies, with an unavailable-for-selection state. Physical catalog deletion clears the nullable foreign key and keeps the prescription as unavailable. Account deletion cascades through programs, days, and entries, including templates that used the account's personal exercises.

**Builder and reactive filtering.** `/fitness/programs` (`fitness.programs`) provides a private 15-item list with reactive name search and active or archived filters. `/fitness/programs/{program}` provides the owner-only builder. Compact dialogs handle program and day forms. The exercise dialog identifies the workout day and switches between catalog selection, details with approved demonstrations, and prescription fields. Back navigation retains catalog filters, pagination, and the draft. Choosing an exercise that clears entered repetitions, duration, or load requires confirmation. Cancel, the close button, and Escape close unchanged forms immediately. Meaningful changes relative to the initialized form baseline open an in-dialog discard confirmation, including when leaving through Livewire navigation. Picker-only actions leave the baseline unchanged. Backdrop clicks leave the draft open. Prescriptions persist only on their explicit submit, and validation keeps the dialog open. The form groups the repetition range and keeps load guidance below its input. Both lists use the shared localized pagination view.

The picker reuses English and Khmer catalog name matching, literal wildcard escaping, shared or personal source filtering, equipment, muscle group and role filters, and 15-item pagination. Search is debounced by 400 ms, selection changes update immediately, and valid changes reset pagination. Invalid drafts keep the prior valid results labeled. My Modules controls Workout Programs and Exercise Library links independently. Authorized direct access and builder exercise selection remain available when links are hidden.

**Ordering.** On active, current programs, drag a day by its left grip to move its entire card, keeping its assigned weekday and entries. Drag a prescription by its own grip to reorder it within the same day. Livewire sends the entry or day ID and zero-based index once on drop. Move up and Move down in each overflow menu provide a keyboard alternative, with boundary actions disabled. Pending saves block further reorders. Failed requests restore the last confirmed order while the builder checks the saved order. Stale programs show the saved order with the Reload program action.

**Authorization and concurrency.** Both routes use the existing authentication and email verification rules, completed onboarding, and `access-fitness`. Livewire also checks the mounted account and scopes every record and child lookup to the program owner. Mutations acquire the program lock before comparing its revision and changing rows. Creation and duplication acquire the owner lock first. Attaching or reviewing an exercise then locks and rechecks the catalog row. Numeric saves check the current unit preference within the transaction. Reorders use a temporary position and shift neighbors individually in collision-safe order. A meaningful reorder increments the revision once. Moving to the same position preserves the revision. A stale revision or failed write leaves the saved template intact.

**Acceptance and limits.** Owners can build, reorder, duplicate, archive, and restore templates in English and Khmer. Explicit saves, conditional fields, review prompts, and empty states distinguish complete prescriptions from partially built days. Programs describe planned work. Session records preserve independent snapshots for completed workouts. Recurring scheduling and permanent program deletion remain deferred. Khmer copy remains pending native-speaker review.

### P3-003 — Workout Session Logging

**Entry and lifecycle.** Workouts (`/fitness/workouts`) offers resume, start from an owned program day, and start empty. Each eligible builder day can also start a session through an authorized Livewire action. The detail route (`/fitness/workouts/{session}`) presents the active logger or the terminal summary. Active sessions have no automatic cutoff. A finish requires a completed set and a confirmation to skip unfinished sets. Cancellation requires confirmation. Terminal retries preserve the original timestamp.

**Storage and history.** An account owns `workout_sessions`, which own ordered `workout_session_exercises` and their ordered `workout_sets`. Account deletion cascades. Nullable source references are cleared when programs, days, prescriptions, or catalog exercises are deleted. A program start copies names, equipment context, recording rules, and prescriptions into independent rows and creates pending working sets. The generated active slot and per-owner unique index enforce one active session. The owner-scoped creation token makes start retries idempotent.

**Recording.** A checkmark validates and records one set. Active sessions support working and warm-up sets, corrections, reopening, skipping, extra sets, notes, and reordering with keyboard alternatives. Each catalog exercise ID can be added once per session. Add set extends an existing entry, and removing every occurrence makes the exercise available again. The picker shows Already added for existing exercises. Program days with duplicate references require review in Workout Programs before starting. Existing duplicate session entries retain their own sets and can still be viewed and managed according to session status. Weight and repetition, repetition-only, and duration modes accept their applicable actual fields. Loads remain canonical decimal kilograms and preserve the chosen convention. Planned loads can prefill inputs, with bounds, exact unit conversion, and stale unit checks. The previous column uses the latest comparable completed session with a unique catalog occurrence, matching equipment and recording configuration. Set position and type determine which completed value is displayed. Confirmed sets survive reload, and other in-progress inputs stay in the open logger during unrelated saves.

**Exercise removal.** The active exercise menu can remove an entry and its sets. Completed results or unsaved inputs on that entry require confirmation. Removal closes the position gap and refreshes workout totals while preserving other entries and their drafts. Catalog and program source records remain intact. Terminal workouts use the historical actions defined in P3-004. Cancelled workouts remain excluded from completed statistics and previous performance.

**Time.** Creation stores the account's civil date and IANA zone at start. One client clock, synchronized from server timestamps on page load and Livewire responses, drives the header, Finish workout review and the countdown to the persisted rest expiry. It catches up after an interruption. Completed and cancelled durations use the persisted start and terminal timestamps. Completing a working set can start its prescribed rest. Explicit adjustments are capped at one hour, and a terminal transition clears the timer.

**Authorization and verification.** Ownership, onboarding, verification and fitness access protect session routes. The actions lock the account before the program or session, verify revisions, scope nested lookups, and mutate atomically. Position changes share the collision-safe program ordering logic. Acceptance covers safe parallel starts, snapshot preservation, durable actuals, terminal lifecycle protection, resume, and the mobile logging workflow. Backdated workout creation, offline synchronization, guaranteed background timer notifications, and advanced analytics remain deferred. Khmer copy remains pending native-speaker review.

### P3-004 — Workout History

**Workout History.** The Workouts page links to `/fitness/workouts/history`. Results default to completed workouts and can include cancelled sessions. Active sessions remain in the resume flow. Results are ordered by civil workout date, terminal timestamp, and ID, newest first. The page shows 15 sessions at a time with elapsed time, original program and day names, and counts of exercises and sets with completed performance. Search matches the saved workout, program, and day names. Date bounds are inclusive and independently optional. Server-side lookup returns up to 20 options in each program and exercise selector. The Deleted programs filter identifies lost source references using saved program or day names. Ad hoc workouts have neither a source program nor those snapshots.

**Exercise history.** The Exercise Library and workout exercise menus link to `/fitness/workouts/exercises/{exercise}/history` for an accessible catalog entry. History matches its ID and lists completed sets from the owner's completed workouts, with 15 exercise occurrences per page and inclusive date filters. Each occurrence keeps its historical name, equipment, load convention, and set classification, including legacy duplicates within a session. Missing catalog IDs stay reviewable through the original workout summary. The summary keeps original prescriptions, recorded results, statuses, and notes. Display uses the current unit preference.

**Completed-session corrections.** Focused forms support changes to the workout name and civil training date, session, exercise and set notes, set classification, and applicable actuals of completed sets. Dates cannot be in the future in the user's local calendar. A correction preserves IDs, source references, recording configurations, prescribed values, status, all completion and start timestamps, and elapsed duration. Existing non-completed sets can have their notes or classification corrected, with no change to recorded results or status. A meaningful change increments the revision and becomes visible to future previous-performance queries. The workflow never reactivates a workout or starts rest. Cancelled workouts allow review and confirmed session deletion.

**Deletion and safeguards.** The history overflow menu confirms permanent deletion with the workout name and civil date. It cascades through session exercises and sets, preserves source data and unrelated workouts, and refreshes the filtered list. Correction and deletion are separate policy abilities. Both recheck ownership, status, and the revision under the account and session locks. Numeric corrections also verify the current unit preference. Hiding Workouts leaves authorized history routes available. The existing schema supports the feature. Historical exercise replacement, historical set additions, backdated creation, bulk deletion, and training analytics are deferred. Khmer copy remains pending native-speaker review.

### P3-005 — Progressive Overload Tracking

**Entry and filters.** The Workouts page, Exercise Library details, workout exercise details, and exercise history link to `/fitness/workouts/progression`. The searchable exercise selector returns up to 20 accessible catalog options with completed working sets and retains the selected exercise. Date presets cover the last 30, 90, or 365 inclusive days in the user's calendar, with 90 days selected initially. Custom ranges can span up to 366 inclusive days. Filters update reactively and retain the last valid results during invalid or incomplete edits.

**Comparable records.** A workout must be completed and belong to the signed-in account. Only completed working sets contribute. Progression selects a catalog ID plus its saved equipment type, tracking mode, and load convention. Distinct historical configurations can be selected independently. A deleted catalog reference remains available through the original session and has no progression series. Planned values and current catalog settings have no effect on historical metrics.

**Metrics.** Weighted exercises show the heaviest recorded load, maximum and total working repetitions at a selected exact load, and completed working-set count. Assisted exercises show the lowest recorded assistance as their load metric. Repetition-only exercises show maximum and total repetitions and set count. Timed exercises show longest and total duration and set count. Missing actuals are excluded from the applicable metric. A recorded zero remains an observation. Exact-load filters convert to canonical kilograms before matching saved values.

**Charts and statistics.** The full filtered period supplies the comparable-workout count, first and latest values and dates, absolute change, and percentage change when the first value is positive and at least two observations exist. The calendar-spaced SVG and accessible workout table render 120 observations per page. Workouts on the same date remain separate and sort by completion timestamp and ID. Unit preferences affect display.

**Workout comparison.** The latest and previous eligible workouts use the selected date range and recording configuration. They show their actual working sets regardless of the selected chart metric. A set matches by its saved position and type when each workout has only one occurrence of the selected configuration. Unmatched sets are listed separately. Legacy duplicate occurrences contribute to the workout-level aggregates and display their individual sets. Changes in load, assistance, reps, and duration are shown independently.

**Acceptance and limits.** The progression page is read-only and uses existing authorization, navigation, and workout records. Corrections, reclassification, date changes, and deletions are reflected on the next read. Distinct IDs and recording conventions stay separate. The active logger's Previous column remains available with its existing behavior. Lifetime records use P3-006 and comparable recorded load-volume uses P3-007. Estimated one-repetition maximum, automatic recommendations, and automated program changes are deferred. Khmer copy remains pending native-speaker review.

### P3-006 — Personal Records

**Entry and filters.** The Workouts page, exercise history, and Workout Progression link to `/fitness/workouts/records`. Contextual links preselect the exercise and, from progression, its recording configuration. The overview searches current English and Khmer exercise names, filters by saved equipment and exercise, and allows selecting a historical recording configuration. It shows 15 winning sets per page. Exercise options use a bounded, searchable lookup. The overview and exact-load lookups cover the lifetime of the eligible records.

**Eligibility and ranking.** Candidates are actual completed working sets in the owner's completed workouts. Valid weighted results require canonical loads from 0 to 1,000 kg and 1 to 1,000 repetitions. Repetition-only results require 1 to 1,000 repetitions. Timed results require durations from 1 to 3,600 seconds. Each group uses the catalog ID, saved equipment, tracking mode, and load convention. Archived accessible exercises retain their groups. Records whose catalog reference was deleted remain available in their source workout.

**Record types.** Each weighted group shows the heaviest recorded load and its associated repetitions. Assisted groups show the lowest recorded assistance and its associated repetitions. For a selected weighted configuration, an exact-load or assistance lookup converts the input to canonical kilograms and ranks matching sets by repetitions. Repetition-only groups show the most repetitions in one set, and timed groups show the longest set. A recorded zero is eligible. Legacy duplicate exercise occurrences contribute as individual sets.

**Attribution and acceptance.** Equal results favor the earliest civil workout date, then the session completion timestamp and ID. Equal sets within a session use the set completion timestamp, with the workout completion timestamp as a fallback, then the exercise occurrence and set IDs. The displayed date is the saved training date. Each card links to the actual winning set in its source workout. Corrections, reclassification, date changes, and deletions affect the next read. Planned values and current catalog settings leave saved recording contexts intact. Unit preferences change display and input conversion. Ranked queries derive records on read using the existing schema and eligibility policy. Khmer copy remains pending native-speaker review.

### P3-007 — Workout Analytics

**Period and activity.** The Workouts page links to `/fitness/workouts/analytics`. Presets cover the last 7, 30, 90 or 365 inclusive civil days through the user's local date. The default is 30 days. Custom dates can span up to 366 days through today. Counts use completed workouts and distinguish sessions from distinct training days. The overview counts completed working and warm-up sets separately, including historical sets with missing catalog references. Elapsed time uses the persisted start and completion and includes rest and interruptions. Weekly rate is seven times the workout count divided by the inclusive days. Average time and working sets per workout require at least one workout.

**Frequency.** Monday-start weeks include empty weeks and identify partial boundary weeks. The calendar shows one month at a time with completed workouts per in-range day. The paginated exercise ranking counts distinct workouts and working sets by accessible catalog ID. Legacy duplicate occurrences count as multiple sets within one workout, and exercises with deleted catalog references remain represented in overall activity.

**Comparable workload.** Each workload uses one catalog ID and saved equipment, tracking mode, and load convention. Eligible weighted working sets sum canonical load multiplied by actual reps. The database sums integer hundredths of kilogram-repetitions before converting totals to the preferred display units. Total weight, per-side, per-dumbbell, indicated resistance, and added weight keep their recorded meanings. Zero loads count toward reps and working sets. Timed and repetition-only configurations display duration and reps respectively. Assisted configurations point to their progression metrics. Weekly trends and paginated workout details use the selected configuration's actual sets.

**Comparison and acceptance.** Optional comparison uses the immediately preceding span of equal calendar length. It shows both ranges and absolute differences for workouts, days, elapsed time, working sets, and eligible selected load-volume. Percentage change requires a positive preceding value. Results are calculated on read, reflect corrections and deletions, enforce ownership, and use the existing schema. The charts provide accessible weekly value tables. Recorded load-volume describes the logged load and reps for the chosen movement and convention. Khmer copy remains pending native-speaker review.

### P3-008 — Workout Dashboard Integration (PL-05)

**Dashboard.** `/dashboard` shows a count of completed workouts for the last seven inclusive user-local calendar days and one latest completed workout. The shortcut opens the existing workout selection page or resumes the owner's active workout. The active summary shows completed, pending, and skipped set counts. GET requests leave sessions unchanged.

**Health & Fitness.** `/fitness` shows completed workouts, distinct training days, elapsed time, and completed working sets for the last 30 inclusive user-local calendar days. The weekly chart and data table use Monday-start weeks and include only the dates inside the window for partial weeks. The workspace links to Workouts, Workout History, Workout Progression, Personal Records, and Workout Analytics. It also shows the active session and up to three recent completed workouts.

**Saved records and privacy.** Recent lists are independent of the totals period. They use the saved civil workout date, then completion timestamp and ID, in descending order. Each row shows the saved date, elapsed time including rest and interruptions, and completed working sets. `FitnessDashboard` uses the authorized `WorkspaceNavigation` result and reuses `WorkoutAnalytics` for period totals and weeks. Active and cancelled sessions are excluded from completed totals. Eligible sets still count if the catalog exercise was deleted. Summaries are owner-scoped and calculated on read, including after corrections or deletions. Hiding Workouts or its parent skips the workout queries and removes the shortcuts, chart, and summaries while preserving authorized direct access. Khmer copy remains pending native-speaker review.

### P3-009 — Review and exit criteria

**Development acceptance passed.** P3-001 through P3-008 satisfy the approved Phase 3 development scope on implementation baseline `b8c2ebf`. Phase 3 is complete for local development. Public deployment has separate release requirements.

| PRD requirement | Verified Phase 3 scope |
| --- | --- |
| FT-01 — Exercise Library | Searchable shared and private exercises, equipment and muscle classifications, recording conventions, and optional reviewed media support. Approved demonstration assets are pending. |
| FT-02 — Workout Programs | Private templates with ordered days and exercises, planned sets, reps or duration, optional load and rest, and archive and restore. |
| FT-03 — Workout Logging | Start or resume a program-based or empty workout, save actuals by tracking mode, use rest controls, and finish or cancel. |
| FT-04 — Workout History | Private workout and exercise history, saved prescriptions and results, scoped corrections, and confirmed deletion. |
| FT-10 — Basic Analytics | Workout frequency, distinct training days, elapsed time, working sets, and comparable periods. Nutrition averages remain deferred. |
| FT-17 — Training Analytics | Comparable exercise progression, lifetime personal records, and workload grouped by saved recording configuration. |
| PL-05 — Dashboard | Start and resume shortcuts, recent workouts, and seven-day and 30-day summaries for visible, authorized modules. |

**Integrated acceptance.** In disposable Chromium and SQLite, a user created a program, selected two exercises from the shared catalog, saved prescriptions, and reordered the entries through the action menu. At 360 px, they started a session, recovered from a set validation error, saved working sets, adjusted rest, navigated to the dashboard, and resumed with the saved set and timer intact. A second workout showed previous performance. The two workouts produced three completed working sets on one training day. Correcting a set changed the leading load from 45 kg to 47 kg and recorded load-volume from 974 to 990 kg × reps. Editing the source prescription from 35 kg to 50 kg preserved both historical snapshots. Confirmed deletion returned the personal record to 42 kg, progression to one observation, workload to 614 kg × reps, and both dashboards to one completed workout. Read-only queries against the disposable fixture agreed with the displayed totals and verified timestamp ordering.

**Security and data integrity.** Review and regression coverage confirmed sign-in, completed onboarding, fitness access, and the local-only verification bypass. Owner-scoped lookups protect nested records, stale Livewire accounts are rejected, and account deletion cascades through owned data. Account and record locks, transaction boundaries, submission tokens, and revision checks protect starts and mutations. Unique sibling positions and the ordering workflow preserve contiguous order. Current writes reject duplicate catalog additions. Legacy occurrences retain independent sets, and a program day with duplicates requires review before starting. Saved recording configurations and canonical kilograms preserve the meaning of loads through source and preference changes. Completed working sets feed training metrics, warm-up counts are separate, and active or cancelled workouts, pending sets, and skipped sets are excluded from completed working totals. Hidden modules suppress dashboard queries while preserving authorized direct access.

**Read-only database inspection.** Development MariaDB `10.4.32-MariaDB` uses a `+07:00` application session. The server follows `SYSTEM` and reports `Asia/Bangkok`. All 20 repository migrations are applied. The eight Phase 3 tables use InnoDB and have the expected unique and lookup indexes, stored generated active slot with per-owner uniqueness, and 13 foreign keys with cascade or nullable source behavior. Aggregate checks found zero duplicate active sessions, duplicate program-day exercise groups, noncontiguous positions, orphaned or cross-owner links, invalid set measurements or recording configurations, and completed workouts without completed sets. One legacy exercise-duplicate group exists in workout history.

**Historical timestamp findings.** One cancelled workout ended one second before its recorded start. Across two completed workouts, three sets have completion timestamps before the session start and 15 after the session end. The completed sessions have ordered start and end timestamps, and their recorded measurements pass validation bounds. The current disposable workflow produced ordered timestamps. The cause of the existing anomalies remains unresolved and any correction requires separate approval.

**Verification and performance.** `npm.cmd run build` passed with the existing optional `fontaine` advisory. `composer ci:check` passed Pint, PHPStan, and 620 Pest tests with 4,653 assertions. `git diff --check` passed. The suite runs on guarded SQLite memory with the project-owned 256 MB Pest limit and requires no manual override. The browser review covered English desktop and 360 px English and Khmer, explicit light and dark and system dark, history filters and empty-state recovery, confirmation dialogs, and keyboard access to progression and analytics data tables. Lists and lookup results are bounded, time-series ranges are capped at 366 civil days, and aggregates use saved values in the database. Relations are eager loaded or counted in batches on overview and list paths. Lifetime record ranking still evaluates eligible history on demand. [GitHub Actions run for the implementation baseline](https://github.com/Nasak-Ny/isl-myself/actions/runs/47251568636)

**Deferred workout functionality.** Publishing reviewed demonstrations, testing workout logging on a physical device, and native-speaker Khmer review remain open. Full offline synchronization, guaranteed background timer notifications, backdated workout creation, expanded historical reconstruction, advanced training metrics, and automatic recommendations remain deferred.

**Public deployment requirements.** Configure production SMTP, verify registration, email verification, recovery and passkeys on the deployed HTTPS origin, and complete abuse protection and security hardening. Select maintained hosting and database infrastructure and verify backup and restoration. Finish export, deletion and retention requirements, adult eligibility, native-speaker Khmer review, the outstanding timestamp investigation, and the remaining initial fitness release scope.

**Phase 4 readiness.** The existing ownership, navigation, civil-date, canonical-unit, and isolated testing patterns support detailed planning for Nutrition Tracking. Phase 4 requires separate approval.

## 12. Phase 4 — Nutrition Tracking

| Sequence | Scope |
| --- | --- |
| P4-001 | Food Catalog. Establish shared and private foods with explicit reference quantities, reported nutrients, and provenance. |
| P4-002 | Serving Units and Nutritional Calculations. Define named portions and preview nutrition using food-specific equivalents. |
| P4-003 | Daily Food Diary. Log foods by meal and calculate daily totals from saved entries (FT-06). |
| P4-004 | Food History and Historical Corrections. Search saved entries across dates, inspect their references and correct the diary date. |
| P4-005 | Nutrition Targets. Manage effective-dated manual calorie and macronutrient targets and compare them with logged daily intake (manual FT-07 scope). |
| P4-006 | Nutrition Analytics. Review averages, historical target comparisons, logging coverage and changes from the preceding period (FT-10). |
| P4-007 | Dashboard Integration. Show today's nutrition on both dashboards and seven-day trends in the Health & Fitness workspace. |
| P4-008 | Review and exit criteria. Verify the integrated nutrition workflows, database, starter catalog, and outstanding release requirements. |

This section specifies P4-001 through P4-008.

### P4-001 — Food Catalog (FT-05)

**Ownership and data.** `foods.user_id` is nullable for shared rows and cascades from the owner for private rows. A nullable unique `catalog_key` identifies maintained shared references independently of their names. Owner, archive, and name indexes support scoped browsing. A separate category and archive index supports the category filter. Names, brand, preparation descriptions, and optional Khmer names are plain text. Categories are stable keys with localized labels. Users create, edit, duplicate, archive, and restore private foods. Shared foods are read-only to ordinary users. Archived private foods remain accessible to their owners, and an owned or active shared food can be copied to a new active private row.

**Nutrition basis and validation.** Amounts and nutrients use `DECIMAL(8,3)`. A reference amount must be between 0.001 and 10,000 in grams (`g`), millilitres (`ml`), or declared servings (`serving`). A serving requires a textual description. Calories reach a maximum of 99,999.999 kcal per reference and each macronutrient reaches a maximum of 10,000 g per reference. These are storage bounds. At least one value must be known. Blank values remain null and zero remains a recorded value. Energy and macronutrients are independent reported fields. A reference unit only describes the source basis. Food-specific mass and volume mappings and household portions belong to P4-002.

**Provenance.** Each food records a source type, a source reference, and an estimate flag. Published composition references, product labels, and other documented sources require identifying text. Personal estimates are marked estimated. A copy retains attribution and an independent JSON snapshot of the original source type, reference text, basis, and nutrient values. Editing the reported nutrition of a documented personal food also retains the previous reference if a snapshot is absent. Details distinguish changed personal figures and show the original source when attribution changes. A future diary entry must snapshot its own basis, consumed quantity, nutrient values, source, and estimate status. Its catalog foreign key can be nullable, and changing a catalog record must preserve previously logged history.

**Starter data.** The optional `FoodCatalogSeeder` uses 28 USDA FoodData Central SR Legacy records from the April 2018 release. The USDA archive provides kcal and gram values per 100 g and distinct descriptions for raw and prepared foods. The seed retains each FDC ID and release and marks generic reference values as estimates for individual products and preparations. Milk and oils retain the published mass basis. Run `php artisan migrate --no-interaction`, then `php artisan db:seed --class=FoodCatalogSeeder --no-interaction` against the intended database. Repeated runs match the shared key and preserve ownership, archival state, and private rows. Regional datasets require separate quality and redistribution review. Starter names use English fallback while Khmer names await native-speaker review. [USDA download and field documentation](https://fdc.nal.usda.gov/download-datasets/)

**Interface and authorization.** `/fitness/foods` uses the existing authenticated, verified or local-bypass, onboarded fitness routes. The page scopes shared and owned rows before literal name, Khmer name, and brand matching. Search debounces at 400 ms, filters apply on selection, invalid drafts retain the prior results, and each page shows up to 15 foods ordered by locale-aware name choice and ID. The archive view contains only the owner's records. The details dialog exposes provenance. Explicit saves preserve draft inputs on validation errors. Row locks and record snapshots protect edit and archive requests against stale state. Protected Livewire identities reject updates after account changes. My Modules controls the Food Library destination independently and preserves otherwise authorized direct access.

**Catalog illustrations.** A nullable, protected `foods.image_path` stores a relative public-disk path such as `foods/usda-sr-173944.png`. Only shared foods render image URLs. The renderer checks for a simple lower-case PNG filename directly under `foods/` and for a file on the public disk before generating a URL. The reusable Blade component reserves square dimensions for lazy thumbnails, larger detail images, and compact future uses. Invalid, missing, or unavailable images and personal foods use category icons. Personal copies retain their nutritional provenance independently of shared images.

**Image installation and provenance.** The 28 verified starter PNGs in `database/seeders/assets/foods` are 320 × 320 developer-supplied AI-generated illustrations. The USDA records supply the nutrition figures and reference amounts. The illustrations represent foods visually and have no serving-size scale. Apply `php artisan migrate --no-interaction` and ensure the `php artisan storage:link --no-interaction` link is present. For a fresh catalog, run `php artisan db:seed --class=FoodCatalogSeeder --no-interaction` before `php artisan db:seed --class=FoodCatalogImageSeeder --no-interaction`. For an existing starter catalog, run the image seeder after migrating and checking the link. The image seeder uses stable catalog keys, copies only missing files, and assigns paths only to shared rows with null associations. Regular nutrition reseeding leaves image associations alone. The seed copies are version-controlled, and runtime images and the public storage link stay ignored by Git.

### P4-002 — Serving Units and Nutritional Calculations

**Ownership and lifecycle.** Each `food_servings` row belongs to one food. A null owner identifies a shared portion on a shared food. A private portion belongs to one account and may use a shared food or an owned food. The food and user foreign keys cascade on deletion. An active name is unique within each food and owner, including the shared scope, after normalizing case and whitespace. Archived names can be reused. Restoration requires resolving any active name conflict. Shared portions are read-only in the app. An archived private food and its portions remain reviewable, with serving mutations available again after the food is restored. Copying a food leaves its portions on the original.

**Portion definitions.** A row stores a name, optional Khmer name, the equivalent quantity in the food's reference unit, the reference amount, unit and description at save time, and optional source text and estimate status. Quantities use `DECIMAL(8,3)`. For example, a bowl defined for a particular rice can represent 200 g. A user may also record an explicit measured amount in a different supported unit, such as 180 ml for that same 200 g bowl. For a food defined by volume, the extra measurement can be in grams. For a food defined by declared servings, the extra measurement can be in grams or millilitres. Every mapping applies to the specified food and portion. A change to nutrients or the reference quantity within grams or millilitres retains the portion's absolute measure. A reference-unit change or a change to the amount or description of a declared serving makes the saved definition unusable for calculation until an authorized editor supplies and confirms a new equivalent. Shared portion corrections belong in catalog maintenance.

**Calculation.** The food reference supports direct gram, millilitre or declared-serving quantities in its own unit. A named portion multiplies the input by its equivalent. The optional measured unit multiplies the input by the equivalent and divides by the known measurement. User-entered quantities and definitions allow 0.001 through 10,000 with up to three decimal places. Resolved equivalents must be between 0.000001 and 10,000 in the food's reference unit. Brick Math evaluates the equivalent and the nutrient ratio with exact rational arithmetic. Each nutrient is the source value multiplied by the equivalent and divided by the food's reference amount, rounded half up to three decimal places. Equivalent amounts are returned to six decimal places for presentation and snapshots. Energy uses its independently reported value. Unknown values stay null and recorded zero stays zero. An estimate on the food or the selected portion marks the resulting preview as estimated.

**Starter portions.** Run `php artisan migrate --no-interaction`, then `php artisan db:seed --class=FoodCatalogSeeder --no-interaction` if installing the food catalog, followed by the optional `php artisan db:seed --class=FoodServingSeeder --no-interaction` on the intended database. The nine portions use the exact April 2018 USDA SR Legacy FDC food and portion IDs for hard-boiled egg, thin and large white bread slices, whole-wheat bread, raw banana, cooked white and brown rice, raw mango and boiled mung beans. Cup records use the published gram weight and carry no liquid-volume equivalent. Starter weights are marked estimated for practical portions. Reruns preserve existing shared definitions, archived rows and private portions. Starter labels use the English fallback pending Khmer review. [USDA FoodData Central dataset](https://fdc.nal.usda.gov/download-datasets/)

**Interface and privacy.** Food Details links to the focused Servings and nutrition page, where the active shared and personal choices are paginated. The page keeps the Food Library's route protections and hidden-module behavior. Server-side lookups apply food and serving access scopes before selecting records. Explicit saves, draft protection, transactions, reference checks and record snapshots protect private edits. The preview updates as the quantity or unit changes and makes no database writes. It shows equivalent quantity, independent nutrient values, estimate status and any selected portion attribution. The calculator and serving editor use English and Khmer.

**Future diary snapshots.** P4-003 must capture the food identity and displayed name, original quantity and unit, the food's basis and source, and the selected serving's identity, label, basis, equivalent, optional measured mapping, source and estimate flag. Store the resolved equivalent plus the calculated nutrients and final estimate status. Preserve these values across catalog edits, corrections and archival. Persist diary snapshots only as part of future diary writes. The catalog stores definitions and the preview calculates from the current source.

### P4-003 — Daily Food Diary (FT-06)

**Storage and lifecycle.** `food_diary_entries` belongs to an account and stores one food per entry, with a civil `diary_date`, a stable meal key, optional notes and a per-account unique creation token. The owner/date/meal index supports the diary's bounded lists. Account deletion cascades through entries. The nullable food and serving foreign keys clear on source deletion while the entry and its JSON snapshots persist. Entries store the entered quantity at three decimals, the resolved equivalent at six, and the four nullable nutrients as `DECIMAL(15,3)`. This accommodates the calculator's maximum energy result of 999,999,990,000.000 kcal. No separate meal or total records are needed.

**Dates and meal groups.** The page opens on the account's local today from `UserPreference` and supports Previous, Next, Today and an explicit date picker. The four groups are breakfast, lunch, dinner and snacks. Dates from 1000-01-01 through local today are accepted. Timezone changes affect the definition of today and leave stored diary dates intact.

**Preview and saving.** Choose an active authorized food using the Food Library's search, category, ownership filters and compact thumbnails. The quantity step supports direct grams, millilitres or declared servings according to the reference, named portions and explicit food-specific mappings. It retains the picker filters when going back and protects unsaved changes. Server-side saving locks the owner for replay protection, then the food and any selected serving. It reauthorizes both sources, checks that their versions match the reviewed selection and recalculates nutrition. A stale source prompts for review and retains the draft. A new form gets a fresh token so intentionally repeated foods remain possible.

**Snapshots and corrections.** The food snapshot retains identity, English and optional Khmer names, brand, category, basis, original nutrient values, current source and prior attribution if present. The serving snapshot keeps identity, names, basis, equivalent, optional measured mapping, source and estimate flag. Entries keep the original input unit, current entered quantity, resolved equivalent, calculated values and final estimate status. An owner may change meal group, notes or quantity and remove an entry after confirmation. Quantity corrections reuse the snapshots with exact Brick Math arithmetic and half-up nutrient rounding. A correction uses the entered quantity and the original conversion factors. The rounded six-decimal equivalent is display data. Changing the food or serving for an entry requires removing it and logging the intended choice.

**Totals and presentation.** Meal and daily totals sum the saved nutrients with exact decimal arithmetic. If a nutrient has some known values and some unknown values, the page labels the sum as a known subtotal. A wholly unknown nutrient reads Unknown. A recorded zero remains zero, and a day without entries has an empty state. Totals identify when estimates contributed. Rows use saved food names, an authorized active shared image when available and a category fallback otherwise.

**Access and scope.** Food Diary is visible by default under Health & Fitness and can be hidden independently of Food Library. Authorized direct access remains available. The route uses existing authentication, verification, onboarding and fitness authorization, and entry actions verify ownership under lock. The diary shows one selected date at a time and links to food history, manual nutrition targets and analytics.

**Setup.** Apply `php artisan migrate --no-interaction` to the intended database. The diary uses the existing shared foods and optional portions. Private entries require no seed data.

### P4-004 — Food History and Historical Corrections

**History.** Open Food History from Food Diary at `/fitness/nutrition/history`. Entries remain under the existing module and use its route eligibility and owner boundaries. Results load 15 entries at a time, ordered by diary date descending and entry ID descending, and are grouped by date within each page. Reactive filters cover saved English and Khmer names and brands, optional inclusive date bounds, meal, saved category and estimate status. Search treats wildcard characters literally. A catalog rename, archive or deletion leaves saved search fields intact. Rows link to the daily diary for full totals.

**Details and corrections.** Entry details show logged and reference nutrients, the original reference and optional serving, attribution, estimate status and notes. Unknown amounts remain unknown. The existing diary editor and removal confirmation power history corrections. Change quantity, meal, notes or the diary date. New dates must be valid civil dates up to the account's local today. A date-only change preserves the entry ID, creation token, creation timestamp, source snapshots, quantity and nutrients. A quantity change uses the original conversion factors and exact snapshot calculator. Both affected daily views calculate fresh totals when opened. If a timezone change makes an existing entry's civil date temporarily later than local today, the owner can still follow its history link and review it.

**Concurrency and setup.** The additive migration initializes `food_diary_entries.revision` to zero for existing entries. Successful mutations that change the entry increment the revision under its owner-scoped row lock. The date and revision are checked with the edit or removal snapshot. This rejects stale requests even when an entry moves away and back within one timestamp second. The existing owner/date index supports history reads. Apply `php artisan migrate --no-interaction` to the intended database. Khmer interface copy awaits native-speaker review.

### P4-005 — Nutrition Targets (FT-07 manual scope)

**Storage and effective dates.** `nutrition_targets` stores one immutable, complete revision per row. Each row has an owner, effective civil date, four nullable `DECIMAL(8,3)` target fields, optional notes, per-account unique creation token, and creation timestamp. Account deletion cascades through revisions. The owner/effective-date/ID index supports day lookup and history. For a requested diary date, the resolver chooses the greatest effective date at or before that day, then the greatest ID on that date. Timezone preferences determine today and leave saved effective dates intact.

**Manual configuration.** Enter calorie targets in kcal and macro targets in grams. Each configured value accepts 0.001 through 10,000 with up to three decimal places. These bounds validate input. Each ordinary revision requires one or more targets. Blank fields mean that the new configuration leaves those nutrients unspecified. Stop tracking targets is an explicit workflow that appends an all-null revision. That revision applies until superseded and preserves earlier history. The form defaults to local today and shows the configuration applicable on the chosen date. Earlier dates require explicit confirmation and can change comparisons from that date until the next revision. Future dates are rejected. Fitness phases leave target revisions untouched.

**Workflow and concurrency.** Nutrition Targets is linked from the Food Diary summary at `/fitness/nutrition/targets`. It uses the same module visibility and route authorization, with current targets, a protected editor and history paginated at ten revisions. Saves lock the account row, replay an existing creation token safely, and require the newest revision ID to match the reviewed configuration. A concurrent change prompts the user to review the latest configuration while keeping their draft.

**Diary comparison.** The selected diary day uses its effective targets and existing saved daily totals. Brick Math computes the signed difference exactly and rounds percentages half up to one decimal place. The visual progress stops at 100%, while the displayed percentage and amount above target remain accurate. A known zero can compare to a positive target. Empty days retain the empty logging state. Unknown or incomplete nutrient totals show no progress percentage, target attainment or definitive remaining amount. Known subtotals and estimate indicators remain visible. Comparisons represent logged intake, which can omit food consumed. They are calculated on request. Target writes leave diary entries and snapshots untouched.

**Remaining FT-07 work.** Automatic nutrition estimates for eligible adults, their eligibility requirements, and their presentation remain open. P4-005 stores values entered by the account owner. Apply `php artisan migrate --no-interaction` to the intended database. Khmer copy awaits native-speaker review.

### P4-006 — Nutrition Analytics (FT-10)

**Range and access.** Open Nutrition Analytics from Food Diary at `/fitness/nutrition/analytics`. The page shares Food Diary's visibility, authentication, onboarding and owner scope. Presets cover 7, 14, 30, 90 and 365 calendar days and default to 30. Custom dates are inclusive, end by the user's local today, and span at most 366 days. An incomplete or invalid draft retains the last applied valid range. The immediately preceding range has equal length and ends the day before the selected range begins.

**Daily totals and averages.** The diary and analytics share the same exact decimal accumulation. Each calendar date retains entry count, known subtotals, missing nutrient flags, estimates and effective targets. Each nutrient average divides its complete logged sum by its own eligible day count. Valid recorded zeros contribute. Days without entries and days with incomplete values for that nutrient are excluded. An empty denominator renders unavailable. Differences and relative changes use unrounded means. A zero or unavailable previous mean has no relative change.

**Trend and coverage.** Chart the selected calorie or gram series daily through 30 days and as Monday–Sunday weekly averages above 30 days. Partial weeks use only dates inside the selection. Missing or incomplete values leave gaps. The accessible table gives dates, complete-day counts, estimates, known daily subtotals where available, and applicable daily targets or matched weekly averages. The calendar marks each date with at least one diary entry. Coverage divides that count by calendar days. It measures logging activity and cannot establish how completely someone recorded their intake.

**Historical targets.** The most recent effective revision on or before each date provides that day's targets. The highest ID wins on the same date. Stopped and individually unspecified targets contribute no comparison. A matched day needs both a positive target and a complete logged nutrient total. Matched average intake and average target use the same days, and the target-weighted percentage divides the matched logged sum by the matched target sum before multiplying by 100. Target revisions and diary corrections affect reports on the next read.

**Query and presentation.** Analytics stream owner-scoped nutrient columns in batches across the selected and preceding periods, without retrieving food and serving snapshots. The target query retrieves one preceding revision and up to one revision per selected date. The diary restores the declared decimal scale for numeric SQLite reads before Brick Math sums the saved values. Ratios stay exact until presentation, and chart coordinates use display-scale numbers. No migration or persisted analytics totals are required. Native-speaker Khmer review remains open.

### P4-007 — Nutrition Dashboard Integration

**Today.** The main dashboard and Health & Fitness workspace show the account's local civil date, the number of food entries, saved nutrient totals and applicable manual targets. Both use the Food Diary's exact totals and target comparison. Zero is a logged amount. Empty days, unknown values and incomplete subtotals leave progress and remaining amounts unavailable where appropriate. The card identifies estimates and describes today's intake as logged so far.

**Seven-day workspace.** The fitness workspace adds seven inclusive local dates ending today, with calories plotted only for complete logged values and historical target markers where configured. The accessible table shows the exact daily amounts, targets and data states. Average calories and protein use independent complete-day counts. Coverage counts dates with at least one entry. Detailed reporting remains in Nutrition Analytics.

**Access and queries.** A visible Health & Fitness domain and Food Diary destination plus the diary read policy are required for dashboard nutrition. The target read policy controls target data. Hiding either the domain or the diary skips both database reads, and Food Library visibility is independent. The main dashboard reads today's nutrient columns and effective revision. The workspace reads seven days once, reuses today's totals and resolves effective targets in at most two queries. Both reflect saved corrections on the next request. The summaries require no stored totals or schema changes.

**Quick logging.** Authorized users can use Log food to open today's existing diary picker. The diary recognizes the `action=log` shortcut without a date override, checks visibility and creation permission, and requires an explicit meal in the portion form. The existing draft and save safeguards apply. Direct access to the diary and its regular logging controls follows the existing policies, including when the module is hidden. Khmer copy awaits native-speaker review.

### P4-008 — Review and exit criteria

**Development acceptance passed.** P4-001 through P4-007 satisfy the approved Phase 4 scope on implementation baseline `e3a021b`. Phase 4 is complete for local development.

| PRD requirement | Verified Phase 4 scope |
| --- | --- |
| FT-05 — Food Library | Shared and private foods, source and estimate labels, reference units, named servings, and food-specific conversions. Shared catalog administration remains pending. |
| FT-06 — Food Diary | Private meal logging, daily totals, searchable history, and authorized quantity, meal, note, date and removal corrections. Saved references preserve historical nutrition. |
| FT-07 — Nutrition Targets, manual scope | Optional manual calorie and macro targets, immutable effective-dated revisions, explicit stopping, and comparisons for the applicable date. Automatic estimation for eligible adults remains open. |
| FT-10 — Basic Analytics, nutrition scope | Nutrient-specific averages, daily and weekly trends, historical target comparisons, logging coverage, and equal-length preceding periods. |
| PL-05 — Dashboard, nutrition scope | Today's logged intake, applicable targets, and quick logging on both dashboards. The Health & Fitness workspace adds seven days of trends and coverage. |

**Integrated acceptance.** In disposable Chromium and MariaDB, a user browsed shared food illustrations, created a private food with an 80 kcal per 100 ml reference and defined a named serving of 150 ml mapped to 90 g. Half a serving and 45 measured grams both resolved to 75 ml and 60 kcal. Direct entry of 37.5 ml previewed 30 kcal. The user logged the half-serving at breakfast on one day and a 130 kcal rice serving at lunch the following day using the dashboard shortcut. The two days averaged 95 kcal, and intake was 42.2% of the combined 200 and 250 kcal targets. The second revision preserved the first day's 30% comparison.

Editing the private reference to 160 kcal left its recorded 60 kcal entry intact. Changing the entry quantity to 0.75 servings and moving it to dinner on the next date with a new note used the original snapshot and produced 90 kcal. The diary and both dashboards agreed on 220 kcal, and analytics showed 88% of the current target. Removing the rice entry reduced the daily and workspace totals to 90 kcal and target attainment to 36%. The previous date returned to its empty state. Zero carbohydrates stayed distinct from unknown fat, and the mixed day identified its known fat subtotal.

**Calculations and performance.** Diary, analytics and dashboards use exact saved decimal values. A known zero contributes, a missing day stays empty, and an incomplete day can display its known subtotal. Averages use each nutrient's complete logged days, and target attainment divides summed intake by summed targets across the same matched days. Stopped revisions remove targets from their effective date. Estimate markers preserve provenance. Catalog, picker, serving, diary and history lists are paginated. Analytics accepts up to 366 civil dates plus the equal preceding period, streams selected nutrient columns in batches of 200, and resolves target history in two queries. Dashboard reads select only the aggregate inputs for local today or seven inclusive dates and calculate totals on demand.

**Security and data integrity.** Route middleware and policies preserve sign-in, verification with its local-only bypass, onboarding and fitness access. Scoped lookups and locked Livewire account identities protect private foods, servings, diary entries and targets. Shared foods and servings are read-only through user-facing actions. Transactional source and owner locks, owner-scoped tokens and revision checks protect duplicate and stale writes. History reads saved snapshots, while account deletion cascades through owned records. Shared PNG rendering accepts allowlisted public-disk paths and uses a fallback for invalid or missing files. Food Library and Food Diary visibility remain independent. Hiding Food Diary or Health & Fitness suppresses nutrition queries on both dashboards while authorized direct access remains available.

**Disposable MariaDB and catalog verification.** Fresh MariaDB `10.4.32-MariaDB` applied all 26 migrations. The four Phase 4 tables use the documented decimal scales, lookup indexes and seven foreign keys. Checks verified uniqueness for a catalog key, an active serving name within its ownership scope, and owner-scoped diary and target tokens. Deleting a source food removed its servings, cleared nullable diary links and preserved both snapshots. Deleting the fixture account removed its owned nutrition records and preserved shared data. Fresh catalog, image and serving seeds produced 28 USDA foods, 28 supplied PNGs matching the tracked assets and nine optional shared servings. Repeat seeding preserved private records, the existing runtime image replacement, the assigned image association and a previously saved shared serving definition. Git tracks the supplied assets and ignores the runtime images and public storage link.

**Read-only development database inspection.** MariaDB `10.4.32-MariaDB` has the same 26 migration names as the repository, all four Phase 4 tables use InnoDB, and the app session is `+07:00`. Aggregate checks found 28 starter foods, 28 image associations and nine starter servings. The checked diary and serving ownership links, diary quantities and snapshot validity, and manual target ranges had zero anomalies. The existing Phase 3 timestamp findings remain open.

**Browser verification.** English desktop and 360 px English and Khmer checks covered the integrated workflow, light and dark settings, system appearance, confirmation and draft retention, keyboard access to chart data, and an empty second account. No horizontal overflow or unexpected browser errors appeared in the checked views. Saving My Modules takes effect on the next navigation. Hiding Food Diary removed its cards and shortcuts, direct access still showed the saved entry, and restoring the setting brought the summaries back.

**Automated verification.** `npm.cmd run build` passed with the existing optional `fontaine` advisory. `composer ci:check` passed Pint, PHPStan and 744 Pest tests with 7,078 assertions on the guarded SQLite in-memory suite. `git diff --check` passed. [Hosted CI for implementation baseline `e3a021b`](https://github.com/Nasak-Ny/isl-myself/actions/runs/47728421246)

**Remaining requirements.** Automatic nutrition estimation for eligible adults, native-speaker Khmer review, authorized administration and food catalog management, and physical-device testing remain open. Public deployment still requires maintained hosting and database infrastructure, production authentication and email verification, abuse protection and security hardening, privacy and adult eligibility decisions, export and full account lifecycle, documented backups and a restore rehearsal. Phase 3's reviewed demonstrations, physical-device workout testing and timestamp investigation remain open.

**Phase 5 readiness.** The local platform is ready for detailed Initial Fitness Release planning. Journal, broader dashboard and analytics work, administration, export and deletion, privacy, and release testing remain subject to separate approval and the public deployment requirements above.

## 13. Phase 5 — Initial Fitness Release

| Sequence | Deliverable |
| --- | --- |
| P5-001 | Daily Journal |
| P5-002 | Daily Overview |
| P5-003 | Nutrition Estimation |
| P5-004 | Administration Foundation |
| P5-005 | User Management |
| P5-006 | Shared Catalog Management |
| P5-007 | Account Data Export |
| P5-008 | Account Deletion |
| P5-009 | Privacy & Eligibility |
| P5-010 | Product Review & Polish |
| P5-011 | Deployment Readiness |
| P5-012 | Phase 5 Closeout |

P5-001 is the approved implementation scope of this specification. Later tasks require separate scope and policy approval. The outstanding public deployment requirements in the phase closeouts remain open.

### P5-001 — Daily Journal (PL-07)

**Civil dates and content.** Each account can save one entry per calendar date from 1000-01-01 through its local today. The date picker defaults to the account's preference timezone. Existing records keep their saved date when timezone preferences change and stay accessible if that date moves ahead of local today. The editor accepts nonblank plain text up to 10,000 Unicode code points, preserves whitespace and line breaks, and escapes text for display. Save is explicit. Deletion requires confirmation.

**Pages and discovery.** Daily Journal (`/journal`) provides previous and next day navigation, a native date picker, a Today shortcut, an inline editor, and five recent entries. Journal History (`/journal/history`) shows up to 15 entries per page, newest date first. Debounced literal text search and inclusive date filters act on the signed-in owner's records. An invalid draft retains the last valid filters. History opens the same daily editor and shares the deletion action. The interface supports English and Khmer, and guards meaningful unsaved edits on navigation or cancellation.

**Access and integrity.** Verified, onboarded accounts can open the journal, with the established local verification bypass. The independent `daily_journal` feature defaults to visible under Workspace and has its own My Modules toggle. Authorized direct access remains available when the feature is hidden. Locked Livewire identities and revision baselines keep records private. Mutations use transactions and locks. A first save acquires the account lock, and the unique owner/date constraint protects the final insert. A competing save prompts review without overwriting the draft. Edits and confirmed deletions check the reviewed revision. An unchanged save preserves both the revision and timestamps.

**Setup and limitations.** Apply `php artisan migrate --no-interaction` on the intended database for the additive `journal_entries` table. It stores a civil date, text, revision, and application timestamps, and cascades on account deletion. This task delivers private journaling and history. Cross-module activity summaries are planned separately under P5-002. Native-speaker Khmer and physical-device verification remain pending.
