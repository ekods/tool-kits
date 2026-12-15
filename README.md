# Tool Kits

WordPress admin toolkit for database work, security, optimization, monitoring, cache, and operational utilities in one dashboard.

### CF7 Database Collection

Open **Tool Kits → System Tools → CF7 Database** and check **Enable CF7 Database Collection**, then save. Collection is off by default and stores submissions only after Contact Form 7 sends the email successfully. Uncheck and save to stop new entries; existing messages remain available for per-form browsing, read/unread tracking, deletion and Excel export.

The module bundles the collection engine, so the standalone CF7 Database Collection plugin is optional. It reuses the existing `cf7dbc_submissions` table. If the standalone plugin is active, saving the Tool Kits switch gives Tool Kits control of its capture hook while Tool Kits is active and licensed, preventing duplicate entries. Deactivating Tool Kits restores the standalone plugin's normal behavior. Tool Kits does not delete the shared submission table on uninstall.

---

## Section 1: Overview

### Short Description

Tool Kits helps WordPress administrators manage five main areas:
- Site security.
- Performance optimization.
- Database migration and maintenance.
- Site health monitoring.
- Operational plugin access control.

### Key Features

- Database export/import SQL.
- Preload export with serialized-safe find/replace.
- DB cleanup for revisions, trash, spam comments, transients, conservatively verified unused ACF data, and table optimization.
- Hide Login, Minify, Auto WebP, Lazy Load, Asset Optimization.
- Upload limits and User ID changer.
- Captcha and anti-spam Contact Form 7.
- Conditional Contact Form 7 asset loading in **Tool Kits > Assets**, with manager-only preview, automatic shortcode/block detection, always-load pages, dependency preservation, and reset to default loading.
- IP-based login rate limiting with an unblock panel.
- Login log for successful and failed attempts with retention.
- Hardening (XML-RPC, headers, WAF basic, HTTP Auth, CORS).
- Firewall with payload WAF, IP/CIDR allowlist/blocklist, user-agent rules, and event log.
- Signature-based Malware Scanner for executable uploads, obfuscation, encoded payloads, and web-shell markers, including line numbers, reasons, and code snippets in reports and alert emails. Theme iframe/SVG cases are skipped where they commonly create false positives.
- Vulnerability Scanner for outdated WordPress core, plugin/theme updates, inactive components, and security-sensitive configuration.
- Incident Response workflow for malware investigation/removal tracking, post-incident blocklist removal, and search engine security cleanup.
- SMTP (preset provider + test email + log).
- Monitoring (checks, realtime, 404 monitor, healthcheck, heartbeat).
- Cache tools (page cache, object flush, opcache reset, fragment flush).
- Theme checker (summary, largest file, duplicate PHP, risky functions).
- Tool Kits Access (role/IP access, alerts, audit log, owner mode, license).
- Role Management for custom roles, per-module capabilities including custom post type CRUD, and visible dashboard menus per role.
- GEO Setup includes an `ai-catalog.json` generator with live output and a JSON download.

### Generate ai-catalog.json

Open **Tool Kits > GEO Setup > ai-catalog.json**, then click **Generate Website + AI Radar**.
The generated entries appear in **Custom catalog entries (JSON)** and Custom catalog mode is
selected automatically. Edit the JSON, then click **Save & Enable Catalog** to publish your edits.
Generating again replaces the editor contents with a fresh snapshot of the website and AI Radar.
Use **View Catalog** to open `/ai-catalog.json` or **Download ai-catalog.json** to save the file.
The endpoint uses the site's home URL, including its subfolder when applicable, and follows the plugin's license gate.

The JSON document contains `version` (`1.0.0`), `last_updated` (`YYYY-MM-DD`), and `catalog`.
Every catalog entry includes `id`, `name`, `provider`, `category`, `description`, `website`,
`features`, `pricing`, `tags`, and `status`. Features and tags are JSON arrays.

