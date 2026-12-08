# ISL MYself — Product Requirements Document

| Document information | Value |
|---|---|
| Project | ISL MYself |
| Repository / Laravel project | `isl-myself` |
| Version | 1.1 |
| Date | 2026-12-08 |
| Status | Product baseline; detailed feature requirements pending |
| Owner | Project owner |
| Development assistant | Codex |

## 1. Executive summary

ISL MYself stands for **I Sror Lanh Myself**, meaning **I Love Myself**. It is a personal life management and self-improvement platform that helps people record, understand and improve important aspects of their lives.

The initial release focuses on fitness, nutrition and physical well-being. The long-term vision extends beyond fitness to a modular personal life management platform. Users should be able to adopt only the areas relevant to them without being overwhelmed by unrelated features.

The product is a responsive, multi-user web application built on the existing Laravel TALL stack. It supports public registration for adults aged 18 or older, English and Khmer, light and dark themes, personalized objectives and optional sharing with friends. Personal data is private by default.

## 2. Product vision and objectives

**Vision:** Help people take care of themselves and make intentional progress by turning everyday records into meaningful, actionable insights.

**Product objectives:**

- Bring personal goals, activity logs and progress into one reliable place.
- Make everyday logging fast enough to sustain over time.
- Support different users, body types, preferences and goals without imposing a single ideal lifestyle or physique.
- Provide understandable trends and historical context rather than simply collecting data.
- Establish a reusable platform foundation for future personal life modules.
- Build and release in manageable phases using Codex, documented requirements and automated testing.

**Non-objectives for the initial release:** medical diagnosis or treatment, automated coaching prescriptions, social-media-style public profiles, competitive body rankings, monetization, native mobile applications, or building every life domain at once.

## 3. Product decisions and constraints

| Item | Decision | Basis |
|---|---|---|
| Name / brand | ISL MYself — I Love Myself | Confirmed by owner |
| Repository | `isl-myself` | Confirmed by owner |
| Platform | Responsive web application | Established planning baseline |
| Registration | Public self-registration | Confirmed by owner |
| Language | English and Khmer | Confirmed by owner |
| Theme | Light and dark | Confirmed by owner |
| Application time | Phnom Penh (`Asia/Phnom_Penh`), with a matching `+07:00` database session | Confirmed by owner |
| Long-term scope | Complete personal life management | Confirmed by owner |
| Initial focus | Fitness, nutrition and physical well-being | Established planning baseline |
| Sharing | Optional sharing with friends | Confirmed by owner |
| Development | Comprehensive application in phases | Confirmed by owner |
| Stack | Laravel, Livewire, Alpine.js, Tailwind CSS | Confirmed by owner |
| Implementation | Codex in existing configured repository | Confirmed by owner |
| Architecture | Modular monolith | Proposed baseline |
| Initial audience | Adults, including male and female users | Proposed release constraint |
| Monetization | Out of scope initially | Proposed baseline |

Exact dependency versions, deployment target and package choices must be verified in the repository before implementation. No environment or framework replacement is implied by this document.

## 4. Target users and scenarios

| User scenario | Needs |
|---|---|
| Body recomposition | Record workouts, protein intake, weight and waist trends while working toward individualized goals |
| Muscle gain | Track progressive overload, nutrition and weight gain |
| Fat loss | Review sustainable habits, nutrition and changes in measurements |
| Strength development | Track exercises, personal records and performance |
| General fitness | Track selected activities, habits and well-being without mandatory calorie tracking |
| Maintenance | Maintain personally chosen activity and nutrition routines |
| Custom goals | Create objectives that do not fit predefined categories |

These are use cases, not account roles. A user may have multiple goals, change goals over time, or choose no body-weight or nutrition target. The application must not prescribe exercise or appearance goals based on gender.

## 5. Platform structure and long-term scope

The platform should distinguish shared capabilities from life-domain features.

