=== Tool Kits ===
Contributors: toolkits
Tags: security, migrate, database, cleanup, login
Requires at least: 5.8
Requires PHP: 7.4
Tested up to: 6.6
Stable tag: 2.9.32
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Tool Kits is an admin toolkit plugin for:
- DB Migrate: SQL export, serialized-safe Find & Replace, and table prefix rename.
- DB Cleanup: Clean revisions, trash, spam, transients, safely unused ACF data, and optimize tables.
- Security: Hide Login, Captcha, Anti-spam Contact (CF7), login rate limiting, Login Log, and Hardening.
- Vulnerability Scanner: check WordPress core, plugins, and themes against the free WPVulnerability.net CVE database, and review outdated or inactive components and security-sensitive configuration.
- File Integrity Monitoring: check WordPress core against WordPress.org checksums, and scan plugin files daily against their WordPress.org release or a saved snapshot.
- Weekly Summary: an optional Monday report of blocked traffic, logins, waiting updates and the latest scan results, sent by email, webhook or Telegram.
- WP-CLI: `wp toolkits vuln-scan`, `wp toolkits fim-core` and `wp toolkits fim-plugins` for server cron jobs and CI, `wp toolkits access` to restore access for a locked-out administrator, and `wp toolkits settings export|import` to copy settings between sites.
- Brute Force Protection: dedicated login protection workflow for rate limiting, progressive lockout, bad username blocking, origin guard, honey traps, and scanner traps.
- Incident Response: investigation and malware removal tracking, post-incident blocklist removal, and post-incident search engine security cleanup.

== Installation ==
1. Upload the `tool-kits` folder to `/wp-content/plugins/`.
2. Activate the plugin from the Plugins screen.
3. Open the "Tool Kits" and "Tool Kits Security" menus.

== Notes ==
- Version 2.7.92 adds pagination and horizontally scrollable columns to Indexing Checks & Fixes and Content SEO Audit. Search Console Readiness findings link to their fixing tools and are saved with timestamps, including partial runs and unverified checks, so the report remains available after reopening the page.
- Version 2.7.91 limits custom admin login URLs to the private login page and authenticated staff, while WooCommerce customers keep using My Account. Direct login/admin probes return 404 without revealing the custom URL; the private login page sends noindex, no-store and no-referrer and is excluded from page caches. New installations receive a random login slug; existing slugs are preserved. Change predictable existing slugs manually and clear page/CDN caches after updating. These protections do not guarantee that a leaked login URL cannot be discovered or that public pages will be indexed by Google.
- Version 2.7.88 sends CAPTCHA actions in POST bodies instead of crawlable query URLs. Legacy CAPTCHA endpoints send X-Robots-Tag: noindex, nofollow and reject empty or malformed actions with HTTP 400. Clear page/CDN caches after updating. Existing Search Console entries update after Google recrawls; no robots.txt block is added.
- Version 2.7.87 merges FAQ GEO into the Tool Kits SEO / GEO sidebar card. Edit FAQ opens the existing popup. SEO Settings can show or hide the SEO/GEO controls and FAQ section independently; saved FAQs and public output are preserved.
- Version 2.7.62 makes I'm not a robot a single checkbox without a code input. Clicking automatically checks the browser-bound token, minimum time, honeypot and request limits on the server before returning a one-use proof. Classic Text continues to use an image code. Checkbox checks validate the request/session; they are not a guarantee of human identity. Clear page/CDN caches after updating.
- Version 2.7.61 strengthens CAPTCHA enforcement. Protected CF7 forms reject missing CAPTCHA fields, and checkbox mode opens an image-code challenge rather than approving a click alone. Codes have at least 6 characters, expire after 5 minutes and use visitor-bound, one-use tokens. Adjust minimum solve time and attempt limits under Spam Protection > Captcha. Clear page/CDN caches after installing; old cached CAPTCHA markup and click proofs are no longer valid.
- Version 2.7.60 adds a live Contact Form 7 cooldown timer and Submission Cooldown settings under Spam Protection > Timing & Velocity. Adjust email minutes, IP seconds and the duplicate window; use 0 to disable an individual rule or turn off Submission Cooldown to disable all three. IP Rate Limiting remains a separate setting.
- Version 2.7.58 adds Meta AI (WhatsApp, Instagram, Facebook, Messenger) to GEO crawler access, Crawler Preview, AI Radar and the AI Catalog, and warns when Tool Kits firewall user-agent rules block recommended AI crawlers. A fragment such as facebook blocks every Meta crawler. Run AI Access Review again after updating to add the Meta rows to saved results.
- Version 2.7.57 adds a GEO indicator column beside the SEO score in content lists (wp-admin/edit.php). It reads the latest saved GEO Audit & Fixes results and never audits pages while the list loads; run GEO Audit to refresh scores. Hide it under SEO Settings > Editor Panels.
- Version 2.7.56 moves the FAQ GEO popup into its own Tool Kits FAQ GEO editor panel and adds an optional SEO score column to content lists (wp-admin/edit.php). Both are enabled by default and can be hidden under SEO Settings > Editor Panels. Saved FAQs, metadata and public SEO/GEO output are unchanged.
- Version 2.7.55 changes the Global SEO Content checkbox to Enable global metadata override. When checked, Tool Kits replaces existing theme/plugin head metadata with the displayed values, including matching Open Graph/Twitter descriptions and social images, and removes duplicate tags. Saved page SEO titles, descriptions and social images retain priority. Uncheck to restore theme/plugin metadata; save changes and clear external page/CDN caches after updating.
- Version 2.7.54 completes SEO image output for Twitter Cards, Image Source (image_src) and Schema.org image metadata. These use the same selected image as Open Graph. Global metadata fallbacks fill missing or empty tags while preserving nonempty theme tags; page-specific image overrides replace stale head image tags. Enable social output under SEO Settings and configure a default image under Global SEO Content or a page-specific SEO Social Image, then clear external page/CDN caches.
- Version 2.7.53 adds conditional Contact Form 7 asset loading under Tool Kits > Assets. Start with manager-only Preview, add always-load pages for popup/widget/template forms, test submissions and captcha, then enable Live. Default loading is unchanged until configured. Purge external page/CDN caches after changing Live settings or resetting.
- Version 2.7.45 labels SEO Social Image beside the existing upload/media-library controls and recommends 1200 x 630 px (approximately 1.91:1), JPG/PNG and an ideal file size below 1 MB. These are recommendations, not new upload restrictions.
- Version 2.7.44 adds the Tagline variable label and custom Open Graph image uploads to the inline SEO Content editor. Unset images continue to use the Featured Image (thumbnail), with the site's social image as a fallback. The signed license API and matching key introduced in 2.7.31 remain required; see LICENSE_SECURITY.md.
- Version 2.7.34 is a GitHub pre-release patch for Collector recheck rate limiting. Fully authenticated heartbeat requests are excluded from public Form Guard checks; ordinary forms and unauthenticated requests retain their existing protection.
- Version 2.7.33 is a GitHub pre-release and adds authenticated on-demand heartbeat replies for NexaMonitor's Check Ulang action. Deploy the matching NexaMonitor update and use the same collector token on both sides.
- Version 2.7.32 is a GitHub pre-release and inherits signed license verification from 2.7.31. Deploy the matching NexaMonitor signing API and key before installing; see LICENSE_SECURITY.md.
- Change DB Prefix: the plugin renames tables and updates related meta keys, but you still need to update `$table_prefix` in wp-config.php manually.
- Export SQL: best-effort via WPDB. For large databases, use phpMyAdmin or WP-CLI.
- The update checker retrieves releases from GitHub. The `tool-kits.zip` release asset is recommended for automatic installation.
- Added heartbeat collector integration improvements: heartbeat payload now includes hide-login slug/URL and collector dashboard surfaces those fields alongside the license data.
- License and heartbeat configuration are now aligned around a single collector-based flow with explicit derived URLs, connection diagnostics, and reachability checks.
- Hardening update: added HSTS toggle, strict CSP, server signature hide, cookie HttpOnly/Secure enforcement, WP-Cron disable toggle, URL parameter guard, HTTP methods filtering, dangerous method block, robots.txt hardening, and unwanted file access block.
- Stealth hardening update: reduce public WordPress fingerprint by removing discovery links, REST link headers, feed links, generator output, script versions, emoji traces, and common scanner-readable root files.
- Monitoring checks now include risky public DB host detection (possible MySQL port 3306 exposure indicator).
- Important: the plugin cannot close port 3306 directly; DB access restrictions must still be enforced in the server firewall or security group.

== Developer Notes ==
Filters to adjust CORS by environment (optional example):

    add_filter('tk_hardening_allowed_origins', function($origins) {
        if (!function_exists('wp_get_environment_type')) {
            return $origins;
        }
        $env = wp_get_environment_type(); // production, staging, development, local
        if ($env === 'staging') {
            $origins[] = 'https://staging.example.com';
        } elseif ($env === 'production') {
            $origins[] = 'https://app.example.com';
        }
        return array_unique($origins);
    });

    add_filter('tk_hardening_allowed_cors_methods', function($methods, $origin) {
        if (!function_exists('wp_get_environment_type')) {
            return $methods;
        }
        $env = wp_get_environment_type();
        if ($env === 'production') {
            return array('GET', 'POST', 'OPTIONS');
        }
        return array('GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS');
    }, 10, 2);

    add_filter('tk_hardening_allowed_cors_headers', function($headers, $origin) {
        $headers[] = 'X-Custom-Header';
        return array_unique($headers);
    }, 10, 2);


== Changelog ==

= 2.9.32 =
- Add four optional Hardening switches, all off by default: block plugin, theme and core changes from the dashboard, disable automatic updates, hide debug output, and force HTTPS for wp-admin.
- Monitoring > Filesystem: add a read-only audit of permissions, ownership and symbolic links, the protection state of each code folder, server environment details, and a manual lock and recovery guide. It changes nothing and does not lock folders.
- Monitoring > Integrity: compare themes, must-use plugins, drop-ins, files directly in wp-content and languages with a version you approve. Nothing is approved automatically, so review and approve again after each update.
- Plugins that are not from WordPress.org show "No changes, not approved" until an administrator approves their snapshot.
- Monitoring > Administrators: list every account that can manage the site, with last login, second login step, application passwords and active sessions. New or changed accounts are marked for review.
- The core scan reports unexpected code files in wp-admin and wp-includes and also runs with the daily scan. The malware scanner detects more disguised executable and server configuration files in uploads.
- The wp-config.php permission buttons keep private files private and restore the previous mode instead of always setting 0644. Write access for everyone is never restored.
- The header shows "Dirs Read-only" instead of "Dirs Locked" when PHP owns the files and could undo the protection.
- Show the uploads PHP execution check as unknown when it cannot be verified, and read the CPU count without running a shell command.

= 2.9.31 =
- Hide the PHP version header (X-Powered-By) on pages served from Page Cache, and on login, admin, AJAX and REST responses. Previously cached pages could still reveal it.
- Add the same rule to the managed .htaccess block (Apache and LiteSpeed) and to the nginx snippet, which must be copied to the server manually. Both follow the existing server signature setting.
- SMTP > Email Deliverability shows a ready-to-copy DMARC record when none is published.
- The DNS check also reviews the website's CAA record and shows an example when none is found. It does not change the delivery score. List every certificate authority you use before publishing a CAA record.

= 2.9.30 =
- Stop false "Possible HTML injection" (cookie_outbound) alerts on WordPress /embed/ pages. The verified emoji loader is now recognized when WordPress prints it with its generated banner and sourceURL comment. Modified loaders are still reported.

= 2.9.29 =
- Refresh Page Cache automatically after every Tool Kits version change, including rollbacks and manual file updates. Previously this happened only while Early Cache was active, so other sites could keep serving pages from the previous version.

= 2.9.28 =
- Choose which share buttons appear in General > Share Buttons. All six are on by default, including on sites that already use Share Buttons.
- Facebook, X and LinkedIn open their login or share form in the small window. WhatsApp and Telegram, which redirect to their app, now open in a new tab.

= 2.9.27 =
- Share Buttons are now round, icon-only buttons in each service's color. Each keeps its service name as a tooltip and for screen readers.
- Share links open in a small centered window through one local script. Without JavaScript, or if the popup is blocked, they open in a new tab. Email still opens the mail app.
- Stop theme list styles from overlapping the icons or removing the space between buttons.

= 2.9.26 =
- Add Share Buttons in General > Share Buttons. Choose the post types, including custom post types, that show WhatsApp, Facebook, X, LinkedIn, Telegram and Email links after the content on single pages. The buttons use no JavaScript or third-party scripts and stay off until a post type is selected.

= 2.9.25 =
- With Hide Login enabled, signed-out GET and HEAD visits to /admin and /wp-admin redirect to the site homepage. The private login URL, credential POST protections and public AJAX and form handlers stay unchanged.

= 2.9.24 =
- Recognize verified WordPress emoji loaders with local script URLs. Modified loaders, missing or ambiguous settings and other scripts still receive normal inspection.
- In Cache > Page Cache, open View Details to review an alert or use Rescan URL to check the current public HTML. Results are visible to the requesting administrator for ten minutes. Scans do not follow redirects, send login cookies or run JavaScript.
- Clear Alert hides the selected event from the panel for all administrators. It keeps the file, security history, monitoring timestamps and notification limits. New events remain visible.

= 2.9.23 =
- In Cache > Page Cache, use Remove File on a security alert to delete the current HTML cache entry and its metadata. The original page, other cache entries and alert history stay intact.
- The button is disabled when no file remains. If the entry is busy or has changed since the alert was displayed, review it again before retrying.

= 2.9.22 =
- GEO Audit > AI Access checks the public homepage description, Organization profiles, FAQ schema and robots.txt Content-Signal. Run the review again after saving changes.
- Check sitemap XML and count entries, including sitemap indexes. A static homepage now appears once with its page modification date, image and homepage priority.
- With homepage FAQ display on, use the global FAQ JSON-LD on the homepage only. Other pages keep their own FAQ entries and explicit shortcodes retain visible markup.

= 2.9.21 =
Public SEO and AI discovery settings in Tool Kits > GEO Setup, plus Page Cache security checks.

- This release includes the 2.9.20 cache safeguards below. Suspected injection and incomplete HTML scans skip caching. Integrity failures trigger a fresh render. Review events under Tool Kits > Cache > Page Cache.

- In llms.txt, enable Markdown for explicit Accept requests. Public HTML and Markdown responses advertise Vary: Accept and the available representations through Link headers. Markdown follows the existing llms.txt setting until explicitly saved. It requires PHP DOM, uses rendered HTML up to 4 MiB and bypasses the HTML cache. Authenticated browsers, protected content and account pages keep their original responses.
- Optionally declare search=yes, ai-input=yes, ai-train=no on the virtual robots.txt. Existing Content-Signal directives take priority. The configured XML sitemap is advertised once. Sitemap generation runs after post type registration and escapes URLs for XML.
- In Output, supply official HTTPS profiles for Organization.sameAs, a 50–170 character homepage description, and optional ID/EN translation paths. Polylang and WPML sites use their existing language links with an optional x-default.
- In FAQPage, optionally display the configured questions and answers on the homepage. The FAQ shortcode still works and takes precedence over automatic placement.
- Purge external caches after updating. Physical robots.txt or sitemap.xml files served directly by the web server take precedence over the virtual WordPress endpoints.

= 2.9.20 =
Page Cache checks rendered HTML before writing files and reports failed integrity checks.

- Existing pages are regenerated on demand. Tool Kits checks local HTML on cache writes without fetching linked resources. Strong injection indicators or incomplete scans skip caching and set no-store. The original WordPress response still reaches the visitor.
- The scanner requires PHP DOM. It skips pages over 512 KiB and pages beyond its analysis limits. Review the latest event for each category under Tool Kits > Cache > Page Cache.
- A missing or damaged metadata file or a SHA-256 mismatch triggers a fresh read under the writer lock before Tool Kits discards the affected pair. A checksum detects disagreement between the two files. It cannot authenticate an attacker-controlled pair.
- Tool Kits logs the path without query values, UTC time, reason and cache filename locally. Suspected injection and integrity failures use configured security alerts and request a prompt WP-Cron heartbeat when enabled. Repeated alerts are grouped for ten minutes per category.
- NexaMonitor receives only the latest timestamp per cache event category. Check the original site for the source of a warning before clearing caches. A scanner warning alone does not confirm an infection.

= 2.9.19 =
Feature release: weekly summary by email, webhook or Telegram. Off until turned on.

- Weekly Summary under Tool Kits > Access & License > Alerts sends a report every Monday at 08:00 site time to the configured alert channels: email, webhook and Telegram. The Master Alert Toggle also stops it.
- The report covers the last 7 days: blocked requests by type, successful logins, the five most blocked IPs, and the number of IPs on the login block list now.
- It lists the WordPress, plugin and theme updates WordPress already knows about, without a new update check.
- It shows the latest vulnerability scan with counts by severity and its critical and high findings, and the latest plugin file integrity result. A scan older than a week is marked so it can be run again.
- A Needs attention list at the top, and in the subject, flags a WordPress update, critical or high vulnerabilities and plugin file issues.
- Save & Send Weekly Summary Now sends the current report to every channel immediately and shows each channel's result.

= 2.9.18 =
Feature release: WP-CLI settings export and import, and a fix for the Replace import. No settings change.

- `wp toolkits settings export [<file>]` writes the same JSON as Tool Kits > General > Maintenance > Export Settings, to standard output or to a file readable only by its owner. The file holds API keys and other saved secrets.
- `wp toolkits settings import <file>` merges the settings from an export; `--replace` replaces them, `--dry-run` lists the settings that would be added, changed or reset to default without saving, and `-` reads standard input. Importing an unchanged export saves nothing.
- The import follows the same rules as wp-admin: access control (owner-only mode, owner, allowed roles, IP allowlist, lock) is never imported, and report data and invalid keys are skipped. From WP-CLI, Google Tag Manager snippets are imported unless DISALLOW_UNFILTERED_HTML is set.
- Fix: a Replace import from wp-admin no longer turns off Tool Kits owner-only mode, the IP allowlist, allowed roles and the lock. These now keep this site's values in both merge and replace.

