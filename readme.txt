=== TimelyGP Agent Friendly ===
Contributors: timelygp
Tags: ai readiness, llms-txt, ai seo, agent ready, ai search
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI readiness & agent-ready SEO audit for WordPress & WooCommerce: manage AI crawlers in robots.txt, serve /llms.txt, and check JSON-LD schema.

== Description ==

**TimelyGP Agent Friendly** by Timely Growth Partner helps WordPress and WooCommerce site owners check whether search crawlers, answer engines, and browser agents can access their pages, read server-rendered HTML without JavaScript, parse JSON-LD structured data, discover `/llms.txt`, and verify publisher and product details.

Every public-facing change is opt-in under administrator control, with clear pass/fail evidence and copy-ready remediation prompts when theme or schema fixes are needed. Both single-site WordPress and WordPress Multisite installations are supported.

*Important note:* This is TimelyGP Agent Friendly's own technical checklist — not a Google or AI platform ranking, and changing your checklist score does not guarantee citations or recommendations.

= What You Can Audit & Fix (100% Free, Zero Quotas) =

* **Safe by Default (Zero Unwanted Changes):** Fresh activation never alters your public site or flushes third-party caches. Your `robots.txt`, `/llms.txt`, and `<link rel="llms-txt">` discovery tags remain off and inert until an administrator explicitly enables and saves them.
* **17-Check Technical Audit Scanner:**
  * **Crawler & Bot Access (`robots.txt`):** Group-aware RFC 9309 audit for search, live-assistant, and training crawlers (`OAI-SearchBot`, `ChatGPT-User`, `GPTBot`, `ClaudeBot`, `PerplexityBot`, `Google-Extended`, `Applebot-Extended`, `CCBot`).
  * **Indexability & Crawl Signals:** Audits WordPress search visibility (`blog_public`), meta `noindex`, `X-Robots-Tag`, HTTPS, canonical tags, XML sitemap discovery (`/wp-sitemap.xml`), and true HTTP `404` status codes (preventing soft-404 responses).
  * **Content Readability Without JavaScript:** Verifies raw server-rendered HTML readability, clean heading hierarchy (`H1`–`H3`), semantic landmarks, plain-text pricing visibility, and accessible control labels.
  * **JSON-LD Schema & Structured Data Validation:** Checks valid JSON-LD syntax, `@context` / `@type` coverage (`Organization`, `WebSite`, `Article`, `Product`, `Offer`, `FAQPage`), business identity fields, and duplicate schema conflicts.
  * **Trust & Publisher Verification Pages:** Checks discoverable About, Contact, and Privacy Policy pages.
  * **WooCommerce Product & Checkout Checks:** Audits `Product` and `Offer` JSON-LD price/stock parity against visible HTML, guest checkout & public cart/checkout reachability, and published Shipping & Returns policies.
* **Transparent Checklist Scoring:** Only applicable and measured checks enter the score denominator. Checks that cannot be reached over local loopback or require external lab runners are marked *Not Measured* rather than false failures. Emerging draft protocols (`WebMCP`, `ARD ai-catalog.json`, `UCP`) are listed informatively with zero score weight.
* **RFC 9309 Safe `robots.txt` Bot Policy Manager:** Preview and apply *Open*, *Balanced Commerce* (allow AI search & live user agents while blocking bulk training crawlers), or *Strict / Custom* bot policies. Automatically copies your existing `User-agent: *` rules into named bot groups so wildcard `Disallow` rules are never bypassed.
* **Co-Existing `/llms.txt` Generator:** Serves a Markdown `/llms.txt` index using a non-autoloaded database cache option (no files written to disk, and immediately invalidated when site privacy, post status, SEO `noindex`, or membership plugins change). Automatically yields if a physical `llms.txt` file or another SEO plugin already provides `/llms.txt`, and filters every entry through `PublicGate`.
* **Conflict Guard:** Detects active SEO plugins, page caches, CDNs/WAFs, page builders, and WooCommerce—reporting co-existence status without ever disabling or modifying other plugins.
* **Structured Fix Prompts:** Generates copy-ready prompts for coding assistants (with extracted site snippets isolated inside `UNTRUSTED SITE EVIDENCE` fenced blocks) to fix theme, template, or schema issues.

