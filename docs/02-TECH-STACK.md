# 02 · Tech Stack & Architecture

Goal: same spirit as **GamaaVET** (plain PHP, MySQL, Bootstrap, jQuery/DataTables, Docker locally, plain cPanel in
production), but organized so modules, storage and settings can change without touching everything else.

## 1. Stack

| Layer | Choice | Why |
|-------|--------|-----|
| Language | **PHP 8.2** (works on 8.1–8.3) | Available on every cPanel host (MultiPHP). Same as GamaaVET's Docker image |
| Database | **MySQL 8 / MariaDB 10.6+**, InnoDB, `utf8mb4_unicode_ci` | cPanel default. Local Docker uses MariaDB. SQL must stay compatible with both (no MySQL-only JSON functions in queries; JSON stored as `LONGTEXT` + `JSON_VALID` check skipped) |
| DB access | **PDO only** (no mysqli), prepared statements, one tiny `DB` helper | GamaaVET mixes mysqli + PDO. Using one avoids duplication |
| Framework | **None**. Small in-house core (~15 classes) + Composer libraries | Easy for any PHP dev and for cPanel. No artisan/CLI dependency for the app to run |
| Dependencies | **Composer**, `vendor/` shipped in the deploy zip | cPanel often has no Composer/SSH |
| PDF | **mPDF** | HTML templates → PDF, simpler than TCPDF for templates, and still renders Arabic text if it appears in data. Used for MTO, WO, transfer forms, DN, labels |
| Excel | **PhpSpreadsheet** (import + styled export); **OpenSpout** for very large streaming exports | Imports of the client's lists, styled exports |
| Email | **PHPMailer** over SMTP (cPanel mailbox) + DB mail queue | Reliable; cron sends the queue |
| Files | **league/flysystem v3** (local adapter now, `flysystem-aws-s3-v3` later) | Switch storage by changing one setting |
| Barcodes/QR | **endroid/qr-code** + **picqer/php-barcode-generator** | Product labels |
| Env/config | `.env` read by a 40-line `App\Core\Env` (no dependency) + `config/*.php` | Secrets out of git. Same file works in Docker and cPanel |
| 2FA (optional) | **pragmarx/google2fa** | TOTP for CEO/Finance roles |
| UI | **Bootstrap 5.3**, **jQuery 3.7**, **DataTables 2** (server-side), **Tom Select** (replaces Select2: lighter, no jQuery), **Flatpickr** (dates), **Chart.js** (dashboards), **SortableJS** (optional) | Same family as GamaaVET, modernized |
| Icons | **Tabler Icons** (webfont) | One icon set (GamaaVET loads two) |
| Fonts | **IBM Plex Sans**, **IBM Plex Mono** for codes | Engineered, industrial feel (see doc 03). Plex also has an Arabic family if translation is added later |
| Assets | **Self-hosted** in `public/assets/vendor`, no CDNs | Office IP-whitelist networks and outages shouldn't break the UI. No build step needed |
| Local dev | **Docker Compose**: php-apache, mariadb, phpMyAdmin, **Mailpit** (catch emails) | One command |

No Node build step: plain CSS with custom properties, plain JS modules per page. You can add Vite later without
changing PHP.

## 2. Folder structure

```
alu-adams-system/
├── public/                     ← the ONLY web-accessible folder (document root)
│   ├── index.php               ← front controller: boots app, routes request
│   ├── .htaccess               ← rewrite everything to index.php, security headers
│   └── assets/ css/ js/ img/ fonts/ vendor/
├── app/
│   ├── Core/                   ← framework-ish code, no business logic
│   │   ├── App.php             boot: env, config, DB, session, error handler, module loader
│   │   ├── Router.php          GET/POST routes declared by modules
│   │   ├── DB.php              PDO wrapper: run(), one(), all(), insert(), update(), transaction()
│   │   ├── Auth.php            login, session hardening, IP whitelist, rate limit
│   │   ├── Permission.php      can('finance.cheques.create'), scopes, field visibility
│   │   ├── Settings.php        setting('finance.vat_rate'), cached, typed, history
│   │   ├── Audit.php           log(entity, id, action, before, after, reason)
│   │   ├── Approval.php        request(), approve(), reject(), handlers per type
│   │   ├── Notify.php          notify(users|roles, type, payload) → bell + mail queue
│   │   ├── Storage.php         put/get/url/delete → Flysystem disk (local | s3)
│   │   ├── ListQuery.php       server-side paging/sort/filter from a list definition
│   │   ├── Export.php          xlsx/csv/pdf from the same list definition
│   │   ├── Search.php          global search index upsert + query
│   │   ├── Numbering.php       next number from format templates in settings
│   │   ├── View.php            render(view, data), layout, partials, e() escaping
│   │   ├── Csrf.php, Validator.php, Lang.php (t('key')), Flash.php
│   ├── Modules/
│   │   └── Vendors/            ← one folder per module, same shape everywhere
│   │       ├── module.php      MANIFEST: routes, menu, permissions, settings, alarms, search, list defs
│   │       ├── VendorController.php
│   │       ├── VendorRepository.php   all SQL for this module lives here
│   │       ├── VendorService.php      business rules (optional for simple modules)
│   │       ├── views/ index.php form.php show.php pdf.php
│   │       └── lang/ en.php ar.php
│   └── Views/layouts/ partials/   shared layout, sidebar, topbar, filter bar, table, modals
├── config/ app.php database.php storage.php mail.php   (read from .env)
├── database/
│   ├── migrations/ 2026_10_07_0001_create_core_tables.sql …   ← numbered, run once, tracked
│   └── seeds/ roles.sql permissions (generated) demo.sql
├── resources/lang/ en.php ar.php   shared strings
├── storage/ uploads/ logs/ cache/ exports/ tmp/   ← NOT web-accessible; writable
├── bin/
│   ├── cron.php                ← single cron entry, runs due jobs (alarms, mail queue, cleanup)
│   ├── migrate.php             ← applies pending migrations (CLI or protected admin page)
│   └── sync-permissions.php    ← writes permissions declared in manifests into DB
├── import-templates/           ← XLSX templates we send to the client (doc 08)
├── docker/  Dockerfile  docker-compose.yml  .env.example
└── docs/
```

