# Inquiry mail environment isolation

- WordPress environment local: inquiry transport is always disabled.
- development and staging: disabled by default; only the boolean wp-config constant YBY_CORE_ALLOW_TEST_INQUIRY_MAIL=true can explicitly enable it. Enable only on an authorized test setup with a safe recipient/transport.
- production: existing transport, retry, and warning behavior remains unchanged. WordPress defaults to production when its environment type is not configured; site operators must explicitly classify test sites.
- Intentional non-send creates a durable environment_blocked receipt with zero transport attempts, no next retry, and an environment_send_disabled activity audit. No provider is invoked. Changing environments does not resend these receipts.
- Historical real failures, processing, accepted receipts and missing outbox records remain visible; no automatic deletion or bulk status rewriting.
- Existing test failures may be explicitly ignored only after verifying their provenance. The inquiry and audit history remain intact.
- This policy covers the inquiry notification outbox, not other WordPress email systems. Site-specific transport vetoes remain in force.
- No database schema change. Verify offline production regressions and local WordPress/MySQL isolation before release.