== External Services ==

This plugin does not connect to or rely on any third-party or external services. All audit checks run locally on your own WordPress server and only inspect URLs belonging to your own site's `home_url()` host within a capped time budget. No site or visitor data is transmitted to external servers.

== Installation ==

1. Upload the `timelygp-agent-friendly` folder to `/wp-content/plugins/`, or install **TimelyGP Agent Friendly** through the WordPress **Plugins > Add New** screen.
2. Activate the plugin through the **Plugins** menu in WordPress (single-site or Multisite network activation). Public site outputs remain untouched until you explicitly turn features on.
3. Open TimelyGP Agent Friendly in the admin menu and run an audit.

== Frequently Asked Questions ==

= What does an AI readiness audit check on WordPress? =
It checks whether search crawlers, answer engines, and browser agents can access your public pages (`robots.txt` and `noindex`), read your main content in raw HTML without waiting for client-side JavaScript, parse valid `JSON-LD` schema markup, and discover key pages through `/llms.txt` and XML sitemaps.

= Does activating TimelyGP Agent Friendly modify my robots.txt or expose /llms.txt automatically? =
No. Every public-facing feature (`robots.txt` crawler rules, `/llms.txt`, and `<link rel="llms-txt">` tags) starts turned off by default and performs no background work or cache purging until an administrator explicitly enables and saves it.

= Can I allow AI search citations while blocking training bots in robots.txt? =
Yes. The built-in *Balanced Commerce* preset allows search and user-triggered assistants (such as `OAI-SearchBot`, `ChatGPT-User`, and `PerplexityBot`) while disallowing bulk training crawlers (such as `GPTBot`, `ClaudeBot`, `Google-Extended`, `Applebot-Extended`, and `CCBot`), while preserving your site's wildcard `Disallow` rules per RFC 9309.

= Does TimelyGP Agent Friendly work alongside Yoast SEO, Rank Math, AIOSEO, SEOPress, or WooCommerce? =
Yes. Conflict Guard detects existing `/llms.txt` providers, physical `robots.txt` files, SEO plugin `noindex` flags (Yoast SEO, Rank Math, All in One SEO, and SEOPress), and JSON-LD graphs so it never duplicates schema or overrides another plugin's active `/llms.txt` output.

= How does TimelyGP Agent Friendly protect private, draft, or membership content from appearing in /llms.txt? =
Every candidate query and summary render runs through `PublicGate` strictly as logged-out user ID `0`, excludes non-published, password-protected, and SEO-`noindex` posts plus WooCommerce Cart/Checkout/My Account pages, and stores background cache data in a database option rather than public files. Full post excerpts fail closed automatically when any of the 8 built-in membership or LMS plugins are active (MemberPress, Paid Memberships Pro, WooCommerce Memberships, Restrict Content Pro, LearnDash, LifterLMS, Tutor LMS, and Sensei LMS). Sites using custom access-control plugins can hook into the `timelygp_agent_friendly_membership_post_access` and `timelygp_agent_friendly_is_post_public` filters.

= Does TimelyGP Agent Friendly support WordPress Multisite and clean uninstall? =
Yes. Single-site and Multisite network activation create and manage per-site audit tables automatically. On uninstall, audit history and settings are kept by default so re-installing does not erase your configuration; enable **Clean Uninstall** in the plugin dashboard before uninstalling if you want all plugin tables and options removed across sites.

= Are there page limits, scan limits, or paid locks in this plugin? =
No. TimelyGP Agent Friendly is 100% free under GPLv2+ with no page limits, scan quotas, or locked checks.

== Changelog ==

= 0.1.0 =
* Initial release of TimelyGP Agent Friendly: 17-check technical audit, RFC 9309 `robots.txt` AI crawler manager, protected co-existing `/llms.txt` generator, Conflict Guard, WooCommerce commerce checks, Multisite support, translation support, and structured AI fix prompt builder.