**Website + AI Radar (automatic)** includes the website profile, platforms from AI Radar,
and published pages, posts, and publicly queryable custom
post types; drafts, private posts, attachments, and password-protected content are excluded.
The content title becomes `name`, the site name becomes `provider`, the post type becomes
`category`, and the permalink becomes `website`. IDs use the post type and ID. Summaries use
excerpts or plain text without executing shortcodes. Features/tags default to empty arrays,
pricing is blank, and published entries have active status. The update date tracks the latest
content or catalog configuration change. Output is generated live, so content updates need no manual rebuild.

For entries like ChatGPT and Claude, choose **Custom catalog (manual)** and enter JSON in
**Custom catalog entries**. The editor accepts either an entries array or a full document
containing `catalog`. **Use ChatGPT & Claude Example** saves the supplied two-entry example and
selects custom mode. Review the entries, then use **Save & Enable Catalog** to publish them.
A preview shows the saved custom JSON. The schema version and update date are managed by the
generator; the date changes when the saved catalog changes. Invalid JSON, duplicate IDs, invalid
website URLs and non-array features/tags are rejected before GEO settings are written.
Disable **Enable ai-catalog.json** and save to stop serving the catalog.

### GEO audit sampling

**GEO Audit & Fixes** checks the homepage, all published unprotected Pages in the selected
post types, and the three latest published unprotected posts per selected post/custom post type.
Latest means publication date, with the post ID resolving ties. Attachments and non-public types
are excluded, and the homepage appears once. This is a template sample, not a full content audit.
**Run All** keeps the saved report within that sample. Explicit retries of previously saved
local URLs still work when those URLs have aged out of the latest-three sample.
Indexing Checks & Fixes below continues to discover the full website independently.

### Search Console readiness checklist

At the top of **Tool Kits > SEO > Indexing**, **Run Readiness Check** checks ownership verification, search engine visibility, HTTPS and single host, robots.txt (Googlebot access, rendering resources, Sitemap line), sitemap validity, homepage basics (title, description, viewport, H1, canonical), JSON-LD validity, and the last malware scan. The checklist saves its findings and check times without changing site configuration; it does not guarantee indexing. Findings include fixing-tool links that open in new tabs. Reopening the page restores the latest saved results, including partial runs and unverified checks. Rerun the checklist after fixing an issue.

### Check and fix indexing exclusions

Open **Tool Kits > SEO > Indexing > Indexing Checks & Fixes** choose which URLs to check (website content, the sitemap, or a URL list pasted from a Search Console export) and click **Check Current Website**.
The report also flags 4xx/5xx and soft 404 responses and compares what a Googlebot user agent receives, and ends with a summary telling you whether it is safe to click **Validate fix** in Search Console.
The scanner automatically discovers the current site's homepage, published pages, posts, public custom
content, and active Tool Kits redirect sources. No URL input is needed. Discovery uses batches and
continues past 100 URLs, checking each URL separately for robots/Googlebot meta noindex,
X-Robots-Tag, HTML/HTTP canonical declarations, robots.txt rules and HTTP redirects.
Each result includes evidence and a recommendation. Request failures and non-HTML responses
are reported as unverified rather than passing.
Results share one table, grouped by URL. Each URL appears once beside its checks, timestamp,
and page actions; the table has 10/25/50/100 URL pagination and fixed-width columns
that scroll horizontally on smaller screens. Canonical drafts survive page changes;
the summary and Fix All continue to cover every URL in the report. Content SEO Audit
uses the same page sizes for posts and retains open check details during pagination.

For an editable, public permalink or the homepage, with SEO Toolkit enabled:

- **Remove page noindex** applies a removable per-URL override to the rendered robots/Googlebot meta tags.
  It preserves other directives, including nofollow. Site-wide Search Engine Visibility and server/CDN
  X-Robots-Tag blocks require changes at their source.
- **Set preferred canonical** replaces the rendered HTML canonical for that URL with the reviewed
  same-site destination. The destination must return HTTP 200 HTML and allow indexing/crawling.
  Existing HTTP canonical headers must be corrected at their source.
- **Allow this URL for Googlebot** adds an exact-URL Allow rule to the matching group in virtual
  WordPress robots.txt. The same rule is shown for manual application to a physical robots.txt file.
- **Disable Tool Kits redirect** disables a matching Tool Kits rule for an unintended redirect.
  Intentional redirects should be retained, with links/sitemaps pointing to the destination.
  WordPress core, other-plugin, server and CDN redirects require changes at their source.

