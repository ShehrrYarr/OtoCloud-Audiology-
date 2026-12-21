# OtoCloud

Multi-tenant audiology workspace (Laravel 12 · Livewire 3 · Volt · Herozi Bootstrap 5).
Clinical data is entered manually; there is no device integration.

## Run locally (WAMP MySQL)

```powershell
composer install
npm install
copy .env.example .env    # then set DB_* (MySQL, database `otocloud`) and run:
php artisan key:generate
php artisan migrate:fresh --seed
npm run build             # or: npm run dev
php artisan serve
```

Seeded development logins are defined in `config/otocloud.php` (overridable through the
`SEED_*` variables in `.env.example`); `database/seeders/DatabaseSeeder.php` lists who is who.

Every lab (shop) has its own address, taken from its name when it is created (the super admin can edit it):

| Area | URL |
| --- | --- |
| Landing page + one-click demos | `/` |
| A lab's sign-in page (Patient and Lab admin tabs) | `/{lab}`, e.g. `/audiology-center-bahawalpur` |
| Lab Admin workspace | `/{lab}/dashboard`, `/{lab}/clients`, … |
| Customer portal (email / mobile / CNIC) | `/{lab}/portal` |
| Platform operations (unlinked) | `/superadmin/login` |

`/login` and `/portal/login` only explain that each lab signs in from its own page.

## Useful commands

```powershell
php vendor/bin/pest            # test suite (SQLite in memory)
php artisan demo:reset         # rebuild the shared demo lab (also scheduled nightly at 03:00)
php artisan landing:screenshots --url=http://localhost:8000   # refresh the landing page screenshots (local only; needs the app running and Chrome)
php artisan perf:seed          # load-test data (busy clinic + 50 labs); only into a database named *_perf
```

Load testing, for example:

```powershell
$env:DB_DATABASE='otocloud_perf'; php artisan migrate:fresh --seed; php artisan perf:seed
```

## PDF reports (headless Chrome)

PDFs are rendered by [Browsershot](https://github.com/spatie/browsershot) from the same HTML as
the print preview. It needs Node, the `puppeteer` npm package (already in `package.json`) and a
Chrome binary:

- **Local / Windows**: point `PDF_CHROME_PATH` in `.env` at an installed Chrome,
  e.g. `C:/Program Files/Google/Chrome/Application/chrome.exe`.
- **VPS (Linux)**: `npx puppeteer browsers install chrome` (or install Chromium and set
  `PDF_CHROME_PATH`); set `PDF_NO_SANDBOX=true` if Chrome runs as root.

If Chrome is unavailable the PDF button opens the print preview instead (which can be
printed or saved as PDF from the browser) and the failure is logged.

## Production checklist

- `APP_ENV=production`, `APP_DEBUG=false`. With debug off, failed actions show a friendly
  message with an error reference instead of a stack trace.
- HTTPS everywhere. Session cookies are `Secure` by default in production
  (`SESSION_SECURE_COOKIE` overrides); HSTS is sent on HTTPS responses.
- `LOG_STACK=daily` (and `LOG_DAILY_DAYS=30`). Every request gets a reference (the
  `X-Request-Id` header, also shown on error pages) that appears on each log line, so
  `grep <reference> storage/logs/*` finds the entry a clinic quotes.
- Back up the database **and** `storage/app/lab-files/`. Clinical uploads (client pictures,
  otoscopy images, logos, signatures) are private and served only through the
  access-checked `/files/...` route; they are not under `public/`.
- Run `php artisan schedule:work` (or a cron calling `schedule:run`) for the nightly demo reset.
- After deploying: `php artisan migrate --force`, `npm run build`, then
  `php artisan config:cache`, `view:cache` and `event:cache` (or `php artisan optimize` when
  the app is served from the domain root). Under a sub-path such as `/oca`, don't cache routes:
  Laravel's compiled matcher trims `/oca/` to `/oca`, no longer sees the base path and answers
  the landing page with 405.
- First install: `SEED_SAMPLE_LABS=false` plus unique `SEED_SUPER_ADMIN_*` values, then
  `php artisan migrate --seed --force` creates only the plans, the super admin and the demo lab.
- Under a sub-path (e.g. `http://host/oca`): `APP_URL` and `ASSET_URL` include the path,
  `SESSION_PATH=/oca`, and the web server maps the path onto `public/` (Apache `Alias` with
  `RewriteBase /oca/`). Build assets after setting `ASSET_URL`, and publish Livewire's script
  (`php artisan vendor:publish --tag=livewire:assets --force`) so it loads from under the
  sub-path too; `App\Support\BasePathLivewireRequests` does the same for its update endpoint.

## Architecture notes

- **Tenancy**: lab-owned models use `App\Tenancy\BelongsToLab` (global scope + lab stamping
  + cross-lab write guard). The current lab comes from `App\Tenancy\TenantContext`.
- **One lab admin per lab**: enforced by `SingleLabAdminViolation` in the app layer and by the
  unique generated column `users.lab_admin_lock` in the database.
- **Identifiers**: `App\Support\Identifiers` normalises CNIC (13 digits) and phones (+92…).
- **SPA navigation**: Herozi's layout scripts are replaced by `resources/js/herozi-shell.js`,
  which binds listeners once and re-applies theme/sidebar state on every `wire:navigate` swap.
- **Lab admin top bar**: lab admins get Herozi's `horizontal` layout as a single bar
  (`layouts/partials/app-topnav.blade.php`, menu from `Navigation::topBar()`). They can switch
  back to the sidebar from the user menu; the choice is the unencrypted `otocloud_layout` cookie,
  read by `App\Support\LabLayout` so the first paint is already right. Herozi moves Bootstrap's
  `xl` breakpoint to 1350px, so the bar uses its own 1200px media query.
- **Extended tests**: `App\Diagnostics\Catalog` defines every extended test (fields, grids, lists,
  pictures); the same definition drives the entry form, validation and the report block.
  Derived values (SNR, SISI score, SNR loss, MLD…) are in `App\Diagnostics\Calculations`.
- **Reports**: a template is a layout of absolutely positioned blocks in millimetres
  (`App\Reports\Layout`, always normalised server-side). Blocks are listed in
  `App\Reports\BlockCatalog` and rendered by `resources/views/reports/blocks/*` — the designer
  canvas, print preview and PDF all use the same views. Built-in templates live in
  `App\Reports\BuiltInTemplates`; lab templates in `report_templates`.
- **Plans & limits**: `plans.max_patients` is checked when a client is created and `max_storage_mb`
  on every upload (`App\Services\StorageQuota`). A lab whose `subscription_ends_at` has passed is
  treated like a suspended one: its users cannot sign in (`Lab::accessProblem()`).
- **Support access**: the super admin can sign in as a lab admin (`ImpersonationController`). The
  start and end are audited, and everything done meanwhile carries `audit_logs.impersonator_id`.
- **Customer portal**: patients only see sessions marked *Final* (`App\Portal\PortalAccess`); another
  patient's session answers 404. Reports use the lab's default template.
- MySQL tables must be InnoDB (`DB_ENGINE`, default `InnoDB`), WAMP defaults to MyISAM.
