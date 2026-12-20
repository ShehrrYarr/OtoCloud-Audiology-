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

| Area | URL |
| --- | --- |
| Landing page + one-click demos | `/` |
| Lab Admin | `/login` |
| Customer portal (email / mobile / CNIC) | `/portal/login` |
| Platform operations (unlinked) | `/ops/login` |

## Useful commands

```powershell
php vendor/bin/pest            # test suite (SQLite in memory)
php artisan demo:reset         # rebuild the shared demo lab (also scheduled nightly at 03:00)
```

## Architecture notes

- **Tenancy**: lab-owned models use `App\Tenancy\BelongsToLab` (global scope + lab stamping
  + cross-lab write guard). The current lab comes from `App\Tenancy\TenantContext`.
- **One lab admin per lab**: enforced by `SingleLabAdminViolation` in the app layer and by the
  unique generated column `users.lab_admin_lock` in the database.
- **Identifiers**: `App\Support\Identifiers` normalises CNIC (13 digits) and phones (+92…).
- **SPA navigation**: Herozi's layout scripts are replaced by `resources/js/herozi-shell.js`,
  which binds listeners once and re-applies theme/sidebar state on every `wire:navigate` swap.
- MySQL tables must be InnoDB (`DB_ENGINE`, default `InnoDB`), WAMP defaults to MyISAM.