= 2.9.17 =
Feature release: WP-CLI commands to restore access for a locked-out administrator. No settings change.

- `wp toolkits access status` shows the settings that can lock administrators out: Hide Login and the login URL, Tool Kits owner-only mode and IP allowlist, email OTP, and the number of blocked login IPs.
- `wp toolkits access unblock-ip <ip>...` removes the IPs from the blocked list and ends their login lockout, failed-attempt count and scanner-trap count. IPv6 addresses are matched in any notation. A matching firewall IP blocklist rule is reported but not changed.
- `wp toolkits access hide-login` shows the login URL; `--disable` turns Hide Login off so wp-login.php works again.
- `wp toolkits access reset` turns off Tool Kits owner-only mode and empties the Tool Kits IP allowlist, and prints the previous values so they can be restored.
- `wp toolkits access reset-2fa <user>` removes the user's authenticator app and recovery codes and ends their OTP lockout; `--disable-email-otp` also turns email OTP off for the site.
- These commands work without an active license, because they only remove restrictions.

= 2.9.16 =
Feature release: WP-CLI commands for the security scans. No settings change.

- `wp toolkits vuln-scan` runs the Vulnerability Scanner. `--fail-on=<critical|high|medium|low|none>` (default high) sets which findings make the command exit with 1; `--no-refresh` skips refreshing update metadata and vulnerability data.
- `wp toolkits fim-core` compares WordPress core files with the WordPress.org checksums.
- `wp toolkits fim-plugins` runs the plugin file integrity scan. It lists only plugins with findings, or every plugin with `--all`; `--accept` makes the current files of plugins with findings the new reference.
- All three accept `--format=table|json|csv|yaml`; json and yaml include full details such as advisory links and file lists, and print nothing else to standard output. They exit with 0 when nothing is found and 1 on findings or errors, so they can run from server cron jobs or CI. Results are saved and shown in wp-admin, as after a scan from there.
- The commands need an active license; vuln-scan is not part of a local license, as in wp-admin.

= 2.9.15 =
Feature release: daily file integrity monitoring for plugins. On by default; turn it off under Tool Kits > Monitoring > Integrity.

- A plugin from WordPress.org is compared with the checksums of its release, so a file that was already modified before the first scan is found too. Any other plugin, such as a premium or custom one, is compared with a snapshot of its code files taken on its first scan. A custom plugin that shares a folder name with a WordPress.org plugin is recognized and gets a snapshot instead.
- Reported per plugin: changed files, added code files (PHP, JavaScript, HTML, .ico, .htaccess, .user.ini) and missing files. Data files a plugin writes into its own folder are not reported.
- A daily scan emails the Monitoring Alert Email once per new set of findings. Scan Plugin Files Now runs it on demand. Accept Current Files, for site administrators, makes the current files the new reference after a review.
- Updates through WordPress, including automatic updates, are checked against the new release or snapshot without an alert. A version change made outside the WordPress updater, for example over FTP, is reported.
- External service: the scan downloads release checksums from downloads.wordpress.org once per plugin version, sending the plugin's folder name and version. A plugin it could not check yet is shown as not checked, and the next scan retries.
- Tool Kits' own files stay covered by tamper detection. The File Integrity scan result message is now shown on the Integrity tab.

= 2.9.14 =
Feature release: the Vulnerability Scanner now checks known vulnerabilities (CVE). No settings change.

- Scan Now matches the installed versions of WordPress core, every plugin, and every theme against the free WPVulnerability.net database, which combines CVE, Wordfence, WPScan, Patchstack and EUVD advisories. No API key is needed.
- Each affected component gets one row with the number of advisories, the most severe CVE ids and CVSS scores, the highest severity, the version that fixes all of them, and a link to the most severe advisory. Advisories with no fix listed are called out, with a recommendation to deactivate or replace the component.
- External service: a scan sends the slugs of installed plugins and themes and the WordPress version to wpvulnerability.net. Installed plugin and theme versions are not sent; they are matched on the site. Nothing is sent until an administrator runs a scan.
- Lookups are cached for 12 hours. With "Refresh" checked, lookups older than one hour are fetched again. A scan spends at most 20 seconds on lookups; components it could not check are listed as a finding instead of being treated as safe, and the next scan continues from the cache.
- A custom plugin whose folder name matches a WordPress.org plugin can show that plugin's advisories.

= 2.9.13 =
Performance release for the Image Optimizer front-end rewrite. No settings change.

- Pages rewritten by the Image Optimizer reuse their image answers across requests instead of resolving every image again on each uncached render. Resolving an image checks up to a dozen files, reads the derivative report and can scan the postmeta table to find its attachment. In a test page with 120 image URLs (30 images in four sizes) this work fell from about 5.6 ms to 0.1 ms, before counting the database lookups it also skips.
- Answers are kept for up to 6 hours, in the object cache when there is one and otherwise in one option that is not autoloaded and is written at most once per page view.
- An answer is never used once a file it points to is missing, so a deleted derivative falls back to the original image instead of a broken one. New derivatives, attachment uploads, edits and deletions, and changes to Image Optimizer or WebP settings clear the saved answers. A file replaced outside WordPress, for example over FTP, is picked up within 6 hours.

= 2.9.12 =
Performance release. No settings change.

- On WordPress 6.4 and later, the Tool Kits options read on every request (settings, version and schema markers, the suspension and recovery flags) load with one database query instead of about six on sites without an object cache.
- The license check runs once per request instead of once per stylesheet, script, image and srcset entry. The result is reused only while the license settings, site address and request host stay the same, and never past the expiry of the signed license receipt.
- Admin, AJAX and cron requests re-check the early page cache files (advanced-cache.php, its config and wp-config.php) at most every 10 minutes instead of on every request. Settings changes still apply immediately.
- Security events no longer run SHOW TABLES on each recorded event once the table is installed. A table removed later is recreated after the next failed insert.
- The redirect manager no longer reads its hit counters on every front-end request; they are read only when a redirect matches and on the admin screen.
- Sites that never used the Redis object cache no longer check wp-content/object-cache.php on every request.
- The server/CDN cache detection on the Dashboard and Cache screens is kept for 12 hours (30 minutes after a failed check) instead of 5 minutes. Use Cache → Refresh detection to re-check now.
- Admin pages no longer wait on the license server while the hourly background license check runs on schedule. If WP-Cron is not running, admin pages still validate as before.

= 2.9.11 =
Security release. Update promptly.

- Owner-only mode and the Tool Kits IP allowlist could be bypassed by any administrator who added page=tool-kits-guard or action=tk_hardening_save to a request. The bypass is removed. The Firewall, Incident Response, Malware Scanner, Vulnerability Scanner and Content Spam Scanner pages and actions now also apply owner-only mode and the IP allowlist. Administrators other than the owner can no longer open the Hardening page; an owner who is locked out recovers by deactivating the plugin over FTP.
- Roles allowed into Tool Kits without the manage_options capability can no longer use Database Tools (export, import, find and replace, prefix change), settings import, Role Management, Change User ID, or the Access and Owner tabs. Each of these could grant administrator access.
- Settings import no longer changes the owner, owner-only mode, allowed roles, IP allowlist or lock setting of the site it is imported into.
- Content Spam Guard: on its first hourly check it no longer re-judges older published posts, only new posts and those changed in the last day. Holding a post from the hourly check no longer strips iframes, scripts and other embeds from its content. Posts with author 0 created by WP-CLI or cron are no longer treated as posts by a missing account.
- Password-protected posts work again with Hide Login on. Their password form posts to wp-login.php?action=postpass, which was blocked and locked the visitor's IP through the login honey trap.
- Form Guard: the ?rest_route= exemption now applies only on the site's front controller, and the WooCommerce Store API exemption only when WooCommerce is active. Adding ?rest_route=/wc/store/ to a comment, login or page POST no longer skips the form checks.
- OTP: an atomic per-user limit caps code guesses at the configured number of attempts per five minutes, including requests sent in parallel.
- WAF: patterns containing "/" (such as ../ and /etc/passwd) now also match POST bodies. Forms whose fields contain such text are blocked when the WAF inspects POST; add their path to the WAF allow list if needed.
- The WAF log in uploads/tool-kits-logs/ denies web access and uses a file name derived from the site's salts. Existing waf.log files are renamed on the next logged event.
- Change User ID refuses a user with an authenticator app enrolled, whose secret is tied to the ID. The user returns to email OTP first and enrolls again after the change.
- Contact Form 7 submissions store the IP from Tool Kits' trusted-proxy check instead of reading CF-Connecting-IP or X-Forwarded-For directly.
- With "Disable REST user enumeration" on, users who can write posts keep /wp/v2/users, so the block editor's author selector works for editors and authors.
- Organization schema no longer falls back to the WordPress admin email, and drops a themes email equal to it.

= 2.9.10 =
- Firewall Summary widget: the Blocklist column no longer adds the number of active blocklist entries (blocked IPs, CIDR rules and rate-limited IPs) to every row. That size was counted as attacks in Today, Week and Month alike, which inflated the totals. The columns now count only blocked requests, and the number of active blocklist entries is shown separately under the title.
- "Last Updated" in the same widget reads the latest blocked event from the same table the summary counts, so it no longer says "4 days ago" while today's row shows blocked attacks.

= 2.9.9 =
- New Hardening switch "Hide users sitemap", on by default: WordPress no longer serves wp-sitemap-users-1.xml, which lists author slugs that are usually login names. Post, page and taxonomy sitemaps are kept. Turn it off under Hardening if you need the author sitemap.
- Restore the arrows and dashes in the readme changelog that the 2.9.8 package showed as garbled characters.

= 2.9.8 =
- The Tool Kits header shows whether PHP can write to wp-content/plugins, wp-content/themes and wp-config.php: "Dirs Locked" when all three are read-only, or "Dirs Writable (n/3)" with the writable paths in the tooltip.
- Monitoring → Actions lists the wp-config.php constants DISALLOW_FILE_EDIT, DISALLOW_FILE_MODS, AUTOMATIC_UPDATER_DISABLED and WP_AUTO_UPDATE_CORE with their current value, the recommended value and a status. It warns when the Tool Kits Core Updates toggle overrides WP_AUTO_UPDATE_CORE. Tool Kits does not change wp-config.php.

= 2.9.7 =
- The GitHub updater no longer writes "Using exact release asset" and "Resolved package URL" to the PHP error log on every update check. These lines now appear only when WP_DEBUG is on. Updater errors are still logged.

= 2.9.6 =
- Content Spam Guard holds posts that look like gambling or pharma spam as Pending instead of publishing them. It checks every publish, including REST API, XML-RPC and plugins, and checks recent posts hourly to catch posts written directly to the database. Each held post sends a security alert, at most five per 10 minutes.
- Posts by an author account that does not exist go to Draft. Scripts, iframes, event handlers, PHP tags and javascript: links are removed from them. The original content is saved on the post.
- Security → Content Spam Scanner lists spam posts with their signals, author and how each was created. It also lists accounts that can publish, with application passwords and last login, and hours with 20 or more posts by one author. Move selected posts to Trash, hold them, or mark them as not spam.
- The default keywords are promotional phrases, so news about gambling arrests is not held. Edit the keyword list on the scanner page.

= 2.9.5 =
- Database Tools previews SQL and gzip backups and maps single-site tables and role keys to the active WordPress prefix. Back up the destination and use Check SQL File before importing.
- Includes WooCommerce login protection, login diagnostics, authenticator app enrollment and verified plugin updates from versions 2.8.5 through 2.9.4. Reload any open login tabs after updating.
- Release checks now run browser tests with the system Chrome installation on GitHub Actions.

= 2.9.4 =
- WooCommerce My Account and checkout login now use the login CAPTCHA, the optional IP rate limiter and the mandatory limit of 8 password submissions per IP and 5 per account per 5 minutes. The IP limit is shared with wp-login.php. When detailed login errors are hidden, WooCommerce shows the same generic message for an unknown account and a wrong password.
- The username step no longer reveals whether an account exists. Every well-formed username or email continues to the password step, and an unknown account fails with the generic login error.
- Changing the User-Agent or CAPTCHA cookie no longer resets the CAPTCHA attempt limit. One IP address may make 10 times the per-visitor limit.
- New installations protect the login form with CAPTCHA and IP rate limiting by default. Existing sites keep their current settings.
- Includes the changes listed in 2.8.5 through 2.9.3.

= 2.9.3 =
- Database Tools maps single-site SQL and gzip backups to the active WordPress table prefix during import. Check SQL File previews the conversion. The source file and wp-config.php stay unchanged.
- Convert role and user permission keys in imported rows. Stop before writing when the source prefix is ambiguous or the dump needs unsupported conversions. Include the posts and options tables from one site.

= 2.9.2 =
- Database Tools can check a trusted SQL or gzip export without running its statements. Compare the target with the active posts table and see post and page counts by status.
- Check the dump before applying changes. Stop on unexpected table prefixes, unsupported statements or a database error. Show affected row counts and refresh content caches after an import.

= 2.9.1 =
- Select Users or Profile → Authenticator app to enroll with a manual setup key and save eight single-use recovery codes. Enrollment requires HTTPS, Sodium and a role protected by OTP. Email remains available until enrollment.
- Login Diagnostics shows recent stages to administrators. Successful password checks release their account and IP reservations. Credential failures drive progressive and automatic locks. Username checks and public form volume retain separate limits.
- Refresh expired login CAPTCHAs on active forms. Preserve password manager input for an unchanged username. Enter confirms the username before the password row is attached.
- Health Center checks login conflicts and measures memory and output buffers. NexaMonitor receives aggregate login counts and the number of blocked IPs.
- Verify GitHub release digests, ZIP structure and runtime requirements before updating. Plugins offers a confirmed rollback to a previously installed published release on WordPress 6.3 or newer. Requires ZipArchive and an available GitHub digest. Database changes remain in place.
- Includes the changes listed in 2.8.5 through 2.8.7. Reload existing login tabs after upgrading.

= 2.8.7 =
- Show a retry hint when WordPress cannot verify cookies or the login CAPTCHA fails. A browser that already confirmed the username can also see when it needs to wait before retrying. Incorrect usernames and passwords still share the same generic message when detailed login errors are hidden.

= 2.8.6 =
- Fix Hide Login rejecting a valid password submission when the site requires an Origin or Referer header. In that mode, the browser can send the origin while keeping the private path and query out of the referrer.
- Press Enter in the username field or select Continue to check the account. The password row is detached until the check succeeds. Changing the username clears and removes it again.
- After an unsuccessful login, retry with an empty password field for the same verified username in the same browser. WordPress authentication, CAPTCHA and attempt limits still apply.

= 2.8.5 =
- Fix Chrome transition errors when returning from the WordPress dashboard to login. With Hide Login or username-first login enabled, Tool Kits skips the admin animation when leaving wp-admin for another page on the same site. Transitions between admin screens remain enabled.

= 2.8.4 =
- On the custom Hide Login URL, select Continue to check your username or email before entering a password. Editing the username clears and hides the password. You can enable this step on wp-login.php under Hide Login. Without JavaScript, WordPress displays its standard login form.
- Bind username checks to the browser that opened the login form. Reject malformed identifiers and cross-site checks before account lookup.
- Limit username-first login to 8 username checks and 8 password submissions per IP, plus 5 password checks per account, per fixed 5-minute window. Successful attempts count too. Password limits apply even without JavaScript and when optional IP protection is off. Existing stricter limits still apply.
- Avoid PHP 8.5 and newer deprecation warnings when generating CAPTCHA images.
- Anyone with the login URL can tell whether a username or email is registered when this step is enabled. Select Off under Hide Login to disable the step. Reload any login tabs opened before updating.

= 2.8.2 =
- Fix "Not found." after saving Hide Login with a new slug or after turning it on or off. Saving logs every user out, so Tool Kits now sends you to the new login URL and back to the Hide Login settings after you log in.

= 2.8.1 =
- Fix Database Tools import rejecting every .sql.gz file with "Sorry, you are not allowed to upload this file type". Uploads are now checked by extension and content: .sql.gz must be gzip data and .sql must be text.

= 2.8.0 =
- Show Database Tools (export, import, migration, search & replace, prefix change and cleanup) while the license is not yet active. Other Tool Kits features still require an active license.

= 2.7.99 =
- Catch incompatible encryption on SMTP port 465 before sending a test email or checking the connection. Select SSL (implicit TLS) for port 465, or use STARTTLS on port 587 if your provider supports it.
- Add an SMTP connection check that verifies connection and authentication without sending a message.
- Report the transport WordPress actually used, distinguish SMTP acceptance from delivery, and show queue IDs and credential-redacted diagnostics when available.
- Prevent silent fallback to PHP mail() when SMTP is enabled without a host, and restore SMTP settings when a later mail hook changes the transport.

= 2.7.98 =
- Move the frontend license notice to a fixed bottom-right position with a frosted-glass (blurred translucent) style.

= 2.7.97 =
- Pause Tool Kits features, page caching, Redis and background jobs when the plugin is deactivated or the license is invalid. Keep saved settings and queue progress so features resume after activation and license verification.
- Show a 400 px floating notice on the frontend to signed-in users when the license is inactive. The panel fits narrow screens and links to Access & License for users with permission to manage Tool Kits.

= 2.7.96 =
- Keep a consistent gap between fields and actions in the Indexing Monitor and SMTP Gmail setup.
- Wrap the status, note and action controls on narrow screens and keep the OAuth Copy button reachable.

= 2.7.95 =
- Add a Google HTML verification file field to Search Console Readiness. Paste the file name, its URL or its content from Search Console; Tool Kits serves the file at the site root with the exact content and HTTP 200, so no FTP upload is needed. Clearing the field stops serving it.
- The ownership check verifies the entered file at its public URL first, then physical google*.html files in the site root, and reports the HTTP status or content mismatch when Google could not read it.

