=== Unstoppable Activity Tracker ===
Contributors: paramedic192
Donate link: https://unstoppablesolutions.app/donate
Tags: activity log, audit log, security, monitoring, rest api
Requires at least: 6.0
Tested up to: 7.2
Stable tag: 2.3.12
Requires PHP: 7.4
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Standalone activity log with Insights, downtime forensics, PHP debug log viewer, CSV/JSON export, email digests, optional WooCommerce, and REST API.

== Description ==

https://www.youtube.com/watch?v=mdF349iBPQk

Unstoppable Activity Tracker is a fully standalone activity tracker. It does **not** depend on any other plugin — it hooks WordPress directly and writes to its own database table.

**New in 2.3.3 — Debug Log viewer:** the WordPress PHP debug log, right inside the admin, next to the Activity Log. The Activity Log records what users did; the Debug Log records what the code did. Pair them to correlate a plugin update against a fatal at the same timestamp and the cause is usually obvious. Includes severity filtering (fatal / warning / notice / deprecated / database), text search, log download, and a safe log-clear button. Tail-reads huge log files efficiently.

**New in 2.3.0 — Downtime Forensics:** when a site goes offline and comes back up, Activity Tracker makes it dramatically easier to find what caused it. Risky events (plugin updates, core updates, theme switches, critical option changes) are now visually highlighted in the log, each annotated with a snapshot of the plugin/theme/version state at that moment. A one-click "Site-stability events" filter and a new `?before=` REST parameter let you drill into the minutes before a known outage.

**Previously added:** CSV/JSON export (2.2.0), opt-in email digests (2.2.0), optional WooCommerce tracking (2.2.0), visual Insights dashboard (2.1.0).

Use it as an audit log for a single site, or expose the REST endpoint to a dashboard, monitoring tool, or client portal of your choice.

**What it tracks**

* Authentication: successful logins, failed login attempts, logouts.
* Posts and pages (and any other public post type): created, updated, published, unpublished, trashed, restored, permanently deleted.
* Users: registered, deleted, profile updated, role changed.
* Plugins: activated, deactivated, installed, updated, deleted.
* Themes: switched, installed, updated.
* WordPress core: updated.
* Site settings: site title, tagline, admin email, site URL, home URL, registration, default role, permalink structure, language.
* **WooCommerce (optional, if WC is active):** orders (created, status changed, refunded, deleted), products (created, updated, deleted), coupons (created, used).

Every event is stored with: timestamp, numeric event code, severity (info / notice / warning / error / critical), user, role, IP, user agent, message, and event-specific metadata (JSON).

**What it does NOT do**

* It does not depend on any other plugin.
* It does not send any data anywhere. All data stays on your site. Outbound requests only happen when *you* configure something else (a dashboard, portal, monitoring tool) to *read* the REST endpoint with the per-site API key.
* It does not modify any third-party plugin's data.

**REST endpoints**

All endpoints live under `/wp-json/unstoppable/v1/` and require an API key in the `X-Unstoppable-Key` header. The key is **auto-generated on activation and shown on the plugin's settings page** — no signup, no license, no external service. You can regenerate it any time. The requirement is authentication only (so the endpoint doesn't expose activity data to the public web), not a paywall.

* `GET /ping` — health check
* `GET /events` — paginated events feed, with `limit`, `since`, `object`, `event_type`, `severity` filters
* `GET /stats` — aggregate counts (total / last 24h / last 7d / by object)

**Retention**

A daily cron job deletes events older than the retention window (default 90 days). Set the retention to 0 to keep events forever. Deletes run in bounded chunks (up to 50,000 rows per invocation) and are coordinated with an atomic lock, so a large one-time backlog can't stall a single cron run or cause overlapping workers to race.

== Installation ==

1. Upload the plugin via Plugins → Add New → Upload Plugin, or extract the zip into `/wp-content/plugins/`.
2. Activate "Unstoppable Activity Tracker" through the Plugins menu in WordPress.
3. Open the **Activity Tracker** menu in the admin sidebar and copy the endpoint URL and API key into whatever dashboard or tool you want to read events from.

== Frequently Asked Questions ==

= Do I need WP Activity Log or any other plugin? =

