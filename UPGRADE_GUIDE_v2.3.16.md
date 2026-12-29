# Andy Core v2.3.16 upgrade guide

1. Verify exact merged source and tagged signed artifact, SHA256, Ed25519 signature, updater metadata schema1, runtime DB1.5.0 and compatibility DB1.4.0.
2. Back up existing plugin/config and DB separately; preserve yby_lead_notifications and all existing module settings/site data. No migration is needed for this module.
3. Use only an existing approved site-specific updater/deployment path. Do not broaden the Stable allowlist or automatic updates. WWW BYL currently excluded by installed updater; hold rather than bypass, and no standalone ZIP upload.
4. After approved update, verify homepage/checkout/admin existing workflows, exact plugin version and vendored files. Default direct collector mode off, no second GTM/CMP or new traffic.
5. Separate consent-only visual release gate; actual live collection requires approved direct 007 collector, prior 72h observation, and separate exact live flag. Do not enable automatic Stable global rollout.

Initial deployment target is exclusively local.beyourlover.com after exact host/siteurl and backup proof. Test only consent UI using ANDY_BYL_ANALYTICS_LOCAL_UAT_ALLOWED true and mode consent (empty endpoint); live always denied. Restore previous local setting after acceptance. Do not update dev.beyourlover.com or WWW.