| Layer / domain | Scope | Release status |
|---|---|---|
| Platform foundation | Identity, preferences, localization, goals, dashboard, notifications, privacy, data lifecycle | Initial |
| Health & Fitness | Training, nutrition, body progress, recovery and supplements | Initial domain |
| Personal Life | Routines, habits, responsibilities and organization | Candidate future domain |
| Personal Finance | Spending, budgets, savings and financial objectives | Candidate future domain |
| Work & Learning | Projects, study, skill development and reading | Candidate future domain |
| Personal Growth | Values, reflection and development goals | Candidate future domain |
| Relationships & Social | Optional relationship-related goals and private reflections | Candidate future domain |

Future domains are proposals, not approved feature commitments. Their requirements will be defined separately when the fitness domain is usable. Do not create speculative tables or abstractions for them now.

Shared platform features should be reusable where their requirements genuinely overlap. Fitness-specific records should remain in their own domain instead of being forced into a universal record table or entity-attribute-value model.

## 6. Functional requirements and priorities

Priority definitions: **Must** = required for initial fitness release; **Should** = planned extension; **Could** = optional future enhancement. A Must feature can be delivered incrementally before the complete release.

| ID | Capability | Product requirement | Priority |
|---|---|---|---|
| PL-01 | Accounts | Public registration, sign-in/out, password recovery, verification, profile and account security using existing authentication where appropriate | Must |
| PL-02 | Onboarding | Collect only relevant profile data, selected goals, preferences and optional baseline measurements; allow skipping nonessential questions | Must |
| PL-03 | Preferences | English/Khmer, light/dark appearance, timezone and measurement units; persist preferences | Must |
| PL-04 | Module preferences | Enable or hide supported tracking modules without deleting records | Must |
| PL-05 | Dashboard | Show user-specific progress, selected metrics, recent activity and quick logging actions; useful empty states | Must |
| PL-06 | Goals | Create, edit, pause, complete and archive goals; support one-time and recurring goals with historical progress | Must |
| PL-07 | Daily journal | Date-based private notes, daily overview and links to relevant records | Must |
| PL-08 | Privacy & lifecycle | Enforce ownership and authorization; account export and deletion workflow; private-by-default data | Must |
| PL-09 | Administration | Manage accounts and shared catalogs; limited, explicit privileged capabilities | Must (minimal) |
| FT-01 | Exercise library | Search shared and personal exercises; record equipment and muscle groups. Support optional instructional media as specified below. | Must |
| FT-02 | Workout programs | Custom training schedules, program days, exercise order and planned sets/reps | Must |
| FT-03 | Workout logging | Create and resume sessions; record exercises, sets, repetitions, weight, duration and notes as applicable | Must |
| FT-04 | Workout history | Review past sessions and exercise history; preserve completed records when templates change | Must |
| FT-05 | Food library | Shared and private foods, serving units, nutrient data, source and estimate indicators | Must |
| FT-06 | Food diary | Record meals and quantities; calculate daily calories and macronutrients; edit or remove entries | Must |
| FT-07 | Nutrition targets | User-entered targets and optional estimates for eligible adults; historical targets with effective dates | Must |
| FT-08 | Body measurements | Weight, waist and optional measurements; history, trends and consistent units | Must |
| FT-09 | Fitness phases | Record goal phases such as recomposition, maintenance, muscle gain or custom goals without losing history | Must |
| FT-10 | Basic analytics | Weight trends, nutrition averages, workout consistency and comparable historical periods | Must |
| FT-11 | Meal templates | Saved meals, recipes and copying recurring meals | Should |
| FT-12 | Progress photos | Optional private photo storage and comparison tools | Should |
| FT-13 | Cardio / activity | Activity type, duration, distance and optional intensity | Should |
| FT-14 | Sleep & recovery | Optional sleep, energy, soreness and recovery logs | Should |
| FT-15 | Supplements | Custom products, planned and completed consumption records | Should |
| FT-16 | Habits | User-defined recurring activities with completion history | Should |
| FT-17 | Training analytics | Personal records, exercise-specific trends and comparable volume statistics | Should |
| FT-18 | Weekly reviews | Data summaries, neutral observations and cautious rule-based insights | Should |
| PL-10 | Friends & sharing | Friend connections and explicit, revocable sharing of supported resources | Should (Phase 8) |
| PL-11 | Reminders | Optional reminders respecting preferences and timezone | Could |
| PL-12 | PWA / offline | Installable web experience and resilient offline logging | Could |
| FT-19 | Advanced tracking | Grocery planning, expenses, optional cycle tracking, integrations and AI assistance | Could |

