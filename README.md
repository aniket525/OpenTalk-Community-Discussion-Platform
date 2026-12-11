# OpenTalk – Online Forum Platform

> **Share. Discuss. Connect.**

OpenTalk is an online forum, social networking, and community discussion platform built on **Laravel 12**, **Blade**, **Livewire 4**, **Vite**, **MySQL / MariaDB**, and **Pest**. It combines an X-inspired three-column timeline and hashtag discovery experience with structured Reddit-style topic communities, member-created Discord-style groups, private one-to-one messaging, and role-scoped moderation.

---

## Stack

- **Backend:** PHP 8.2+, Laravel 12 (`laravel/framework ^12.0`)
- **Authentication:** Laravel Fortify (`laravel/fortify ^1.45`) with username/email login, immediate registration access (no mandatory email verification gate), password recovery, session management, account deactivation, and deletion requests
- **Interactivity:** Blade + Livewire 4 (`livewire/livewire ^4.4`) + Vite (`vite ^6.0`)
- **Database:** MySQL / MariaDB (local development on port `3307`), SQLite `:memory:` (automated Pest test suite)
- **Testing & Code Style:** Pest 3 (`pestphp/pest ^3.8`, `pestphp/pest-plugin-laravel ^3.2`), Laravel Pint

---

## Folder Structure

```text
OpenTalk/
├── app/
│   ├── Actions/Fortify/       # Registration, password validation, resets, profile info updates
│   ├── Console/Commands/      # Interactive first-admin command (adda:create-admin)
│   ├── Enums/                 # UserRole, GroupRole, GroupVisibility, ProfileRoleKey, ModerationAction, ReportStatus
│   ├── Http/Controllers/      # Thin controllers for feeds, profiles, hashtags, explore, search, communities, groups, DMs, settings, moderation, admin
│   ├── Http/Middleware/       # Registration toggle, role checks, suspension enforcement, active session tracking
│   ├── Http/Requests/         # Form Request validation classes
│   ├── Livewire/              # Livewire interactive components (PostVote)
│   ├── Models/                # Eloquent models for social graph, posts, discussions, communities, groups, DMs, preferences, audit logs
│   ├── Notifications/         # Database notifications (replies, comments, mentions, likes, reposts, follows, groups, messages, moderation)
│   ├── Policies/              # Server-side authorization policies (GroupPolicy, PostPolicy, ThreadPolicy, UserPolicy, ReportPolicy, MessagePolicy, etc.)
│   └── Services/              # Business logic (FeedService, SocialPostService, HashtagService, ProfileService, MediaUploadService, FollowService, CommunityService, GroupService, MessagingService, SearchService, ModerationService, AdminService, AccountLifecycleService, SettingService)
├── database/
│   ├── factories/             # Model factories
│   ├── migrations/            # Reversible core + social schema migrations
│   └── seeders/               # CategorySeeder (categories + communities), ForumDemoSeeder, SocialDemoSeeder
├── docs/
│   └── TRANSFORMATION_PLAN.md # Phased architecture & transformation roadmap
├── resources/
│   ├── css/                   # X-inspired 3-column dark/light/system design system (forum.css)
│   ├── js/                    # Progressive client behaviors (password toggle, previews, drawer/theme, copy link)
│   └── views/                 # Blade templates and components across all modules
├── routes/
│   └── web.php                # Named routes with auth, verification, suspension, and rate-limiter middleware
└── tests/
    ├── Browser/               # Headless Microsoft Edge console & responsive layout verifier
    ├── Feature/Phase1..6/     # Core forum & administration tests
    ├── Feature/SocialPhase2..12/ # Social platform, profile, feed, hashtag, explore, follow, group, DM, bookmark, settings & admin tests
    └── Unit/                  # Unit tests
```

---

## Roles & Capabilities

| Role | Capabilities |
| --- | --- |
| **Guest** | Browse public timeline, explore page, active communities, public groups, hashtags, categories, threads, search, and public profiles |
| **Member** | Create posts & threads (with images up to 5 MB × 4 or videos up to 50 MB × 1, hashtags, mentions, quotes), comment/reply, like/repost/bookmark, follow users & hashtags, join/create groups, message members, manage settings, report content |
| **Moderator** | Member permissions plus global report triage for uncategorized content, warnings, and category-scoped thread/post/comment moderation & member suspensions |
| **Admin** | Global moderation, category & community syncing, user search & role management, platform settings, account restoration, and full audit log inspection |
| **Super Admin** | Full platform authority including managing Admin & Super Admin tier assignments |

---

## Database Tables

- **Core & Auth:** `users`, `password_reset_tokens`, `sessions`, `user_sessions`, `settings`
- **Profiles:** `user_profiles`, `profile_roles`, `user_interests`, `user_skills`, `profile_privacy_settings`
- **Discussions & Social Posts:** `categories`, `category_moderator`, `threads`, `posts`, `post_media`, `comments`, `votes`, `post_likes`, `reposts`, `bookmarks`
- **Discovery & Graph:** `hashtags`, `post_hashtags`, `user_hashtags`, `user_followers`, `muted_words`, `blocked_users`
- **Communities & Groups:** `communities`, `community_members`, `groups`, `group_members`, `group_join_requests`, `group_invitations`, `group_announcements`, `group_rules`, `group_moderation_logs`
- **Messaging & Notifications:** `conversations`, `conversation_members`, `messages`, `notifications`, `notification_preferences`, `user_preferences`
- **Safety & Audit:** `reports`, `moderation_logs`, `user_warnings`

---

## Local Setup & Execution

### 1. Prerequisites

- PHP 8.2+ (`pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo`, `curl`, `zip`)
- Composer 2+
- Node.js 20+ and npm
- MySQL 8+ or MariaDB 10.4+ (e.g., XAMPP MariaDB on port `3307`)

### 2. Install & Configure

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan storage:link
```

Configure `.env` with your local database credentials (never commit `.env` or secrets):

```env
APP_NAME=OpenTalk
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3307
DB_DATABASE=adda
DB_USERNAME=root
DB_PASSWORD=

# Configurable media upload settings (defaults shown)
ADDA_MEDIA_DISK=local
ADDA_IMAGE_MAX_KB=5120
ADDA_IMAGE_MAX_FILES=4
ADDA_VIDEO_MAX_KB=51200
ADDA_VIDEO_MAX_FILES=1
```

Ensure the `adda` database exists (`CREATE DATABASE IF NOT EXISTS adda CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`), then run:

```bash
php artisan migrate
php artisan db:seed
npm run build
php artisan serve
```

Visit `http://127.0.0.1:8000` in your browser.

---

## Creating the First Administrator Safely

Never hardcode admin passwords or rely on demo accounts in production. Run the interactive command:

```bash
php artisan adda:create-admin
```

You will be prompted for display name, username, email address, and a hidden password (minimum 8 characters).

---

## Testing & Quality Checks

Automated tests run on SQLite `:memory:` (`phpunit.xml`) so local MySQL data stays untouched:

```bash
php artisan test
./vendor/bin/pint --test
npm run build
node tests/Browser/console-check.mjs
```

---

## Known Limitations

- Messaging updates cleanly on request/navigation rather than using an external WebSocket push broker (Pusher/Reverb is intentionally not required out of the box).
- Optional Google OAuth routes remain disabled (`404`) unless real `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, and `GOOGLE_REDIRECT_URI` values are supplied in `.env`.
- Image upload verification uses PHP's native `finfo` and `getimagesize` extensions; server-side image transcoding is not used when PHP GD is absent.