= 2.7.94 =
- Restore the Minify settings page and its save handler, which 2.7.74 removed while the menu entry and save hook stayed registered; opening Tool Kits > Minify failed and minify settings could not be changed.
- Add an External Cron URL (Monitoring > Healthcheck) with a per-site secret key, so a server crontab or cron service can run wp-cron.php while public wp-cron.php requests stay blocked. The key can be regenerated, is masked in the audit log and excluded from settings export.
- Forget an administrator's new login IP again when its security alert is not delivered on any channel (all channels failed, expired or queue full), so the next login from that IP alerts again.
- Search Console Readiness recognizes Search Console's HTML-file verification: a valid google*.html in the site root that is publicly reachable passes; a blocked, redirected or mismatched file is reported with the reason.
- Show Search Console Readiness results in a table with status, check, details and action columns.
- Link the theme-managed and third-party SEO notices directly to Global Metadata Override and Meta Title Override; a link to a setting opens its tab and focuses the setting.
- Remove the real-time CPU and memory charts and the bundled Chart.js from Monitoring; the metric cards keep updating.
- Hide the real-time Retry button after a successful update; a generic button style kept it visible.
- Count Incident Response snapshot login entries from the login log table instead of an option that is never written.
- Mask the alert webhook URL in the audit log and settings export.

= 2.7.93 =
- Add Telegram Bot Token and Chat ID fields to Alert Notifications. Telegram is a separate alert channel sent to the Bot API with the chat ID, with its own retries and delivery checkpoint.
- Stop saving Alert Notifications from erasing a stored alert webhook URL; the form has no webhook field, so the value is only changed when it is posted.
- Add Save & Send Test Alert, which sends to every configured channel immediately and shows each channel's result, including the Telegram API error.
- Deliver queued security alerts at the end of the triggering request when WP-Cron is disabled, so login and admin-change alerts no longer wait for a cron run that never comes.
- Record each failed channel and its reason in the security_alert_delivery_failed audit entry. The Telegram token is masked in the audit log and excluded from settings export.

= 2.7.92 =
- Add 10/25/50/100 URL pagination to Indexing Checks & Fixes while preserving canonical drafts, whole-report summaries, and Fix All across every page.
- Add 10/25/50/100 post pagination to Content SEO Audit, retaining open check details when navigating pages.
- Keep report columns readable with fixed layouts, wider Issues columns, and horizontal scrolling within the table instead of overflowing the page.
- Add contextual fixing-tool links to Search Console Readiness findings; links open in a new tab so the checklist stays available.
- Save readiness results and check times in a dedicated non-autoloaded WordPress option, restore saved findings and CTAs when reopening the page, preserve partial and unverified results, separate check runs, and report storage failures.

= 2.7.91 =
- Prevent public login links and WordPress login shorthand redirects from exposing the custom admin login slug. Preserve WooCommerce My Account login, registration, password recovery and signed customer logout flows.
- Return a generic 404 for direct login/admin probes, retain credential-POST lockouts, and avoid locking ordinary GET visitors. Send noindex, no-store and no-referrer on the private login page, exclude its URL from normal and early page caches, and invalidate cache configuration when login settings change.
- Generate an unpredictable login slug for new installations while preserving existing login URLs to avoid locking administrators out.
- Preserve JavaScript when regex/division syntax is ambiguous to the conservative minifier; retain TLS certificate verification for audit and critical CSS requests.
- Reuse saved GEO helper results for ordinary reads while explicit audit retries and batch steps fetch fresh results. Report missing required WordPress integrity files while allowing absent optional bundled files.
- Move admin header, license helpers and General/SEO/GEO renderers into their existing ownership areas without changing their public entry points.
- Improve cookie preference keyboard focus, dialog labels, touch targets and reduced-motion behavior while retaining saved consent behavior.

= 2.7.90 =
- Redesign Role Management: searchable and collapsible capability and menu groups with selected counters, tab counts, a sticky save bar with a summary, and a responsive role list.
- Flag high-risk capabilities (user, plugin, theme and site-wide settings) with a badge, and warn before leaving the role form with unsaved changes.

= 2.7.89 =
- Add a read-only Search Console Readiness checklist to SEO > Indexing: ownership verification tag, search engine visibility, HTTPS and single host, robots.txt, sitemap validity, homepage basics, JSON-LD validity and the last malware scan.
- Let Indexing Checks run against the sitemap or a URL list pasted from a Search Console export, in addition to website content.
- Flag 4xx/5xx and soft 404 responses, and compare the response a Googlebot user agent receives with the plain response to expose firewall, CDN and cache differences.
- Summarize each indexing report by issue type and say whether it is safe to click Validate fix in Search Console.

= 2.7.88 =
- Give legacy strong/br field captions a consistent 8px gap above text inputs, number inputs, selects and textareas; neutralize negative small-input margins while preserving inline checkbox/radio labels and native list-table controls.
- Standardize GA, GTM and Collector header status links with matching height, padding and centered indicators. Link directly to the Analytics/GTM sections and the Collector Connection tab, including navigation within the Access page.
- Refresh Security, SEO and GEO scores as individual white cards with tinted icons, circular percentage indicators, clear keyboard focus and responsive stacking; preserve score calculations and existing detail links.
- Align protection module names, statuses, details and actions in consistent columns; remove legacy card spacing and stack details/actions in narrow panels with mobile-sized buttons.
- Send CAPTCHA refresh and checkbox verification actions in POST bodies, keeping action query URLs out of newly generated script configuration.
- Add noindex, nofollow and no-cache headers to CAPTCHA endpoint responses, including legacy query URLs and errors. Return HTTP 400 for empty, unknown or malformed actions.
- Preserve cached-page query routing, CAPTCHA nonce/origin checks, challenge issuance and one-use verification; leave ordinary content responses unchanged.

= 2.7.87 =
- Merge Tool Kits FAQ GEO into the Tool Kits SEO / GEO sidebar card, retaining the Edit FAQ popup and keeping Tool Kits SEO Content separate.
- Preserve independent SEO/GEO and FAQ visibility settings; show the shared card when either section is enabled and avoid submitting hidden SEO/GEO controls in FAQ-only mode.
- Retain FAQ data, Apply/Cancel behavior, separate save nonces, selected content types and public FAQ/schema output.

= 2.7.86 =
Performance
- GEO Audit checks the homepage, all published unprotected Pages in the selected post types, and three latest published posts per selected post/custom post type. Run All aligns the report with this sample; explicit retries of previously saved local URLs remain available. Indexing Checks continues to discover the full website separately.
- Batch configuration writes in General, Assets, Cache, Lazy Load, WebP, Image Optimizer, Uploads, Analytics, SEO, GEO/AI Catalog, SMTP and CF7 settings, preserving checkbox markers, blank secrets and OAuth token resets.
- Stream CF7 Database Excel exports through 500-row database batches and a temporary spool, retaining dynamic columns, form filters, date ordering, formula protection and cleanup after errors.
- Skip eight SEO/GEO editor and audit files on public pages while keeping shared metadata, social images, save hooks, schema and AI endpoints available.
- Combine adjacent global and per-page metadata buffers, preserve page override precedence and intervening third-party buffer order, stop metadata parsing at the closing head tag, and assemble edits without repeatedly copying the page body.

Upgrade notes
- GEO post/CPT results represent a sample, not every published entry. Run GEO Audit again to align an existing full report with the current sample.
- No database schema or option format changes. Existing submissions, settings and credentials are preserved.
- Frontend measurements use isolated local fixtures; they do not establish production TTFB gains.

= 2.7.85 =
Changes
- Every button now uses WordPress's standard button styles (primary, secondary, small, hero); overrides for colour, radius, height and shadow were removed and layout rules kept.
- Readiness board and tool card icons get a drop shadow in the card's own colour.
- CF7 Database message detail is laid out as an email (sender, recipient, subject, message) with other fields below; internal Tool Kits fields are hidden, and keyboard focus covers expandable sections in the popup.
- SEO Content WhatsApp preview is restyled as a chat link card with the site favicon.

= 2.7.84 =
Changes
- CF7 Database now shares the Tool Kits header and uses native WordPress list tables, buttons, row actions, pagination and mobile row details.
- Message Detail opens in WordPress Thickbox without leaving the list. Access and nonce checks protect each request; opening a message updates its read status and dashboard counts, while reopening preserves its read timestamp. Closing restores keyboard focus, and existing message URLs open the popup above the list.
- SEO Content Open Graph preview now offers Facebook and WhatsApp. WhatsApp uses a compact link card that follows the live SEO title, description and social image; the duplicate LinkedIn preview has been removed.

= 2.7.83 =
Fixes
- The HTML Injection Scanner no longer reports Tool Kits' own scripts (the delayed Google Analytics loader, the lazy-media bootstrap and the delayed-script replay) as unverified dynamic loaders. A script is approved only when it matches the current Tool Kits source exactly, and the analytics loader only for the saved Measurement ID, so edited, extended or foreign copies are still reported. Run the scan again to clear earlier results.

Changes
- Google Tag Manager: Head code and Body code are now two tabs with keyboard support. Both snippets still save together, and without JavaScript both fields stay visible.
- Overview and page headings have a new header: a blue-to-mint background, an accent edge and a filled icon tile. Buttons in the header are WordPress's standard buttons.
- The third level of the Tool Kits admin menu uses WordPress's own submenu markup and open state, so it follows the admin color scheme. Escape closes an open group.

= 2.7.82 =
New
- Redis object cache (Cache → Object Cache): keeps WordPress query and option caches in Redis between requests, which speeds up logged-in users, WooCommerce cart and checkout, and admin pages that the page cache cannot serve. Off by default; you can enable it only after a successful connection test. Needs the PHP Redis extension and a Redis server. Each site has its own key prefix, flushing only removes that site's keys, and if Redis becomes unreachable the site falls back to WordPress's normal cache and pauses Redis for 30 seconds instead of slowing every request. Another plugin's object-cache.php is never overwritten.
- Assets → Server load: slow the WordPress Heartbeat in wp-admin (60 or 120 seconds), switch it off on the front end, and stop WooCommerce cart fragments outside shop, cart, checkout and account pages.
- Database Tools → Cleanup: an Autoloaded Options audit lists the largest options WordPress loads on every request, compares the total with Site Health's limit, and lets you stop autoloading plugin options (core options are protected).

Changes
- CF7 Database Collection has its own CF7 Database menu next to Contact Form 7 while it is enabled. The Tool Kits page keeps only the on/off switch. Stored messages are kept when it is disabled. Bookmarks to old message pages open the switch page.
- Page headings across Tool Kits sit on a soft tinted card with comfortable padding.
- A Tool Kits icon replaces the generic tools icon in the admin menu and page headings; the Overview page gains screen-reader labels and larger status badges, and the editor dialogs, Health Center, SEO panel and CF7 Database screens get refined styling.

= 2.7.81 =
- Bundle CF7 Database Collection under System Tools with an enable/disable checkbox; new submissions are saved only after successful Contact Form 7 email delivery.
- Preserve existing submissions while collection is disabled, with per-form browsing, read/unread tracking, deletion and Excel export. Reuse the standalone plugin table and prevent duplicate capture when both plugins are active.
- Refresh the admin workspace with teal actions, clearer task headings, underlined tabs, consistent forms and editor dialogs, and responsive CF7 collection panels.
- Group security, SEO and GEO scores in one readiness board and present protection settings as a compact list.
- Preserve native WordPress table controls, keyboard focus and reduced-motion support.

After updating: open Tool Kits > System Tools > CF7 Database, choose Enable CF7 Database Collection and save. Collection is off by default. Disabling it keeps saved messages. Contact Form 7 and an active Tool Kits license are required for new collection.

Validation: 34 CF7 collection checks, 26 request-loading checks, 75 Tool Kits layout/form checks across ten views, 128 native-table checks, and isolated WordPress save/resend and desktop/mobile review.

= 2.7.80 =
Security
- DB Migrate: prepared exports get unguessable names in a web-protected folder and are deleted after download; uploaded SQL imports no longer stay in the public uploads folder.
- Passwords, client secrets, OAuth tokens and license/API keys are masked in the Tool Kits audit log.
- Firewall and captcha use the real visitor IP behind Cloudflare and trusted proxies; strict CIDR parsing and IPv6 comparison.
- Failed-login auto-block locks an IP for 24 hours instead of permanently, and retries during a lockout no longer count toward it.
- OTP failures are counted per user across resends; cookie consent now drives Google Consent Mode v2, so GA4/GTM respect "Reject" (also on cached pages).
- Changing the owner's user ID keeps Tool Kits access in owner-only mode; Role Management follows the Tool Kits access rules.

Fixes
- WP-Cron keeps running behind Cloudflare/CDNs; payment gateway callbacks (`?wc-api=`) and WP-Cron are no longer blocked by Form Guard.
- Hardening options can all be turned off; PHP's default timezone is no longer changed (the Server Time panel now sets the WordPress timezone).
- DB Migrate: serialized-safe search/replace, chunked export for large tables, correct composite primary keys, only this site's tables, and mysqldump imports without "Query was empty" errors.
- The five-revision default no longer overrides limits set by wp-config, post types or other plugins.
- Login: `Origin: null` logins, the Login Log switch, dashboard comment replies with captcha, and Hide Login on nginx and with paths such as `/admissions`.
- Spam filters: `t.co` no longer matches microsoft.com or att.com; accented Latin letters and typographic punctuation pass the non-Latin filter.
- License stays active when the license server briefly returns a CDN challenge or 4xx; background auto-updates can find new releases.
- CSS minify keeps `.menu :hover`; WebP files are named per source (`foo.jpg.webp`); Instant Page prefetch works; lazy load leaves `data-loading` alone; indexability and GEO fixes are kept in cached pages.
- Tamper alerts are sent once per change and reset after updates; one alert per new administrator; IndexNow stops retrying permanent errors.

Performance
- Page cache is no longer emptied by view counters, autosaves, revisions or spam comments.
- Image Optimizer, theme checker, malware scanner and the dashboard chart (one grouped query instead of 84) do far less work per request.
- SMTP logs, reports and queues moved out of the main settings row, which is migrated automatically on update.

Admin UI
- 404 Monitoring request details use native WordPress table styling; refinements to the shared admin stylesheets.

= 2.7.79 =
- Refresh admin headers, cards, controls, editor dialogs, SEO panels and Health Center with a consistent teal and mint palette.
- Use native WordPress report tables and WP_List_Table for SMTP search, sorting, pagination and responsive details; preserve nonce-protected resend actions.
- Clarify success, information, warning and error feedback with accessible status and alert roles.
- Show at most five countries and five blocked IPs per time range in the Total Attacks Blocked dashboard widget, including previously cached results.

= 2.7.78 =
- Align Health Center, SEO panels, editor dialogs, language controls and overview icons with the teal admin palette.
- Give success, information, warning and error feedback consistent surfaces and accessible status or alert roles.
- Retain native WordPress table styling, search and responsive details.


= 2.7.77 =
- Refresh admin headers, cards, controls and status accents with a calm teal and mint palette.
- Use WordPress widefat/striped styles for report and security lists, retaining accessible horizontal scrolling for wide reports.
- Replace the custom SMTP data table with WP_List_Table search, sorting, pagination and responsive row details; preserve nonce-protected resend actions.

= 2.7.76 =
- SEO Content: on bilingual (Polylang) sites the Open Graph image only needs to be uploaded on one language. A translation without its own SEO Social Image now uses the image set on a linked translation (default language first) before the Featured Image and site image. The image is shared, not copied, and a page's own upload still takes priority. The editor's Social tab shows when the image comes from a linked translation.

= 2.7.75 =
- Releases are now published automatically: pushing a version tag validates the tag against the plugin version, lints every PHP file on PHP 7.4, runs the regression suite and attaches tool-kits.zip to the GitHub release used by the updater.
- This is the first published release since 2.7.71 and includes all fixes from 2.7.72, 2.7.73 and 2.7.74: no more blank page when purging the cache from the post editor; trusted client IP detection behind Cloudflare and proxies (see Brute Force Protection for TK_TRUSTED_PROXIES); settings saves that no longer reset options missing from the form; safer login, OTP, Form Guard and Hide Login behaviour; fixed .sql import, table prefix change, 404 log clearing and post duplication; and safe JavaScript minify, image lazy loading, delayed scripts, deferred CSS, CAPTCHA on cached pages, WebP and anti-spam matching. See the 2.7.72-2.7.74 entries below for details.

