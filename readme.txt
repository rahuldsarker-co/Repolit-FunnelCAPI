=== FunnelCAPI ===
Contributors: repolit
Tags: meta pixel, conversions api, woocommerce, lead tracking, analytics
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight BYOK Meta Pixel & Conversions API tracking for any WordPress or WooCommerce site with Lead CAPI & dedup.

== Description ==

FunnelCAPI connects your WordPress website or WooCommerce store directly to your own Meta Pixel and Conversions API (BYOK — Bring Your Own Key) without monthly proxy fees, postmeta bloat, or blocking scripts.

= Key Features =

* **Works on Any WordPress Site (WooCommerce Optional):** Use FunnelCAPI on brand, service, and lead-generation sites via **Settings > FunnelCAPI**, or unlock automatic ecommerce tracking under **WooCommerce > FunnelCAPI**.
* **WordPress Lead & Form CAPI:** Tracks `Lead`, `Contact`, and `CompleteRegistration` events with browser/server deduplication for Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Elementor Forms, standard form submits, and `[data-fcapi-event]` triggers.
* **Zero Checkout Blocking:** Outbound Meta Conversions API requests run asynchronously via WooCommerce Action Scheduler when available.
* **Deterministic Deduplication:** Generates shared UUID `event_id` values for `PageView`, `ViewContent`, `AddToCart`, and `InitiateCheckout`, and uses deterministic `order_{order_id}_{order_key_hash}` IDs for `Purchase` events to prevent duplicate counting on Thank You page reloads.
* **Form Lead Deduplication:** On Contact Form 7, WPForms, Fluent Forms, Elementor, and Gravity Forms submissions, a first-party `fcapi_lead_eid` cookie (random ID, expires after 60 seconds) lets the browser Pixel and server event share one ID. It is set only when tracking consent allows.
* **Order-Status Purchase Gate & Server Recovery:** Controls which WooCommerce order statuses (`processing`, `completed`, optional `on-hold`) trigger `Purchase`, preventing failed or unverified orders from polluting Meta Ads while recovering missed off-site gateway conversions automatically when payment clears.
* **Encrypted BYOK Credentials:** Stores your Meta Access Token encrypted at rest using `sodium_crypto_secretbox` (with authenticated OpenSSL AES-256-CBC fallback) and supports `FCAPI_PIXEL_ID` / `FCAPI_META_TOKEN` `wp-config.php` constants.
* **HPOS Compatible:** Declares full compatibility with WooCommerce High-Performance Order Storage (`custom_order_tables`).
* **7-Day Summary & Dispatch Logs:** View raw 7-day funnel counts (`ViewContent`, `AddToCart`, `InitiateCheckout`, `Purchase`) and the latest 50 CAPI dispatch entries in WP Admin.
* **Consent Pause Toggle:** Pause Meta Pixel and CAPI dispatch until a configured consent cookie or JavaScript hook evaluates true.

= External Services =

This plugin connects to Meta (Facebook) APIs only after you configure your Meta Pixel ID and Conversions API Access Token:

* **Meta Conversions API (`https://graph.facebook.com/`):** Sends server-side ecommerce event payloads (`PageView`, `ViewContent`, `AddToCart`, `InitiateCheckout`, `Purchase`) and SHA-256 hashed customer parameters (`em`, `ph`, `fn`, `ln`, `ct`, `st`, `zp`, `country`, `external_id`) to your Meta Pixel endpoint.
* **Meta Pixel (`https://connect.facebook.net/en_US/fbevents.js`):** Loaded on storefront pages only when a Pixel ID is configured and tracking consent passes.

Service provider: Meta Platforms, Inc.
* [Meta Terms of Service](https://www.facebook.com/legal/terms)
* [Meta Privacy Policy](https://www.facebook.com/privacy/policy/)

= Source Code & Build Tools =

Uncompiled React/JavaScript source files for the WP Admin interface live inside `src/` and are compiled using `@wordpress/scripts` (`npm install && npm run build`).

== Installation ==

1. Upload the `funnelcapi` folder to `/wp-content/plugins/` or install via the WordPress Plugins screen.
2. Activate the plugin (requires WordPress 6.5+ and PHP 8.2+; WooCommerce 8.5+ is optional).
3. Open **WooCommerce > FunnelCAPI** (or **Settings > FunnelCAPI** without WooCommerce), enter your Meta Pixel ID and CAPI Access Token, and click **Send Test Event**.

== Frequently Asked Questions ==

= Can I define credentials in wp-config.php for staging/production? =

Yes. Define `FCAPI_PIXEL_ID` and `FCAPI_META_TOKEN` in `wp-config.php`; the admin fields will automatically lock as read-only overrides.

= Does FunnelCAPI store analytics in wp_postmeta? =

No. All events and dispatch logs are stored in two dedicated custom tables (`wp_fcapi_events` and `wp_fcapi_dispatch_log`) and removed cleanly on uninstall.

= Where can I get engineering support or report an issue? =

Visit [Repolit FunnelCAPI](https://repolit.com/products/funnel-capi), read the [FunnelCAPI Documentation](https://repolit.com/docs/funnel-capi), or contact `build@repolit.com`.

== Screenshots ==

1. Setup screen inside WooCommerce > FunnelCAPI with encrypted BYOK credentials, Lead & Form Tracking, order-status Purchase gate, Consent Pause toggle, and Send Test Event (`fbtrace_id`) check.
2. 7-Day Summary view displaying local event counts from `ViewContent` to `Purchase` (plus `PageView` and `Lead`).
3. Dispatch Logs view inspecting recent Meta Conversions API requests, HTTP status codes, and trace IDs.
4. Free & Pro architecture overview explaining standalone Core functionality and external WordPress hooks.
5. Standalone WordPress Setup (no WooCommerce installed) under Settings > FunnelCAPI showing encrypted BYOK credentials and automatic Lead & Form CAPI tracking.
6. 7-Day Lead & Site Summary on a non-WooCommerce WordPress website tracking `PageView`, `Lead`, `Contact`, and `CompleteRegistration` events.
7. Dispatch Logs view on a non-WooCommerce WordPress site showing synced `Lead`, `Contact`, and `CompleteRegistration` Meta CAPI trace IDs.

== Changelog ==

= 1.0.0 =
* Initial release with BYOK setup, encrypted token storage, async Action Scheduler CAPI dispatch, deterministic Purchase deduplication, 7-day summary, and 50-entry dispatch log.
