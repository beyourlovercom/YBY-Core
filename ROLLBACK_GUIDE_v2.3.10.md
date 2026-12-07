# Andy Core 2.3.10 — Rollback Guide

Keep ERP local-first disabled until verified. On failure disable ERP local-first, reconcile uncertain tasks before retry, and restore the verified prior installed plugin files. Preserve yby_lead_notifications and all existing business records; do not restore an older whole database over concurrent production writes. No schema migration in Core.
