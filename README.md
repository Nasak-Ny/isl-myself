# ISL MYself

ISL MYself stands for **I Sror Lanh Myself**, meaning **I Love Myself**. It is a multi-user personal life management platform. The first release focuses on fitness, nutrition, and physical well-being, with private records and goals that each user can choose for themselves.

**Phase 1 — Platform Foundation** and **Phase 2 — Goals & Body Progress** are complete for local development. The Health & Fitness workspace (`/fitness`) includes an optional Fitness profile (`/fitness/profile`), private Fitness goals (`/fitness/goals`), Fitness phases (`/fitness/phases`), and Body Progress (`/fitness/body-progress`). The dashboard summarizes visible modules and opens existing forms from shortcuts. Eligible users can manage private readings in Measurement History (`/fitness/body-progress/history`) and compare trends, goal targets, and phases in Progress Analytics (`/fitness/body-progress/analytics`). My Modules controls links, shortcuts, and summaries.

**Phase 3 — Workout Management** is complete for local development. It includes the [Exercise Library](docs/02-feature-specification.md#p3-001--exercise-catalog), [Workout Programs](docs/02-feature-specification.md#p3-002--workout-programs-and-routines), [Workouts](docs/02-feature-specification.md#p3-003--workout-session-logging), [Workout History](docs/02-feature-specification.md#p3-004--workout-history), [Workout Progression](docs/02-feature-specification.md#p3-005--progressive-overload-tracking), [Personal Records](docs/02-feature-specification.md#p3-006--personal-records), and [Workout Analytics](docs/02-feature-specification.md#p3-007--workout-analytics). The [dashboard and Health & Fitness workspace](docs/02-feature-specification.md#p3-008--workout-dashboard-integration-pl-05) show recent workouts, training activity, and shortcuts to start or resume a session. [Phase 3 closeout and verification](docs/02-feature-specification.md#p3-009--review-and-exit-criteria)

**Phase 4 — Nutrition Tracking** is complete for local development. It includes the [Food Library](docs/02-feature-specification.md#p4-001--food-catalog-ft-05), [Serving Units and Nutritional Calculations](docs/02-feature-specification.md#p4-002--serving-units-and-nutritional-calculations), [Daily Food Diary](docs/02-feature-specification.md#p4-003--daily-food-diary-ft-06), [Food History](docs/02-feature-specification.md#p4-004--food-history-and-historical-corrections), [Nutrition Targets](docs/02-feature-specification.md#p4-005--nutrition-targets-ft-07-manual-scope), [Nutrition Analytics](docs/02-feature-specification.md#p4-006--nutrition-analytics-ft-10), and [Nutrition Dashboard Integration](docs/02-feature-specification.md#p4-007--nutrition-dashboard-integration). Both dashboards show today's logged intake and targets when Food Diary is visible. The Health & Fitness workspace also shows seven days of intake and logging coverage. [Phase 4 closeout and verification](docs/02-feature-specification.md#p4-008--review-and-exit-criteria)

**Phase 5 — Initial Fitness Release** is accepted for local development. Custom goals support daily or weekly check-ins, undo, and period history. The resumable onboarding wizard saves module choices, an optional initial fitness goal, and optional baseline measurements. It skips steps for hidden modules and shows saved choices in the summary. [Phase 5 closeout](docs/02-feature-specification.md#p5-012--phase-5-closeout)

The private [Daily Journal](docs/02-feature-specification.md#p5-001--daily-journal-pl-07) at `/journal` saves one plain-text entry per local date. Search, edit, or delete past entries through Journal History. My Modules controls journal visibility independently of Health & Fitness. Apply the journal migration with `php artisan migrate --no-interaction` on the intended database.

The [Daily Overview](docs/02-feature-specification.md#p5-002--daily-overview-pl-05-and-pl-07) shows activity for the date selected in Daily Journal, including workouts, nutrition, measurements, and recorded goal milestones from visible modules. The main dashboard shows today's journal status and links to writing and activity.

[Nutrition Estimation](docs/02-feature-specification.md#p5-003--nutrition-estimation-ft-07) adds an optional calculator to Nutrition Targets for eligible adults. Review your inputs and calorie and macronutrient estimates before applying a fat-loss, maintenance, or muscle-gain target. Estimated and manual targets share the same effective-dated history. Existing installations need to apply the nutrition target provenance migration with `php artisan migrate --no-interaction`. The calculator and its safety policies require review by a qualified nutrition professional before public release.

[Administration](docs/02-feature-specification.md#p5-004--administration-foundation-pl-09) is a separate workspace at `/admin`. It requires a verified account, an explicit capability, and recent password confirmation. The overview shows counts for the capabilities granted to the signed-in account. Administrative capabilities do not change personal data ownership.

To provision the first administrator, apply the migrations to the intended database with `php artisan migrate --no-interaction`. Identify the numeric ID of an existing verified account, substitute it for `ACCOUNT_ID`, and grant only the capability that account needs. The available keys are `manage_users` and `manage_shared_catalogs`.

```bash
php artisan admin:grant ACCOUNT_ID manage_users
php artisan admin:permissions ACCOUNT_ID
php artisan admin:revoke ACCOUNT_ID manage_users
```

Grant and revoke prompt for confirmation and audit successful changes. Run these commands only from a trusted operator console.

[User Management](docs/02-feature-specification.md#p5-005--user-management-pl-09) is available from the Administration sidebar to accounts with `manage_users`. Search and filter registered accounts, view operational account details, and suspend or reactivate eligible accounts. Apply the migration with `php artisan migrate --no-interaction` on the intended database. Browser sessions created before this change require a fresh sign-in if they lack an authentication version.

[Shared Catalog Management](docs/02-feature-specification.md#p5-006--shared-catalog-management-pl-09) lets verified accounts with `manage_shared_catalogs` manage shared exercises, foods, servings, and food illustrations. Confirm your password to open the catalog pages in Administration. Catalog changes are audited. Archived records stay in history and are unavailable for new selections. P5-006 uses the existing database schema.

Grant access with `php artisan admin:grant ACCOUNT_ID manage_shared_catalogs`. Enable PHP GD with PNG support for food illustration uploads and run `php artisan storage:link --no-interaction` if the public storage link is missing. Choose a static JPEG, PNG, or WebP up to 10 MiB, 8,192 pixels per side, and 40 megapixels in total. Adjust the square crop with drag, arrow keys, and the zoom slider. The browser applies image orientation and sends the prepared 320 × 320 PNG. The server checks dimensions, integrity, and the 2 MiB limit before re-encoding it. Existing illustrations keep their original files and dimensions. Review and remove unreferenced runtime files separately under your retention policy.

[Account Data Export](docs/02-feature-specification.md#p5-007--account-data-export-pl-08) is available under Settings → Account Data. Use an active account with verified email and confirm your password. The download is a versioned JSON file with your personal records, including archived records, hidden modules, historical snapshots, and the current shared definitions those records reference. Store the file securely. The export uses the existing schema and requires writable operating-system temporary storage. A verified request and delivery process for suspended accounts remains a public-release requirement.

[Account Deletion](docs/02-feature-specification.md#p5-008--account-deletion-pl-08) is also available under Settings → Account Data. An active account with verified email can permanently delete its account and owned records from the live application after recent password confirmation, entering the current password, and acknowledging deletion. Download an export first if you want to keep a copy. Existing audit records and historical backups follow their own retention policies. No migration is required.

Before an administrator can delete their account, an operator should confirm continued administrative access, list their supported permissions with `php artisan admin:permissions ACCOUNT_ID`, and revoke each listed capability with `php artisan admin:revoke ACCOUNT_ID CAPABILITY`. If the page still reports permissions after revocation, an operator should review whether a legacy permission record remains. A verified request process for exceptional cases and the retention policy for sessions, audit records, and backups remain public-release requirements.

[Privacy & Eligibility](docs/02-feature-specification.md#p5-009--privacy--eligibility-pl-08) requires users to confirm they are at least 18 and accept the current Terms of Use on registration or before using an existing workspace. Existing accounts remain unconfirmed until the owner submits both acknowledgements. Apply the migration on the intended database with `php artisan migrate --no-interaction`, then rebuild assets with `npm run build`. Account Data continues to offer export and deletion under its existing security requirements. The English and Khmer drafts are at `/privacy` and `/terms`. Policy approval, native-speaker review, a verified exceptional-request channel, and retention and restore procedures are public-release blockers.

The [release roadmap](docs/01-product-requirements.md#11-release-roadmap) continues with **Phase 6 — Fitness Extensions**, **Phase 7 — Additional Life Domains**, and **Phase 8 — Social Sharing**. This sequence expands the platform beyond fitness before introducing social features. Specific domains and sharing capabilities require separate planning and approval.

**Verification.** Hosted CI passed on `0905cd9`, including the asset build, Pint, PHPStan, and 931 tests with 9,008 assertions. The closeout reused the focused SQLite tests and disposable MariaDB results. Desktop and 360 px browser checks of recurring goals and onboarding remain pending in English and Khmer because browser controls were unavailable. [GitHub Actions run](https://github.com/Nasak-Ny/isl-myself/actions/runs/48230069427)

**Known limits.** The Food Diary still requires a separate visit to create a missing food, and reopening a workout set uses the native browser confirmation. Reviewed exercise demonstrations are optional and remain pending. [Deferred improvements](docs/02-feature-specification.md#known-limitations-and-deferred-improvements)

**Public release is deferred.** Launch still depends on the PRD's public-release criteria, maintained hosting and database infrastructure, deployed authentication and email checks, administrator MFA and abuse controls, policy and translation review, approved account lifecycle procedures, and a deletion-safe restore rehearsal. [Deployment guide](docs/deployment-guide.md)

## Stack and requirements

- Laravel 13, Livewire 4, Alpine.js bundled with Livewire, Tailwind CSS 4, and Flux UI.
- PHP 8.5 and Composer 2. Enable `pdo_sqlite` for tests even if you develop against MariaDB. For MariaDB development, also enable `pdo_mysql`.
- Node.js 24.x (24.11.0 or newer) and npm. Vite Plus builds the frontend.

## Fresh local setup

1. Run `composer install` and `npm ci` to install the locked dependencies.
2. Copy `.env.example` to `.env` if the file does not exist. Run `php artisan key:generate --no-interaction` only when initializing a fresh environment.
3. For the default SQLite connection, create an empty `database/database.sqlite` file if none exists. For MariaDB, create a dedicated development database and configure its connection in the ignored `.env` file.
4. Confirm that the connection belongs to your development environment, then run `php artisan migrate --no-interaction`. Run `npm run build` to generate the frontend assets.
5. To install the 62 starter exercises, run `php artisan db:seed --class=ExerciseCatalogSeeder --no-interaction` against the intended development database. Reruns insert missing entries and preserve edits and archive status.
6. To install the 28 starter foods, run `php artisan db:seed --class=FoodCatalogSeeder --no-interaction` after migrating. Reruns insert missing entries. Correct existing seeded exercises and foods through a reviewed catalog update. [USDA FoodData Central SR Legacy download](https://fdc.nal.usda.gov/download-datasets/)
7. To install starter Food Library illustrations on a fresh database, run `php artisan storage:link --no-interaction` if the public storage link is absent, then run `php artisan db:seed --class=FoodCatalogImageSeeder --no-interaction`. On an existing database with the starter foods, apply the migration in step 4 and run the image seeder directly. It preserves existing runtime files and image associations.
8. To install the nine optional USDA serving definitions, run `php artisan db:seed --class=FoodServingSeeder --no-interaction` after migrating and populating the Food Library. The serving seeder preserves existing definitions and private records.

The 28 starter PNGs in `database/seeders/assets/foods` are developer-supplied AI-generated food illustrations. Use them for visual identification. Nutritional values and reference quantities come from the catalog records. Runtime files under `storage/app/public/foods` and the `public/storage` link are ignored by Git.

Keep credentials and generated keys in local or deployment configuration. Commit only example settings and placeholders.

## Daily development and testing

| Command | Purpose |
| --- | --- |
| `composer run dev` | Start the Laravel server, queue listener, and Vite. Open the address printed by the server. |
| `npm run build` | Build the assets used by the app and page-rendering tests. |
| `php vendor/bin/pest --compact` | Run Pest. Add a test path or `--filter` for focused work. |
| `composer ci:check` | Clear cached Laravel configuration, check Pint formatting, run PHPStan with Larastan, and run Pest. |

Before running tests directly, run `php artisan config:clear --no-interaction` if the app configuration is cached. Build assets if the Vite manifest is missing. On Windows, use `npm.cmd` in PowerShell if script policy blocks `npm`. Use `php --ini` to find the active CLI configuration and enable `extension=pdo_sqlite` there if it is disabled. The optional `extension=sqlite3` can be enabled alongside it. Confirm with `php -m`.

Pest reads a test-only PHP memory limit of 256 MB from `phpunit.xml`. This gives the full suite room to compile Blade and Livewire views on a cold run.

### Test database safety

The feature suite uses SQLite `:memory:` and creates its schema on first use. It rejects cached or unsafe database configuration and exposes only its SQLite connection. Test cache, sessions, and mail use in-process stores, and queues run synchronously. No manual database migration is needed for this suite. Use a separate disposable instance and explicit configuration for any future MariaDB integration suite.

GitHub Actions installs from both lockfiles, prepares a disposable application key, builds assets, and runs `composer ci:check` on PHP 8.5 and Node 24.x.

## Project documents

- [Product Requirements Document](docs/01-product-requirements.md)
- [Feature specification](docs/02-feature-specification.md)
- [Deployment guide](docs/deployment-guide.md)
- [Release roadmap](docs/01-product-requirements.md#11-release-roadmap)
- [Engineering guidelines](docs/engineering-guidelines.md)
- [UI/UX guidelines and acceptance checklist](docs/04-ui-ux-guidelines.md)
