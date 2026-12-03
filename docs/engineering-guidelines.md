# ISL MYself engineering guidelines

Read and follow the [UI/UX guidelines and required acceptance checklist](04-ui-ux-guidelines.md) before implementing or modifying user-facing functionality.

## Laravel and Livewire

- Follow the current Laravel, Blade, and Livewire patterns in the surrounding code. Prefer named routes for navigation. Use explicit PHP types and descriptive names, and use Artisan generators for new framework files.
- Keep Livewire state server-side when it represents persisted data. Validate inputs and authorize actions on the server, including Livewire updates. Reuse Blade and Flux components for presentation and Alpine.js for local UI interaction.
- Make read-only search and filters reactive by default. Debounce search text with `wire:model.live.debounce.400ms` and update selections and native dates on change. Validate and authorize draft filters before using them in a query. Keep the last valid results labeled while a multi-field filter is incomplete or invalid. Reset pagination when the effective filters change and scope loading feedback to the result area.
- Keep explicit submission and confirmation for persisted mutations. Apply the reactive filtering convention to future read-only interfaces, including Workout Programs, workout history, exercise selection, nutrition catalogs, and analytics.
- Use the shared theme-aware Flux dialog backdrop, outline, and shadow in `resources/css/app.css`. Keep modal size, scrolling, and focus behavior with the dialog.
- Compare current editable values against the original form baseline before prompting to discard. Include deferred input values, normalize equivalent representations, and exclude search, pagination, and other presentation state. Use an in-dialog confirmation for application-controlled closing and navigation. Keep native browser warnings for dirty browser-controlled navigation.
- Use the shared pagination view through `links()` for both Laravel and Livewire. Keep each module's page size, named paginator, filter resets, and scroll target.
- Use Livewire 4 multi-file components for new pages with several forms, dialogs, or lists. Generate the PHP and Blade files with `php artisan make:livewire pages::feature.name --mfc --no-interaction`. Keep existing working single-file components in their established format. Put reusable markup in Blade partials or components.
- Follow the repository layout and use the existing patterns before introducing an abstraction. Use Pint for PHP formatting.

## Module boundaries and business logic

- Build a modular monolith within the existing Laravel application. Keep platform concerns such as identity, preferences, and privacy separate from fitness records. Share logic when two modules have the same requirements. Add future domains when their scope is approved.
- Keep components and controllers focused on input, authorization, and responses. Put calculations and workflows that span records in focused PHP classes within the relevant domain. Use database transactions for related writes that must succeed together.
- Use focused Actions in `app/Actions` for transactional workflows. Authorize against the saved records after acquiring the lock that protects the invariant. Fitness phase writes lock the account before checking dates or changing links. Keep all writes that depend on the same invariant under that lock.
- Register implemented features in `config/workspace.php` with a stable `snake_case` key, localized metadata, availability and visibility defaults, and a parent domain for modules. For workspace links, add a working named GET `route` that needs no supplied parameters and the corresponding authorization `ability`. `WorkspaceNavigation` uses `FeatureRegistry::visibleTo()` to resolve links. Enforce access through the feature's own policies and preserve records and overrides when features are hidden or retired.

## Ownership, authorization, and privacy

- Personal records belong to an authenticated user and are private by default. Determine ownership server-side and scope queries, lists, exports, and asset retrieval to the records the requester may access.
- Define policy abilities and enforce them on reads and writes, including direct requests and Livewire actions. Keep shared catalogs distinct from personal entries. Give administrators specific capabilities and require explicit, revocable grants for any future sharing.
- Keep sensitive files on private storage and authorize every download. Avoid recording personal values, tokens, or credentials in logs. Before public launch, verify production HTTPS, email delivery, and authentication flows, and document retention, backups, restore, export, and deletion.

## Localization and historical records

