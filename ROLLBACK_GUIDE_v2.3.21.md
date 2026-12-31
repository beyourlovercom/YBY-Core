# Rollback Docs takeover

In Docs Settings → Advanced, click Disable production Docs takeover, then disable Docs OS and re-enable BetterDocs then BetterDocs Pro if desired. Existing content and routes remain in the same WordPress records; no data migration or deletion. Restore exact previous Andy Core package only if required. Never modify Analytics or unrelated settings.

The existing durable `yby_lead_notifications` worker/table, unrelated platform modules, and data are unchanged; do not truncate or reset them.