### FT-01 Exercise Library — Phase 3 planning

- Exercise details may include an optional animated GIF, animated WebP, or short video demonstrating the exercise.
- Users can view demonstrations from the exercise catalog and while logging a workout.
- Exercise guidance may cover equipment, muscle groups, instructions, and common mistakes.
- Demonstration assets require review for anatomical and movement accuracy.
- Exercises remain usable without demonstration media.

The first usable vertical slice does not require all Must features. The initial fitness release does require their acceptance criteria to be met. Further module specifications will define exact inputs, flows, validation and edge cases.

## 7. Core user journeys

**Registration and onboarding:** A visitor creates an account, verifies email where required, chooses language and appearance, selects goals and enabled modules, optionally enters baseline measurements, and sees a useful personalized dashboard.

**Daily fitness use:** A returning user records a measurement, meal or workout from a quick action, sees it reflected in the relevant history and dashboard, and can correct or delete mistakes.

**Workout session:** A user selects a program or starts an ad hoc session, logs sets with minimal interaction, saves progress as they go, completes the session and reviews exercise history.

**Nutrition:** A user finds or creates a food, specifies quantity and serving, logs it to a meal, and sees daily totals calculated against the target applicable on that date.

**Goal review:** A user reviews trends over time, changes a goal or target as needed, and retains previous phases and historical records.

**Friend sharing (later):** A user selects a supported resource, grants another authenticated user access, reviews what is shared and can revoke access. Private logs are never shared implicitly.

## 8. Product-level business rules

1. User-specific values (weight, height, calorie target, goals, modules) are never hardcoded as global defaults.
2. Shared catalogs and personal records have distinct ownership and authorization rules. Shared catalog records are managed by authorized users; custom personal entries are private unless explicitly shared.
3. Editing a food, recipe, exercise or training program must not silently change historical logs. Preserve the values or version used at logging time.
4. Historical nutrition and goal reports use the targets effective on the relevant dates.
5. Missing records are not equivalent to zero, failure or noncompliance. Analytics must disclose incomplete data and avoid unsupported conclusions.
6. Estimates are labeled as estimates, especially food nutrition, calorie requirements, body fat and energy expenditure. Do not infer exact muscle gain from changes in body weight and waist.
7. Automated nutrition estimation is optional and limited to eligible adult users. Do not generate inappropriate targets for minors, pregnancy or situations requiring individual medical guidance. Users may use the tracker without automated recommendations.
8. Support users with different goals and preferences; no gender-based workout assignment or compulsory weight-loss tracking.
9. User-facing dates and daily aggregates follow the user's intended local day. Each user's timezone preference defaults to Phnom Penh. Writes and reads of application timestamps use the Phnom Penh application clock and a matching database session. SQL `TIMESTAMP` values are stored internally as UTC instants and display in the querying session's timezone. Date-only values keep their calendar date. Use consistent internal units and convert for presentation.
10. Users can correct their own records. Module disabling hides functionality without erasing history.
11. Personal journals, body measurements and photos are never public by default. Administrator privileges do not grant unrestricted access to sensitive records.
12. Sharing requires explicit consent and must be revocable. The feature must define the effect of revocation on previously copied resources.
13. Account deletion and export must cover domain records, reports and private files; retention exceptions and backup expiry must be documented before public launch.
14. Recommendations should be neutral, explain their inputs and avoid moralizing food, appearance or missed goals.
15. New accounts must explicitly confirm that they are at least 18 and accept the current Terms of Use. Record the actual acknowledgement time and policy version. Existing accounts must confirm before using the workspace and retain access to export and deletion under existing account security rules. Date of birth remains optional. Registration uses age self-attestation without collecting identity documents.

## 9. Non-functional requirements

