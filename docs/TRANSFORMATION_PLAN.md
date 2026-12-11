# OpenTalk – Online Forum Platform Transformation Plan

## Phase 1 Inspection Summary

- **Existing Location:** `C:\Users\Nitro V\.gemini\antigravity\scratch\OpenTalk`
- **Framework:** Laravel 12.76.0 on PHP 8.2.12 (`laravel/fortify ^1.45`, `livewire/livewire ^4.4`, `pestphp/pest ^3.8`, Vite 6)
- **Existing Baseline Tests:** 81 passed (568 assertions) on SQLite `:memory:`
- **Existing Core Tables Preserved:** `users`, `categories`, `category_moderator`, `threads`, `posts`, `comments`, `votes`, `reports`, `moderation_logs`, `notifications`, `settings`, `sessions`, `password_reset_tokens`, `cache`, `jobs`
- **Reusable Services & Policies:** `MarkdownService`, `ThreadService`, `PostService`, `CommentService`, `VoteService`, `SearchService`, `ReportService`, `ModerationService`, `SettingService`, `AdminService`, plus `CategoryPolicy`, `ThreadPolicy`, `PostPolicy`, `CommentPolicy`, `UserPolicy`, `ReportPolicy`, `ModerationLogPolicy`
- **Identified Gaps Addressed by Transformation:**
  - Login currently accepts email only (adding username-or-email login, password reveal toggle, session management, account deactivation/deletion).
  - Profile lacks avatar/cover uploads, professional labels, interests, and granular privacy controls.
  - Current UI uses a single-column forum layout (transforming to X-inspired 3-column desktop, collapsible tablet, bottom-nav mobile layout with Light/Dark/System themes).
  - Missing social timeline (`For You` / `Following` / `Latest`), likes/reposts/quotes/bookmarks/media uploads, hashtags & trending, user following & follow requests, Communities membership, user-created Groups with granular roles & visibility, 1-to-1 Messaging, and granular Settings.

## Phased Execution Roadmap

1. **Phase 1 (Complete):** Codebase inspection, Git baseline backup, storage link, and transformation plan.
2. **Phase 2:** Additive migrations for profiles, social interactions, hashtags, communities, groups, messaging, preferences, and security; Fortify auth upgrades (username-or-email login, onboarding, session management, deactivation/deletion).
3. **Phase 3:** User profile customization, verified image uploads (`JPG`/`JPEG`/`PNG`/`WebP`), professional identity labels (`profile_roles`), interests, privacy settings, and tabbed public profile.
4. **Phase 4:** X-inspired 3-column layout, OpenTalk SVG branding, responsive tablet/mobile navigation, Light/Dark/System appearance themes.
5. **Phase 5:** Social timeline (`For You`, `Following`, `Latest`), post composer with media & `@mention` support, and full interactions (like, comment, reply, repost, quote, bookmark, share/copy link, report).
6. **Phase 6:** Dynamic hashtag detection/normalization, `/hashtag/{tag}` pages, follow/unfollow hashtags, and time-decayed trending algorithm.
7. **Phase 7:** Explore hub, permission-aware global search (`Users`, `Posts`, `Hashtags`, `Communities`, `Groups`), and User Following with private-account follow requests.
8. **Phase 8–9:** Communities (`communities`, `community_members`) and User-Created Groups (`public`/`private`/`hidden`, memberships, requests, invitations, announcements, rules, group owner/admin/moderator/member roles, group moderation logs).
9. **Phase 10:** Privacy-aware 1-to-1 Messaging (`conversations`, `conversation_members`, `messages`) and complete Notification Center + preferences.
10. **Phase 11:** Private Bookmarks and multi-tab Settings (Account, Privacy, Notifications, Appearance, Content Preferences including muted words & blocked users).
11. **Phase 12:** Expanded Admin Dashboard & Platform Moderation (users, active users, posts, comments, groups, communities, reports, suspensions, warnings, restrictions, Super Admin/Admin/Moderator/Member roles).
12. **Phase 13:** Full security audit, N+1/query optimization, comprehensive Pest tests across all roles & features, headless browser check (desktop/tablet/mobile, dark/light, zero console errors), and updated `README.md`.