No. This plugin is standalone. It hooks WordPress directly and stores events in its own database table.

= Where is the data stored? =

In a custom table named `{your-wp-prefix}uatr_events`. The plugin writes to it; nothing else does.

= Does the plugin contact any external services? =

No. The plugin makes zero outbound HTTP requests. Data stays on your site unless something else pulls it via the authenticated REST endpoint.

= How do I rotate the API key? =

On the settings page, click "Regenerate API Key". The old key stops working immediately — update it in any consumer that uses it.

= Do I need to pay for or activate the API key? =

No. The key is created locally on your site when you activate the plugin and stored in your own database. There is no signup, no license activation, no external validation server. The key exists purely so the REST endpoint isn't wide open to the public web — it's authentication, not a paywall.

= Can I temporarily disable the REST endpoint without rotating the key? =

Yes. Uncheck "Enabled" under Settings on the settings page. Event tracking continues; only the REST endpoint stops responding.

= How does incremental sync work? =

Pass a Unix timestamp as the `since` query parameter to the events endpoint. Only events newer than that timestamp are returned, capped at the `limit` value (default 50, max 200).

= What happens to my data when I deactivate the plugin? =

Nothing — the table and your settings are kept. Deactivating just stops new events from being recorded and clears the daily cleanup cron. Uninstalling drops the table and removes all options.

= Can I keep events forever? =

Yes. Set the retention setting to 0.

== Screenshots ==

1. Insights page — activity trends, category breakdown, top users, and security highlights, with a time range switcher.
2. The settings page with the connection details, retention controls, and email digest settings.
3. The Activity Log viewer with filters and CSV/JSON export buttons.
4. The Debug Log viewer — tails WordPress's PHP debug log in the admin, with severity pills, text search, download, and safe clear.

== Changelog ==

= 2.3.12 =
* **Option-change messages now include the before/after value inline.** When a watched setting changes (`siteurl`, `home`, `permalink_structure`, `admin_email`, etc.), the Activity Log message now reads `Changed setting "siteurl" (https://old.com → https://new.com)` instead of the previous generic `Changed setting "siteurl"`. The diff is folded inline when both values are scalar and each fits on a line (≤80 chars); longer values (serialised arrays, large structured options) fall back to the previous message, and the full before/after still lives in event meta. Same visual pattern as the WC product diff shipped in 2.3.11.
* **Site-state snapshots now visible in the Activity Log viewer.** Downtime Forensics events (2.3.0) have been capturing a snapshot of active plugins, WP version, theme, and PHP version on every risky change — but the snapshot only lived in the raw meta JSON until now. A new "Details" expand under each event row surfaces the snapshot as a compact pill row (WP / PHP / Theme / N plugins) plus an expandable full plugin list. The same expand also formats WC product field changes (2.3.11) as a before/after table.

= 2.3.11 =
* **WooCommerce product change tracking — field-level diffs.** When a product is updated, the log now shows exactly what changed (price, sale price, stock quantity, stock status, SKU, name, status) with old and new values. Message format: `Updated product "Red Widget" (price 19.99 → 14.99; stock 50 → 47)`. When more than 3 fields change at once, the message lists the field names and the full before/after dict lands in event meta for REST API consumers. No additional database queries beyond reading the post's own meta before the save. Non-tracked field edits (description, long description, images, categories) fall back to the previous "Updated WC product <name>" behaviour — no regression.
* **Promo video embedded on the plugin page.** Short walk-through of what the plugin does, what's free about it, and the Debug Log Guard feature from 2.3.7.
* Note on the version jumps: 2.3.8, 2.3.9, and 2.3.10 were each tagged on WP.org SVN but all three pointed at stale 2.3.7 code because the release tags were created before the feature PR merged to main. The WP.org Stable tag in all three burned releases was still 2.3.7, so users stayed on 2.3.7 and none of the updates reached the channel. 2.3.11 is the clean release of the intended content.

= 2.3.8 =
* Never shipped. See the 2.3.11 note above.

= 2.3.9 =
* Never shipped. See the 2.3.11 note above.

= 2.3.10 =
* Never shipped. See the 2.3.11 note above.

