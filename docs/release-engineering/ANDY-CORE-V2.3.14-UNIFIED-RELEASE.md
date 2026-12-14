# Andy Core V2.3.14 — Unified Release

Owner authorized U1–U8 on 2026-12-14. Preserve GitHub main as source authority, separately merge and validate each PR, and install only one cumulative v2.3.14 package on WWW. No independent v2.3.13 site install or duplicate release work. Scope frozen to PR #340 and #341 and ERP companion #1174.

- U1: #340 merged into main at 5bd33b450e41ac9f9de5db134bc807bcda8e01e0. Retain the source checkpoint and v2.3.13 build/docs.
- U2: integrate website structure source d0be8344df1db43fb54b947743f45ec7e5ff5129 with that main; avoid force pushes and preserve both histories.
- U3: stamp v2.3.14, preserve database versions 1.5.0/1.4.0 and prior release documents; only package generic module assets.
- U4: require all current-head CI and combined module/status/updater tests, plus package content and signature validation.
- U5: merge #341 with exact checked head and build from merged main, not a stale feature ZIP; tag-build, signed artifact and GitHub Release gates remain distinct. No automatic stable-channel promotion.
- U6: actual isolated Local joint acceptance including prior 26/11/8 Website Structure assertions as applicable, default-off behavior, status registration, HPOS search/detail, exact status migration rehearsal and REST; preserve site data. Previous branch UAT is baseline evidence, not proof of joint runtime.
- U7: ERP #1174 latest CI and exact release, actual WWW database authority/rows/IDs, safe backup and writer isolation, reviewed migration, rollback rehearsal. No unapproved status/payment/email/stock/shipping changes.
- U8: coordinated installation of only the verified cumulative package, controlled allowlist migration, verify every affected order and unrelated status regression. Production PASS requires real readback, not code tests.

References: docs/incidents/WWW-DELIVERED-STATUS-20261214.md and modules/website-structure/README.md. Source merge, CI, signed candidate, tag build, publication, and live deployment are separately evidenced.