Every fix clears supported caches and runs a live check again. **Remove page overrides** undoes
saved noindex/canonical/virtual-robots overrides. Disabled redirects remain listed in **Redirects**.

After scanning, click **Fix All** to process editable findings across the current report.
Changes run sequentially, with progress and a live recheck after each change. A failed change does
not prevent later pages from being processed. The final summary distinguishes saved changes,
verified fixes, remaining findings, failures, and pending verifications. **Stop Fix All** finishes
verification of the current change before stopping.

**Fix All** becomes available only when the report contains verified findings that Tool Kits can
edit. An **Unverified** result after a request timeout is not a confirmed indexing problem.
The explanation beside the button identifies this state, and **Retry Unverified** rechecks only
affected URLs without changing page settings. Page requests allow up to 20 seconds within a
25-second shared scan/action budget. If retries still time out, check server loopback access and
hosting/firewall logs. A self-canonical fix reuses its already fetched response to avoid a duplicate request.

Missing canonical tags default to the public permalink. Duplicate tags declaring the same URL
use that URL; conflicting canonical destinations require choosing a preferred URL in the page's
canonical field. Those choices are preserved while bulk results refresh. Redirects are included
only when **Include disabling Tool Kits redirects** is checked. Server/CDN headers, redirects
managed elsewhere, uneditable pages and physical robots.txt issues retain their source-level guidance.