### Why a module manifest
Adding or changing a feature should touch **one folder**. `module.php` returns an array the core reads:

```php
return [
  'key'   => 'vendors',
  'menu'  => ['group' => 'master_data', 'label' => 'vendors.title', 'icon' => 'building-factory', 'route' => 'vendors.index', 'permission' => 'vendors.view'],
  'permissions' => [
     'vendors.view', 'vendors.create', 'vendors.edit', 'vendors.delete', 'vendors.export', 'vendors.import',
     'vendors.contacts.manage', 'vendors.approve_supplier',
  ],
  'routes' => [
     ['GET',  '/vendors',            'VendorController@index',  'vendors.view'],
     ['GET',  '/vendors/data',       'VendorController@data',   'vendors.view'],   // DataTables JSON
     ['POST', '/vendors',            'VendorController@store',  'vendors.create'],
     // …
  ],
  'lists' => ['vendors' => [ /* columns, filters, default sort, export columns */ ]],
  'search' => ['entity' => 'vendor', 'title' => 'name', 'subtitle' => 'tax_card_no', 'permission' => 'vendors.view'],
  'settings' => [ /* module-specific settings, see doc 07 */ ],
  'alarms'   => [ /* rule definitions, see doc 06 */ ],
];
```

The sidebar, permission matrix, settings page, global search and cron alarms are all **generated from
manifests**, so nothing is hard-coded twice.

## 3. Lists: search, filters, pagination, export

One **list definition** per table powers everything:

```php
'columns' => [
  ['key' => 'code',  'label' => 'materials.code', 'sortable' => true, 'searchable' => true],
  ['key' => 'price', 'label' => 'materials.price', 'type' => 'money', 'permission' => 'materials.view_prices'],
],
'filters' => [
  ['key' => 'vendor_id', 'type' => 'select', 'source' => 'vendors'],
  ['key' => 'category',  'type' => 'multiselect', 'options' => 'material_categories'],
  ['key' => 'created_at','type' => 'date_range'],
  ['key' => 'stock',     'type' => 'number_range'],
  ['key' => 'below_min', 'type' => 'boolean'],
],
```

- **Server-side** pagination/sort/search (DataTables `serverSide: true`) → scales to 100k+ rows.
- Filters are in the URL query string, so a filtered view is bookmarkable and shareable.
- **Saved filters** per user (table `saved_filters`).
- Column visibility per user (remembered).
- **Export** button exports *the current filtered result* to XLSX / CSV / PDF. Gated by `<module>.export`, logged
  in the audit log. Large exports run through `storage/exports` and the user gets a notification when the file
  is ready.
- Columns with a `permission` are hidden **in the UI and in exports** (e.g. prices for warehouse users).
- **Full data export** (admin): ZIP of every table as XLSX plus the attachments folder.

**Global search**: a `search_index` table (entity, id, title, subtitle, keywords, url, permission, project_id) with a
FULLTEXT index, updated on every save. The top-bar search queries it and filters by the user's permissions and
project scope. One query, fast, and easy to extend.

Implemented field permissions also cover audit history: modules declare `audit_fields[entity][field] =
permission_key`. `Audit::visibleData()` recursively redacts protected values when rendering history or exporting
audit changes, preserving original stored diffs. Materials uses this for reference and supplier price fields.

## 4. Files & storage (local now, S3 later)

- All uploads go through `Storage::put($file, $category)`, which returns an `attachments` row
  (`disk`, `path`, `original_name`, `mime`, `size`, `sha256`, `entity_type`, `entity_id`, `category`, `uploaded_by`).