= 2.3.7 =
* **Security: Debug Log is no longer publicly readable.** Wordfence and other security scanners have been flagging WordPress sites where `wp-content/debug.log` can be fetched over HTTP by anyone who guesses the URL. Debug logs routinely contain SQL queries, filesystem paths, stack traces, and sometimes POST bodies — this is a real disclosure risk. On activation, UATR now writes a fenced block into `wp-content/.htaccess` that denies HTTP access to the resolved debug log file (works on Apache and LiteSpeed). The block is written using WordPress's own `insert_with_markers()` so it coexists with LiteSpeed Cache, Wordfence, WP core rewrites, and any other `# BEGIN … # END` block — none of those are touched.
* **Server-aware guidance when auto-protection can't apply.** On nginx (which does not read .htaccess) and when the log lives outside `wp-content`, the Debug Log admin page now shows a warning banner with the exact server-specific snippet to paste. A one-click "Re-check now" button runs a single HEAD probe against the log URL to confirm the fix worked. The probe fires only on activation and on explicit button clicks — never from cron, AJAX, REST, or a regular pageload — so there are no new MySQL queries, no background polling, and no recurring tasks.
* **Custom `WP_DEBUG_LOG` paths respected.** The guard resolves the actual log path from the WordPress constant (`true` → default, a string → that exact file) and generates the deny rule for that specific filename. A custom path above the webroot is already unreachable; a custom path inside a sibling directory is flagged in the banner with instructions.
* **Permission hardening audit.** All existing debug-log actions (view, download, clear) were already gated by `current_user_can( 'manage_options' )` and nonce checks; the new "Re-check" action uses the same pattern. No UATR REST or AJAX endpoint exposes debug log contents.
* **Uninstall removes the fence.** On full plugin uninstall, the fenced `.htaccess` block is removed (again via `insert_with_markers()`, so neighbouring rules are untouched). On deactivation the block is left in place — the rule remains valuable even without UATR running.

= 2.3.6 =
* **Performance hardening for busy / shared-hosting sites.** Aggregate read paths that previously ran `COUNT(*)` on the full events table on every request now serve from a short-lived transient cache, invalidated immediately on every new event. The REST `/stats` endpoint (the main offender), REST `/ping` event count, admin Activity Log pager count, admin Insights page count, and Insights AJAX bundle all benefit. On a site with a large events table, repeated `/stats` polls drop from four COUNTs each to zero queries between events — eliminating a plausible source of connection pressure on hosts with strict per-user MySQL connection caps.
* **Performance hardening for busy / shared-hosting sites.** Aggregate read paths that previously ran `COUNT(*)` on the full events table on every request now serve from a short-lived transient cache, invalidated immediately on every new event. The REST `/stats` endpoint (the main offender), REST `/ping` event count, admin Activity Log pager count, admin Insights page count, and Insights AJAX bundle all benefit. On a site with a large events table, repeated `/stats` polls drop from four COUNTs each to zero queries between events — eliminating a plausible source of connection pressure on hosts with strict per-user MySQL connection caps.
* **Freshness guarantee.** The cache is NOT purely TTL-based. Every successful event INSERT calls `UATR_Cache::bust()` so dashboards reflect new events within the next request, not after a timeout. The TTLs (60 s for admin aggregates, 5 min for /stats) are a fail-safe, not the primary freshness mechanism — so stats can never go permanently stale even if an invalidation is somehow missed.
* **New: optional row-count safety cap.** A new "Row-count safety cap" setting trims the oldest rows when the events table exceeds a configured size, in addition to the existing time-based retention. Disabled by default (0 = off) so existing behaviour is preserved on upgrade. Useful on busy LMS / WooCommerce sites running Retention = 0 (keep forever) where the table could otherwise grow without bound. Minimum when enabled is 100 rows to prevent accidental "delete almost everything" typos. Shares the existing atomic lock and per-run batch cap so it can't stall a cron callback.
* **New: `uatr_ignored_post_types` filter.** The list of post types excluded from logging (revisions, templates, nav items, etc.) is now filterable. Operators of LMS sites can extend the exclusion list to suppress one UATR INSERT per quiz submission. The default list is unchanged, so logging behaviour is preserved by default; add exclusions explicitly via the filter in your mu-plugin or theme.

