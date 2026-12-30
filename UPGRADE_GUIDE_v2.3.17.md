# Upgrade 2.3.17

Verify exact signed package, back up existing Andy Core files/options and database, preserve current module configuration and all `yby_lead_notifications` data. Upgrade existing yby-core plugin only; do not create a duplicate plugin. Runtime DB 1.5.0 and updater compatibility 1.4.0 unchanged.

After update, Andy Core → System → CookieConsent / Analytics: leave age gate OFF unless intended, optionally enable 18+ adult entry and edit its title, body and Enter label. Existing consent mode and 24 copy fields remain. In LOCAL keep Consent-only; fresh native guest preview validates Enter necessary, optional Preferences, Exit, withdrawal and mobile. No Live mode without separate authorization. Existing WP legal pages fixed. No global Stable channel change.