Drafts, private/password-protected content and alternate URLs cannot receive page overrides.
This checker does not connect to Search Console or identify Google's chosen duplicate/canonical;
use URL Inspection for that evidence and request validation after Google recrawls the changed URLs.
See [Google's Page indexing report](https://support.google.com/webmasters/answer/7440203?hl=en)
and [robots.txt specification](https://developers.google.com/search/docs/crawling-indexing/robots/robots_txt).

### Latest Updates (Access, License, Monitoring)

- Collector, heartbeat, and license configuration now follow one shared configuration flow.
- The `Tool Kits Access > License` tab shows `Collector URL`, auto-derived `Heartbeat URL` and `License server URL`, plus `Configured/Missing` badges.
- Added `Test Heartbeat` and `Test License Reachability` before license activation.
- Diagnostics show connection status, last success, last failure, last error, and the latest heartbeat/license endpoint.
- Monitoring only shows valid healthcheck data to avoid misleading output on local or shared hosting.

### Latest Updates (Hardening)

- Direct `/wp-login.php` requests are now redirected to the homepage when Hide Login is enabled; only the configured custom login slug can reach the WordPress login flow.
- Login honey trap and progressive lockout added to reduce repeated bot hits against common login URLs.
- Login Shield added with generic login errors, common attacker username protection, same-site Origin/Referer guard, and configurable 404 scanner trap.
- Firewall Summary Blocklist now includes active blocked IPs and configured Firewall IP/CIDR rules, not only historical blocklist events.
- WordPress fingerprint reduction added for public discovery links, REST link headers, feed links, emoji traces, author redirect signals, and common scanner-readable root files.
- HSTS header is now available as a toggle and recommended on by default.
- Strict CSP option added without `unsafe-inline` or `unsafe-eval`.
- Hide server signature option added for `X-Powered-By`/`expose_php`.
- Force `HttpOnly`/`Secure` on response cookies option added.
- Disable WP-Cron (`DISABLE_WP_CRON`) option added from the hardening panel.
- URL Parameter Guard option added to block suspicious query strings.
- HTTP methods filtering added with method and path allowlists.
- Dangerous HTTP method blocking added. Default methods: PUT, DELETE, TRACE, CONNECT.
- Harden `robots.txt` option added with a minimal policy.
- Unwanted file blocking added with a custom filename list.
- Public MySQL risk check for port 3306 added to hardening monitoring.
- Note: the plugin cannot close port 3306 directly; final mitigation must be handled in the server firewall or security group.

### Struktur Menu

- `Tool Kits`
- `Tool Kits > Database`
- `Tool Kits > Optimization`
- `Tool Kits > Spam Protection`
- `Tool Kits > Rate Limit`
- `Tool Kits > Brute Force Protection`
- `Tool Kits > Login Log`
- `Tool Kits > Hardening`
- `Tool Kits > Firewall`
- `Tool Kits > Malware Scanner`
- `Tool Kits > Vulnerability Scanner`
- `Tool Kits > SMTP`
- `Tool Kits > Monitoring`
- `Tool Kits > Cache`
- `Tool Kits > Themes Checker`
- `Tools > Tool Kits Access`
- `Tool Kits > Role Management`

Note: some menus depend on license status.

### Build Release ZIP

Run from the workspace root:

```bash
bash plugins/tool-kits/scripts/build-release-zip.sh
```

The default output is created at:

```text
dist/tool-kits/tool-kits.zip
```

Build berikutnya mengganti ZIP tersebut setelah validasi berhasil. Folder yang sama juga menyimpan `SHA256SUMS`, `VERSION`, dan `RELEASE_NOTES.md`; tidak membuat folder versi baru. CFF memakai metode yang sama di `dist/custom-fields-framework-pro/`. Untuk checkout mandiri di luar workspace, output berada di `dist/` dalam repo plugin.

Gunakan `RELEASE_SKIP_SYNC=1` untuk build tanpa sinkronisasi, atau `RELEASE_DIST_DIR=/path/output` untuk mengganti direktori output default.

To choose a custom output path:

```bash
bash plugins/tool-kits/scripts/build-release-zip.sh /tmp/tool-kits.zip
```

### Module Details

#### 1) Database

For backups, migrations, and data maintenance.
- The full Database module can be used without license activation or Collector Token.
- `Export Database`: download a full SQL dump.
- `Export Download (Preload)`: generate a SQL.gz file with serialized-safe find/replace pairs.
- `Import Database`: import `.sql` or `.sql.gz` into the active database.
- `Change Prefix`: rename table prefixes and update related keys, including an automatic backup before the process.
- `DB Cleanup`: clean unnecessary data to keep the database lighter.

When to use it:
- Moving domains or staging to production.
- Backing up before major changes.
- Periodic cleanup of redundant data.

#### 2) Optimization

For faster loading and reduced frontend overhead.
- `Hide Login`: change the default login URL.
- `Minify`: compress HTML, inline CSS, and inline JS.
- `Auto WebP`: automatically convert images and generate WebP for existing media.
- `Lazy Load`: defer image, iframe, and video loading.
- `Assets`: critical CSS, deferred/preloaded CSS, font preload, and font-display swap.
- `Uploads`: configure separate size limits for images, documents/PDFs, and videos.
- `User ID`: change a specific user ID. This is a sensitive action.

#### 3) Spam Protection

To reduce bot submissions and form abuse.
- `Captcha`: enable/disable captcha and login form options.
- `Anti-spam Contact`: honeypot and minimum submit delay for CF7.

#### 4) Rate Limit

To limit brute-force login attempts.
- Configure the window, attempt count, and lockout duration.
- Optional permanent IP block on failure.
- Safe IP whitelist.
- Unblock IPs from the admin panel.

#### 5) Login Log

For login auditing.
- Record successful and failed login attempts.
- Store time, IP, and user agent.
- Filter status + clear log.
- Configure log retention.

#### 6) Hardening

To reduce the WordPress attack surface.
- Disable file editor.
- Disable XML-RPC or block risky methods.
- Disable REST user enumeration.
- Add security headers, including HSTS.
- Strict CSP mode (optional).
- Hide server/PHP signature headers.
- Force HttpOnly/Secure for response cookies.
- Disable WP-Cron from settings.
- URL parameter guard.
- HTTP methods filtering + block dangerous methods.
- Block PHP execution in uploads.
- Basic WAF based on path/method rules.
- HTTP Basic Auth scope frontend/backend.
- CORS allowlist custom.
- Harden robots.txt.
- Block unwanted file access.
- Check public DB host risk as an indicator of MySQL port 3306 exposure.

#### 6.1) Incident Response

For controlled post-compromise cleanup and evidence tracking.
- Investigation and Malware Removal checklist.
- Investigation snapshot with WordPress, PHP, theme, plugin, administrator, malware finding, firewall, and login log counts.
- Malware removal log for confirmed removed files, restored clean files, credential rotation, and patch notes.
- Post-incident Blocklist Removal checklist and vendor review links.
- Post-incident Search Engine Security Cleanup checklist for spam URLs, sitemap/indexing repairs, Search Console, Bing Webmaster Tools, and recrawl tracking.
- Exportable plain-text incident report.

#### 6.2) Vulnerability Scanner

For update and exposure review without requiring an external API key.
- Refresh WordPress update metadata before scanning.
- Report available WordPress core updates.
- Report plugin and theme updates, prioritizing active components.
- Flag inactive plugins and themes for removal review.
- Flag HTTPS configuration risk when WordPress does not detect SSL.
- Keep the latest report in Tool Kits options until cleared.

#### 6.3) Brute Force Protection

For login endpoint protection and bot lockout workflows.
- Dedicated Brute Force Protection menu entry.
- IP-based login throttling.
- Progressive lockout steps.
- Manual permanent IP block option.
- Attacker username blocking.
- Same-site login Origin/Referer guard.
- Login honey trap for common bot paths when Hide Login is active.
- 404 scanner trap for repeated probes against sensitive paths.

#### 6.4) Login Diagnostics and authenticators

- Open **Security → Login Diagnostics** with administrator and Tool Kits access. The last 30 login records show observed stages. A redirect means WordPress issued it. Confirm dashboard access in the browser. Early denials are grouped for one minute per IP and reason.
- Password limits reserve one attempt before validation and release that reservation on success. The username endpoint and Form Guard retain their own request budgets. CAPTCHA and service errors do not add to the credential failure total.
- Enable OTP and choose protected roles. Each protected user opens **Users or Profile → Authenticator app** over HTTPS. Enter the manual key into a time-based authenticator (SHA-1, six digits, 30 seconds). Confirm with the current password and app code, then store the eight recovery codes offline. Each code works once. Regeneration invalidates the previous set.
- App enrollment requires Sodium. Restore the original WordPress salts when migrating, or arrange a recovery code before changing salts. On a new site or after a salt change, use a recovery code and password to return to email, then enroll again. Never paste a setup key into an external QR service.
- Run **Health Center** to check local login conflicts and peak memory and buffer occupancy on the uncached homepage. Test real proxy and CDN rules on staging. Keep the login path outside external page caches.
- The collector summary adds three counts (recorded failures and restrictions over the preceding 24 hours, and current permanent IP block entries). Restrictions are included in failures. No per-user diagnostic trace is sent.

#### 6.5) Safe updates

The GitHub updater verifies the tagged release ZIP digest, plugin headers, runtime minimums, file structure and available disk space before installation. Enable PHP ZipArchive. If GitHub cannot supply a digest the verified update stops. On WordPress 6.3 or later, the Plugins screen offers a confirmed rollback to the previously installed release if its version was recorded. The old tagged ZIP and digest must still exist. Back up files and the database first. Rollback only replaces plugin files. Check OTP compatibility and maintain a recovery channel before reverting.

#### 7) SMTP

For reliable WordPress email delivery.
- Preset Gmail/Microsoft 365/Custom.
- Setting host, port, secure mode, auth.
- Send a test email and review the result log.

#### 8) Monitoring

For operational visibility and early issue detection.
- Configuration checks.
- Quick actions (cache clear, toggle update, wp-config permission).
- Realtime health monitor.
- 404 monitor + exclude rules.
- Healthcheck endpoint + secret key.
- Scheduled heartbeat to an external collector.
- Summary of collector/heartbeat status and latest heartbeat result.

#### 9) Cache

- For cache control from one place.
- File-based page cache for anonymous visitors.
- TTL dan path exclude.
- Purge page cache.
- Flush object cache.
- Reset OPcache.
- Flush fragment cache keys.

#### 10) Themes Checker

For active theme quality auditing.
- File and asset size summary.
- Largest file list.
- Duplicate PHP detection.
- Risky function pattern detection.

#### 11) Tool Kits Access

For controlling who can access the plugin.
- Role allowlist.
- IP allowlist.
- Lock settings.
- Security alerts via email.
- Change audit log.
- Owner mode and license settings.
- Collector/heartbeat/license connection status, token status, and latest check result.

### Installation

1. Upload the `tool-kits` folder to `wp-content/plugins/`.
2. Activate the plugin from the `Plugins` screen.
3. Open `Tool Kits` and `Tools > Tool Kits Access`.
4. Configure the license, access roles, and alert email before using it in production.

### Best Practice

- Always back up before `Import DB`, `Change Prefix`, or `Change User ID`.
- Test sensitive features such as Hide Login, WAF, HTTP Auth, CORS, and IP blocking on staging.
- Save the custom login URL if Hide Login is active.
- Use the SMTP test after changing providers.

---

## Section 2: English

### Short Description

Tool Kits is an all-in-one WordPress admin toolkit focused on:
- Security hardening.
- Performance optimization.
- Database migration and cleanup.
- Site monitoring and health visibility.
- Operational access control for plugin features.

### Core Features

- SQL database export/import.
- Preloaded export with serialized-safe find/replace pairs.
- Database cleanup (revisions, trash, spam comments, transients, optimize table).
- Hide Login, Minify, Auto WebP, Lazy Load, Asset Optimization.
- Upload limits and User ID changer.
- Captcha and Contact Form 7 anti-spam.
- IP-based login rate limiting with unblock panel.
- Login logs with retention.
- Hardening options (XML-RPC, headers, WAF basic, HTTP Auth, CORS).
- Firewall with payload WAF, IP/CIDR allow/block rules, user-agent rules, and an event log.
- Signature-based Malware Scanner for executable uploads, obfuscation, encoded payloads, and web-shell markers.
- SMTP presets + test email + test logs.
- Monitoring (checks, realtime health, 404 monitor, healthcheck, heartbeat).
- Cache controls (page cache, object flush, OPcache reset, fragment flush).
- Theme checker (summary, largest files, duplicate PHP, risky functions).
- Access controls (roles/IP allowlist, alerts, audit log, owner mode, license).
- Role Management for creating custom roles, configuring capabilities by module, and choosing visible dashboard menus per role.

### Recent Updates (Access, License, Monitoring)

- Collector, heartbeat, and license configuration now follow one shared setup flow.
- `Tool Kits Access > License` now shows explicit collector input, derived heartbeat/license URLs, and `Configured/Missing` status badges.
- Added `Test Heartbeat` and `Test License Reachability` actions before license activation.
- Diagnostics now surfaces connection status, last success, last failure, last error, and last checked endpoint for heartbeat/license flows.
- Monitoring now hides invalid healthcheck values instead of displaying misleading placeholders.

### Recent Updates (Hardening)

- HSTS header toggle is available and recommended defaults are enabled.
- Strict CSP mode added (without `unsafe-inline`/`unsafe-eval`).
- Server signature hiding option added (`X-Powered-By`/`expose_php`).
- Force `HttpOnly`/`Secure` cookie response flags added.
- WP-Cron disable option (`DISABLE_WP_CRON`) added in hardening settings.
- URL Parameter Guard added for suspicious query strings.
- HTTP methods filtering added (method allowlist + path allowlist).
- Dangerous HTTP methods blocking added (default: PUT, DELETE, TRACE, CONNECT).
- `robots.txt` hardening option added (minimal policy).
- Unwanted file access blocking added with custom filename list.
- MySQL public exposure risk check (port 3306 indicator) added in monitoring checks.
- Note: the plugin cannot close port 3306 directly; final mitigation must be done via server firewall/security groups.

### Menu Structure

- `Tool Kits`
- `Tool Kits > Database`
- `Tool Kits > Optimization`
- `Tool Kits > Spam Protection`
- `Tool Kits > Rate Limit`
- `Tool Kits > Login Log`
- `Tool Kits > Hardening`
- `Tool Kits > Firewall`
- `Tool Kits > Malware Scanner`
- `Tool Kits > SMTP`
- `Tool Kits > Monitoring`
- `Tool Kits > Cache`
- `Tool Kits > Themes Checker`
- `Tools > Tool Kits Access`
- `Tool Kits > Role Management`

Note: some menus depend on license state.

### Module Breakdown (Clearer)

#### 1) Database

Used for backup, migration, and data maintenance.
- The complete Database module can be used without license activation or a Collector Token.
- `Export Database`: full SQL dump download.
- `Export Download (Preload)`: temporary SQL.gz with serialized-safe replacement pairs.
- `Import Database`: import `.sql` or `.sql.gz` into the active database.
- `Change Prefix`: rename table prefix and related keys with automatic backup before execution.
- `DB Cleanup`: remove unnecessary data to reduce database bloat.

Typical use cases:
- Domain/environment migration.
- Pre-change backup.
- Routine cleanup.

#### 2) Optimization

Focused on frontend speed and payload reduction.
- `Hide Login`: move login endpoint from default URL.
- `Minify`: compress HTML, inline CSS, and inline JS.
- `Auto WebP`: convert images on upload and generate WebP for existing media.
- `Lazy Load`: defer images/iframes/videos.
- `Assets`: critical CSS, defer/preload CSS, preload fonts, font-display swap.
- `Uploads`: separate upload limits for images, documents/PDF files, and videos.
- `User ID`: sensitive utility to change a user ID.

#### 3) Spam Protection

Reduces automated form abuse.
- `Captcha`: enable/disable captcha and login form protection.
- `Anti-spam Contact`: honeypot + minimum submit delay for CF7.

#### 4) Rate Limit

Protects against login brute force.
- Configure window, attempts, and lockout duration.
- Optional permanent IP block on failed login.
- IP allowlist support.
- Admin unblock UI.

#### 5) Login Log

Tracks authentication activity.
- Success and failed login records.
- Includes IP, timestamp, and user agent.
- Status filters, clear log action, retention settings.

#### 6) Hardening

Reduces WordPress attack surface.
- Disable file editor.
- Disable XML-RPC or block risky methods.
- Disable REST user enumeration.
- Apply security headers (including HSTS).
- Optional strict CSP mode.
- Hide server/PHP signature headers.
- Force HttpOnly/Secure cookie response flags.
- Disable WP-Cron from settings.
- URL parameter guard.
- HTTP methods filtering + dangerous methods block.
- Block PHP execution in uploads.
- Basic request filtering via WAF options.
- HTTP Basic Auth for frontend/backend scope.
- Custom CORS allowlist.
- Harden robots.txt output.
- Block direct access to unwanted files.
- Check public DB host risk (possible MySQL 3306 exposure).

#### 7) SMTP

Improves outbound email reliability.
- Presets for Gmail, Microsoft 365, and custom SMTP.
- Host/port/security/auth settings.
- Send test email and inspect logs.

#### 8) Monitoring

Provides operational visibility and early detection.
- Configuration checks.
- Quick maintenance actions.
- Realtime health overview.
- 404 monitor with exclusions.
- Healthcheck endpoint with key.
- Scheduled heartbeat to external collector.
- Collector/heartbeat connection summary and latest heartbeat result.

#### 9) Cache

Central cache management.
- File-based page cache for anonymous visitors.
- TTL and excluded paths.
- Manual purge actions.
- Object cache flush and OPcache reset.
- Fragment cache key flush.

#### 10) Themes Checker

Audits the active theme footprint and risks.
- Size and file summary.
- Largest file list.
- Duplicate PHP detection.
- Risky function pattern scan.

#### 11) Tool Kits Access

Controls who can manage plugin features.
- Role allowlist.
- IP allowlist.
- Lock mode.
- Email security alerts.
- Audit log.
- Owner mode and license settings.
- Collector/heartbeat/license diagnostics, token state, and latest check results.

### Installation

1. Upload `tool-kits` to `wp-content/plugins/`.
2. Activate it from `Plugins`.
3. Open `Tool Kits` and `Tools > Tool Kits Access`.
4. Configure license, access roles, and alert email before production use.

### Best Practices

- Always back up before `DB Import`, `Prefix Change`, or `User ID Change`.
- Test sensitive controls in staging first.
- Store your custom login URL securely if Hide Login is enabled.
- Run SMTP test after provider or credential changes.
