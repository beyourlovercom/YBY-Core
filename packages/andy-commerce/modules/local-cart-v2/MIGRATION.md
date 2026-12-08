# Local Cart V2 ownership — M4 source-only candidate

Base is the exact installed Andy Commerce 1.0.14 source 2a98a8db3c56996155f1d42c8022f012c221c926, not the older main or full Dev RC. Cart upstream Website #186 e5adfc4c9df6f22c21e567befb87af8461d41d39. The JS, CSS and cart-page template are identical upstream files. Only the bootstrap's Local activation key, WWW exclusion and plugin asset URI change. No transaction rule changes.

## Paired Local child-theme loader (do not deploy to WWW)
Replace only the existing Local child functions.php include, after backing up and verifying the live file:
```php
define('BYL_CART_V2_COMMERCE_HANDOFF_V1', true);
if (!class_exists('Andy_Commerce_Local_Cart_Provider') || !Andy_Commerce_Local_Cart_Provider::selected()) {
    require_once __DIR__ . '/inc/byl-cart-v2/bootstrap.php';
}
```
The legacy files and existing Local option remain intact. Default OFF keeps the current theme provider; turning on requires exact Local/staging/Shoptimizer child, OBSERVE, all four plugin files, and the paired marker. The plugin loads after theme functions; an existing legacy provider causes a safe skip. Disable the independent switch to return to the existing theme provider on the next request. Native Cart fallback remains. No new menu, plugin, full Commerce mode, or WWW write.

## Gate before any Local deployment
Source contract tests, exact-head CI, confirmed Local mail/ERP/payment/webhook isolation, verified off-webroot affected-file rollback, actual Local runtime/legacy loader verification, and scoped Owner-approved rollout. Test OFF → ON → OFF with one provider, no duplicate hooks, correct assets, empty/populated distinct sessions, native fallback and Cart→Checkout handoff. Verify OBSERVE remains active. Never place a real order, send mail, change real customer records or enable full Commerce. Source-only branch based on a historical release; reconcile with canonical main under separate governance before merge. Not an install ZIP or released version.
