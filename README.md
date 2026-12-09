# Adda – Online Community Forum

Adda is a community discussion platform built with Laravel 12, Blade, Livewire, MySQL/MariaDB, Vite, and Pest. It pairs a high-contrast dark interface (`Schibsted Grotesk`, `#000000` background, `#242424` hairline dividers, `#0a99ff` accent) with role-based permissions, category-scoped moderation, and an immutable audit log.

---

## Stack

- **Backend:** PHP 8.2+, Laravel 12 (`laravel/framework ^12.0`)
- **Authentication:** Laravel Fortify (`laravel/fortify ^1.45`) with email verification, password reset, and login rate limiting
- **Interactivity:** Livewire 4 (`livewire/livewire ^4.4`) + Vite (`vite ^6.0`)
- **Database:** MySQL / MariaDB (local development), SQLite `:memory:` (automated Pest test suite)
- **Testing & Quality:** Pest 3 (`pestphp/pest ^3.8`, `pestphp/pest-plugin-laravel ^3.2`), Laravel Pint

---

## Roles & Capabilities

| Role | Capabilities |
| --- | --- |
| **Guest** | Browse active categories, read public discussions, search public threads, view public profiles |
| **Member** | Create threads, post replies, comment on posts, vote (`+1`/`-1`), report content, edit/soft-delete own content, manage profile and notifications |
| **Moderator** | Everything Member can do, plus hide/restore content, pin/unpin and lock/unlock threads, resolve/dismiss reports, and suspend/unsuspend members **only within assigned categories** |
| **Admin** | Global moderation permissions plus category management, user search, role assignment, platform settings, and viewing the moderation audit log |

---

## Features

- **Authentication & Account Security:** Registration, login, email verification, password reset, profile updates, and suspension enforcement (`not.suspended` middleware + Policy checks).
- **Discussions:** Circular category browsing, row-based thread listings, sorting (`latest`, `popular`, `newest`, `replies`), pagination, opening post bound to its thread, chronological replies, post comments, soft deletes, and CommonMark GFM Markdown sanitization (`html_input => 'strip'`, unsafe link blocking).
- **Interactive Voting:** Livewire `+1`/`-1` voting with vote changing/removal, `UNIQUE(post_id, user_id)` database constraint, transactional score synchronization, and rate limiting.
- **Search, Notifications & Profiles:** Parameterized search across titles, posts, and categories with escaped `<mark>` highlights; database notifications for replies, comments, moderation actions, and suspensions; public profiles (`/u/{username}`) without exposing email addresses.
- **Reporting, Moderation & Administration:** Rate-limited reporting (`threads`, `posts`, `comments`), category-scoped moderation queue, temporary or explicit permanent (`is_permanently_suspended`) member suspensions, append-only `moderation_logs`, dynamic platform settings (`site_name`, `site_tagline`, `registration_enabled`, `threads_per_page`), and admin panels.

---

## Local Setup

### 1. Prerequisites

- PHP 8.2+ with `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo`, `curl`, `zip`
- Composer 2+
- Node.js 20+ and npm
- MySQL 8+ or MariaDB 10.4+

### 2. Install Dependencies

```bash
composer install
npm install
```

### 3. Configure Environment

```bash
cp .env.example .env
php artisan key:generate
```

Update `.env` with your local MySQL/MariaDB database settings (do not commit `.env` or secrets):

```env
APP_NAME=Adda
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3307
DB_DATABASE=adda
DB_USERNAME=root
DB_PASSWORD=
```

Create the empty `adda` database in MySQL/MariaDB (`CREATE DATABASE IF NOT EXISTS adda CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`).

### 4. Migrate & Seed

```bash
php artisan migrate
php artisan db:seed
```

- `CategorySeeder` creates the default categories (`General`, `Engineering`, `Design`, `Community`, `Feedback`).
- `ForumDemoSeeder` only runs when `APP_ENV` is not `production`, seeding sample members, category moderators, threads, posts, comments, votes, reports, moderation logs, and a sample notification.

### 5. Build Frontend Assets & Run Locally

```bash
npm run build
php artisan serve
```

For active frontend development, run Vite dev server alongside Artisan:

```bash
composer run dev
```

---

## Creating the First Administrator Safely

Never hardcode admin passwords or rely on demo seeders in production. Adda provides an interactive Artisan command that prompts for hidden password input, validates inputs, verifies the email address, and refuses to run if an administrator account already exists:

```bash
php artisan adda:create-admin
```

You will be prompted interactively for:

1. Display name
2. Username (3–32 characters, letters/numbers/hyphens/underscores)
3. Email address
4. Password (hidden input, minimum 8 characters) and confirmation

Additional administrators can be promoted later from **Admin → Users & Roles** (protected against removing the last administrator).

---

## Testing & Verification

Automated tests use SQLite `:memory:` configured in `phpunit.xml` so your local MySQL database is never modified during test runs:

```bash
php artisan test
./vendor/bin/pint --test
npm run build
```

If Microsoft Edge is installed on Windows, you can also run the headless browser console/layout check against a local build:

```bash
node tests/Browser/console-check.mjs
```

---

## Production Deployment Steps

1. Set environment values on the server (never commit `.env`):
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_URL=https://your-domain.example`
   - Configure production `DB_*`, `MAIL_*`, `SESSION_SECURE_COOKIE=true`, and `QUEUE_CONNECTION` settings.
2. Install production dependencies and build assets:
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci
   npm run build
   ```
3. Run migrations and seed base categories only:
   ```bash
   php artisan migrate --force
   php artisan db:seed --class=CategorySeeder --force
   ```
4. Create the first administrator interactively:
   ```bash
   php artisan adda:create-admin
   ```
5. Cache framework configuration and run a queue worker if mail/notifications are queued:
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

---

## Security Controls Implemented

- **Authorization:** Laravel Policies (`CategoryPolicy`, `ThreadPolicy`, `PostPolicy`, `CommentPolicy`, `UserPolicy`, `ReportPolicy`, `ModerationLogPolicy`) and route middleware (`auth`, `verified`, `role`, `not.suspended`) enforce server-side access checks, category-level moderator isolation, and role hierarchy rules.
- **Input & Output Safety:** Form Requests validate payloads server-side; Blade `{{ ... }}` escapes user text; `MarkdownService` strips raw HTML and blocks unsafe URI schemes (`javascript:`, `data:`, `vbscript:`); search uses parameterized queries with escaped `LIKE` wildcards and escapes text before `<mark>` highlighting.
- **Abuse & Integrity Protections:** CSRF protection on all state-changing forms; named rate limiters (`login`, `posting`, `voting`, `reporting`, `search`, `moderation`); database `UNIQUE(post_id, user_id)` vote constraint; mass-assignment protection on `role`, `is_hidden`, and suspension fields; append-only `ModerationLog` immutability guards.
