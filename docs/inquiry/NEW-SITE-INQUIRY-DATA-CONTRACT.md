# New-site inquiry data contract

The reusable Andy Core plugin is code, not a website backup. Never embed real inquiries, database dumps, CRM exports, notification queues or business data in its ZIP. A clean WordPress installation starts with zero inquiry rows. The plugin stores new real submissions in the current site's database; existing site updates and reinstallation preserve that site's real records.

## Required new-site provisioning gate

For a new website, use its own database and sanitized site template. Full database copies can inherit old data. Before opening traffic or enabling notification schedules, run this read-only test against the exact new site's database:

    wp eval-file /path/to/andy-core-source/tests/inquiry-empty-site-wordpress.php --path=/path/to/new-wordpress

All four tables (site-specific WordPress prefix) must have zero rows: yby_leads, yby_lead_management, yby_lead_activities, yby_lead_notifications. A nonzero count blocks new-site acceptance; no automatic deletion is permitted. If a clone contains inherited records, isolate the clone, verify destination and source are separate, back up the destination, remove only copied inquiry records and their dependent management/activity/notification records using a separately confirmed site-specific cleanup, then rerun the gate. If the destination already received real leads, reconcile ownership rather than wholesale deletion. Never run this cleanup on an existing live site. A domain change or a plugin version change alone is not evidence that a site is new.

Existing CI separately tests an upgrade of a seeded disposable database and verifies the original inquiry hash remains unchanged.
