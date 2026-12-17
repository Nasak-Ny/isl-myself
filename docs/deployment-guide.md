# ISL MYself deployment guide

P5-011 documents how to prepare a future deployment. Production verification takes place on the chosen hosting stack and HTTPS origin before public registration opens.

## Server requirements

| Component | Baseline |
| --- | --- |
| PHP and Composer | Latest patched PHP 8.5 release for both CLI and the web runtime, with Composer 2. The project declares `^8.5` and hosted CI uses PHP 8.5. [PHP support schedule](https://www.php.net/supported-versions.php) |
| PHP extensions | PDO and `pdo_mysql` for MariaDB. Enable Ctype, cURL, DOM, Fileinfo, Filter, Hash, Mbstring, OpenSSL, PCRE, Session, Tokenizer and XML for Laravel, plus Date, Iconv, JSON and Libxml for locked production packages. Enable GD with PNG support for shared food illustration uploads. Keep `pdo_sqlite` available on test hosts. Verify modules in the web runtime as well as the CLI. [Laravel server requirements](https://laravel.com/docs/13.x/deployment#server-requirements) |
| Database | Use a maintained MariaDB LTS release with InnoDB and `utf8mb4`. The latest patch in the 11.4 series is a candidate with Community maintenance through May 2029. Recheck support when choosing the host. Rehearse on the selected version. Earlier disposable MariaDB 10.4 results document application behavior on that version. [MariaDB maintenance schedule](https://mariadb.org/about/#maintenance-policy) |
| Asset build | Use Node.js 24.x, at least 24.11.0, and npm on the build host. Ship the complete generated `public/build` directory with the release. |
| Web and storage | Use a maintained web server and PHP runtime with TLS. Serve the `public/` directory and route application requests through `public/index.php`. Give the runtime write access to `storage/`, `bootstrap/cache/`, and a private temporary directory large enough for concurrent exports. Block execution of uploaded files. [Laravel web server and permissions](https://laravel.com/docs/13.x/deployment#server-configuration) |

## Production configuration checklist

- Start from [`.env.example`](../.env.example). Its local environment, debug output, SQLite, and log mailer are development defaults. Set `APP_ENV=production`, `APP_DEBUG=false`, and `APP_URL` to the exact HTTPS origin, without a path or trailing slash. Keep credentials and application keys in managed secrets or a protected environment file. Send production logs to restricted storage at a level appropriate for operations, with credentials, signed link parameters, and personal payloads excluded.
- Select `DB_CONNECTION=mariadb` and supply either `DB_URL` or consistent host, database, and credentials settings. Use a dedicated database and least-privilege runtime credentials. Run schema changes with separately authorized credentials where practical. For remote MariaDB, verify encrypted connectivity and peer identity. Keep the app timezone at `Asia/Phnom_Penh` and let the existing connection set the SQL session to `+07:00`. Check civil dates and timestamp interpretation during any data import. Historical timestamp correction remains a separate decision.
- Use database sessions, reset tokens, and shared cache with the intended application database. Account deletion checks that database sessions and the reset-token store use the account connection. Use an isolated cache namespace for each environment. Set `SESSION_SECURE_COOKIE=true` and verify HttpOnly, SameSite=Lax and host-only session cookies. Review session encryption, actual idle timeout, password-confirmation timeout, and remembered sign-in lifetime against the approved policy.
- Redirect HTTP to HTTPS. If TLS terminates at a proxy, configure trusted proxy addresses and forwarded headers for that topology. Restrict direct origin access and verify that Laravel sees the real scheme and client IP. Verify host validation and signed links on the deployed origin. [Laravel trusted proxies](https://laravel.com/docs/13.x/requests#configuring-trusted-proxies)
- Configure `MAIL_MAILER=smtp`, the provider's host, port and TLS scheme, SMTP credentials, and a verified sender. Use the provider's required SPF, DKIM and DMARC setup. Check actual delivery and recovery links. Keep the log transport for controlled development.
- Fortify derives the passkey relying-party ID and allowed origin from `APP_URL`. Keep the hostname and `PASSKEYS_USER_HANDLE_SECRET` stable. When the dedicated secret is unset, Fortify uses `APP_KEY`. Verify enrollment, sign-in, and password confirmation on the final HTTPS origin before enabling public access. [Laravel Fortify passkeys](https://laravel.com/docs/13.x/fortify#passkeys) [WebAuthn secure contexts](https://developer.mozilla.org/en-US/docs/Web/API/Web_Authentication_API)

## Install and release

Build from a reviewed commit with passing CI. Keep the release isolated until configuration, database identity, and access restrictions have been checked.

```sh
# Build the frontend from the lockfile
npm ci
npm run build

# In the candidate release with production configuration available
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
composer check-platform-reqs --no-dev
```

For a brand-new environment using a local environment file, run `php artisan key:generate --force --no-interaction` once after confirming no key exists. Preserve the current application key and any separate passkey secret across releases and recovery. Back up before migration on an existing installation, and coordinate a maintenance window when schema changes require it.

```sh
php artisan config:clear --no-interaction
php artisan migrate --force --no-interaction
# Run when the public storage link is absent
php artisan storage:link --no-interaction
php artisan optimize --no-interaction
```

Point the web root at the candidate release after smoke checks. Reload the PHP runtime and restart any supervised queue workers after promotion. Keep the preceding release available. Roll back code only when it is compatible with the migrated schema. Treat database recovery as a separate, deletion-aware operation.

**Catalogs and media.** Use persistent `storage/app/public` with `public/storage` linked to it and shared across web instances. Confirm that runtime food illustrations survive a release. Exercise demonstrations use reviewed local assets under `public/exercise-media`. For a new catalog, run the named seeders below after migrating and establishing the storage link. Review the initial content first. Existing catalog entries and archives are preserved by the named seed operations. The default `DatabaseSeeder` creates a development fixture account, so omit `--seed` from migrations and use named seeders only.

```sh
php artisan db:seed --class=ExerciseCatalogSeeder --force --no-interaction
php artisan db:seed --class=FoodCatalogSeeder --force --no-interaction
# Optional illustrations and serving definitions, after the food catalog
php artisan db:seed --class=FoodCatalogImageSeeder --force --no-interaction
php artisan db:seed --class=FoodServingSeeder --force --no-interaction
```

**Jobs and maintenance.** The progress photo cleanup is scheduled every 15 minutes with overlap protection. Fortify's current verification and recovery mail is synchronous. Supervise `php artisan queue:work --no-interaction` if the release uses database-backed jobs. Inspect `php artisan schedule:list --no-interaction` in staging and run `php artisan schedule:run --no-interaction` each minute from the designated scheduler. Verify monitoring and overlap controls for other maintenance jobs before enabling them.

### Private progress photo runtime

- Under `APP_ENV=local`, verified accounts with completed onboarding can add photos after running the P6-022 migration. Use `PROGRESS_PHOTO_UPLOADS_ENABLED=false` to turn off local uploads. The upload policy blocks production even if the setting is enabled. Revisit that gate only after a production rehearsal verifies the runtime, private storage and locks, deletion ledger coverage, restore process, and privacy requirements.
- Verify GD has JPEG, PNG and WebP support and enable Fileinfo on the web and maintenance runtimes. Set `gd.jpeg_ignore_warning=0` so corrupt JPEGs fail closed. Set `upload_max_filesize=10M` and `post_max_size=12M` or higher and allow multipart overhead at the proxy. The local P6-019 CLI and HTTP tests used PHP 8.5.12 and a `256M` worker limit. Recheck the deployed values and measure memory and processing time at the 25-megapixel ceiling under concurrent requests.
- Keep the dedicated progress-photo disk persistent, outside the document root and general signed-file disk. Keep PHP upload scratch files out of backups and deny cross-origin access and proxy caching for private image routes. All processes writing or cleaning the private disk must share working filesystem locks. Verify this explicitly before introducing multiple hosts. Quota defaults are 300 photos and 250 MiB per account including thumbnails. Configure them through `PROGRESS_PHOTO_MAX_COUNT` and `PROGRESS_PHOTO_MAX_BYTES`.
- Run `php artisan photos:cleanup --no-interaction` for an immediate pass. Verify the scheduler and monitor failures so file removal is retried and abandoned staging is cleaned after its 24-hour eligibility boundary. Include the durable task table in database backups. Back up committed derivatives consistently with their metadata and exclude staging and lock files.

## Backup and deletion-safe recovery

1. Agree on acceptable data loss and recovery time. Use encrypted, access-controlled backups with off-host copies. Capture the MariaDB database, the matching persistent media, the deployed release identifier, and the secrets needed for recovery through separate protected escrow. Take a consistent snapshot of database and media, pausing writes when needed. For InnoDB logical backups, use `mariadb-dump --single-transaction --quick` and avoid concurrent schema changes during the dump. Monitor backup failures and expiry. [MariaDB dump documentation](https://mariadb.com/docs/server/clients-and-utilities/backup-restore-and-import-clients/mariadb-dump)
2. Restore into an isolated environment with outbound mail and pending jobs disabled. Verify the database schema, media references, timestamp behavior, and backup integrity. Keep recovered data inaccessible to the public during reconciliation.
3. Use the [deletion reconciliation procedure](#replaying-account-and-photo-deletions) to replay completed account and photo deletions. Verify that deleted accounts, dependent rows, and their photo files are absent and that other users and shared media survive. Invalidate recovered sessions, remembered sign-ins, and reset tokens. Review restored jobs and administrative permissions before enabling services.
4. Rehearse the procedure with a synthetic account deleted after the backup. Record the elapsed recovery time and evidence that it stays deleted. Expire backups, point-in-time recovery data, and ledger entries under the approved schedule. The [P5-009 retention proposal](02-feature-specification.md#proposed-retention-and-restoration) is the starting point, including 90 days for audit records and 30 days for backups. Live deletion and backup expiry are separate events.

### Replaying account and photo deletions

1. Protect the authoritative `account_data_deletions` ledger independently of the backup being restored. Preserve committed changes through the recovery cutoff using a separate replica or point-in-time log. Before capturing the manifest, stop account and photo writes and let in-flight transactions finish. Record the UTC cutoff. Export from the current writer or an independently verified replay of the ledger through that cutoff.

   ```sh
   php artisan privacy:export-deletion-ledger /protected/deletions.enc --no-interaction
   ```

   Store the encrypted manifest off-host and keep the applicable application encryption key in protected escrow. Export creates a new file. Verify the capture time and provenance. An older restored database alone cannot establish a complete deletion history. Keep the restored installation offline if the authoritative ledger is unavailable or incomplete.

2. With the restored application offline, set `APP_ENV=restore` in its separate runtime configuration and point its database, session store, and dedicated private photo disk at the restored copies. Verify those targets before applying migrations and reconciling. Supply the recorded UTC cutoff and the authenticated manifest.

   ```sh
   php artisan migrate --force --no-interaction
   php artisan privacy:reconcile-deletions /protected/deletions.enc --through=2026-12-17T10:00:00Z --apply --no-interaction
   ```

3. Replay checks account identity before cascading account deletion, removes matching photo metadata, and drains the durable file purge queue. Replaying the same manifest is safe. Require a successful exit, no pending purges, and a check that unrelated accounts and files survived. For storage failures, repair the isolated disk and replay before reopening. Retain the reconciled ledger and protect it in subsequent recovery copies. Production approval still requires a rehearsal with the chosen off-host capture and retention controls.

## Pre-launch verification

- [ ] Confirm the release, PHP extensions, migration status, HTTPS, secure cookies, and access restrictions on the intended hosting stack. Check `/up` for application boot and monitor database, media storage, and email independently.
- [ ] Use synthetic accounts to verify eligibility, registration, email correction and verification, password recovery, 2FA and recovery codes, passkeys, suspension, and session invalidation. Confirm the local verification bypass is inactive.
- [ ] Enroll staff under the approved MFA policy. Grant only the needed capabilities through the interactive `admin:grant` command. Verify access denial without MFA and isolation between users' records.
- [ ] Verify public assets, shared illustration upload, private export and account deletion, and the verified exceptional request process. Rehearse deletion-safe recovery on the final database version.
- [ ] Complete desktop and physical-device smoke checks in English and Khmer. Record deployed-environment evidence and owner approval before opening registration.

## Outstanding owner decisions and release blockers

| Area | Verified gap or pending decision |
| --- | --- |
| Production authentication | Admin routes require verification, current eligibility, capabilities, and recent reauthentication. They do not enforce MFA. Agree on required factors and recovery, implement enforcement, and verify denial paths. |
| Abuse protection | Fortify's registration route has no dedicated throttle. The Account settings Livewire resend sends directly, outside Fortify's throttled resend endpoint. Apply consistent, reviewed controls to registration and both resend paths before opening public access. |
| Hosting, email, and retention | Choose hosting, the domain and TLS topology, the maintained database, and the SMTP sender. Approve session, remember-me, audit, backup, and request retention periods and verify enforcement. The installed web guard's default remember-me cookie lasts 400 days, while P5-009 proposes a 30-day maximum. Approve and implement auditable, deletion-safe restoration before launch. |
| Privacy and eligibility | Obtain owner and appropriate legal approval of the draft Terms and Privacy Policy, native-speaker Khmer review, and a qualified nutrition review. Publish the identity-verified export and deletion request channel for exceptional cases. Approve secure delivery and audit retention or anonymization. [P5-009 privacy and eligibility](02-feature-specification.md#p5-009--privacy--eligibility-pl-08) |

The repository review completes local preparation. Production readiness remains dependent on resolving these items and verifying the chosen deployment.
