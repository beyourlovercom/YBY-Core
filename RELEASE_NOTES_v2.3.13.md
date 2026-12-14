# Andy Core 2.3.13 - Release Notes

Independent hotfix from PR #339 (2.3.12) plus PR #340. Canonical WooCommerce status wc-delivered (REST delivered), bilingual display unchanged. Protect the 20-character status column contract. Preserve yby_lead_notifications, inquiry mail environment isolation, all existing order and payment data. No schema change and no automatic historical status migration. ERP #1174 must be coordinated; old rows must be inventoried and individually verified before controlled migration. Website Structure is excluded. No automatic-update publication or site deployment.

See docs/incidents/WWW-DELIVERED-STATUS-20261214.md for the required preflight, backup, rollback and production acceptance gates.