= 2.3.5 =
* **Fixed: Debug Log Clear button did nothing.** The Clear button was inside a nested `<form>` (the filter controls wrapped everything in a GET form, the Clear was a POST form inside it). Nested forms are invalid HTML, so browsers submitted the outer GET form instead, and the server-side Clear handler never fired. Restructured the toolbar so the GET filter form and the POST Clear form are siblings. Also surfaces the real outcome now: a notice distinguishes "cleared", "not writable (needs SFTP)", "no log file exists", and "other error" instead of always showing success.
* **Improved: Debug Log "enable it" help block.** When WP_DEBUG_LOG is off, the help page now (1) shows the exact wp-config.php path on your server, (2) shows a WRITABLE / READ-ONLY badge so you know whether PHP can write to it or you'll need SFTP, (3) has a "Copy" button on the snippet so the paste step is one click, and (4) includes a short "Why doesn't this plugin just enable it for me?" disclosure explaining the design choice. The snippet now wraps with BEGIN/END Unstoppable Activity Tracker comments so it's trivial to locate and remove later.
* **Fixed: debug log download on very large logs.** Downloading a multi-hundred-MB debug log previously failed with HTTP 413 (Cloudflare, mod_security, and reverse proxies all cap response-body size). The download now streams at most the last 25 MB by default — the tail is what you want when triaging recent errors anyway, and anyone who needs the complete file can grab it via SFTP. The download button label now shows the actual bytes you will receive (e.g. "Download last 25 MB of 450 MB"), and the filename includes a `-tail-` marker so truncated downloads are obvious. Overridable per-site via the `uatr_debug_log_download_max_bytes` filter.
* **Fixed: output buffering on download.** The download now drops every active PHP output buffer before streaming the file, preventing WordPress admin output buffers from silently accumulating the entire response in memory on large logs.

= 2.3.3 =
* **New: Debug Log viewer.** A new Debug Log page under Activity Tracker tails the WordPress PHP debug log in the admin. The Activity Log records what users did on the site; the Debug Log records what the code did (fatals, warnings, notices, deprecations, database errors). Side by side they give the complete "what happened" picture for any incident.
  * **Safe on huge logs.** The viewer seeks backward through the file in 8KB chunks to pull just the tail — never loads a multi-hundred-MB debug.log into memory.
  * **Severity filtering.** Fatal / uncaught, parse errors, errors, warnings, database errors, notices, deprecated — each pill-coded to match the Activity Log's severity convention.
  * **Text search** across the visible tail window.
  * **Download the full log** as a timestamped .log file for off-site analysis.
  * **Clear log** truncates the file to zero bytes (safer than deleting it — WordPress keeps writing to the same file descriptor without needing PHP-FPM to re-open).
  * **Multi-line entries** (stack traces following a fatal) collapse into an expandable details block so the table stays scannable.
  * **Configuration help.** When WP_DEBUG_LOG is off, the page shows the exact wp-config.php snippet you need to paste in — the plugin never edits wp-config.php itself (editing it incorrectly can take a site offline).

= 2.3.2 =
* Republish of 2.3.1 — same code. The 2.3.1 release was blocked from reaching WordPress.org because an earlier tag collision had already locked `tags/2.3.1/` to the previous version's code. Shipping under 2.3.2 so the bounded retention cleanup actually reaches users. See the 2.3.1 entry below for the full feature list.

= 2.3.1 =
* **Bounded retention cleanup.** The daily retention cron now deletes in chunks (1,000 rows per DELETE, up to 50,000 rows per invocation) and reschedules a follow-up run 5 minutes later when a large backlog remains. Replaces a single unbounded `DELETE` that could time out on sites switching from long-retention to short-retention windows.
* **Concurrency-safe retention.** Concurrent cron invocations now coordinate through a truly atomic lock: a direct `INSERT IGNORE` against `wp_options` (atomic at the MySQL layer via the UNIQUE index on `option_name`). A losing worker skips the run cleanly rather than racing. The lock stores an owner UUID so a late-completing worker can't clobber a newer worker's claim. Stale locks older than 10 minutes are auto-recovered.
* Significant design input from PeepSo across three rounds of review on the Reddit launch thread: the backlog-drain failure mode, the cap-and-reschedule bounded-per-run approach, and the atomic-claim locking primitive with owner-checked release. Thank you.

