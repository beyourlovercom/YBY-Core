# Andy Core 2.3.11 — Rollback Guide

Restore verified prior plugin files only. Preserve all data, including yby_lead_notifications; never restore a stale whole database over concurrent production writes. No schema migration or destructive cleanup is introduced in this release.