- Files live in `storage/uploads/{yyyy}/{mm}/{uuid}.{ext}` **outside the web root**. They are downloaded via
  `/files/{id}` after a permission check (and are never directly guessable).
- `disk` is stored **per file**, so after switching `storage.driver` to `s3`, old files still work from `local`.
  A `bin/storage-migrate.php` can copy them to S3 later.
- Allowed types and max size come from settings. Images get a thumbnail. PDFs are previewed inline.
- Hash duplicate detection (same scan uploaded twice → warning).

## 5. Background jobs (cron)

cPanel → Cron Jobs → one line:

```
*/5 * * * * /usr/local/bin/php /home/USER/alu-adams-system/bin/cron.php >/dev/null 2>&1
```

`cron.php` runs registered jobs on their own schedules (stored in `cron_jobs` with `last_run_at`, plus a lock row
so runs never overlap):

| Job | Every | Does |
|-----|-------|------|
| `alarms:scan` | 15 min | Evaluate due-date/threshold rules (doc 06), create alarms (deduplicated) |
| `alarms:escalate` | 1 h | Escalate unread/unhandled critical alarms and stale approvals |
| `mail:send` | 5 min | Send queued emails (batch, retry with backoff) |
| `digest:daily` | 07:00 | Daily digest email per user: due today, overdue, pending approvals |
| `exports:cleanup` | daily | Delete generated export files older than N days |
| `search:reindex` | weekly | Rebuild search index safety net |
| `backup:db` | daily | `mysqldump` to `storage/backups` (if host allows), keep N copies |

## 6. Local development (Docker)

```
cp .env.example .env
docker compose up -d --build
# App:        http://localhost:8090
# phpMyAdmin: http://localhost:8091
# Mailpit:    http://localhost:8025
docker compose exec app php bin/migrate.php
```

Ports differ from GamaaVET (8080/8081/3306) so both can run at the same time.

## 7. Deploy to cPanel

1. `composer install --no-dev --optimize-autoloader` locally, then `bin/build-release.sh` creates a zip
   (excluding `.env`, `storage/*`, `docker/`, `docs/`).
2. Upload and extract to `/home/USER/alu-adams-system` (**outside** `public_html`).
3. Point the domain/subdomain document root to `alu-adams-system/public`. If the host doesn't allow that,
   either symlink `public_html → alu-adams-system/public`, or use the fallback root `.htaccess` that rewrites into
   `public/` and denies everything else.
4. Create the MySQL DB + user in cPanel and fill `.env`.
5. Run migrations: Terminal → `php bin/migrate.php`, or the protected **Admin → System → Migrations** page
   (super-admin only, requires re-entering the password).
6. Add the cron line. Set PHP version to 8.2 via MultiPHP. Enable `intl`, `gd`, `mbstring`, `zip`, `pdo_mysql`.
7. Force HTTPS (AutoSSL).

Later, deploy through **cPanel Git™ Version Control** + `.cpanel.yml` to avoid zips.

## 8. Security baseline

- Prepared statements everywhere, `e()` escaping in every view, CSRF token on every POST.
- `password_hash()` (bcrypt/argon2id), login rate limit + lockout, session regeneration on login,
  `HttpOnly; Secure; SameSite=Lax` cookies, idle timeout from settings.
- IP whitelist middleware (doc 05) runs before any route except the login page's "blocked" screen.
- Security headers: CSP (self-hosted assets make a strict CSP possible), X-Frame-Options, Referrer-Policy.
- Uploads: MIME sniffing, extension allow-list, renamed to UUID, stored outside the web root.
- Error display off in production, errors go to `storage/logs/app-YYYY-MM-DD.log`.
- Soft deletes + delete permissions. Hard delete is super-admin only.

## 9. Conventions (for whoever writes the code)

- Tables are plural `snake_case`. Every business table has `id`, `created_at`, `created_by`, `updated_at`,
  `updated_by`, `deleted_at`.
- Money is `DECIMAL(15,2)`, quantities `DECIMAL(14,3)`, weights `DECIMAL(12,3)`, rates `DECIMAL(6,3)`. Never `FLOAT`.
- Currency defaults to EGP (setting). Store `currency` + `exchange_rate` on financial documents for future multi-currency.
- Status columns are `VARCHAR(30)` with allowed values defined in the module manifest (easier to change than ENUM).
- Migrations are additive and never edited after they are deployed.
- No SQL in views or controllers, only in `*Repository.php`.
- The UI is **English only**, but every UI string goes through `t()` (`resources/lang/en.php` + module `lang/en.php`) and CSS uses logical properties, so adding Arabic/RTL later is translation work, not a rewrite.

Quotation monetary calculations (Phase 2.2) require PHP BCMath, already enabled in the Docker image.
Enable BCMath in the hosting PHP extension selector alongside the existing required extensions.
