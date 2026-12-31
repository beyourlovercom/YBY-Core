# Manual existing-plugin upgrade 2.3.20 → 2.3.21

Verify exact signed candidate/manifest. Replace installed Andy Core only; retain previous plugin package and all Docs data/settings. On formal site with Docs enabled and BetterDocs Pro + BetterDocs inactive, save Canonical Frontend, then explicitly confirm Enable production Docs takeover in Docs Settings → Advanced. Verify current effective state, clear relevant Docs page cache, test all article/archive/tag/glossary URLs, search, mobile. No server config editing; explicit server denial still blocks. Do not uninstall BetterDocs before manual acceptance. No new plugin or Analytics collection.

The existing durable `yby_lead_notifications` worker/table, unrelated platform modules, and data are unchanged; do not truncate or reset them.