= 2.7.74 =
- Minify: the inline JavaScript minifier is a single pass that keeps string, template literal (including nested ${}), regex and comment state across lines. It no longer cuts template literals at "//" (for example a URL inside a template) or treats a regex after return/typeof as a comment. Only comments and redundant whitespace are removed; newlines are kept.
- Lazy load and image hints: <img> attributes are no longer added inside <script>, JSON-LD, <template>, <noscript> or HTML comments, which broke scripts and structured data and used up the first eager image slots.
- Delay JS (Lazy Load and Asset Optimization): only the external file and its inline "after" code are delayed; translations and "before" code (for example Contact Form 7's wpcf7 settings) run as before. Delayed scripts are replayed in document order, one after another, with the page's CSP nonce.
- Deferred CSS now applies under the Hardened and Strict CSP modes, which block the inline onload handler; it uses a media swap from a nonce'd script instead.
- CAPTCHA keeps working on full-page cached pages after the embedded nonce expires: same-origin requests are accepted, cross-site requests are still rejected.
- Hardening: HTTP Basic Auth, WAF and HTTP method allow paths match the URL path only, so a query string such as ?x=/wp-json/ no longer skips them. The dangerous HTTP methods filter no longer blocks REST API PUT/PATCH/DELETE requests; TRACE and CONNECT stay blocked.
- Honey trap: trap paths match exactly (also under a subdirectory install), so pages such as /members/login keep working. Logged-in users and existing pages are not redirected, and only POSTs to a trap path lock the IP.
- Anti-spam: generic phrases only match short messages that are essentially the phrase ("this" no longer matches "hi", "contest" no longer matches "test", real questions pass), and keywords match at the start of a word ("Essex" no longer matches "sex"). The contact email guard no longer treats order emails mentioning a phone or full name as contact notifications and skips WooCommerce checkout.
- WebP: WebP images are served to every visitor when enabled instead of depending on the Accept header, so the page cache no longer stores whichever variant the first visitor or the preloader received.
- Page cache: analytics cookies (Hotjar, Google Analytics, Clarity, Meta and similar) no longer bypass the cache.
- Image optimizer: "Full-resolution source" only swaps a size for the original when the aspect ratio matches; cropped thumbnails keep their crop.
- Changing a user ID clears the user cache; disconnecting Microsoft SMTP clears the copied username; the bulk WebP generator advances through batches instead of repeating the first one.

= 2.7.73 =
- Security, visitor IP: forwarded IP headers (CF-Connecting-IP, X-Forwarded-For, X-Real-IP) are trusted only from Cloudflare's published ranges and from local/private proxies. Visitors can no longer spoof their IP to bypass login rate limits, use a whitelisted IP, or get another IP blocked. Proxies or load balancers with a public IP can be added with define('TK_TRUSTED_PROXIES', '...') in wp-config.php; Brute Force Protection shows the detected IP and when this is needed.
- Security, login: typing a common username such as "admin" now applies a temporary progressive lock (15/60/360/1440 minutes) instead of blocking the IP permanently. Login guard locks apply even when the rate limiter is off.
- Security, OTP: a request parameter can no longer skip the one-time code. Over XML-RPC/REST, OTP-protected accounts sign in with application passwords only.
- Security, Form Guard: block editor saves by logged-in users, the WooCommerce Store API and wc-ajax are no longer rate limited as public form posts. Anonymous REST posts, including Contact Form 7, stay guarded.
- Security, Hide Login: opening /wp-admin/ while logged out redirects home instead of revealing the custom login URL.
- Settings saves no longer reset options that have no control on the submitted form. Saving Access kept wiping the collector URL/token (locking Tool Kits pages); saving General Hardening turned off HSTS, server signature hiding, CSP sources and other options and rewrote DISABLE_WP_CRON in wp-config.php. The same applied to disposable email domains (Anti-spam), CAPTCHA on comments, WAF allow regex and log limits, cache preload URLs and delayed JS handles. The Owner-Only switch on the Access tab now saves.
- Performance: HTML minify returns the original page when a regex hits the PCRE limit (large inline scripts or JSON) instead of an empty page, and the page cache refuses to store incomplete documents. Whitespace between inline elements is kept ("Price: 10").
- Monitoring: the 404 Monitor "Clear Log" button works instead of showing a blank page.
- Hardening: the XML-RPC rate limit switch can be turned on.
- Database: .sql files can be imported (they were rejected as an invalid file type). Changing the table prefix only matches this install's tables and only renames prefix-based keys, leaving core options such as wp_page_for_privacy_policy and other installs in the same database untouched.
- Duplicate: editors can duplicate posts and pages, and backslashes in block content and JSON meta (for example Elementor data) are preserved.

= 2.7.72 =
- Page cache: the admin bar "Purge Page Cache" link no longer opens a blank page on screens whose URL has an action parameter, such as the post editor (post.php?post=98&action=edit). The return URL is now encoded, so its "&action=edit" no longer overrides action=tk_cache_purge; the cache is purged and the editor reopens.

= 2.7.71 =
- DB Cleanup processes small resumable batches with progress, pause and cancel controls; transient cleanup preserves valid caches by default and table optimization is opt-in.
- Security alerts use a bounded per-site queue with duplicate grouping, independent email/webhook checkpoints, delivery retries and audited failures. Login alerts no longer wait for remote geolocation or reverse DNS.
- Heartbeat adds configurable intervals, bounded retries with Retry-After support, fresh credentials per attempt, worker locks and credential-safe error diagnostics.
- Deactivation/uninstall clean up the new delivery schedules and internal job state; job progress does not purge page cache.

= 2.7.70 =
- GEO, theme-managed SEO: new GEO → Schema switch "Replace Theme JSON-LD" (off by default, shown only when the active theme prints its own SEO, such as egghead). When on, Tool Kits prints its SEO JSON-LD graph with Custom JSON-LD merged into it, and the theme's JSON-LD blocks are removed while the theme's title, meta, Open Graph and Twitter tags stay. This removes repeated @id definitions (for example two #service nodes) and the theme's invalid thumbnailUrl on Service. The theme JSON-LD is only removed on requests where the Tool Kits graph is printed.

= 2.7.69 =
- Move Copy to locale below all SEO Content tabs.
- Refresh the sidebar Content score and SEO analysis after successful Gutenberg saves, waiting for metabox fields to finish saving and invalidating cached scores after REST metadata is persisted.
- Show Not set and zero characters when the meta description field is cleared, while retaining the automatic description in previews.

= 2.7.68 =
- Tool Kits SEO Content: the accordion sections become tabs (Search appearance, Social media, SEO analysis). Focus keyphrase moves to the top of Search appearance. The last tab is remembered per browser, tabs follow the arrow/Home/End keys, and they fit narrow boxes such as phones or the editor sidebar. Without JavaScript all sections still show stacked with their headings.

= 2.7.67 =
- Performance, public pages: admin-only modules (DB tools, malware/HTML/vulnerability scanners, Health Center, incident response, theme checker, file integrity, dashboard widgets, role management, user ID change, PageSpeed diagnostics) are no longer loaded on public page views, about 500 KB less PHP per request. wp-admin, admin-ajax, admin-post, cron, REST, XML-RPC and WP-CLI still load everything; the tk_load_admin_modules filter can force it.
- Performance, GEO ItemList: the posts queries behind the ItemList JSON-LD are cached (per language) and refreshed when posts, terms, permalinks or ItemList settings change, instead of running on every page.
- Performance, Image Optimizer: attachment lookups by URL (an unindexed postmeta search) are remembered for the request and, with a persistent object cache, until the attachment changes.
- Performance, database: scan reports, the Tool Kits audit log, contact anti-spam and OTP logs, and the image queue move out of tk_options into their own non-autoloaded options (tk_report_*). Saving a report or log entry no longer rewrites every setting, settings reads no longer unserialize every report, and the kill-switch snapshot stays small. Existing data migrates automatically; settings exports and imports no longer carry reports.
- Performance, 404 logging: 404 hits are buffered and merged into the log once a minute or every 20 paths, so a scanner burst no longer rewrites the 200-entry log on every request. With a persistent object cache the buffer never touches the database. The log screen still shows current counts.
- Performance, page cache: option changes purge the page cache only when made by someone who can edit the site (wp-admin, Customizer, REST, WP-CLI). Option writes during visitor requests and cron (other plugins' stats, sessions, queues, remote-data caches) no longer empty the whole cache; the tk_page_cache_option_change_can_purge filter can override this.
- Performance, wp-admin: the 45 KB admin stylesheet loads only on Tool Kits pages, the Dashboard and the post editor; other screens get a 3 KB stylesheet for the Tool Kits menu.
- CAPTCHA: expired challenge records are removed every 5 minutes instead of waiting for the daily WordPress cleanup, so bots reloading the login page cannot pile up rows in wp_options.
- Uninstall: new General → Maintenance → "Uninstall Data" option (off by default). When on, deleting Tool Kits removes its settings, reports, logs, transients, login/security event tables, page cache files and per-post SEO/GEO fields. .htaccess hardening rules and optimized image copies are kept. The choice is stored outside tk_options, so imports and presets cannot turn it on.
- GEO/SEO, page over global: a page's Tool Kits SEO Content title and description now also win over the site-wide Custom JSON-LD on that page's WebPage node (meta tags already did). A page's Tool Kits FAQ GEO replaces the global FAQ, and an emptied page FAQ falls back to the global FAQ instead of hiding it. When Tool Kits prints a FAQPage, FAQPage nodes from Custom JSON-LD are dropped, and the [tool_kits_geo_faq] shortcode no longer repeats it as microdata, so each page has one FAQPage.
- FAQ editors: in the page FAQ GEO popup and the GEO Setup FAQPage panel, languages are chips that switch the visible FAQs, with a remove button on every non-default language. "Add language" is a searchable tag field (search by name or code, arrow keys and Enter, any valid code accepted). Both editors share one language picker. In the popup, FAQ cards are numbered, errors show at the top, and the layout fits small screens.
= 2.7.66 =
- Performance, public requests: 404s, firewall blocks and redirect hits no longer rewrite the whole tk_options row; each log has its own small option. Blocked requests use cached geolocation only (no outbound lookups), and redirect hits or blocks no longer purge the page cache. The 404 log groups entries by path without query strings.
- Performance, page cache: campaign/click parameters (utm_*, gclid, fbclid, msclkid) no longer create separate cache entries. Pages are stored minified, so cache hits are not minified again. Expired cache files are removed daily. The early-cache sync no longer reads wp-config.php and the drop-in on every request.
- Performance, other: sitemap.xml is cached until content changes, built with primed post caches, and may be cached by CDNs for an hour. Hardening .htaccess rules are not re-read (or re-written after a failure) on every request. captcha.js loads only on pages with a CAPTCHA or Contact Form 7. The FAQ stylesheet loads only with the FAQ shortcode.
- Performance, admin and server: Tool Kits pages and ajax polls no longer force a remote license check, and license state is saved in one write without purging the page cache. Blocked IPs move out of tk_options. The login log gains indexes and follows the security-event retention (default 90 days). Monitoring caches its loopback checks for 15 minutes. The dashboard attacks widget caches its queries for 5 minutes. Deactivation clears every scheduled job.
- GEO Audit: a new "What to fix" summary groups issues across URLs by priority, with affected URLs and Auto/Manual fix, plus a copyable fix prompt for an AI assistant or developer. The GEO Setup score card links to the audit.
- GEO tables scroll horizontally inside the page with an always-visible scrollbar and a sticky header, instead of squeezing columns.
- GEO cleanup: the Validate & Edit modal, Post Schema tab and Validate Schema Nodes button are replaced by the Custom JSON-LD validator (Duplicate Detector "Validate" opens it with the URL test running). AI Search Radar is now the AI Search Readiness section of AI Visibility.

= 2.7.65 =
- GEO JSON-LD: Custom JSON-LD is now merged into the generated SEO graph by @id, so WebSite, Organization and WebPage are each defined once per page. Custom values win, and generated properties the custom node lacks are kept. Previously a Custom JSON-LD that repeated #website, #organization or #webpage printed a second definition on every page.
- Page nodes (WebPage and its subtypes) in the site-wide Custom JSON-LD now print only on the URL they describe. A home page WebPage no longer appears on every inner page, and on its own URL (including with a query string) it merges into the generated WebPage. The same rule applies when another SEO plugin turns the Tool Kits SEO graph off.
- Crawler metadata fallback: existing JSON-LD is parsed instead of matched as text, so formatting differences can no longer add a third Organization/WebSite/WebPage graph. Only entities that are genuinely missing are added.
- SEO schema: relatedLink moves from Article/BlogPosting/Service/Product to the page's WebPage, where schema.org defines it. This clears the validator.schema.org warning on posts.
- Tests: the CAPTCHA UI regression now covers the proof-of-work flow.

= 2.7.64 =
- GEO Setup > Custom JSON-LD: new schema check in the style of validator.schema.org. It checks the setting draft as you type, or every JSON-LD block of a live URL, against a bundled schema.org vocabulary snapshot. Results are grouped by type with error, warning and item counts and per-property messages. Tool Kits tips (recommended properties, repeated @id, references without a definition) are counted separately so the counts stay comparable with validator.schema.org.
- GEO ItemList output no longer adds inLanguage to ItemList and ListItem. schema.org does not define that property for these types, and validator.schema.org reported one warning per item.
- SMTP: an expired or revoked Google/Microsoft OAuth token now shows "Reconnect required". Failed sends explain the cause and give provider-specific advice instead of a bare "Could not authenticate". Disconnecting Google also clears its stale username, and a blank password field keeps the saved password ("Remove saved password" clears it).
- Email Deliverability: DKIM is detected from the selectors your mail host actually uses (Hostinger, Google, Microsoft, Zoho, SendGrid, Brevo), and selectors without a public key no longer count as found. The DNS panel layout is tidied.
- SMTP test log is now a searchable, sortable and paginated table that scrolls horizontally, with compact technical details. Tool Kits admin pages are now left-aligned like core WordPress screens.

= 2.7.63 =
- I'm not a robot now requires a browser proof-of-work (SHA-256) before the server issues a proof. Normal visitors still only tick the box; the default difficulty finishes in well under a second.
- Adaptive difficulty: automation user agents, missing browser headers, scripted (untrusted) clicks, navigator.webdriver and repeated failures raise the work up to 64x, without ever showing an image. New settings: Proof-of-Work Difficulty and Adaptive Difficulty.
- Each form now only accepts the CAPTCHA type it is configured with (login, comments and per-tag CF7), so a Classic form can no longer be passed with the checkbox flow.
- The SVG fallback image (hosts without GD) no longer exposes repeatable per-character paths that could be read without OCR.
- Login protection now also covers Lost Password and Registration on wp-login.php and login forms built with wp_login_form(). Wrong passwords raise the next proof-of-work. Admin and WooCommerce password resets are unaffected.

= 2.7.62 =
- Remove the image puzzle and code input from I'm not a robot mode. A single click or keyboard activation starts automatic server verification and checks the widget only after receiving a valid opaque proof.
- Preserve browser binding, server timing, honeypot, rate limits, expiry, atomic token consumption and missing-CAPTCHA rejection in CF7. Unchecked, expired, repeated and cross-browser verification requests remain rejected.
- Keep Classic Text image verification and its code settings separate from checkbox mode. Prevent repeated clicks from overlapping requests and allow a click during initial loading to continue after the challenge is ready.

= 2.7.61 =
- Fix CF7 CAPTCHA rejection: invalidate a real named form tag instead of null, require CAPTCHA based on the server-side form configuration, and block mail even on unnamed CAPTCHA-only forms.
- Render verification codes as images instead of readable HTML characters. Checkbox verification requires the real image answer and returns an opaque, short-lived proof; the previous constant click marker is rejected.
- Bind challenges to a browser cookie and user agent, with a network-peer fallback before cookies are issued; enforce server-side minimum solve time, expiry and attempt limits. Atomic consumption prevents concurrent or sequential token replay.
- Refresh challenges per visitor to support cached pages, multiple forms, validation errors and resubmission. Retire old challenges when refreshing, handle keyboard verification, and keep failure feedback visible.
- Add adjustable solve-time and attempt limits, enforce a minimum six-character code, and exclude CAPTCHA internals from spam keyword scanning.

= 2.7.60 =
- Add email and IP cooldown duration controls plus a master Submission Cooldown switch. Zero disables an individual cooldown rule, including already active records.
- Show the longest remaining cooldown as a live MM:SS countdown on Contact Form 7 forms, including after a successful send, and prevent repeated submissions until the timer ends.
- Preserve elapsed time across retries, support cooldown flags saved by older versions, and discard previous rejection messages when processing a new submission.
- Keep independent anti-spam rules and IP Rate Limiting active when Submission Cooldown is disabled.

= 2.7.59 =
- Restore the Polylang language on self-referencing canonical and og:url tags. Themes that normalize URLs with home_url('/') and then home_url($path) drop the language because Polylang only filters the bare home URL, so /id/kontak/ declared /kontak/ (which redirects to the default language) and translated pages could be treated as duplicates.
- Add the language back with Polylang's own links model, covering directory URLs with or without the /language/ base, subdomains, multiple domains and ?lang= plain permalinks, for bilingual and multilingual sites with the default language hidden or prefixed.
- Rewrite a tag only when the corrected URL is the current request, including every query argument it carries. Deliberate cross-language canonicals, foreign hosts, the hidden default language, content-language mode, and tags in scripts, comments or the body are left unchanged. An explicit Indexability canonical still takes precedence, and the corrected HTML is what the page cache stores.

Validation: 61/61 default regression cases pass on PHP 7.4 and PHP 8.4, including the new seo-language-canonical case, which mirrors Polylang 3.8 URL modes for bilingual and multilingual setups. It was not exercised on a live WordPress install.

= 2.7.58 =
- Add Meta crawlers to AI Crawler Access using Meta's documented tokens: Meta-WebIndexer (Meta AI search and citations, allow), Meta-ExternalFetcher (user-requested fetches, allow), facebookexternalhit (WhatsApp and Facebook link previews, allow) and Meta-ExternalAgent (training, policy). They are included in robots.txt, AI Visibility and Crawler Preview checks.
- Send each crawler's documented user agent in Crawler Preview where one is defined.
- Add Meta AI to AI Radar and the AI Catalog, aggregated from Meta-WebIndexer and Meta-ExternalFetcher.
- Warn on the Firewall page when blocked user-agent fragments match AI crawlers recommended for search visibility, including fragments that only match the crawler URL such as facebook.
- Add a Tool Kits firewall check to AI Access Review. When the firewall is enabled, matching crawlers are reported as blocked and AI Radar reflects that status.
- Derive AI Catalog regression positions from the platform registry instead of fixed counts.

Validation: 60/60 default regression cases pass on PHP 7.4 and PHP 8.4, including new Meta crawler and firewall checks in the crawler fixes regression and updated AI Radar and AI Catalog coverage. A live AI Access Review on WordPress 7.0 confirmed the firewall check, blocked eligibility, Meta AI partial status in AI Radar, and Firewall page warnings.

= 2.7.57 =
- Add a GEO indicator column after the SEO score in content lists for the selected SEO / GEO content types. It shows the saved GEO Audit & Fixes score with grade and issue count, a ! flag when the audit could not verify the URL, a link to run GEO Audit for unaudited URLs, a not-applicable marker for drafts and password-protected content, and Off when GEO is disabled for the content.
- Read GEO results from the stored audit report only; list views never fetch public pages.
- Add the Show GEO indicator column in content lists checkbox to SEO Settings > Editor Panels, enabled by default. The SEO and GEO columns hide independently.
- Add a content-list regression covering both columns, the per-request SEO calculation limit, escaping and the GEO not-applicable states.

Validation: 60/60 default regression cases pass on PHP 7.4 and PHP 8.4, including 21 new content-list checks. Browser E2E on WordPress 7.0 (PHP 8.2) covers column order, a saved GEO audit score with link, tooltip and styling, draft indicators, independent column toggles and saving the settings form.

= 2.7.56 =
- Move the FAQ GEO popup out of the Tool Kits SEO / GEO sidebar into a separate Tool Kits FAQ GEO panel with its own nonce and save handler. Untouched FAQs are still never rewritten; a note explains when GEO is off for the content.
- Streamline the Tool Kits SEO / GEO panel: inline SEO and GEO switches, a colour-coded content score, and the existing public page audit.
- Add an SEO score column before Date in content lists for the selected SEO / GEO content types, with a dashed badge for the latest public page audit and an Off state when SEO is disabled for the content.
- Cache content scores per post, refresh them on save or content/keyword changes, limit uncached calculations to 25 per list load, and exclude the cache from page-cache purges.
- Add SEO Settings checkboxes for Show Tool Kits FAQ GEO and Show SEO score column in content lists. Both are enabled by default.

Validation: 59/59 default regression cases pass, plus SEO panel, locale/panel-visibility, auto-signal, content-modal, output, global SEO, title, indexability and schema-modal regressions. Browser E2E on WordPress 7.0 (classic editor, PHP 8.2) covers both panels, the FAQ popup save/reload, list column placement and styling, the column toggle and the settings checkboxes.

= 2.7.55 =
- Make the checked Global SEO Content option replace existing metadata instead of only filling empty tags. Rename it Enable global metadata override and update help and SEO-plugin notices to match.
- Apply configured descriptions, authors, keywords and social images ahead of automatic excerpts, post authors and Featured Images. Keep saved page SEO title/description/image overrides first and limit the global title to the homepage; preserve the separate Meta Title Override format when enabled.
- Replace matching Open Graph, Twitter, Image Source and Schema.org image tags, remove duplicates, and wrap late theme/plugin HTML buffers. Preserve visible content, canonical/robots tags and JSON-LD.
- Keep editor previews aligned with public output and restore theme/plugin output when global override is unchecked. Retain license, post opt-out, request, content-type and HTTP-status guards.
- Center .tk-wrap with margin: 0 auto and apply padding: 32px 0 32px.

Validation: 59/59 default regression cases pass on PHP 7.4 and PHP 8.4, including 98 Global SEO checks reproducing the reported Rafida description mismatch and 67 image checks. Separate saved-content/public-output (56 checks), editor panel and title regressions pass on both runtimes.

= 2.7.54 =
- Output Twitter Cards (summary_large_image and twitter:image), Image Source (link rel=image_src), and Schema.org image metadata (meta itemprop=image) alongside the Open Graph image.
- Share the selected per-page SEO image, Featured Image, global default or site logo across image formats. Native Twitter output includes the page title and description.
- Complete missing/empty image tags in Global SEO Content fallback mode, preserving nonempty theme metadata. Explicit page overrides replace stale image tags and remove duplicates without changing page content or JSON-LD.
- Clarify the social-output setting and default-image help text. Respect the existing social-output switch and public-output guards.

Validation: 59/59 default regression cases pass on PHP 7.4 and PHP 8.4, including 63 image metadata checks. The separate saved-content/public-output regression passes 55 checks on both runtimes.

= 2.7.53 =
Conditional Contact Form 7 asset loading and a consistent, responsive Tool Kits admin interface.

- Add conditional Contact Form 7 CSS/JS loading with Default, manager-only Preview, and Live modes; detect shortcodes, native CF7 blocks and reusable blocks in queried content, and configure exact paths/page IDs that always load assets.
- Preserve shared dependencies, CF7 initialization and assets required by other queued scripts/styles. Keep preview responses uncached and provide a reset to default loading without changing forms, submissions, anti-spam or SMTP settings.
- Unify Tool Kits admin headers, cards, controls, tab navigation, tables and editor dialogs, including Overview, Diagnostics and Health Center.
- Group Asset Optimization and CF7 settings, collapse legacy grids on mobile, and improve captcha choices and responsive layouts across security, SMTP, database, SEO/GEO and system screens.
- Add named keyboard-accessible table scroll regions, including dynamically loaded reports, while preserving form values and existing controls. Scope layout enhancements to Tool Kits admin screens.
- Validate conditional CF7 loading and 12 rendered admin views across five desktop/mobile widths with isolated WordPress/CF7 fixtures.

Validation: 58/58 default regression cases and 62 CF7 checks pass on PHP 7.4 and PHP 8.4. Browser layout checks cover 12 admin views at 1440, 1024, 782, 390 and 320 pixels. ZIP structure and checksums are verified separately during release.

After updating, open Tool Kits > Assets and start CF7 loading changes in Preview. Add always-load entries for popup, widget or template forms, test captcha and submission, then enable Live and clear external page/CDN caches. Existing installations retain default CF7 loading until configured.

= 2.7.52 =
- Retain compact summaries of the latest 10 completed Health Center full scans, including scores, coverage, check statuses, and measured performance metrics with cache context.
- Compare any earlier/later retained scans to identify newly detected, resolved, worsening, improving, and unverified findings without starting another scan.
- Preserve full-scan history during individual rechecks. Unknown/removed checks do not count as resolved; changed or unrecorded diagnostic policies produce neutral status comparisons.
- Bound history storage, exclude raw HTML/SQL/headers and scan tokens, and keep history access authenticated and read-only with mobile table scrolling.

= 2.7.51 =
- Capture Current, Expected, Source, and measurement time for Health Center results. Legacy reports can capture this evidence with Recheck.
- Recheck individual saved checks through bounded, authenticated scan stages. Preserve unrelated results and the last full-scan timestamp; unavailable measurements remain Not measured.
- Configure website-specific warning/critical thresholds for TTFB, database queries, and PHP memory. Treat optional persistent object cache as a recommendation excluded from scores unless explicitly required.
- Keep diagnostic policy separate from PHP, cache, and security configuration, and request fresh measurements after policy changes. Improve mobile table scrolling and keyboard access.

= 2.7.50 =
- Show colored Passed, Warning, Critical, and Not measured badges in Health Center Check Details.
- Link warning and critical checks to relevant Tool Kits Hardening, Page Cache, Global SEO Content, Canonical, and Indexing settings. Links respect the current license and administrator access.
- Keep hosting-only findings informational and leave saved scan results unchanged when opening settings.

= 2.7.49 =
- Show expected normal page-cache mode and its active Multisite, HTTP authentication or PHP firewall requirements in Cache Status instead of repeating a warning banner.
- Preserve security-hook compatibility checks and actionable early-cache setup/cleanup warnings.

= 2.7.48 =
- Show the saved Google Tag Manager configuration status and matching container ID in the GTM panel and Tool Kits header.
- Distinguish configured, missing snippets, mismatched container IDs and unrecognised snippets without claiming live tag firing has been verified.

= 2.7.47 =
- Add separate Head and Body code editors for Google Tag Manager in the Overview page, using WordPress CodeMirror with a plain textarea fallback.
- Print saved snippets early in the page head and at the opening body hook, once per location, with CSP nonce support.
- Require unfiltered_html permission to save or import tracking scripts and preserve Google Analytics settings when saving GTM.

= 2.7.46 =
- Keep the SEO Social Image preview in sync with the current image load state, including cached images and late events from previous requests.
- Add Retry image and Open image controls when the preview fails, preserving the selected image and its original URL.
- Load preview images eagerly without sending the editor page as a referrer.

= 2.7.45 =
* Add an explicit SEO Social Image label beside the existing Upload / choose image and Use thumbnail controls.
* Recommend 1200 x 630 px (approximately 1.91:1), JPG or PNG, and an ideal file size below 1 MB. Keep important text and logos near the centre to allow for cropping.
* Associate the image controls with their label and guidance for assistive technology. Preserve uploads, image selection, thumbnail fallback and the native Save/Update workflow.

= 2.7.44 =
* Show the WordPress Tagline as Tagline in the SEO variable menu and chips, preserving the existing %%sitedesc%% token and saved templates.
* Upload or choose a page-specific Open Graph image through the WordPress Media Library. Save it with the page's Save/Update button without changing the Featured Image.
* Keep the Featured Image (thumbnail) as the default, with the site's social image as a fallback. Use thumbnail clears the custom selection and follows current thumbnail edits in Gutenberg and Classic Editor.
* Apply saved custom images to public Open Graph metadata, including image-only edits and theme-managed sites. Validate image attachments and save permissions; fall back when the custom attachment is deleted.

= 2.7.43 =
* Add Copy to locale to SEO Content when Polylang is active. Select a target locale from linked, editable translations, including sites with more than two languages. Copy current SEO titles, meta descriptions and focus keyphrases; preserve existing target values unless replacement is selected.
* Preserve dynamic variable templates and automatic defaults. Validate the request nonce, language relationship and edit permissions; copy no slugs, core content or audit data.
* Add separate SEO Settings checkboxes for showing Tool Kits SEO Content and Tool Kits SEO / GEO in the editor. Both are enabled by default; hiding panels preserves saved metadata and public output.
* Keep public metadata audits accurate on older libxml/PHP 7.4 installations when the page head contains non-rendered HTML5 examples.

= 2.7.42 =
* Apply explicitly saved page SEO titles and meta descriptions to public HTML even when the theme, another SEO plugin or the global title format also supplies metadata. Requires SEO Toolkit and the page's SEO switch to be enabled.
* Keep one title and meta description, resolve variables, align existing social text and preserve full descriptions. Leave body content, canonical, robots and schema unchanged.
* Compare saved values with fetched public metadata in Audit Public Page. Show matches, duplicates, cached-value mismatches and stale audit results with the actual title and description.
* Search previews remain illustrative: Google can select different title links and snippets after crawling the page.

= 2.7.41 =
* Show Too short, Ideal and Too long guidance for resolved SEO title and meta description lengths. Preserve complete text without enforcing a character limit.
* Add inline Facebook and LinkedIn Open Graph previews that follow live title, description, variables and URL edits.
* Use the edited page's featured image, theme-managed social image or site fallback. Follow featured-image changes in both Gutenberg and Classic Editor, with loading and empty-image states.
* Keep preview network controls usable without JavaScript, preserve the native Save/Update workflow and retain existing SEO output conflict protection.

= 2.7.40 =
* Stop cutting meta descriptions at 160 characters in editor defaults, excerpt variables and generated frontend metadata.
* Preserve complete words and Unicode text throughout the description field, live preview, native save and public output. Keep length indicators as guidance only.

= 2.7.39 =
* Rename the standalone page-editor panel to Tool Kits SEO Content.
* Remove the Edit SEO Content popup and its triggers from the page editor, dashboard and Content Audit. Stop enqueuing the retired popup script.
* Open the native WordPress editor at the SEO content panel from content audit results, retaining the inline SEO fields, preview and analysis.

= 2.7.38 =
* Fix the page-editor fatal error on PHP 8.1+ by emitting the homepage slug's readonly attribute without calling the unavailable readonly() helper.
* Render SEO variable chips in server HTML so templates do not appear as raw percent placeholders while editor scripts are delayed or blocked.
* Reuse the rendered chips for editing, preserve raw templates for native saves, and keep a plain-text fallback when JavaScript is disabled.
* Remove the obsolete helper stub from regression fixtures and verify both editable page slugs and readonly homepage slugs.

= 2.7.37 =
* Add editable variable pills to SEO title and meta description, with Insert variable menus, percent-key completion, keyboard navigation and removable tokens.
* Resolve title, page, separator, site title, primary category, excerpt and site description variables in live previews and frontend SEO output. Keep templates dynamic when saving.
* Update search preview text and length indicators immediately while editing. Preserve plain text fields when JavaScript is unavailable.
* Reuse configured theme favicons, WordPress Site Icons, existing theme favicon files or the page's favicon, with a site-initial fallback for missing or broken images.

= 2.7.36 =
* Make Mobile/Desktop search previews use native radio controls, with distinct layouts that switch even when JavaScript is unavailable.
* Populate SEO title and meta description as real input values, resolving page excerpts, content and theme/site defaults for the edited post.
* Use generic English placeholders. Preserve automatic defaults when unchanged and save explicit edits without freezing inherited values.
* Keep preview controls independent of the WordPress block editor data store and support Classic Editor when that store is unavailable.

= 2.7.35 =
* Separate Edit SEO Content from the SEO/GEO sidebar into a full-width, low-priority panel below the page editor.
* Add collapsible focus keyphrase, search appearance and SEO analysis sections with live mobile/desktop previews, SEO title, slug and meta description fields.
* Save search settings through the native WordPress Save/Update action, preserve native slug edits and duplicate resolution, and retain existing SEO output conflict protection.

= 2.7.34 =
* Prevent authenticated Collector heartbeat requests from being counted as public form submissions before REST_REQUEST is defined during WordPress init.
* Keep signature, timestamp, website, installation, replay and concurrency validation. Report the remaining heartbeat cooldown with HTTP 429 responses.

= 2.7.33 =
* Add authenticated on-demand heartbeat replies for NexaMonitor Check Ulang. Fresh, verified plugin data reconnects the Collector and updates PHP, WordPress, plugin versions and monitoring summaries.
* Bind requests and responses to the website, installation, timestamp and a random challenge. Reject replayed or concurrent requests and apply a short cooldown.
* Reuse the daily/manual heartbeat payload without adding cron jobs, callback requests or automatic security/SEO scans. Requires the matching NexaMonitor Collector update, HTTPS and matching collector tokens.

= 2.7.32 =
**Automatic SEO/GEO and Lightweight Health Center**
- Move the SEO/GEO editor panel to the sidebar. Detect schema types, references and related content automatically, and remove manual per-post and global schema mappings without deleting legacy data.
- Refine the Health Center widget with clear scores, compact status cards, collapsible metrics, and up to three priority actions linked to saved check details.
- Add a local PHP2Shell version assessment to manual Health Center and Vulnerability scans. Vendor/prerelease builds require verification; CLI and unknown branches cannot establish a patched web runtime.
- Mark saved reports for a new manual scan after 24 hours or tracked configuration changes. Show four-stage progress with distinct success and error states and bounded requests.
- Reuse the saved web PHP assessment in the existing NexaMonitor heartbeat. No new cron, automatic scans, file crawling or network requests are added.
- Pre-release: requires the signed license API and matching public-key deployment introduced in 2.7.31. This release does not update PHP or deploy the NexaMonitor server.

= 2.7.31 =
* Require server-issued RSA-SHA256 license receipts bound to the site, installation, license key, product and expiry; reject unsigned activation and legacy local HMAC credentials.
* Enforce signed expiry across feature gates and early cache, add independent license refresh, bounded outage tolerance, fresh activation challenges and strict HTTPS license transport.
* Add issuer provisioning and migration documentation in LICENSE_SECURITY.md. Deploy the matching NexaMonitor signing server before updating the plugin.

= 2.7.30 =
* Use English throughout the WordPress Health Center widget and manual scan page, including metrics, empty states, progress and error messages.
* Improve the existing HTML Injection Scanner with contextual CSS/event-handler analysis and whole-token-stream verification of approved Google Analytics/Tag Manager loaders.
* Separate exact-host recognized providers from custom destination trust; arbitrary provider paths, modified loaders, sensitive-data transports and deceptive hosts remain reviewable/detectable.
* Add risk-based REPORT/REVIEW/SKIP classification, suppression audit metadata, stable finding groups, affected pages/occurrence counts, seven report filters, and administrator restoration of suppressed groups.
* Inspect discovered local CSS in bounded batches, reuse resource analyses, flag external imports/exfiltration/executable CSS, and retain first-seen CSS hashes for integrity-change review. No site content is modified.
* Preserve legacy reports without reclassifying them as safe; new custom host entries require exact names instead of wildcards. Expand PHP 7.4/8.4 and browser security regression coverage.

= 2.7.29 =
* Add a WordPress Health Center dashboard widget and dedicated manual scan page with saved results; opening either view never starts a scan.
* Measure public homepage TTFB, profile uncached homepage database queries and slow WP HTTP requests, inspect response headers/SEO, and snapshot server/declared compatibility requirements.
* Separate overdue WP-Cron events from retained Action Scheduler failures; show unavailable measurements explicitly, with transparent category scoring and scan timestamps.
* Protect scans with administrator permissions, Tool Kits access/license checks, nonces, owner-bound expiring sessions and locks; keep scan metadata from purging page cache.

= 2.7.28 =
**HTML Injection Scanner**
- Add a read-only HTML Injection Scanner under Security, with a shortcut from Hardening. Scan post titles/content/excerpts, post meta, selected widget/theme/ACF options, and same-origin public HTML.
- Report executable URLs, inline event handlers, hidden iframes/links, active data URLs, unreviewed external resources/forms, redirects, encoded script execution and suspicious cookie/outbound patterns. Scripts stored in database content are listed for review, even when they carry a CSP nonce.
- Add trusted external hosts, source IDs/fields/line numbers, escaped evidence and edit-source links. Findings are review indicators, not proof of infection; external scripts and browser JavaScript are not executed by the scanner.
- Process bounded AJAX batches with administrator/capability/license/nonce checks, owner-scoped sessions, resume/stop, timeouts, incomplete-coverage reporting and report clearing. Do not change site content or flush frontend page caches when saving scanner progress.
- Parse JSON and supported serialized scalar/array content without calling unserialize or instantiating objects. Keep security-sensitive keys outside the selected content scan.

= 2.7.27 =
**Browser Cache, CSP Nonces and Early Page Cache**
- Expire HTML, JSON and XML immediately in Apache/LiteSpeed browser-cache rules while retaining one-year static asset caching. The existing init/hash check refreshes the managed .htaccess block after updates; nginx's one-year rule remains limited to assets.
- Store nonce-free page HTML with security-header metadata. Rebuild CSP and script/style nonces per request for normal and early hits; expose tk_page_cache_csp_nonce for theme generators. Never store Set-Cookie responses or replay Set-Cookie headers.
- Install an owned advanced-cache.php drop-in and a bounded, signed-license-derived config snapshot, with identical scheme/host/URI keys and request exclusions. Early hits skip WordPress bootstrap and emit X-Tool-Kits-Cache: HIT-EARLY.
- Preserve foreign drop-ins and user-owned WP_CACHE definitions; show setup notices when files cannot be updated. Remove owned config/drop-in/WP_CACHE on disable, inactive licensing and deactivation. Keep normal caching for multisite, HTTP authentication and the PHP firewall.
- Bind HTML and metadata with hashes and purge generations, delete metadata on purge, and keep browser HTML max-age=0 independently of server TTL. Existing nonce-bearing or metadata-free cache files regenerate on demand.

= 2.7.26 =
**Meta Title Override**
- Add an opt-in title override in SEO > Global SEO Content with a customizable separator (default: -).
- Use WordPress Site Title + separator + Tagline only on the front page, including static front pages. Use Page Title + separator + Site Title elsewhere, with archive, search, 404 and pagination support.
- Override theme and SEO plugin document titles, including hardcoded output, and keep one real head title. Preserve other metadata, social titles, schema and body markup.
- Require Enable SEO Toolkit; the title switch works independently of global metadata fallbacks and takes priority over Homepage SEO title. Saving purges Tool Kits page caches.

= 2.7.25 =
**General Performance and Multisite Cache Audit**
- Preserve 2.7.24 option-cache helpers and integration filters; invalidate parsed configuration before dynamic option callbacks and reuse it in remaining internal readers. License signatures and site matching remain active.
- Isolate page cache and deferred purges per blog, coalesce external purges, cover taxonomy relationships, and allow derived metadata/config exclusions.
- Add bounded file locks, a 30-second stale refresh window, atomic publication and purge generation checks; never cache flushed partial responses, cookies or non-HTML response types.
- Preserve explicit theme/plugin asset versions. Use file timestamps for unversioned local theme assets without hashing or transient writes; expose fallback and image-priority settings.
- Combine image dimension/priority processing, skip file reads for complete dimensions, preserve explicit loading/priority/decoding and responsive attributes, and add HTML-optimizer integration filters.
- Scope the image workspace script to Images, avoid a lazy-media bootstrap when unused, prime attachment report caches and move log geolocation misses off the login/event write path.
- Bound existing security-event retention to 1,000-row batches with scheduled continuation; keep table-presence memoization separate by multisite table.
- Keep upload optimization and existing image delivery settings. No data migration, new indexes or production deployment. See PERFORMANCE_AUDIT.md for measurements, limitations and rollback.

= 2.7.24 =
**Frontend Rendering Compatibility**
- Reuse parsed Tool Kits options during a request; invalidate on option add/update/delete and keep multisite caches separate. Signature and site checks remain active.
- Add tk_page_cache_purge_for_meta_change so integrations can exclude derived caches and analytics counters while preserving invalidation for content changes.
- Add tk_assets_version_theme_assets so themes with release-versioned URLs can skip per-file hashing and transient queries.
- Respect explicit lazy image loading instead of promoting the first content images to eager loading.

= 2.7.23 =
**Duplicate Schema Shortcuts**
- Make the Duplicate Schema count open the URL report and Auto Fix controls in GEO Audit.
- Add a direct link to schema output settings and explain which Tool Kits generators Auto Fix disables.
- Disable Auto Fix when the saved entity report has no matching enabled Tool Kits SEO/Breadcrumb output, and submit fixes through a separate nonce-protected form.

= 2.7.22 =
**Editable Generated Catalog**
- Populate Custom catalog entries (JSON) with generated website and AI Radar entries, selecting manual mode so saved edits are published.
- Regenerate from current website data even when a custom catalog is active, and label the save action Save & Enable Catalog.

= 2.7.21 =
**Website and AI Radar Catalog Generation**
- Generate the current website profile and public content together with the AI platforms from the same registry used by AI Radar.
- Include saved per-platform crawler access eligibility for the current website, using unknown when no matching report exists. Do not claim indexing, citations or product pricing.
- Add Generate Website + AI Radar to enable automatic output while preserving custom entries for manual mode.

**ARD Discovery and JSON Routing**
- Serve an ARD manifest at /.well-known/ard.json and /.well-known/ai-catalog.json before routing, 404 redirects and HTML output buffers.
- Advertise both discovery URLs through HTML links and HTTP Link headers, preserving existing Link values.
- Keep the requested version/last_updated/catalog format at /ai-catalog.json. The separate ARD manifest declares the site name and no callable resources, since this generator does not implement agents or tools.

**Editable AI Catalog Format**
- Generate version 1.0.0 documents with last_updated and catalog, including id, name, provider, category, description, website, features, pricing, tags and status for every entry.
- Add a custom JSON catalog editor, full-document import, saved preview, and the supplied ChatGPT/Claude example alongside automatic website content.
- Validate entries before saving and update catalog dates when data changes.

**Indexing Timeout Recovery**
- Increase the page request timeout from 5 to 20 seconds within a shared 25-second live-check budget; reuse the source response for self-canonical fixes.
- Explain why Fix All is unavailable and add Retry Unverified for read-only rechecks after timeouts or incomplete verification.
- Keep unverified requests from being treated as resolved findings or edited without evidence, and hide the Stop button while no bulk operation is running.

**Grouped Indexing Results**
- Display indexing results in one table with checks grouped by URL, a shared header, and page actions alongside each URL.
- Preserve individual fixes, canonical selections, Fix All and live rechecks in the grouped table.

= 2.7.20 =
**Indexing Fix All**
- Add Fix All for editable indexing findings with sequential requests, progress, a stop control, and live verification after each change.
- Preserve preferred canonical inputs during result updates and require an explicit destination for conflicting canonicals.
- Add an option to include disabling Tool Kits redirects; keep source-managed issues available for manual review.
- Continue after per-URL failures and report saved changes, verified fixes, remaining findings and pending verifications separately.

= 2.7.19 =
**Indexing Checks and Fixes**
- Automatically discover and scan the current website's homepage, published public content, and active Tool Kits redirect sources in batches, without manual URL entry.
- Add per-URL live checks for noindex meta/headers, canonical declarations, Googlebot robots.txt access, and HTTP redirects in SEO > Indexing.
- Provide reviewed, removable public-page noindex/canonical overrides, exact virtual robots.txt allow rules, and disabling of matching Tool Kits redirects.
- Recheck after fixes, show source-level guidance for server/CDN/physical-file issues, preserve intentional exclusions, and distinguish live signals from Google's indexing classifications.

**AI Catalog Generator**
- Add an ai-catalog.json tab to GEO Setup with generate, view, and download controls.
- Serve a live JSON catalog of site details and public content, excluding drafts, private posts, attachments, and password-protected content.
- Support WordPress home URLs in subfolders and keep catalog output behind its opt-in setting and the license gate.

= 2.7.18 =
**Simpler SEO Checks and Scores**
- Simplify SEO Checks & Optimization into short rows with friendly labels, concise summaries, and expandable findings and recommendations.
- Show the existing overall Content Audit score with a progress bar in the validation modal and a score beside the audit checklist title.
- Add individual scores for checks supported by stored content evidence; use Pending for unverified live checks and N/A for checks that do not apply.
- Keep the existing overall audit calculation and warning penalties; explain scoring in a collapsed help section and direct Improve buttons to the relevant inputs.
- Ask users to rerun Content Audit for individual scores in legacy saved reports. Verify scoring, details, tabs, draft preservation, field focus, close controls and mobile layout.

= 2.7.17 =
**Global SEO Content and Linked Theme Defaults**
- Add a Global SEO Content tab for homepage title, default description, author, publisher, keywords, social image and service details.
- Display supported Theme Settings and Customizer values as linked, read-only fields with source links; read current values without copying them into Tool Kits settings.
- Provide editable fallbacks for fields the theme does not supply, reuse service details in GEO, and preserve page excerpts, authors and featured images.
- Add opt-in global metadata completion that fills only missing tags in the final HTML without replacing existing theme metadata or JSON-LD. Keep third-party SEO plugin ownership and public-page guards.
- Cover inherited settings, secure saving, source changes, page priority, duplicate prevention and frontend output in regression checks; verify tabs and forms at desktop/mobile sizes.

= 2.7.16 =
**Fresh Crawler Metadata Verification**
- Make both Preview Crawler Fetch and Scan Again replace saved reports with newly fetched responses instead of reusing old missing metadata findings.
- Rescan live crawler responses after saving or removing a missing metadata fallback; report actual output rather than treating saved form values as verified metadata.
- Request cache revalidation during crawler scans, display the last scan time, and mark legacy saved reports as requiring refresh.
- Add regression coverage for stale author/publisher reports, both scan buttons, per-crawler differences, fallback save/removal verification and upstream responses that remain incomplete.

= 2.7.15 =
**Complete Missing Metadata Form**
- Show all saved crawler findings and affected crawler names in Fix Missing Metadata, including fetch failures and invalid JSON-LD that need source review.
- Offer inputs for missing title, description, author and publisher, with canonical and generated JSON-LD details when absent.
- Save reviewed author/publisher values and use them in fallback metadata and JSON-LD; preserve stored values when submitting a partial form.
- Explain saved scan results and verification through Scan Again; allow removing a fallback without completing required fields.

= 2.7.14 =
**Admin Asset Cache Refresh**
- Preserve JavaScript and CSS version parameters in WordPress admin through both hardening filters, so plugin updates load current assets instead of stale schema-editor code.
- Keep existing public version-removal behavior.
- Add regression coverage for distinct admin cache URLs after updates, both version filters, and FAQ questions with unique IDs and people without IDs.

= 2.7.13 =
**Schema Entity Review and Type Inventory**
- Stop treating repeated schema types as duplicate warnings; FAQ questions/answers, list items, and distinct images, places, addresses, or people remain normal inventory counts.
- Mark repeated @id definitions and identical top-level nodes for source review, while excluding references and shared anonymous nested data.
- Use the same entity checks in live validation, schema reports, and the duplicate detector; keep type inventory badges neutral.
- Refresh legacy type-count reports before automatic fix decisions and prompt users to rerun older saved reports.
- Add regression checks for the reported counts, distinct identities, canonical key ordering, shared nested data, references, and red marking.

= 2.7.12 =
**Content SEO Validation Modal**
- Add Validate & Edit to each editable Content SEO Audit entry, opening the selected page in a responsive modal.
- Show current score, priority, word/link counts, issues, and all SEO checks & optimization findings with status badges and recommended actions.
- Validate saved content without writing changes or discarding unsaved inputs, using the audit rules and bounded cross-page duplicate comparison.
- Separate SEO checks and content improvements into accessible tabs, with field shortcuts, close controls, and Save & Refresh Audit.
- Add response guards, timeout/retry handling, and regression checks for validation consistency, access restrictions, drafts, and modal navigation.

= 2.7.11 =
**Schema Modal Response and Tab Fixes**
- Handle missing or incomplete live JSON-LD responses without JavaScript errors and keep Retry Live Check available.
- Give live inspection a dedicated AJAX action and uncached requests, with a fresh script URL for updated installations.
- Isolate the schema dialog from the GEO settings form and its tabs; stabilize modal height when switching panels.
- Add regression checks for incomplete responses, tab navigation, dedicated live routing, and access restrictions.

= 2.7.10 =
**SEO/GEO Modal Improvements**
- Organize schema validation, JSON editing, and missing schema inputs into accessible tabs, with responsive layouts and persistent modal headers and footers.
- Highlight repeated schema nodes and JSON lines in red; add draft node removal, undo, missing-property completion, and verified WebSite, Organization, and ImageObject inputs.
- Load custom JSON-LD independently from live inspection; add request timeouts, retry, session/server error handling, and cancellation when closing a loading dialog.
- Add cross close buttons to SEO/GEO modals and align FAQ GEO styling.
- Move the SEO/GEO panel to the main editor area, finish English audit labels, and correct the page selector used by the content modal.

= 2.7.9 =
**Content SEO and Schema Editors**
- Add Content SEO Audit Fix All for missing excerpts and attachment-based image alt restoration, with progress and refreshed audit results.
- Add a dashboard and page-editor modal for additional content, internal links, excerpts, focus keywords, client context, and project outcomes.
- Move Target Location from the sidebar into the content modal and use English text in the FAQ GEO popup.
- Add Validate & Edit to Duplicate Schema reports with live JSON-LD inspection, identity checks, and site-wide Tool Kits custom JSON-LD editing.
- Guard modal saves with permissions, nonces, input validation, and stale-edit detection.

= 2.7.8 =
**Dashboard SEO/GEO Scores and Emoji Fix**
- Add a WordPress dashboard widget showing the latest saved SEO and GEO audit scores, checked pages, audit timestamps, partial audit status, and links to audit details.
- Keep dashboard requests lightweight by reading saved reports without starting scans.
- Preserve the emoji SVG URL during fingerprint reduction so Twemoji flags use the correct assets/svg/ path.

= 2.7.7 =
**PHP 7.4 Compatibility**
- Support activation and operation on PHP 7.4 by replacing the remaining PHP 8-only syntax.
- Declare and enforce PHP 7.4 as the minimum version with a clear admin warning on older servers.

= 2.7.6 =
**GEO Audit Fix Verification**
- Replace stale Applied status with an immediate live re-scan after a database fix, updating issues, score, grade, and report totals from the rendered result.
- Add Bulk Fix All to apply every safe automatic GEO fix across the current report, purge caches once, and re-scan every affected URL.
- Treat LocalBusiness as a valid organization entity and require only universal entity identity fields instead of penalizing optional Organization properties.
- Add supplementary schema fixes when valid JSON-LD already exists but required WebSite, WebPage, entity, or freshness nodes are missing.
- Verify automatic fixes against rendered frontend HTML; preserve existing schema and prevent duplicate supplementary graphs on cached or repeated output.
- Run Bulk Fix All as a resumable one-URL-per-step AJAX queue with progress, frontend verification, external-cache guidance, a capped audit history, and per-URL or global rollback controls.
- Generate Article or Product fallback nodes for matching post types while accepting equivalent page-level schema types during validation.

= 2.7.5 =
**Crawler and AI Visibility Fixes**
- Add AI Search Radar with per-URL Entity Analysis, Content Readiness, E-E-A-T Signals, Tech Foundation scores, and prioritized strategic recommendations.
- Add AI Radar with a site-wide readiness score and eligibility summaries for Google AI, ChatGPT Search, Claude, Perplexity, and Common Crawl.
- Show a specific recommended solution beneath every issue in the GEO Audit results table, including previously saved reports.
- Add priority, score penalty, Needs Review labels, and one-click database-backed fixes for safe GEO Audit findings; persist an audit trail and output connected Organization, WebSite, and WebPage schema.
- Split GEO into dedicated GEO Setup and GEO Audit & Fixes admin menus, with scan and fix actions returning to the audit workspace.
- Detect missing title, meta description, author, publisher, canonical URL, H1, and JSON-LD in Crawler Preview and AI Visibility reports; add a missing fallback H1 to HTML source with the hidden attribute so it is not visually displayed.
- Output author and publisher meta tags from the post author and configured organization/site identity, and include them in reviewed per-URL fixes when absent.
- Add reviewed per-URL fallback fixes that fill only missing metadata without replacing existing theme or SEO-plugin output.
- Add Scan Again and Remove URL Fix controls, cache invalidation, same-site URL validation, nonce and capability checks, and protection for private, preview, password-protected, and non-HTML responses.
- Stop spoofing crawler identities from the site server, which caused false 502/403 results when CDNs verified crawler IP ranges; report eligibility from robots.txt and normal page fetchability instead.
- Apply the same eligibility model to AI Crawler Accessibility Review, remove contradictory per-agent fetch issues, and make Run AI Access Review replace stale saved evidence.
- Guard the deferred Google Analytics loader globally and remove interaction listeners and fallback timers after the first load, preventing duplicate initialization during partial or repeated head renders.
- Remove repeated frontend bootstrap work by versioning database-table installation, skipping completed option upgrades, and applying root server rules only when their generated configuration changes.
- Normalize malformed jsDelivr Twemoji base URLs from `/assets/` to `/assets/svg/`, while preserving valid or disabled emoji providers.
- Show targeted recommendations for robots meta, X-Robots-Tag, robots.txt, verified-bot/CDN checks, HTTP failures, and invalid existing JSON-LD.
- Add regression coverage for escaping, duplicate prevention, idempotence, authorization, URL scope, removal, response guards, and fresh scans.

= 2.7.4 =
**CSP Inline Compatibility Fix**
- Fix inline scripts and styles being blocked immediately after activation by removing conflicting CSP nonces from Lite and Balanced policies.
- Keep inline styles compatible in Hardened mode while retaining nonce-based script protection; preserve Strict mode nonce requirements.
- Generate CSP nonces only for Hardened and Strict modes.
- Add regression coverage for all four CSP modes and disabled security headers.
- Clear page/CDN caches after updating to remove cached CSP headers and markup.

= 2.7.3 =
**FAQ Locale Controls and GEO Overview Polish**
- Add Remove Locale controls to the GEO FAQPage editor and per-post FAQ dialog, with confirmation and default-locale protection.
- Order existing FAQ locale tabs using the configured Polylang or WPML bilingual language order while keeping manual locales afterward.
- Keep unconfigured bilingual locales hidden until they are added explicitly.
- Rebuild GEO overview metrics as a consistent responsive status grid with clearer success, warning, error, and inactive states.

= 2.7.2 =
**GEO FAQ Import and Reporting Improvements**
- Use the WordPress default locale as the initial FAQ language and add other locales only when requested.
- Add target-locale selection and merge, append, or locale-replace modes when importing FAQPage JSON-LD.
- Update answers for matching locale and question pairs while preserving and adding previously unseen questions.
- Retry Prompt Preview requests for the same URL, use a 20-second timeout, and distinguish fetch failures from missing metadata.
- Clarify duplicate schema types that remain outside the automatic Tool Kits SEO/Breadcrumb fix.
- Add GEO Output, FAQ locale, audit score, and duplicate-schema summary widgets to the GEO overview.

= 2.7.1 =
**Database Maintenance and WP-Cron Monitoring**
- Limit post revisions to five by default while respecting an explicit `WP_POST_REVISIONS` value.
- Track scheduled WP-Cron duration and memory growth, then report heavy or overdue hooks to NexaMonitor.
- Detect unused ACF postmeta and options while ACF is active by validating registered field keys.
- Before removing inactive ACF data, scan active theme/plugin source, field groups, local JSON, blocks, and shortcodes; block cleanup if usage is found or the scan is incomplete.
- Report revision and ACF cleanup results through the NexaMonitor heartbeat while preserving SEO/GEO, operations, and delivery summaries.

= 2.7.0 =
**Operations and Delivery Health**
- Add cached WP-Cron and background queue diagnostics with safe schedule repair controls.
- Add manual SPF, DKIM, DMARC, and MX checks for the configured sender domain.
- Include cached operations and email-delivery summaries in NexaMonitor heartbeat payloads.
- Add hierarchy-aware BreadcrumbList schema with duplicate-safe independent controls.

= 2.6.0 =
**Lightweight SEO/GEO Delivery**
- Add background IndexNow delivery with a bounded queue and no remote requests during frontend page loads.
- Add schema mapping by public post type so pages no longer default to Article markup.
- Include cached SEO/GEO health summaries in NexaMonitor heartbeat payloads without running audits during heartbeat.

= 2.5.76 =
**Schema Duplicate Auto Fix Refresh**
- Force a fresh duplicate-schema scan after Auto Fix instead of reusing the saved report.
- Clear frontend caches before verification so disabled Tool Kits schema is no longer read from stale HTML.
- Make the manual duplicate detector always perform a new scan.

= 2.5.75 =
**Google AI Overviews Clarity in GEO**
- Add `Googlebot` to the AI crawler accessibility review, since AI Overviews and AI Mode are grounded from the regular Google Search index and have no dedicated crawler.
- Flag a blocked `Googlebot` as an issue so the crawler that actually gates AI Overviews eligibility is not overlooked.
- Correct the `Google-Extended` expectation: blocking it limits Gemini and Vertex AI training and grounding only, and does not remove the site from AI Overviews.
- Explain the real opt-out paths in the AI Access panel, linking Search Console > Settings > Search generative AI and noting the `nosnippet` / `max-snippet` trade-off.

= 2.5.74 =
**SEO Optimization Tabs**
- Organize the SEO Optimization page into Settings, Redirects, Canonical, Indexing, Broken Links, and Content Audit tabs, matching other Tool Kits screens.
- Return to the originating tab after saving settings, managing redirects or indexing items, and running or clearing audits.
- Show third-party and theme-managed SEO warnings above the tabs and remove the duplicated page title.

= 2.5.73 =
**Captcha Shortcode Modes**
- Add robot and classic captcha mode parameters to the `[toolkits_captcha]` shortcode and CF7 tag, including the `clasic` compatibility spelling.
- Preserve the selected captcha mode when refreshing and validating each challenge.
- Keep the first hide-login page visit informational and only apply CAPTCHA/error obfuscation to actual login submissions.
- Show CAPTCHA instructions and validation messages in Indonesian or English based on the active WordPress locale.
- Add an optional Duplicate Page/Post row action under General Settings, creating editable drafts with taxonomy and custom-field data preserved.
- Preserve the source language when duplicating Polylang or WPML content without copying its existing translation-group relationship.
- Import FAQPage JSON-LD in replace or append mode and assign each question to its declared locale, with the WordPress locale as fallback.
- Submit generated sitemaps to Google Search Console and Bing Webmaster Tools using stored OAuth access tokens, with status tracking.

= 2.5.72 =
**Mobile FAQ Typography**
- Set FAQ question text to 18px and answer paragraphs to 14px on viewports up to 767px.
- Preserve existing desktop typography.

= 2.5.71 =
**On-Demand GEO Result Reuse**
- Reuse saved URL audit results, including failures, unless Retry Failed is explicitly requested.
- Preserve existing results across all batch modes and reuse saved GEO review/preview reports.
- Add Clear All Saved GEO Results for an explicit fresh review.
- Limit preloader request duration to a twelve-second budget, stop on the first failure and apply a five-minute cooldown.

= 2.5.70 =
**Preserve Page Cache During Audits**
- Avoid full page-cache purges when only admin GEO/SEO/authority reports change in tk_options.
- Continue invalidating page cache for real settings and FAQ changes, including mixed report/settings updates.
- Add regression coverage for report updates, report removals and content changes.

= 2.5.69 =
**Lazy Media Reliability and Development Cleanup**
- Observe rendered video/picture containers instead of non-rendered source elements and restore child sources before loading video.
- Initialize lazy media after DOM readiness, prevent duplicate initialization, and observe dynamically inserted media.
- Preserve explicit eager/high-priority images and eager iframes without disabling below-fold lazy loading.
- Consolidate standalone regression tests into one runner and historical release notes into RELEASE.md.

= 2.5.68 =
**GEO Audit Cache-Safe Refresh**
- Keep a dedicated build parameter on the audit script when Ghost Mode strips version strings.
- Navigate to a fresh report URL after completion and retain the GEO Audit tab.

= 2.5.67 =
**GEO Audit Report Refresh**
- Automatically reload the page after the audit batch completes to display saved results.
- Preserve the original cURL timeout details for server connectivity diagnosis.
- Normalize the displayed timeout to the actual request limit.

= 2.5.66 =
**GEO Report Button Feedback**
- Initialize batch controls after the page DOM is ready.
- Display audit progress, selection warnings and request errors directly beside report actions.
- Add UI regression tests for report buttons and AJAX execution.

= 2.5.65 =
**GEO Report Bulk Retry**
- Add per-URL checkboxes and select-all controls to the GEO Audit report table.
- Add Run Selected and Retry Failed actions for existing report URLs.
- Merge retried results by URL while preserving successful results for other pages.
- Restrict retries to eligible public targets and add regression checks for failure selection and result preservation.

= 2.5.64 =
**Bulk GEO Audit**
- Add Run All and Run Selected actions with public URL checkboxes, progress, per-URL results, and a Stop control.
- Process one URL per AJAX request with a full 20-second timeout and continue after individual connection failures.
- Save results incrementally in the GEO Audit report and restrict audit sessions to the authenticated user.
- Add regression checks for target selection, full timeouts, failure continuation, and saved progress.

= 2.5.63 =
**GEO Audit Timeout Handling**
- Increase the GEO Audit per-URL timeout to 20 seconds within a 25-second request-loop budget.
- Stop the audit on connection failures and show an incomplete-audit notice when targets remain unchecked.
- Mark connection failures as unverified instead of grade F and exclude unverified pages from average scores.
- Add regression checks for timeout configuration, early stopping, and score exclusion.

= 2.5.62 =
**Plugins-Page GitHub Update Checks**
- Limit remote GitHub update checks to the Installed Plugins page and authenticated manual checks.
- Preserve stored update offers without remote checks on frontend, cron, AJAX, or other admin pages.
- Retain the one-hour release cache and add a five-minute retry cooldown to reduce repeated failed requests.
- Add regression checks for request scope, stored offers, and retry cooldown behavior.

= 2.5.61 =
**CPU Workload Optimizations and Authority Timeout**
- Cache theme asset content hashes for 60 seconds using file metadata keys to avoid repeated full-file hashing.
- Limit editor SEO scoring to the current entry and retain cross-page duplicate checks in full Content Audit.
- Reduce realtime monitoring polling frequency to 15 seconds and cache error-rate readings for 30 seconds.
- Consolidate automatic page cache purges into one shutdown action per request and exclude internal audit metadata and editor locks.
- Add a configurable External Authority timeout of 5-30 seconds with a 20-second default and clearer timeout results.
- Add regression checks for hash caching, editor query scope, error-rate caching, and deferred cache invalidation.

= 2.5.60 =
**FAQ Language Tab Empty State Fix**
- Show an initial question/answer row when selecting an empty language tab in the global FAQ editor or per-content popup.
- Automatically assign the selected language to the new row and ignore completely empty popup rows when applying changes.

= 2.5.59 =
**Global FAQ Language Tabs**
- Group the GEO settings FAQPage editor into ID, EN, Default, and additional language tabs.
- Assign newly added questions to the selected language and retain all groups when saving.
- Preserve existing untagged FAQs under Default and add language code validation.

= 2.5.58 =
**FAQ Popup Language Tabs**
- Group per-content FAQ popup entries into ID, EN, and additional language tabs.
- Add language groups using validated language codes and assign new FAQ rows to the active tab.
- Preserve untagged entries in a Default tab and retain the 50-entry total limit.
- Support arrow-key tab navigation and reveal the relevant language group when validation fails.

= 2.5.57 =
**Multilingual FAQ Entries**
- Add language code inputs to global FAQ rows and per-content FAQ popups.
- Filter FAQ shortcode and schema entries by page language using existing Polylang/WPML language detection, with site language as fallback.
- Keep entries without language codes available in all languages and retain the 50-row total limit.
- Normalize language tags, validate popup language inputs, and add language-selection regression checks.

= 2.5.56 =
**llms.txt Markdown Links**
- Generate Markdown links for site, sitemap, important URLs, and curated content instead of plain URLs.
- Include the homepage in the important URL list even when no other review URLs are available.
- Escape Markdown link labels and URL parentheses to preserve valid link syntax.

= 2.5.55 =
**External Authority Source Checks**
- Add an External Authority menu to manage a brand name and up to 50 external source URLs.
- Check each saved URL for HTTP availability, brand mentions, and links to the website domain, including link rel attributes.
- Store per-source evidence and check timestamps; inaccessible or unsupported sources remain unverified.
- Use nonce-protected actions, feature access checks, and safe HTTP requests; reject same-site source URLs.
- Add regression checks for source origins, mention matching, domain links, and false positives.

= 2.5.54 =
**Share Description Shortcode Fix**
- Strip registered shortcodes from excerpts and content before generating Tool Kits meta descriptions and Open Graph descriptions.
- Retain the site description fallback when removing shortcodes leaves no readable text.
- Add regression checks for shortcode-free content, excerpt, and fallback descriptions.

= 2.5.53 =
**Global FAQ Add Question Fix**
- Align the global FAQ Add Question button with the 50-row storage limit.
- Disable the button at the limit, enable it again after removing a row, and focus newly added questions.

= 2.5.52 =
**FAQ Accordion and Increased Limit**
- Increase local and global FAQ storage limits to 50 and update the per-content popup limit.
- Render the FAQ shortcode as a native details/summary accordion with collapsed answers, toggle indicators, and keyboard focus styling.
- Remove the shortcode H2 title while retaining FAQ structured data attributes.
- Add regression checks for FAQ counts above 20 and the 50-item storage limit.

= 2.5.51 =
**SEO / GEO Content Type Selection**
- Add content type checkboxes in SEO settings for pages, posts, and registered custom post types with editor interfaces.
- Exclude section-only and non-public types by default while allowing explicit selection.
- Apply selected types to editor panels, FAQ editor assets, per-content controls, and content audits.
- Preserve existing per-content data when a type is disabled and reject public audit requests for excluded types.

= 2.5.50 =
**Per-Page FAQ Editor and Content Scores**
- Add a GEO FAQ popup with dynamic question/answer rows, add/remove controls, validation, and apply/cancel actions for pages, posts, and public custom post types.
- Save local FAQ items per content entry and use them for FAQ schema and shortcode output, respecting the GEO toggle.
- Display saved-content SEO scores and findings in the editor, including draft content.
- Add an on-demand public-page audit with a separate rendered SEO score, HTML findings, text samples, and content-change notices.
- Add regression checks for FAQ persistence, nonce and edit permissions, and rendered HTML parsing.

= 2.5.49 =
**Theme Asset Version Hardening Compatibility**
- Add theme CSS/JS content hashes after Ghost Mode removes platform version strings so automatic cache invalidation remains active.

= 2.5.48 =
**Per-Content SEO and GEO Toggles**
- Add separate SEO and GEO on/off controls for pages, posts, and public custom post types in the Tool Kits SEO / GEO editor panel.
- Apply per-content controls to Tool Kits SEO metadata and GEO schema output while retaining global settings and existing SEO conflict protection.
- Keep existing content enabled by default and preserve archive behavior; disabling output does not add noindex or change third-party SEO output.

= 2.5.47 =
**Automatic Asset Versions and Expanded SEO Audit**
- Version local admin CSS and JavaScript automatically using file modification times.
- Version enqueued theme CSS and JavaScript using content hashes so updated assets receive new URLs after deployment.
- Expand Content Audit with ten SEO categories, per-page findings, optimization recommendations, and review links.
- Add focus keyword and Jakarta/Singapore target location fields to the content editor.
- Detect exact duplicate stored content and potential placeholder wording within the latest 200 published entries; mark rendered-page checks for live review.

= 2.5.46 =
**Health Monitor Asset Cache Fix**
- Rename the Monitoring controller and shared admin stylesheet so browser, proxy, and CDN caches cannot combine the new canvas markup with the legacy SVG renderer.
- Use new WordPress asset handles and retain file-versioned Monitoring JavaScript loading.
- Remove ToolKits diagnostic messages from production browser consoles.
- Add browser regression coverage for current asset URLs and a clean ToolKits console.

= 2.5.45 =
**Chart.js Health Monitor**
- Replace the custom SVG chart renderer with locally bundled Chart.js 4.5.1 line charts.
- Add responsive canvas rendering, automatic high-DPI scaling, tooltips, stable axes, and native chart animations.
- Keep CPU and memory data in a 30-sample rolling window with unused startup slots left empty.
- Load Chart.js only on the Monitoring page and retain loading, retry, visibility-aware polling, and tab persistence.

= 2.5.44 =
**Page Heading Card Fix**
- Add the tk-card class directly to the shared tk-hero tk-page-heading component.
- Strengthen the white background, border, radius, and shadow rules so legacy hero styles cannot hide the card surface.

= 2.5.43 =
**Real-Time Chart Layout Fix**
- Rebuild the CPU and memory chart layout with stable card dimensions, aligned axes, compact legends, and matching desktop heights.
- Keep early samples anchored to the right side of the 30-sample rolling window so startup data no longer stretches across the full chart.
- Use five metric columns on wide screens and a compact two-column layout on mobile, with the final metric spanning the row.
- Prevent chart, label, and marker clipping at narrow WordPress admin widths.

= 2.5.42 =
**Monitoring Load Performance and Header Cards**
- Restore tk-hero tk-page-heading as a bordered card with responsive spacing.
- Respect the existing license validation cache during menu rendering; preserve signature checks and explicit activation validation.
- Move page-triggered file integrity alerts to WP-Cron and omit unused plugin directory scans from chart requests.
- Cache CPU capacity detection and add chart loading, unavailable, timeout, and retry states.
- Prevent overlapping polling, cancel requests on hidden pages or inactive tabs, and retain the selected Monitoring tab.
- Show the first sample immediately, animate chart updates with reduced-motion support, and align chart scales on mobile and desktop.

= 2.5.41 =
**Admin UI and Image Optimizer Workspace**
- Refresh Tool Kits page headers, navigation, buttons, form controls, tables, and overview scores with a restrained responsive layout.
- Organize Image Optimizer into Settings, Media Library, Compression Report, and Maintenance tabs with keyboard navigation and tab persistence.
- Add aligned toggle settings, synchronized quality controls, Hi-Res resize states, report summaries, image thumbnails, and empty states.
- Improve processing overlay accessibility and allow interrupted optimization to resume from the last completed batch.

= 2.5.40 =
**Hi-Res Image Optimization and Validation**
- Add Hi-Res mode: preserve original pixel dimensions, ignore legacy resize limits, and apply a minimum JPEG quality of 95.
- Encode from original uploads in one pass, preserve ICC profiles, apply DPI before encoding, and reject larger or invalid results.
- Validate JPEG quality and lossless PNG/WebP pixel fidelity with Imagick; preserve source files when validation cannot pass.
- Serve only validated generated copies with source fallback and cache revisions. Frontend requests no longer encode images.
- Fix full-resolution and lazy-load source selection, legacy thumbnail WebP resolution, and single-candidate srcset widths.
- Restrict local image paths to uploads, retain original files, and safely remove obsolete thumbnail derivatives and their reports.
- Prevent concurrent background workers, reduce batch size, respect queue stop/restart, and fix Auto WebP metadata filter arguments.

= 2.5.39 =
**Performance, GEO / AI Visibility, and Monitoring**
- Add AI Visibility Score per URL with crawler visibility, robots access, metadata, and JSON-LD checks.
- Add llms.txt section builder, prompt preview, and schema validation report per post.
- Add safe image optimizer maintenance cleanup for stale `-tkopt` derivatives.
- Add Monitoring summary cards for Performance & Images, GEO / AI Visibility, and system health.

= 2.5.38 =
**OTP Hide Login Compatibility**
- Ensure OTP challenge URLs explicitly use the custom Hide Login slug when Hide Login is enabled.
- Keep OTP verification routes compatible with hidden login URLs instead of direct `wp-login.php` links.

= 2.5.37 =
**OTP Login**
- Add Security > OTP Login with email-based one-time codes after valid username/password authentication.
- Support protected roles, expiry, max attempts, resend cooldown, optional trusted devices, editable email templates, and OTP audit logs.
- Add emergency bypass support with `TOOLKITS_DISABLE_OTP`.

= 2.5.36 =
**Image Optimizer Original URL Rewrite**
- Resolve frontend thumbnail URLs like `-768x549` back to their full-size original before generating optimized frontend URLs when original-only srcset is enabled.
- Clean up unused optimized thumbnail derivatives across image extensions, including stale `-tkopt.webp` files.

= 2.5.35 =
**Image Optimizer Derivative Cleanup**
- When original-only frontend srcset is enabled, regenerate only the full-size optimized copy.
- Delete old optimized `-tkopt` files for unused intermediate thumbnail sizes during image regeneration.

= 2.5.34 =
**Image Optimizer Srcset & Quality**
- Add an original-only frontend srcset option so browsers use the full-size image candidate instead of many generated thumbnail sizes.
- Raise the image optimizer quality preset to 92 and WebP quality fallback to 90 to reduce visible compression artifacts.
- Migrate existing installs using previous default quality values to the sharper preset.

= 2.5.33 =
**Admin Card Spacing**
- Remove the global adjacent card top margin so card spacing is controlled by each page layout.

= 2.5.32 =
**Overview Score Card Alignment**
- Match SEO and GEO score card heights on the Welcome overview page.
- Keep score cards stretched evenly across the grid for a cleaner layout.

= 2.5.31 =
**Overview Score Card Styling**
- Render SEO and GEO overview score widgets as Tool Kits cards with admin CSS fallback styling.
- Improve cache busting for the updated overview score widget layout.

= 2.5.30 =
**Admin Tab Persistence**
- Keep the current Tool Kits tab active after saving settings, running actions, or page refreshes.
- Restore tab state per admin page using browser session storage with hash links still taking priority.

= 2.5.29 =
**Overview SEO & GEO Scores**
- Add SEO Score and GEO Score widgets to the Welcome to Tool Kits overview.
- Add sidebar SEO & GEO audit checklist with links to the relevant configuration sections.
- Calculate overview SEO/GEO scores from configured Tool Kits options and stored crawler review results.

= 2.5.28 =
**Image Optimizer No-Resize Default**
- Change image optimization defaults to TinyJPG-like compression without resizing pixel dimensions.
- Keep max width and max height disabled by default; existing installs using the old 2560px defaults are migrated to no-resize.
- Preserve optional resize caps for users who intentionally want oversized images resized.

= 2.5.27 =
**Image Optimizer Sharpness**
- Raise the default image compression quality from 78 to 86 for sharper frontend optimized assets.
- Add a Preserve Sharpness after resize option using Imagick unsharp masking when resized images are post-processed.
- Migrate installs still using the previous default quality to the sharper quality preset.

= 2.5.26 =
**Image Optimizer Processing Overlay**
- Add a processing overlay while existing media library image optimization batches are running.
- Show live batch progress text inside the overlay and hide it automatically when processing completes or fails.

= 2.5.25 =
**GEO Report Export & Select2**
- Add horizontal scrolling to Crawler Preview and AI crawler review report tables.
- Add print-to-PDF export actions for Crawler Preview and AI Crawler Accessibility Review reports.
- Enhance ItemList post selection with Select2 multiselect on the GEO admin page.

= 2.5.24 =
**GEO UI Improvements**
- Split GEO settings into feature tabs for output, Custom JSON-LD, FAQPage, ItemList, llms.txt, duplicate detector, crawler preview, AI access review, and preview.
- Add a Custom JSON-LD draft generator button for editable WebSite and Organization schema.
- Add FAQPage question rows with add and remove controls.
- Update Crawler Preview to test all known AI crawler user agents and list which ones can visibly fetch the page.

= 2.5.23 =
**Updater Session Fix**
- Stop forcing logout after every Tool Kits plugin update.
- Invalidate sessions only when Hide Login enabled state or custom slug changes.
- Make successful updater completion notices one-time by clearing completed status before rendering and avoiding persistent completed status storage.

= 2.5.22 =
**GEO & Image Optimization**
- Add GEO admin menu for custom JSON-LD, FAQPage structured content, ItemList generation, and editable virtual llms.txt output.
- Add AI crawler accessibility review, crawler fetch checklist, crawler preview, and schema duplicate detector.
- Add safe image optimizer derivatives with `-tkopt` filenames, frontend fallback to originals, DPI metadata normalization, metadata stripping, and dimension caps.
- Add compression report and WP-Cron background queue for large media library optimization.

= 2.5.21 =
**GEO Security Events**
- Validate GEO lookup flow for security alerts and dashboard country reporting.
- Resolve missing security event locations automatically when an event has a public IP.
- Add lightweight maintenance backfill for older security events with missing location/country data.

= 2.5.20 =
**Malware Scanner**
- Skip hidden iframe signature matching inside theme files to reduce false positives from legitimate theme embeds.
- Skip SVG files inside themes from malware scanning when SVG is included through scanner extension filters.
- Keep executable upload, encoded execution, request execution, web-shell, and obfuscation signatures active for theme PHP/JS/HTML files.

= 2.5.19 =
**Malware Scanner**
- Store line number, reason, and a short code snippet for each matched malware signature.
- Include findings, reasons, and code snippets in scheduled malware alert emails.
- Show evidence details in the Malware Scanner report table.

= 2.5.18 =
**Vulnerability Scanner**
- Add Vulnerability Scanner under Tool Kits Security.
- Scan WordPress core, plugins, and themes using WordPress update metadata.
- Flag inactive plugins and themes for removal review.
- Flag HTTPS configuration risk when WordPress does not detect SSL.

**Brute Force Protection**
- Add dedicated Brute Force Protection menu entry.
- Reuse the existing login protection engine for IP throttling, progressive lockout, attacker username blocking, origin guard, honey traps, scanner traps, and unblock workflows.

= 2.5.17 =
**Incident Response**
- Add Incident Response workflow under Tool Kits Security.
- Add Investigation and Malware Removal checklist with case status, notes, removal log, and investigation snapshot.
- Add Post-incident Blocklist Removal tracking with external vendor review links.
- Add Post-incident Search Engine Security Cleanup tracking for spam URL cleanup, sitemap/indexing repair, Search Console/Bing review, and recrawl follow-up.
- Add exportable plain-text incident response report.

= 2.5.16 =
**HTTP Authentication**
- Treat the active Hide Login custom slug as an admin/login request for HTTP Authentication scope matching.
- Ensure HTTP Authentication appears on the custom Hide Login URL when the scope is set to `Admin and login only`.

= 2.5.15 =
**Update Security**
- Force all administrators and users to re-login after Tool Kits is updated to a newer version.
- Invalidate all WordPress session tokens on plugin version upgrade and clear the current auth cookie during the update request.

= 2.5.14 =
**Hide Login**
- Rewrite WordPress core `wp-login.php` form/action URLs to the configured custom login slug.
- Keep the login honey trap from blocking the active custom login slug, even when the slug matches a configured trap path.
- Direct `/wp-login.php` hits continue to be blocked and redirected to the homepage.

= 2.5.13 =
**Login Protection**
- Add generic login error obfuscation to reduce username discovery.
- Add common attacker username protection for non-existing usernames such as admin, administrator, root, test, demo, and wpadmin.
- Add same-site Origin/Referer guard for login POST requests.
- Add configurable 404 scanner trap for sensitive probe paths such as .env, wp-config backups, debug logs, adminer, phpinfo, and backup dumps.
- Add Rate Limit dashboard controls for login shield and scanner trap settings.

= 2.5.12 =
**Security Dashboard**
- Count active Rate Limit blocked IPs and Firewall IP/CIDR blocklist rules in the Firewall Summary Blocklist column.
- Add a dashboard note clarifying that Blocklist includes currently blocked IP/rule entries.

= 2.5.11 =
**Login Protection**
- Add login honey trap paths for common bot targets when Hide Login is enabled.
- Redirect honey trap hits to the homepage and temporarily lock the source IP.
- Add progressive lockout steps for repeated login abuse.
- Add Rate Limit settings for progressive lockout and honey trap path configuration.

= 2.5.10 =
**Hide Login**
- Redirect direct `/wp-login.php` hits to the homepage when Hide Login is enabled.
- Continue recording blocked direct login hits as `brute_force` security events.

= 2.5.9 =
**Hide Login**
- Block direct `/wp-login.php` requests when Hide Login is enabled instead of allowing POST login attempts through the default endpoint.
- Keep custom login slug flow working for login, logout, lost password, and register URLs.
- Record blocked direct login hits as `brute_force` security events with reason `direct_wp_login_blocked`.

= 2.5.8 =
**Stealth Hardening**
- Add WordPress fingerprint reduction for public head tags, REST discovery headers, feed links, emoji traces, and author redirect signals.
- Enable safer stealth defaults through Auto Hardening for existing sites.
- Expand unwanted file blocking and server rule snippets for common WordPress/dev files such as readme.html, license.txt, wp-config-sample.php, composer files, and package manifests.
- Include fingerprint reduction in hardening score, active protections, recommendations, and security tamper checks.

= 2.5.7 =
**Security Dashboard**
- Add a Wordfence-style dashboard widget with attacks blocked charts, firewall summary, top countries, and top blocked IPs.
- Add drilldown links from country and IP summaries to a persistent Attack Details page.
- Add persistent `tk_security_events` storage for blocked request metrics with indexes for event, category, IP, and country queries.
- Add one-time backfill from legacy login and firewall logs into persistent security events.
- Add configurable retention cleanup for security events with daily maintenance and a manual Run Maintenance action.

**Login Protection**
- Add failed-login reason tracking and show the reason in login activity details.
- Record failed logins, firewall blocks, WAF blocks, and auto-block actions as security events.
- Add configurable auto-block rules for repeated failed logins and bot-like login user agents.

**Role Management**
- Generate custom role slugs automatically from the display name.
- Keep custom role slugs immutable after creation while showing a live slug preview during role creation.

= 2.5.6 =
**Cache**
- Add dashboard cache status widget with cached file count, cache size, and one-click page cache purge.
- Detect server/CDN cache layers from response headers and known WordPress cache integrations.
- Add server cache debug headers and refresh detection action to the Cache Status page.
- Purge supported plugin/server cache layers when clearing Tool Kits page cache.
- Auto-purge page cache on content, meta, term, menu, customizer, theme, and relevant option changes.
- Add optional auto-preload after purge for homepage and configured critical URLs.

= 2.3.9 =
**Compatibility**
- Bypass Tool Kits request-level security modules for WordPress AJAX requests so frontend `admin-ajax.php` handlers are not blocked by Tool Kits.

= 2.3.8 =
**Database Tools**
- Prevent search/replace from mutating user email fields and common email option values.
- Keep normal URL/content replacements active for fields such as post content, home, and siteurl.

**Cache**
- Skip page cache generation for dynamic requests such as sessions, carts, checkout, account pages, search, REST/API URLs, and private/no-cache responses.
- Prevent fragment cache helpers from creating cache entries when Page Cache is disabled.
- Clarify cache status messaging for static anonymous page caching.

= 2.3.7 =
**Release**
- Sync plugin metadata for the 2.3.7 package.

= 2.3.6 =
**Access Control**
- Enforce Role Management menu restrictions on direct admin URL access.
- Add Hide Tool Kits Menu control to the Tool Kits Access page.

= 2.3.5 =
**GitHub Updater**
- Align the update/install flow with Custom Fields Framework Pro.
- Let WordPress handle package downloads and normalize the extracted plugin root during installation.
- Rebuild release packaging from the plugin directory and exclude development metadata from the ZIP.

= 2.3.4 =
**GitHub Updater**
- Validate downloaded release ZIP structure before WordPress starts installation.
- Require the update package to contain the `tool-kits/tool-kits.php` plugin root.
- Force plugin update cleanup options so stale extracted folders do not block installation.
- Surface package validation problems through the Tool Kits updater status instead of only showing the generic WordPress install failure.

= 2.3.3 =
**Role Management**
- Show custom post types in the capability builder.
- Add explicit CRUD-oriented labels for post type capabilities.
- Keep shared WordPress primitive capabilities visible per post type while saving the correct underlying capability.

**Release Packaging**
- Rebuild the ZIP builder around `git archive` and `.gitattributes` export rules.
- Include current working tree changes in the release package through a temporary Git index.
- Exclude development files such as scripts, README, roadmap, Git metadata, and macOS metadata from the release archive.

= 2.3.2 =
**License-Free Database Module**
- Allow the complete Database page and all database actions without license activation or a Collector Token.
- Keep Tool Kits role/IP access controls, nonces, and the settings lock enforced.

**Firewall and Malware Scanner**
- Add a Firewall control page for payload WAF, IP/CIDR allow/block rules, blocked user agents, and recent event logging.
- Add a bounded, read-only Malware Scanner for suspicious executable uploads, encoded execution, obfuscation, and known web-shell markers.
- Keep scan results review-only to avoid destructive false-positive cleanup.

**Upload Limits**
- Add separate maximum sizes for documents/PDF files and videos.
- Detect image, document, and video uploads by extension and MIME family.
- Keep category limits capped by the PHP/web-server upload maximum.

**Role Management**
- Add custom WordPress roles based on an existing non-administrator role.
- Add grouped capability controls for content, custom post types, media, comments, users, appearance, plugins, settings, and third-party modules.
- Support independent create, edit, publish, read, and delete permissions where WordPress exposes primitive capabilities.
- Configure the visible dashboard sidebar menus for each Tool Kits-managed role.
- Prevent deletion while users are still assigned to a managed role.

**Gmail OAuth SMTP**
- Replace Gmail app-password authentication with Google OAuth 2.0 authorization.
- Add Google Client ID/Secret settings, an Authorized Redirect URI, and connect/disconnect actions.
- Send Gmail SMTP through XOAUTH2 and refresh expired access tokens automatically.
- Add Microsoft Entra ID OAuth authorization, tenant/mailbox settings, and automatic token refresh for Microsoft 365 SMTP.
- Keep a dedicated username/password setup for custom SMTP providers.

= 2.3.1 =
**License / Collector Fixes**
- Fix derived license endpoint so collector URL `/api/toolkits/heartbeat` resolves to `/api/toolkits/license`.
- Add fallback signed requests for legacy collector tokens and license endpoint variants.
- Add safe license diagnostics for heartbeat URL, license URL, and collector token fingerprint.
- Prevent empty license notes from being sent as `null` to NexaMonitor.

= 2.3.0 =
**System Monitoring — Real-Time Health Monitor Enhancements**
- Add CPU Load (1m) metric card with live progress bar and color-coded indicator (green / yellow / red).
- Add CPU Load History line chart with animated SVG — zone bands, gradient area fill, moving dot, and dynamic Y-axis labels that auto-scale.
- Add chart legend showing Normal (< 2.0), Moderate (2–4), and High (> 4.0) zones.
- Refactor `monitoring-tabs.js` into a dedicated `drawCpuChart()` helper for clean separation of chart rendering logic.
- Memory progress bar now animates smoothly with CSS transition on value change.
- Add Page Load Time metric populated via browser Performance API (client-side).
- Add analysis layer to identify whether slowness originates from the server (high CPU/memory) or website code (slow AJAX RTT).

**Monitoring Page — UI / UX Improvements**
- Move "Send Heartbeat Now" button into the hero section (`tk-hero-content`) for better visibility as a primary action.
- Refactor `tk_render_page_hero()` to accept a 4th `$action_html` parameter for hero-level call-to-action injection.
- Add Heartbeat/Collector status indicator (Online / Offline / Not Connected) to the global `tk-header-branding` bar.

**Heartbeat — Configuration Simplification**
- Simplify `tk_heartbeat_collector_url()`: now returns `TK_HEARTBEAT_URL` constant directly if defined, with a hardcoded fallback to `https://nexamonitor.theteamtheteam.com/api/toolkits/heartbeat`.
- Remove legacy multi-step URL derivation from license server URL, reducing potential points of failure.

**Asset Optimization — Critical CSS Generator**
- Change Critical CSS generation strategy to only read the **newest modified** stylesheet (by `filemtime`) from the homepage `<head>`, instead of concatenating all stylesheets.
- Ensures generated Critical CSS always reflects the most recent compiled theme file.
- Update UI description to accurately reflect the new behavior.

= 2.2.1 =
- Align license and heartbeat configuration around a shared collector URL and centralized helper fallbacks.
- Add connection status diagnostics for collector, heartbeat, and license endpoints, including last success/failure timestamps and error details.
- Add heartbeat and license reachability test actions before activation.
- Hide invalid monitoring data for load average, next cron, and disk metrics instead of showing misleading placeholders.
- Improve realtime cache reporting with explicit Configured, Off, and Unknown states.

= 2.1.9 =
- Harden the GitHub updater download flow to avoid installing HTML error pages returned by hosting or redirects.
- Validate downloaded update packages before install by checking HTTP status, file size, and ZIP signature.
- Improve updater failure messages when GitHub release downloads return 404 or non-ZIP responses.

= 2.1.8 =
- Add server-side captcha validation for Contact Form 7 submissions.
- Add stronger anti-spam contact protections: random-pattern detection, duplicate submission blocking, email cooldown, and IP cooldown.
- Add a global form guard for public POST requests, suspicious user agents, comment honeypot/timing checks, and optional comment captcha enforcement.

= 2.1.5 =
- Sync plugin metadata with the current plugin version.
- Improve GitHub updater diagnostics and release-package validation workflow.

= 2.1.4 =
- Add heartbeat collector integration improvements with hide-login slug/URL reporting.
- Add hardening controls for HSTS, strict CSP, server signature suppression, secure cookies, WP-Cron, URL parameter guard, HTTP method filtering, robots.txt, and unwanted-file blocking.
- Add monitoring check for risky public DB host exposure indicators.

= 2.1.3 =
- Fix updater version parsing for release tags that start with uppercase `V`.
- Continue preferring clean tag archives and clean packaged ZIP assets for updates.

= 2.1.1 =
- Fix GitHub updater package selection to prefer clean tag archives.
- Exclude macOS metadata and build artifacts from release packaging.

= 2.0.4 =
- Sync plugin metadata with the current release version.
- Prefer tagged GitHub release archives when no `tool-kits.zip` asset is attached.
= 1.0.1 =
- Tambahkan pemeriksaan update otomatis dari GitHub.
= 1.0.0 =
- Initial release.