= 2.3.0 =
* **New: Downtime Forensics.** When a site goes offline and comes back up, the Activity Log now makes it dramatically easier to find what caused it:
  * **Elevated severities on breakage-prone events.** Plugin activations and plugin/core/theme installs and updates now log at `notice` or `warning` severity so they stand out in the log. Theme switches and WordPress core updates log at `warning`. Changes to the `siteurl` or `home` option log at `critical` (these are the near-universal cause of admin lockout). Other watched-option changes log at `warning`.
  * **"Last known good" state snapshots.** On every plugin/theme/core change and every critical option change, UATR now stores a snapshot of the current state (active plugins list, WP version, active theme, PHP version) in the event's meta. After an outage you can see the exact state immediately before each risky change — enough context to know what to roll back.
  * **One-click "Site-stability events" filter** on the Activity Log page. Shows only plugin, theme, and core changes — the usual suspects when a site goes down.
  * **New REST parameter: `?before=TIMESTAMP`.** Pair with the existing `?since=` to pull a precise event window — e.g. "events in the 15 minutes before my uptime monitor reported downtime at 2:47 PM."
* **Settings page UX cleanup.** The Endpoint URL, API Key, and REST reference tables are now tucked inside a collapsible "External integration (optional)" block, closed by default. Non-technical users opening the Settings page see the simple options (enabled toggle, retention, digest settings) without being confronted with connection details they don't need. A reassuring intro at the top says "This plugin works out of the box — everything below is optional."
* "Regenerate API Key" button renamed to "Generate a new key" with a gentler helper note; its purpose is the same.

= 2.2.0 =
* **New: CSV / JSON export.** Download the filtered Activity Log as a CSV or JSON file (hard cap: 50,000 rows per export).
* **New: Email digest.** Opt-in daily or weekly email summary of events at or above a chosen severity threshold (warning / error / critical). Nothing is sent unless you enable it. If no matching events occurred in the window, no email is sent.
* **New: Optional WooCommerce event tracking.** When WooCommerce is active, the plugin also records orders (created, status changed, refunded, deleted), products (created, updated, deleted), and coupons (created, used). Event codes in the 7000 range. No effect on non-WC sites.
* Activity Log filter extended to cover the new WooCommerce object types.

= 2.1.0 =
* **New: Insights page.** Visual summaries of activity with four cards: events over time (bar chart), events by category (donut), most active users (top 5), and security highlights (failed logins, new users, role changes, plugin/core activity).
* Time range switcher: 24 hours, 7 days, 30 days, or 90 days.
* Insights is now the default landing page when opening Activity Tracker from the sidebar menu.
* Menu restructure: **Insights** (default), Activity Log, Settings. The Settings page URL changed from `?page=unstoppable-activity-tracker` to `?page=unstoppable-activity-tracker-settings`. Old bookmarks now land on Insights.
* Charts render locally with a bundled copy of Chart.js — no external CDN calls.

= 2.0.3 =
* Restricted all admin notices to the plugin's own pages. Removed the activation welcome notice and removed the announcement notice infrastructure. Flash notices (shown briefly after actions like API key regeneration) now include a defensive screen scope check.

= 2.0.2 =
* Collapsed four multi-line database queries to single-line form so `phpcs:ignore` comments correctly cover the interpolated identifier. No behavior change; static-analysis polish only.

= 2.0.1 =
* Static-analysis polish for cleaner Plugin Check output. No user-facing changes.
* Refactored IP and user-agent capture in the logger to sanitize inline (single expression) so static analyzers can trace the sanitization path.
* Expanded phpcs:ignore comments on all custom-table queries with clear explanations of why interpolated identifiers are safe.
* Prefixed local variables in `uninstall.php` (`$table` → `$uatr_table`, `$options` → `$uatr_options`, `$opt` → `$uatr_opt`).