| Area | Requirement |
|---|---|
| Security | Server-side validation and authorization, CSRF protection, secure session handling, public registration abuse prevention, rate limiting and least-privilege administration |
| Privacy | Private storage for sensitive media; authorized retrieval; minimize personal data; never expose secrets or sensitive logs |
| Localization | Translation keys for user-facing system text, English and Khmer coverage for shipped functionality, suitable Khmer fonts, localized dates/numbers and clear fallback behavior |
| User content | Preserve user-entered content in its original language; automatic translation is not required |
| Accessibility | Keyboard navigation, accessible labels, focus states, sufficient contrast, readable charts and non-color-only status indicators; target WCAG 2.2 AA as a design goal |
| Responsiveness | Mobile-first logging flows; support desktop dashboards and common phone screen sizes |
| Performance | Paginate long histories, avoid N+1 queries, bound analytics queries and use asynchronous work only when justified |
| Reliability | Preserve session and logging progress on recoverable failures; avoid duplicate submissions; transactional operations where needed |
| Data lifecycle | Document export, account deletion, media cleanup, backup and restore; define retention before launch |
| Maintainability | Follow Laravel and repository conventions; separate nontrivial business logic from UI; use tested calculations and clear module boundaries |
| Testing | Automated tests for critical flows, data isolation, permissions, history preservation, calculations and localization; baseline suite green before feature work |
| Deployment | Production HTTPS, verified email delivery, passkey origin configuration if enabled, supported runtime/database, migrations and backups |

Detailed numerical performance budgets, browser support and hosting specifications are pending environment decisions.

## 10. Information architecture

Suggested initial authenticated navigation:

- Home: personalized dashboard and quick actions
- Goals: active goals and history
- Fitness: workout programs, active workout, exercise library, history, nutrition, body progress, and later recovery / supplements
- Journal: daily records and notes
- Insights: analytics and later weekly reports
- Settings: profile, security, preferences, modules, privacy, account data
- Administration: authorized management of users and shared catalogs

On mobile, keep Home, quick logging and the most-used fitness actions immediately accessible. Future domains can be added as separate navigation areas. A single shared design system should support both English and Khmer and both themes.

## 11. Release roadmap

| Phase | Deliverable | Exit condition |
|---|---|---|
| 0 | Technical Readiness | Runtime and database decisions recorded; test environment fixed; existing tests run and results recorded |
| 1 | Platform Foundation | Verified public registration, profiles, preferences, initial localization, themes, privacy and authorization |
| 2 | Goals & Body Progress | A user can set goals, log weight/waist, edit records and see their own trends |
| 3 | Workout Management | A user can create a program, complete workouts and see history |
| 4 | Nutrition Tracking | A user can log food and see accurate daily totals against effective targets |
| 5 | Initial Fitness Release | Journal, dashboard, basic analytics, minimal administration, export/deletion, privacy and release testing complete |
| 6 | Fitness Extensions | Meal templates, recovery, cardio, supplements, habits, photos and deeper analytics incrementally delivered |
| 7 | Additional Life Domains | Each domain is separately scoped and approved. The order of individual domains remains open. |
| 8 | Social Sharing | Explicitly authorized friend connections and sharing, with revocation and isolation tests |

Phase 7 establishes the broader personal life management platform before Phase 8 introduces social functionality. Specific life domains and social sharing capabilities require separate planning and approval.

Phases indicate sequencing, not deadlines. Public registration is the product model; a production launch should wait for security, privacy, email and data lifecycle release gates. A controlled development or staging environment can precede launch.

## 12. Initial release acceptance criteria

The first public fitness release is ready when:

- At least two independent test users can register, configure different goals and use the product without accessing each other's records through UI or direct requests.
- Both English and Khmer system interfaces are usable and language/theme preferences persist.
- Users can complete, edit and review workouts, nutrition logs and body measurements; historical entries are not altered by template edits.
- Goals, daily journal and dashboard work for users who choose different tracking modules, including users who do not track calories or weight.
- Dashboard totals and analytics agree with underlying records; missing data and estimates are represented honestly.
- Shared catalogs and administrative functionality enforce permissions, while sensitive records remain private.
- Account export and deletion are tested, including dependent data and any private files introduced in the release.
- The owner and an appropriate legal reviewer approve the bilingual Privacy Policy and Terms of Use. Operators can verify identity and respond to exceptional lifecycle requests using the approved procedures.
- The automated regression suite passes; critical registration, recovery, verification and supported security flows are verified in the intended deployment environment.
- Backup and restore procedures, privacy information and operational configuration are documented.

