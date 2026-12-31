# LOCAL upgrade 2.3.18 → 2.3.19

Verify exact signed candidate/manifest, preserve existing plugin backup and all Docs options/data. Replace only existing Andy Core, no schema migration. Browser-check exact article and homepage, real category search, sibling navigation, mobile collapse, 46 legacy route matrix and canonical invariance. Never enable production collector or change BetterDocs status.

The existing durable `yby_lead_notifications` worker/table, unrelated platform modules, and data are unchanged; do not truncate or reset them.
