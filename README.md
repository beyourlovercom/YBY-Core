# Andy Core

Andy Core is the shared WordPress foundation plugin for managed websites.

## v2.3.21 LOCAL signed test candidate (2026-12-31)

- Product version: `2.3.21` (native Docs production takeover).
- Database version: `1.5.0`; Updater compatibility database version: `1.4.0`.
- The existing Docs settings page now exposes explicit site-bound production takeover authorization for a permitted WordPress administrator; no automatic activation, no server config editing, BetterDocs inactive required. Existing home/article, routes, data and Analytics remain unchanged.
- No automatic Stable/WWW deployment, no analytics changes.

## v2.3.17 signed manual-install candidate (2026-12-30)

- Product version: `2.3.17` (CookieConsent V3 independent 18+ self-declaration).
- Database version: `1.5.0`; Updater compatibility database version: `1.4.0`.
- Existing Analytics registry and 24 editable consent-copy fields; age gate default OFF, separate age copy/options, plain Enter necessary only, optional analytics explicitly chosen, age denial neutral exit.
- Native CookieConsent 3.3.1 preserved; no GTM or WooCommerce change, no public collector or automatic Stable publication. This browser self-declaration is not actual proof of age.

## v2.3.16 signed release candidate (2026-12-29)

- Product version: `2.3.16` (Analytics Consent V1.1, PR #343).
- Database version: `1.5.0`; Updater compatibility database version: `1.4.0`.
- Native CookieConsent v3.3.1 MIT, existing Andy Core Analytics module; default OFF, BYL-only independent collector, explicit consent and separate live release gates.
- Existing GTM4WP, WooCommerce and all v2.3.15 functionality preserved. No automatic deployment, public collection, schema or updater policy changes.
- See [Analytics direct collector contract](docs/ANALYTICS_DIRECT_COLLECTOR_V1.1.md).

## v2.3.15 manual-install candidate (2026-12-14)

- Product version: `2.3.15` (Unified Release Hotfix, PR #342).
- Database version: `1.5.0`; Updater compatibility database version: `1.4.0`.
- Preserve all v2.3.14 functions; correct only native delivered order-object paid readback using the actual stored paid date.
- No global payment event status changes, automatic order migration, data changes or site deployment.
- See [incident and remaining production gates](docs/incidents/WWW-DELIVERED-STATUS-20261214.md).

## v2.3.14 manual-install candidate (2026-12-14)

- Product version: `2.3.14` (unified PR #340 and #341).
- Database version: `1.5.0`; Updater compatibility database version: `1.4.0`.
- Preserve all v2.3.13 and v2.3.12 fixes. Add default-OFF Website Structure V1.0, generic provider, Chinese administration and site-adapter contract.
- No automatic order migration, automatic scanning, site-specific data or production deployment from this branch.
- See [unified release gates](docs/release-engineering/ANDY-CORE-V2.3.14-UNIFIED-RELEASE.md).

## v2.3.13 manual-install candidate (2026-12-14)

- Product version: `2.3.13` (PR #340 WooCommerce delivered status compatibility).
- Database version: `1.5.0`; Updater compatibility database version: `1.4.0`.
- Preserve the bilingual label, all previous fixes, and existing inquiry and order data. No automatic migration or deployment.
- See [incident and paired ERP migration gates](docs/incidents/WWW-DELIVERED-STATUS-20261214.md).

## v2.3.12 manual-install candidate (2026-12-14)

- Product version: `2.3.12` (PR #336 inquiry notification environment isolation).
- Database version: `1.5.0`; Updater compatibility database version: `1.4.0`.
- Local never sends inquiry mail; development/staging default to blocked. Production behavior and existing data remain unchanged.
- See [mail environment isolation](docs/inquiry/MAIL-ENVIRONMENT-ISOLATION.md). No automatic-update channel publication or site deployment.

## v2.3.11 manual-install candidate (2026-12-10)

- Product version: `2.3.11` (AffiliateWP referral URL snapshot and inquiry data-free package gates)
- Database version: `1.5.0`; Updater compatibility database version: `1.4.0`.
- Fresh installations start with empty inquiry tables; existing-site upgrades preserve live inquiries. A cloned database is not a fresh installation. See [new-site inquiry data contract](docs/inquiry/NEW-SITE-INQUIRY-DATA-CONTRACT.md).

## v2.3.10 manual-install candidate (2026-12-07)

- Product version: `2.3.10` (verified existing WordPress AffiliateWP reuse; #329)
- Database version: `1.5.0`
- Updater compatibility database version: `1.4.0`
- Previous source version: `2.3.9`. No public Stable/Latest channel publication or site install from this release-preparation branch.
- Keep existing WordPress credentials, roles and affiliate status; no new schema or module activation.

## v2.3.9 manual-install candidate (2026-12-03)

- Product version: `2.3.9` (Optional default-OFF native Pages > Press entry; no site content migration)
- Database version: `1.5.0`
- Updater compatibility database version: `1.4.0`
- Previous source version: `2.3.8`. No public Stable/Latest channel publication for this manual package. Historical v2.2.6 and v2.2.9 upgrade evidence remains below.
- GitHub main already integrated the U3D-proven signed Hostinger updater in PR #159; base exact main SHA `a580f97b7e1f324b684d15caf0ff179dfaba7781`.
- `v2.2.10` is a **version-only branch change relative to integrated main**, not relative to v2.2.6 Stable. An eventual Stable rollout from v2.2.6 includes **all intervening main features**, including previously integrated Creator read-only code. Those features must be reviewed in the Stable change inventory before Production.
- Signed release is made as an eight-file candidate via CI. Publication requires validated main integration and separate Owner authorization; any site-specific install, auto ON, host Cron or business operations require their own separate authorization.
- Runtime database version `1.5.0`, updater compatibility marker `1.4.0`; plugin directory `yby-core/yby-core.php`; existing `YBY_*` and `yby_*` contracts unchanged.

## v2.2.10 Stable release scope

- Increment the plugin header + constant, WordPress readme, release note set, release builder, signed metadata assertions and P9 pinned no-boot test; no runtime updater, WooCommerce, mail, schema or Creator logic edits in this version-only PR.
- Preserve GitHub current main exact PR merge-source provenance enforcement introduced by PR #157 and validated through PR #159.
- U3D Hostinger provider-scheduled native WordPress update `2.2.8 → 2.2.9` PASS; BYL Dev `2.2.9` Canary / auto OFF and isolated Hostinger four-hour `--check` unchanged.
- Tagged FINAL_RELEASE artifacts must be built by GitHub Actions from the immutable main-source tag; publishing the signed release never itself authorizes installation on Production/WWW.

## v1.9.0 release scope

- Added the generic Andy Core Addon Registry and andy_core_register_addons extension contract.
- Added installed/inactive Addon discovery through Andy Core Addon ID and Andy Core Min Version plugin headers.
- Added generic Core-version and dependency readiness reporting without moving Addon business runtime into Andy Core.
- Added the read-only Addons administration surface and Addon status projection in System Status.
- Preserved Core-only operation for B2B sites that do not install any Commerce Addon.
- Andy Commerce is a separate approved Addon and is intentionally excluded from the Andy Core release package.
- Runtime database version remains 1.5.0 and updater compatibility database version remains 1.4.0; no database migration is required.
- Dev is the primary integration and Owner UAT environment for the new BYL Website; www.beyourlover.com remains unchanged until the separate Final Cutover Gate.

## v1.8.1 release scope

- Added Analytics / GTM Control Layer V1 while keeping GTM4WP 2.x as the WordPress / WooCommerce tracking engine.
- Added a default-OFF `analytics` module with versioned settings under `yby_analytics_settings_v1`.
- Added a canonical Business Event Contract while preserving the existing `YBY_Tracking` compatibility facade and historical event names.
- Removed direct Inquiry-module ownership of `dataLayer.push`; business events now route through the governed tracking facade.
- Added a GTM4WP adapter with explicit `>=2.0.0 <3.0.0` compatibility gating; Andy Core does not inject a second GTM container or mutate GTM4WP settings.
- Added a read-only Analytics Site Profile over trusted site identity and existing Project/Page tracking context; no metadata migration or rewrite.
- Added duplicate-GTM diagnostics with `diagnose_only` cleanup policy; no third-party tag is automatically removed.
- Added a read-only Consent Adapter frozen to `respect_existing`; Andy Core does not invent, grant, deny, or overwrite consent state.
- Runtime database version remains `1.5.0` and updater compatibility database version remains `1.4.0`; no database migration is required.
- Production deployment remains intentionally deferred while v1.9.0 development continues.

## v1.8.0 release scope

- Added the bounded ERP-to-WordPress Content Publishing V1 contract for `blog`, `guide`, and `comparison` article-like content.
- Added authenticated `/content/preview` validation with zero WordPress writes and `/content/publish` with durable Connector idempotency.
- Added exact ERP article/layout/hash binding, same-post updates, provider read-back, and fail-closed binding/provider mismatch behavior.
- Enforced Draft => `noindex` and Publish => `index`, including Rank Math robots read-back verification.
- Preserved runtime database version `1.5.0` and updater compatibility database version `1.4.0`; no database migration is required.
- Production deployment is intentionally deferred while v1.8.1 / v1.9.0 development continues.

## v1.7.0 release scope

- Added Registry V2 extension-module contracts with enabled-only boot, dependency fail-close, versioned settings storage, and conditional request-level asset gates.
- Added canonical `Andy Content` admin IA and moved Docs under it without changing stable Docs routes or data contracts.
- Preserved the existing first-class `landing_page` B2B workbench with canonical public path `/lp/{slug}`; Andy Core adopts it without registering a duplicate CPT.
- Added Article TOC V1 as a default-off Posts-only module with Inline Summary, desktop Floating TOC, stable H2 anchors, Scroll Spy, responsive gating, and legacy duplicate prevention.
- Preserved runtime database version `1.5.0` and updater compatibility database version `1.4.0`; no database migration is required.

## v1.6.0 release scope

- Added modular Docs OS V1 with default-off registry gating and data-retention guarantees.
- Added native Docs Home, Category, Document, Search, TOC, Related Docs and preview schema surfaces.
- Added reversible canonical takeover for existing WordPress `docs` / `doc_category` content without recreating posts or changing URLs.
- Added Cloudflare R2 render-time asset resolution from existing offloader metadata; no media re-upload and no `post_content` rewrite.
- Added reusable `yby_docs_os_contract` adapter for post type, taxonomy, base path and related metadata compatibility.
- Database schema remains runtime `1.5.0`; updater compatibility remains `1.4.0`. No migration is required.

## v1.5.8 release scope

- Added Email OS V1.1 for WordPress and Andy Core native Draft / immutable Published templates, SHA-256 integrity, health/test tooling and read-only ERP Published metadata.
- Preserved WooCommerce / VillaTheme runtime ownership while adding registry, diagnostics, editor deep links and Legacy Customizer governance.
- Added canonical `completed-delivered / 完结&送达` order status from PR #40 with REST ordering `completed → completed-delivered → cancelled`.
- Runtime database schema advances to `1.5.0`; signed updater compatibility remains `1.4.0` so existing 1.5.7 installations can validate the package.
- The obsolete `v1.5.4-hotfix-completed-delivered-20260915` is not used.

## v1.5.7 release scope

- Added Page-Owned Inquiry Modal architecture: Andy Core provides the inquiry engine while each landing page owns its modal instance and presentation configuration.
- Added reusable `split_visual` desktop and `compact` mobile layout variants, with page-level field order, labels, placeholders, media, copy, and CTA configuration.
- Compact mobile inquiry can hide media and use the approved Name / Email or WhatsApp / Inquiry Details flow without internal scrolling.
- Existing presets remain backward compatible; the legacy `used_forklift_inquiry` preset is retained for existing sites while new landing pages can use `page_owned_inquiry`.
- Existing Case ID, lead, attribution, tracking, and hidden product-interest contracts remain unchanged. Database version remains 1.4.0; no migration.

## v1.5.6 release scope

- Zero-config native WordPress updates from the public signed GitHub Release channel `beyourlovercom/andy-core-release`.
- No GitHub token, SSH, or wp-config.php update credential is required on installed WordPress sites.
- SHA-256, pinned Ed25519 signatures, safe ZIP validation, bounded code backup, post-install health validation, and rollback remain mandatory.

## v1.5.5 release scope

- First production-native secure-updater canary release; no business-runtime or database-schema change.
- Exercises the signed private GitHub Release -> WordPress native update path introduced in v1.5.4.

## v1.5.4 release scope

- Secure private GitHub Releases updater with authenticated, checksum-verified packages, bounded code backups, local health validation, and code-only rollback.

## v1.5.3 release scope

Version 1.5.3 adds the bounded WordPress Connector surface for BYL ERP integration while preserving existing Andy Core contracts:

- WP-API settings tab with truthful connection, security, and provider health status
- HMAC-SHA256 V1 authentication with signature, replay, rate-limit, and mutation idempotency protections
- Safe audit records and provider-safe behavior when WooCommerce or AffiliateWP is unavailable
- Five provider snapshots: affiliates, coupons, referrals, payouts, and subscribers
- Affiliate provisioning and status mutation with canonical provider read-back
- Coupon check and provision with conflict protection and canonical WooCommerce code read-back
- Payout completion reconciliation in AffiliateWP for ERP-completed manual PayPal payouts; Andy Core does not transfer money through PayPal
- Fixed WooCommerce coupon canonical readback handling
- Database schema version `1.4.0` for Connector persistence

## v1.5.2 release scope

Version 1.5.2 adds portable inquiry and subscribe conversion surfaces plus site-level presentation controls while preserving the existing Lead, Inquiry, notification, and database contracts:

- Brand & Theme runtime presentation controls for shared multi-site deployment
- Email admin hub for floating inquiry, popup inquiry/subscribe, and shortcode management
- Global Inquiry Popup and Subscribe Popup runtime
- Global floating inquiry with Mode A single Inquiry button and Mode B WhatsApp + Inquiry bottom dock
- first-screen deferred display, responsive previews, per-button color controls, and Custom CSS override support
- reusable Inquiry and Subscribe shortcodes, including the minimal Subscribe mode
- centralized `Settings -> 鐠囥垻娲忛柅姘辩叀` management for WhatsApp and Email Notification using the existing option authorities
- existing WhatsApp URL/message runtime reused without a second configuration authority
- Windows local-first sync and runtime UAT helpers for repeatable development verification
- database schema remains `1.3.0`; no migration is introduced by this release

## v1.5.1 release scope

Version 1.5.1 adds the local Inquiry Inbox and follow-up management layer for existing Leads:

- Inquiry Inbox with list, search, filters, pagination, and detail views
- Follow-up Management for status, priority, owner, next follow-up, notes, archive, and restore
- Active Inquiry Owners configuration scoped to WordPress users with role `salesperson`
- Salesperson role isolation with read-only access only to inquiries assigned to the current user
- Historical inactive owner retention with `{Display Name} (Inactive)` administrator display
- Activity Timeline for management events
- Inquiry Settings and read-only System Status tabs
- Project Studio routing remediation and Inquiry admin asset cache busting
- WordPress/MySQL validation for the `1.2.0` to `1.3.0` database upgrade path

## v1.5.0 release scope

Version 1.5.0 adds secure Google authentication and portable Bottle inquiry runtime support:

- one Social Login submenu under Andy Core
- provider status cards for Google, Facebook, X, and TikTok
- validated Google settings stored outside the main Core option
- role and same-site redirect security boundaries
- `[yby_social_login provider="google"]` with an on-demand Google Identity Services button
- one anonymous POST endpoint at `/wp-json/yby/v1/auth/google`
- local RS256 ID Token verification with cached Google PEM certificates
- Google `sub` identity mapping, restricted WordPress registration, and standard login sessions
- double-submit CSRF, short-lived login nonce, authoritative-email, disabled-role, and internal redirect enforcement
- optional integration with the standard WordPress login page
- canonical `[yby_social_login provider="google"]` placement from WordPress, templates, or Bricks
- optional verified-email association for existing Subscriber and Customer accounts only
- Google `sub` identity lookup for every returning login after association
- opt-in Google One Tap for eligible logged-out visitors on normal public pages
- same-origin, single-use One Tap challenges, asynchronous authentication, and dedicated logged-in cookie confirmation
- Bottle OEM inquiry fields and preset/profile validation
- persisted `page_profile` lead attribution
- page-profile-specific Thank You URL precedence with strict URL validation
- Case-scoped, confirmed-only WhatsApp project summaries
- cross-brand email and WhatsApp identity regression protection

The login-page integration, safe existing-account association, and One Tap settings default to disabled. One Tap is intended for eligible returning Google users, never enables automatic account selection or automatic login, and leaves the visitor on the current page after a successful sign-in. A dedicated no-store endpoint cryptographically validates the returned WordPress logged-in cookie without exposing a REST nonce or identity data. Google and the browser control whether and where the prompt appears, including dismissal and cooldown behavior. Ordinary public pages remain cacheable because each short-lived challenge is requested after page load rather than embedded in page HTML.

Privileged, custom, mixed-role, and explicitly disabled-role accounts are never associated automatically. The implementation stores the signed provider picture URL for future display but does not globally replace WordPress avatars. Client Secret, Google API authorization, access or refresh token storage, manual account linking or unlinking, and Facebook, X, or TikTok authentication are not implemented.

## v1.4.0 purpose

Version 1.4.0 is a compatibility-safe product-name transition from **YBY Core** to **Andy Core**.

It changes the user-facing product identity while preserving all established runtime and integration contracts. WordPress upgrades the existing plugin in place rather than treating Andy Core as a second plugin.

## Included capabilities

- Case ID generation and validation
- Lead Session helper
- Thank You Page integration helper
- Config Center runtime output
- Project Engine
- Page Profile Engine
- Content Runtime Engine
- Project Template Engine
- Tracking helper standardization
- Safe email template generation
- Project Studio admin layer
- Runtime Viewer
- Governed public Lead REST endpoint
- Notification Center architecture
- Governed inquiry email delivery
- Lead notification recipient settings
- Structured Inquiry source metadata
- Structured `custom_fields` JSON storage
- Preset-based server allowlisting for flexible fields
- Reusable Inquiry Modal and Sticky CTA shortcodes

## Compatibility contract

The following technical identifiers remain unchanged in v1.4.0:

- plugin directory: `yby-core/`
- main plugin file: `yby-core.php`
- PHP classes and constants: `YBY_*`
- functions and option keys: `yby_*`
- text domain: `yby-core`
- database tables: existing `wp_yby_*` tables
- shortcodes: `[yby_inquiry_modal]`, `[yby_sticky_cta]`
- HTML attributes: `data-yby-*`
- CSS selectors: `.yby-*`
- REST namespace: `/wp-json/yby/v1/`
- browser runtime APIs: `window.YBY*`
- Case ID format and existing brand codes

## Public runtime APIs

The following browser objects remain stable:

- `window.YBYCoreConfig`
- `window.YBYProject`
- `window.YBYContent`
- `window.YBYTemplate`
- `window.YBYLead`
- `window.YBYTracking`
- `window.YBYThankYou`
- `window.YBYPageProfile`

## Lead endpoint

The governed website inquiry endpoint is:

`POST /wp-json/yby/v1/leads`

The route:

- accepts public lead submissions
- validates and normalizes Case ID
- stores core lead data and structured Inquiry metadata
- persists preset-allowed flexible fields in `custom_fields`
- sends one notification after successful storage
- keeps the existing HTTP 200 success response shape
- treats email delivery failure as non-fatal

## Inquiry components

Modal example:

```text
[yby_inquiry_modal
    id="irrigation-inquiry-global"
    preset="irrigation_quick_inquiry"
]
```

Sticky CTA example:

```text
[yby_sticky_cta
    label="Get Quote"
    href="#yby-inquiry"
    modal_id="irrigation-inquiry-global"
    source="site_global_sticky_cta"
    profile="site_global"
]
```

Shared trigger example:

```html
<a
    href="#yby-inquiry"
    data-yby-inquiry-trigger
    data-yby-source="page_get_quote"
    data-yby-page-profile="page_profile"
>
    Get Quote
</a>
```

## Activation and storage

Default settings remain stored under existing option keys, including:

- `yby_core_options`
- `yby_lead_notification_primary_recipient_email`

Version 1.5.1 upgrades the database schema to `1.3.0` by adding idempotent Inquiry management and Activity tables while preserving existing Lead rows. Version 1.5.0 upgraded the database schema to `1.2.0` by adding the nullable `page_profile` Lead column.

## Security boundaries

- Case ID remains server-owned.
- Client-provided brand, website, and Case ID values are not trusted by the Lead endpoint.
- SMTP credentials, recipients, and CRM webhook configuration remain server-only.
- Tracking payloads continue to exclude blocked PII fields.
- GTM, GA4, Google Ads, Bricks, and theme installation remain outside plugin ownership.

## Not included in v1.4.0

- Social Login
- Google, Facebook, X, or TikTok authentication
- CRM implementation
- ERP implementation
- AI implementation
- WooCommerce transaction logic
- database schema changes
- theme or Bricks changes

## Release state

Andy Core v1.5.6 is the stable/current release. Development version: None. Production deployment remains a separate, explicitly authorized operation.

## Release process

All releases must follow:

- `docs/RELEASE_WORKFLOW.md`
- `docs/DEVELOPMENT_WORKFLOW.md`

Release history is recorded in `CHANGELOG.md`. Version-specific upgrade and rollback rules are recorded in the root release documents.