Success should be measured through logging completion time, usability feedback, correct calculations, successful record retrieval and absence of cross-user data leakage. Numeric product usage targets should be defined after real user testing rather than invented now.

## 13. Technical readiness (Codex repository assessment)

The following findings are supplied by the project owner from Codex's read-only assessment; they were not independently verified during PRD drafting.

| Finding | Required follow-up before feature work |
|---|---|
| Local PHP 8.5 reported; CI uses 8.3; manifest declares `^8.3`; some locked packages require at least 8.4.1 | Inspect exact requirements, choose supported PHP baseline, align manifest and CI after approval; do not update dependencies unnecessarily |
| SQLite in-memory test configuration; CLI lacks `pdo_sqlite` | Enable required local extension; confirm CI also has required extensions |
| Global `RefreshDatabase` commented out; database-backed tests lack equivalent setup | Inspect test setup and establish isolated, self-initializing test schema |
| 38 cases across 11 files inspected, not executed | Run baseline suite and record actual pass/fail/skip counts; resolve blockers |
| MariaDB 10.4 reported, outside maintenance according to Codex | Choose maintained MariaDB deployment/development baseline; verify actual server versions and database-specific integration tests |
| Starter `User` model supports email verification, 2FA and passkeys | Preserve existing authentication; verify mail and full passkey flow on deployment origin if offered |
| Git main at `44d7235`, clean at assessment time; local remote tracking only | Verify current state; do not assume remote synchronization without fetch |
| Root `README.md` absent; local `AGENTS.md` Git-ignored | Preserve existing instructions; create tracked project docs; decide whether to track portable project-level agent instructions separately without secrets or local paths |

No source changes, dependency changes or migrations are authorized by this PRD itself. Codex should inspect the actual repository, follow existing `AGENTS.md`, use relevant Boost checks and obtain approval before dependency changes.

## 14. Documentation and Codex workflow

Maintain version-controlled planning documents under `docs/`:

- `01-product-requirements.md` — this document
- `02-feature-specification.md` — detailed module requirements and user stories
- `03-business-rules.md` — validation, formulas, permissions and historical behavior
- `04-ui-ux-design.md` — navigation, screens and user flows
- `05-database-design.md` — physical schema, relationships and constraints
- `06-system-architecture.md` — technical choices and module boundaries
- `07-development-roadmap.md` — small implementation tasks and acceptance criteria
- `08-testing-strategy.md` — testing layers, scenarios and release gates

The PRD defines what and why; later specifications define how. For each implementation task, Codex should read relevant documents and repository instructions, inspect existing patterns, state planned changes, implement only approved scope, add regression coverage, run relevant tests and report changed files, results and remaining issues.

Avoid large prompts that implement multiple unrelated modules simultaneously. Update documentation when approved requirements change. Never store personal user records, credentials or local secrets in tracked docs.

## 15. Open decisions and change control

The owner has confirmed the product decisions in section 3. Remaining decisions to settle before their relevant implementation phase:

- Exact PHP version constraint, Laravel/Livewire versions, database baseline and hosting environment.
- Email provider, deployment origin and authentication security options.
- Brand assets, typography, Khmer terminology and default language behavior.
- Exact module settings, onboarding questions and goal/nutrition calculation rules.
- Final bilingual policy wording, exceptional account request handling, retention periods and deletion-safe backup restoration for public registration. See [P5-009](02-feature-specification.md#p5-009--privacy--eligibility-pl-08).
- Which resources friends may share and how copying versus live sharing behaves.
- Which future life domains are actually approved and their order of delivery.

Changes affecting approved scope, privacy, authorization, data model or dependencies require owner review. Other details may be resolved during module specification, provided they do not contradict this baseline.

**Next planning deliverable:** `02-feature-specification.md`, beginning with Platform Foundation (registration, onboarding, profile, preferences, module settings and privacy), then Goals and Body Progress. Phase 0 readiness may proceed as a separately approved task; it is not necessary to finalize every future feature before making the existing test environment reliable.
