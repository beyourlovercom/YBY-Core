# Andy Core v2.3.16 — Analytics Consent V1.1

Scope: PR #343 only; previous v2.3.15 preserved. Existing Analytics module, native CookieConsent v3.3.1 MIT self-hosted exact bytes. Default OFF, BYL-only, explicit opt-in, existing CMP/GTM signals suppress separate consent UI. No tracker before consent or after withdrawal, no raw URL, order/customer identifiers or persistent analytics identity. No independent plugin.

Database runtime 1.5.0 and updater compatibility 1.4.0 unchanged; yby_lead_notifications and Woo delivered native paid readback unchanged. No schema migration, updater allowlist change, automatic Stable publication, site deployment or production collection. Existing signed updater source release must be tested separately; WWW BYL is not currently an allowed Stable host.

Local tests: 007 PHP16, JS harness, real isolated Edge11, separate collector24 and isolated native Umami five-event proof. Official tag-built package and signed metadata required before any site-specific update. No direct plugin ZIP upload.

Owner explicitly requested LOCAL first. Exact local.beyourlover.com consent-only UAT opt-in constant; live never allowed on LOCAL. 007 isolated PHP19/19 and native Edge14/14; actual LOCAL server still pending. WWW untouched.