- Provide English and Khmer translations for shipped interface text, appropriate fonts and fallback behavior, and localized dates and numbers. Preserve the language of user-entered content. Use the user's intended local day for daily totals and consistent internal units for storage and calculations.
- Display general dates as DD/MM/YYYY (`d/m/Y`) through `DateDisplay`. Show birth dates as `d M, Y` with a localized month. Store date-only values in `DATE` columns and serialize them as `Y-m-d`. Store fitness measurements in canonical metric units. Use `FitnessMeasurementUnits` for exact weight and circumference conversion at form and display boundaries. Resolve the latest non-null reading by the owner’s measurement date for each field independently.
- Keep measurement date correction and deletion separate from value edits. Acquire the account lock before checking an owned record's snapshot and changing it. Derive phase membership from the civil date and the phase's inclusive start and exclusive end.
- Use `Asia/Phnom_Penh` for Laravel, PHP, Carbon, and model timestamp writes. Match it with the `+07:00` MySQL or MariaDB session timezone. If an input instant already carries another timezone, convert it to `config('app.timezone')` before assigning it to a model or binding it to a query. Use the user's effective timezone when displaying instants or determining their local day. Convert the day's query boundaries back to the application timezone before binding them.
- Use `TIMESTAMP` for audit instants within the database engine's supported range. MySQL and MariaDB store these instants internally in UTC and render them in the connection's timezone. `DATETIME` keeps its literal clock value across sessions. Keep normal Eloquent datetime casts so serialized instants use UTC ISO 8601. Civil dates and epoch-based expiry calculations require no session offset arithmetic.
- Preserve the logged values or version of a food, exercise, or template when subsequent edits would otherwise change history. Evaluate historical targets using their effective dates. Keep missing values distinct from zero, label estimates, and retain records when a user disables a module.
- Keep exercise equipment classifications separate from load conventions. Future sets must preserve the original tracking mode, load convention, and comparable equipment context. Save numeric loads in canonical metric units and retain the convention used when recording them.
- For workout template updates, lock the program before checking its revision and writing child rows. When adding or reviewing a reference, lock the selected exercise after the program and check numeric load units against the current preferences. Keep day and entry IDs stable during ordering and copy templates in one transaction.
- Publish Exercise Library demonstrations through trusted shared catalog metadata. Review movement, anatomical accuracy, and asset rights before publishing. Use allowlisted local files and keep the exercise instructions available independently of the demonstration.
- Limit fitness analytics series to 366 civil days. Calculate from canonical saved values, convert at display, and use the highest-ID version for same-day target revisions. Keep current goal evaluation separate from lifecycle and historical review.
- Pass the same authorized workspace navigation to overview summaries and the layout. Resolve module visibility before loading personal records. Keep overview lists and trend periods bounded, and reuse dedicated analytics calculations for dashboard summaries.

## Testing

- Add focused Pest coverage for behavior changes. Use feature tests for HTTP and Livewire behavior, factories for test records, and unit tests for calculations or rules that do not need the framework.
- Keep the default suite isolated in SQLite memory with the database guard enabled. Use separate disposable infrastructure when checking behavior specific to MariaDB.
- Test ownership with two unrelated users. Test authorized reads and writes, denied cross-user requests, list and export scoping, and that denied writes leave records intact. Cover historical behavior and both locale and timezone boundaries where they affect results.

## Verification depth

- **Standard.** Read mandatory project instructions and the relevant documentation, follow the established architecture and UI/UX standards, and add focused coverage for behavior changes. Run the asset build, `composer ci:check`, and `git diff --check` before reporting results.
- **Targeted.** Smoke-test new or significantly changed interfaces in a browser. Verify new database constraints, transaction behavior, and concurrency on the relevant disposable database engine. Check the accessibility, locale, and appearance behavior the change affects.
- **Comprehensive.** Use phase closeouts and high-risk work for full workflows, broader locale and theme checks, cross-module regression, security and data-integrity review, outstanding limitations, and deployment readiness.

Keep the verification depth proportional to the scope and risk. Apply the same authorization, security, and data integrity standards throughout.

## Dependencies and documentation

- Use APIs that match the installed versions. Install from the committed lockfiles and get approval before adding, removing, or changing package versions. Review lockfile changes alongside the manifest.
- Update the [PRD](01-product-requirements.md) when approved product scope changes. Keep setup commands in the [README](../README.md) and shared engineering decisions here. Use repository-relative paths and keep machine-specific settings, secrets, and personal data out of tracked documentation.