= 2.0.0 =
* **Breaking change:** removed the built-in Base44 update mechanism. The plugin now relies on WordPress.org for updates.
* If you were running the previous build with the Base44 updater: update via WordPress.org from this version forward. No data loss — the events table and all settings are preserved across the upgrade.
* No outbound HTTP requests anywhere in the plugin. The plugin is now fully passive: it records events locally and waits for authenticated reads.
* Replaced the `admin_head`-injected menu branding CSS with the canonical `wp_add_inline_style()` pattern for WordPress.org compliance.
* Hardened all `$_POST` / `$_GET` access to use `wp_unslash()` before sanitizing.
* Tested with WordPress 7.0.

= 1.0.0 =
* Initial release.
* Standalone event tracking — no dependency on any other plugin.
* Custom database table with indexes for fast filtered reads.
* Hooks ~20 WordPress actions covering auth, content, users, plugins, themes, core, and key settings.
* REST endpoints: `/ping`, `/events` (with filtering), `/stats`.
* Per-site auto-generated API key with constant-time comparison.
* Top-level admin menu with brand accent.
* Activity Log viewer with filters and pagination.
* Daily retention cleanup cron (default 90 days, configurable; 0 = forever).
* Welcome notice, flash notices, and announcement system.
* Full uninstall cleanup (drops table, deletes options).

== Upgrade Notice ==

= 2.3.12 =
Option-change messages now show the before/after value inline — "Changed setting \"siteurl\" (https://old → https://new)". And the Downtime Forensics site-state snapshot (WP/PHP/theme/plugins) now has a Details expand under every event row in the Activity Log viewer.

= 2.3.11 =
WC product updates now log exactly what changed — price, sale price, stock, SKU, name, status — with old → new values inline, and the full diff in event meta. No new DB queries. Plus a walk-through video on the plugin page. (Ships content intended for 2.3.8 / .9 / .10.)

= 2.3.7 =
Security hardening: UATR writes a fenced wp-content/.htaccess block on activation to deny public HTTP access to the WordPress debug log, closing the Wordfence-flagged risk. Apache/LiteSpeed auto-protected; nginx shows a copy-paste snippet. No new DB queries, cron, or polling.

= 2.3.6 =
Performance hardening for busy / shared-hosting sites. Caches aggregate read paths to cut repeat COUNT(*) load on the events table, with cache busted on every event so dashboards stay fresh. New optional row-count cap. Filterable post-type ignore list. Safe drop-in upgrade; no settings changes.

= 2.3.5 =
Improves the Debug Log "enable it" help page (shows your wp-config.php path, writable status, and a copy-to-clipboard snippet) AND fixes HTTP 413 errors on large debug log downloads. No settings changes; safe drop-in upgrade.

= 2.3.3 =
Adds a Debug Log viewer — tails WordPress's PHP debug log in the admin with severity filtering, text search, download, and safe clear. Pair with the Activity Log to correlate code errors against user actions. No settings changes; all existing data preserved.

= 2.3.2 =
Republish of 2.3.1 — same bounded retention cleanup + atomic concurrency lock. No settings changes; all existing data preserved.

= 2.3.1 =
Retention cleanup is now bounded (chunked DELETEs, capped per cron run, atomic lock across concurrent workers). Prevents long cleanup stalls on sites with large event backlogs. No settings changes; all existing data preserved.

= 2.3.0 =
Adds Downtime Forensics: elevated severities on risky events, site-state snapshots on changes, a one-click stability filter, and a new `?before=` REST parameter. Settings page tidied to hide API/endpoint details behind a collapsible block. All existing data preserved.

= 2.2.0 =
Adds CSV/JSON export, opt-in email digests, and optional WooCommerce event tracking. All existing data preserved; no settings changes required.

= 2.1.0 =
New Insights page with charts and security highlights. Menu restructure — Settings URL changed; old bookmarks now land on Insights. All data preserved.

= 2.0.3 =
Admin notice compliance polish. No user-facing behavior change; safe drop-in upgrade.

= 2.0.2 =
Static-analysis polish. No user-facing changes; safe drop-in upgrade.

= 2.0.1 =
Static-analysis polish. No user-facing changes; safe drop-in upgrade.

= 2.0.0 =
Major release. The Base44 update mechanism has been removed — updates now come through WordPress.org. Your events table and settings are preserved.

= 1.0.0 =
Initial release.
